<?php
/**
 * REST endpoint: POST /ai-governance/v1/log
 *
 * Accepts single or batched usage log entries from external agents, harnesses,
 * AI proxies (e.g. LiteLLM), or local model wrappers (e.g. Ollama).
 *
 * @package AI_Governance_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIGIS_REST_Log extends AIGIS_REST_Controller {

	private const MAX_BATCH_SIZE = 100;

	public function check_log_access( \WP_REST_Request $request ): bool|\WP_Error {
		return $this->check_authenticated_access(
			$request,
			[
				AIGIS_Capabilities::USE_PROMPTS,
				AIGIS_Capabilities::MANAGE_AI_INVENTORY,
			]
		);
	}

	public function register_routes(): void {
		register_rest_route( $this->namespace, '/log', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'create_item' ],
				'permission_callback' => [ $this, 'check_log_access' ],
			],
		] );
	}

	public function create_item( $request ): \WP_REST_Response|\WP_Error {
		$params = $request->get_json_params();

		if ( empty( $params ) || ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		if ( ! is_array( $params ) ) {
			return $this->error( 'aigis_log_invalid_payload', __( 'Invalid JSON payload.', 'ai-governance-suite' ), 400 );
		}

		// Support either a single entry or a batch under { "entries": [ ... ] }.
		$is_batch = isset( $params['entries'] ) && is_array( $params['entries'] );
		$entries  = $is_batch ? $params['entries'] : [ $params ];

		if ( empty( $entries ) ) {
			return $this->error( 'aigis_log_empty', __( 'At least one usage entry is required.', 'ai-governance-suite' ), 400 );
		}

		if ( count( $entries ) > self::MAX_BATCH_SIZE ) {
			return $this->error(
				'aigis_log_batch_too_large',
				sprintf(
					/* translators: %d: max batch size */
					__( 'Batch size exceeds maximum of %d entries per request.', 'ai-governance-suite' ),
					self::MAX_BATCH_SIZE
				),
				400
			);
		}

		$db  = new AIGIS_DB_Usage_Log();
		$ids = [];

		foreach ( $entries as $idx => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$row = $this->normalize_entry( $entry );
			if ( is_wp_error( $row ) ) {
				if ( ! $is_batch ) {
					return $row;
				}
				continue;
			}

			$id = $db->insert( $row );
			if ( $id ) {
				$ids[] = (int) $id;
			} elseif ( ! $is_batch ) {
				return $this->error( 'aigis_log_insert_failed', __( 'Failed to write usage log entry.', 'ai-governance-suite' ), 500 );
			}
		}

		if ( ! $is_batch ) {
			return new \WP_REST_Response( [ 'id' => $ids[0] ?? 0 ], 201 );
		}

		return new \WP_REST_Response( [
			'inserted' => count( $ids ),
			'ids'      => $ids,
		], 201 );
	}

	/**
	 * Normalize and validate a single usage log entry against `aigis_usage_logs` columns.
	 *
	 * @param array $entry Raw request entry.
	 * @return array|\WP_Error
	 */
	private function normalize_entry( array $entry ): array|\WP_Error {
		$inventory_id   = absint( $entry['inventory_id'] ?? ( $entry['model_id'] ?? 0 ) );
		$agent_id       = sanitize_text_field( (string) ( $entry['agent_id'] ?? ( $entry['model'] ?? '' ) ) );
		$prompt_post_id = absint( $entry['prompt_post_id'] ?? ( $entry['prompt_id'] ?? 0 ) );
		$user_id        = absint( $entry['user_id'] ?? 0 );
		$session_id     = substr( sanitize_text_field( (string) ( $entry['session_id'] ?? '' ) ), 0, 255 );
		$department     = substr( sanitize_text_field( (string) ( $entry['department'] ?? '' ) ), 0, 255 );
		$project_tag    = substr( sanitize_text_field( (string) ( $entry['project_tag'] ?? ( $entry['module'] ?? '' ) ) ), 0, 255 );
		$input_tokens   = absint( $entry['input_tokens'] ?? ( $entry['prompt_tokens'] ?? 0 ) );
		$output_tokens  = absint( $entry['output_tokens'] ?? ( $entry['completion_tokens'] ?? 0 ) );
		$latency_ms     = absint( $entry['latency_ms'] ?? 0 );
		$error_code     = substr( sanitize_text_field( (string) ( $entry['error_code'] ?? '' ) ), 0, 100 );

		// Support total_tokens fallback if caller only reported a combined count.
		if ( $input_tokens === 0 && $output_tokens === 0 && ! empty( $entry['total_tokens'] ) ) {
			$input_tokens = absint( $entry['total_tokens'] );
		}

		if ( $inventory_id === 0 && $agent_id === '' ) {
			return $this->error(
				'aigis_log_missing_source',
				__( 'Either inventory_id (model_id) or agent_id is required.', 'ai-governance-suite' ),
				400
			);
		}

		$allowed_statuses = [ 'success', 'error', 'timeout', 'guardrail-blocked' ];
		$status           = sanitize_key( (string) ( $entry['status'] ?? 'success' ) );
		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			$status = 'success';
		}

		if ( array_key_exists( 'cost_usd', $entry ) && is_numeric( $entry['cost_usd'] ) ) {
			$cost_usd = round( max( 0.0, (float) $entry['cost_usd'] ), 6 );
		} elseif ( ( $input_tokens + $output_tokens ) > 0 && $status === 'success' ) {
			$rate     = max( 0.0, (float) get_option( 'aigis_blended_cost_per_1k_tokens', 0.005 ) );
			$cost_usd = round( ( ( $input_tokens + $output_tokens ) / 1000 ) * $rate, 6 );
		} else {
			$cost_usd = 0.0;
		}

		$input_hash = '';
		if ( ! empty( $entry['input_hash'] ) ) {
			$raw_hash = preg_replace( '/[^a-f0-9]/i', '', (string) $entry['input_hash'] );
			$input_hash = substr( (string) $raw_hash, 0, 64 );
		}

		$logged_at = current_time( 'mysql', true );
		if ( ! empty( $entry['logged_at'] ) ) {
			$ts = strtotime( (string) $entry['logged_at'] );
			if ( $ts !== false ) {
				$logged_at = gmdate( 'Y-m-d H:i:s', $ts );
			}
		}

		return [
			'agent_id'       => substr( $agent_id, 0, 255 ),
			'inventory_id'   => $inventory_id,
			'user_id'        => $user_id,
			'prompt_post_id' => $prompt_post_id,
			'session_id'     => $session_id,
			'department'     => $department,
			'project_tag'    => $project_tag,
			'input_hash'     => $input_hash,
			'input_tokens'   => $input_tokens,
			'output_tokens'  => $output_tokens,
			'latency_ms'     => $latency_ms,
			'cost_usd'       => $cost_usd,
			'status'         => $status,
			'error_code'     => $error_code,
			'logged_at'      => $logged_at,
		];
	}

	public function get_item_schema(): array {
		return [
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'aigis-usage-log',
			'type'       => 'object',
			'properties' => [
				'agent_id'       => [ 'type' => 'string' ],
				'inventory_id'   => [ 'type' => 'integer' ],
				'prompt_post_id' => [ 'type' => 'integer' ],
				'user_id'        => [ 'type' => 'integer' ],
				'session_id'     => [ 'type' => 'string' ],
				'department'     => [ 'type' => 'string' ],
				'project_tag'    => [ 'type' => 'string' ],
				'input_tokens'   => [ 'type' => 'integer' ],
				'output_tokens'  => [ 'type' => 'integer' ],
				'latency_ms'     => [ 'type' => 'integer' ],
				'cost_usd'       => [ 'type' => 'number' ],
				'status'         => [ 'type' => 'string', 'enum' => [ 'success', 'error', 'timeout', 'guardrail-blocked' ] ],
				'error_code'     => [ 'type' => 'string' ],
				'logged_at'      => [ 'type' => 'string' ],
			],
		];
	}
}
