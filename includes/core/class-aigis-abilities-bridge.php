<?php
/**
 * WordPress 7+ Abilities API & In-Process Governance Bridge.
 *
 * Registers AIGIS governance capabilities as native WordPress Abilities
 * (discoverable by MCP clients and WP AI Client) and provides an in-process
 * governance hook contract for paired plugins like ReAtrium.
 *
 * @package AI_Governance_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIGIS_Abilities_Bridge {

	private AIGIS_DB_Agents $db_agents;
	private AIGIS_DB_Usage_Log $db_usage;
	private AIGIS_DB_Audit $db_audit;
	private AIGIS_PII_Detector $pii;

	public function __construct(
		AIGIS_DB_Agents $db_agents,
		AIGIS_DB_Usage_Log $db_usage,
		AIGIS_DB_Audit $db_audit
	) {
		$this->db_agents = $db_agents;
		$this->db_usage  = $db_usage;
		$this->db_audit  = $db_audit;
		$this->pii       = new AIGIS_PII_Detector();
	}

	/**
	 * Wire WordPress 7+ Abilities API hooks and in-process plugin bridge filters.
	 */
	public function register( AIGIS_Loader $loader ): void {
		// WP 7+ Abilities API registration.
		$loader->add_action( 'wp_abilities_api_categories_init', $this, 'register_category' );
		$loader->add_action( 'wp_abilities_api_init', $this, 'register_abilities' );

		// Global WP Ability execution observability.
		$loader->add_action( 'wp_before_execute_ability', $this, 'on_before_execute_ability', 10, 3 );
		$loader->add_action( 'wp_after_execute_ability', $this, 'on_after_execute_ability', 10, 4 );

		// In-process governance contract for ReAtrium and other WP plugins.
		$loader->add_filter( 'aigis_before_ai_call', $this, 'filter_before_ai_call', 10, 2 );
		$loader->add_filter( 'reatrium_before_ai_call', $this, 'filter_before_ai_call', 10, 2 );

		$loader->add_action( 'aigis_after_ai_call', $this, 'action_after_ai_call', 10, 2 );
		$loader->add_action( 'reatrium_after_ai_call', $this, 'action_after_ai_call', 10, 2 );

		$loader->add_filter( 'aigis_can_agent_execute_ability', $this, 'filter_can_agent_execute_ability', 10, 3 );
		$loader->add_filter( 'reatrium_can_agent_execute_ability', $this, 'filter_can_agent_execute_ability', 10, 3 );

		$loader->add_action( 'aigis_register_agent_if_missing', $this, 'action_register_agent_if_missing', 10, 1 );

		// Pluggable embedding hub for ReAtrium Knowledge Base RAG.
		$loader->add_filter( 'reatrium_generate_embedding', $this, 'filter_generate_embedding', 10, 3 );
	}

	/**
	 * Register the AIGIS ability category.
	 */
	public function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			'aigis-governance',
			[
				'label'       => __( 'AI Governance (AIGIS)', 'ai-governance-suite' ),
				'description' => __( 'Guardrails, usage logging, approved skills, and incident reporting.', 'ai-governance-suite' ),
			]
		);
	}

	/**
	 * Register core AIGIS Abilities with the WP 7+ Abilities API.
	 */
	public function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			'aigis/check-guardrail',
			[
				'label'               => __( 'Check AIGIS PII & Policy Guardrail', 'ai-governance-suite' ),
				'description'         => __( 'Scans prompt text for PII and returns sanitized text or violation findings.', 'ai-governance-suite' ),
				'category'            => 'aigis-governance',
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'text' => [
							'type'        => 'string',
							'description' => 'Text to inspect for PII or policy violations.',
						],
						'mode' => [
							'type'        => 'string',
							'enum'        => [ 'redact', 'block', 'warn' ],
							'default'     => 'redact',
						],
					],
					'required'   => [ 'text' ],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'allowed'  => [ 'type' => 'boolean' ],
						'text'     => [ 'type' => 'string' ],
						'findings' => [ 'type' => 'array' ],
					],
				],
				'permission_callback' => static fn() => is_user_logged_in(),
				'execute_callback'    => function ( array $input ) {
					$text     = (string) ( $input['text'] ?? '' );
					$mode     = (string) ( $input['mode'] ?? 'redact' );
					$findings = $this->pii->scan( $text );

					if ( empty( $findings ) ) {
						return [
							'allowed'  => true,
							'text'     => $text,
							'findings' => [],
						];
					}

					if ( $mode === 'block' ) {
						return [
							'allowed'  => false,
							'text'     => '',
							'findings' => $findings,
						];
					}

					return [
						'allowed'  => true,
						'text'     => $mode === 'redact' ? $this->pii->redact( $text ) : $text,
						'findings' => $findings,
					];
				},
			]
		);

		wp_register_ability(
			'aigis/list-approved-skills',
			[
				'label'               => __( 'List Approved AIGIS Skills', 'ai-governance-suite' ),
				'description'         => __( 'Returns production-approved agent skills from the AIGIS Skills Repository.', 'ai-governance-suite' ),
				'category'            => 'aigis-governance',
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'limit' => [
							'type'    => 'integer',
							'default' => 20,
						],
					],
				],
				'output_schema'       => [
					'type'  => 'array',
					'items' => [ 'type' => 'object' ],
				],
				'permission_callback' => static fn() => current_user_can( AIGIS_Capabilities::VIEW_SKILLS ) || current_user_can( 'read' ),
				'execute_callback'    => static function ( array $input ) {
					$limit = min( 50, max( 1, (int) ( $input['limit'] ?? 20 ) ) );
					$posts = get_posts( [
						'post_type'      => 'aigis_skill',
						'post_status'    => 'publish',
						'posts_per_page' => $limit,
						'meta_query'     => [
							[
								'key'   => '_aigis_skill_status',
								'value' => 'production',
							],
						],
					] );

					return array_map(
						static fn( WP_Post $post ) => [
							'id'      => $post->ID,
							'slug'    => $post->post_name,
							'title'   => $post->post_title,
							'excerpt' => $post->post_excerpt,
						],
						$posts
					);
				},
			]
		);

		wp_register_ability(
			'aigis/report-incident',
			[
				'label'               => __( 'Report AI Incident', 'ai-governance-suite' ),
				'description'         => __( 'Logs a new AI safety, policy, or quality incident into AIGIS.', 'ai-governance-suite' ),
				'category'            => 'aigis-governance',
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'title'       => [ 'type' => 'string' ],
						'description' => [ 'type' => 'string' ],
						'severity'    => [
							'type'    => 'string',
							'enum'    => [ 'low', 'medium', 'high', 'critical' ],
							'default' => 'medium',
						],
					],
					'required'   => [ 'title', 'description' ],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'incident_id' => [ 'type' => 'integer' ],
					],
				],
				'permission_callback' => static fn() => is_user_logged_in(),
				'execute_callback'    => function ( array $input ) {
					$post_id = wp_insert_post( [
						'post_type'    => 'aigis_incident',
						'post_status'  => 'publish',
						'post_title'   => sanitize_text_field( $input['title'] ?? 'AI Incident' ),
						'post_content' => wp_kses_post( $input['description'] ?? '' ),
						'post_author'  => get_current_user_id(),
					] );

					if ( is_wp_error( $post_id ) ) {
						return $post_id;
					}

					update_post_meta( $post_id, '_aigis_incident_severity', sanitize_key( $input['severity'] ?? 'medium' ) );
					update_post_meta( $post_id, '_aigis_incident_status', 'open' );

					$this->db_audit->log(
						'incident_reported',
						'aigis_incident',
						(string) $post_id,
						sprintf( 'Incident reported via Ability: %s', sanitize_text_field( $input['title'] ?? '' ) )
					);

					return [ 'incident_id' => (int) $post_id ];
				},
			]
		);
	}

	/**
	 * Observe WP Ability executions in the append-only audit trail.
	 */
	public function on_before_execute_ability( string $ability_name, $input, WP_Ability $ability ): void {
		// Reserved for pre-execution telemetry hooks.
	}

	/**
	 * Log completed WP Ability executions.
	 */
	public function on_after_execute_ability( string $ability_name, $input, $result, WP_Ability $ability ): void {
		if ( ! str_starts_with( $ability_name, 'reatrium/' ) && ! str_starts_with( $ability_name, 'aigis/' ) ) {
			return;
		}

		$status = is_wp_error( $result ) ? 'error' : 'success';
		$this->db_audit->log(
			'ability_executed',
			'wp_ability',
			$ability_name,
			sprintf( 'Ability %s executed (%s).', $ability_name, $status )
		);
	}

	/**
	 * In-process pre-flight guardrail for AI calls from ReAtrium or other plugins.
	 *
	 * @param array $payload {
	 *     @type string $agent_slug  Registered agent slug (optional).
	 *     @type string $prompt      Prompt text.
	 *     @type string $system      System instruction.
	 *     @type bool   $allowed     Whether call is permitted.
	 *     @type string $block_reason Reason if blocked.
	 * }
	 * @param array $context Additional context (department, module, user_id).
	 * @return array
	 */
	public function filter_before_ai_call( array $payload, array $context = [] ): array {
		$payload['allowed']      = $payload['allowed'] ?? true;
		$payload['block_reason'] = $payload['block_reason'] ?? '';

		$agent_slug  = sanitize_key( $payload['agent_slug'] ?? ( $context['agent_slug'] ?? '' ) );
		$zone        = sanitize_key( $payload['zone'] ?? ( $context['zone'] ?? 'intranet' ) );
		$sensitivity = sanitize_key( $payload['sensitivity'] ?? ( $context['sensitivity'] ?? 'internal' ) );
		$pii_policy  = 'redact';
		$prompt      = (string) ( $payload['prompt'] ?? '' );

		if ( $agent_slug !== '' ) {
			$agent = $this->db_agents->get_by_slug( $agent_slug );
			if ( $agent ) {
				if ( $agent->status !== 'active' ) {
					$payload['allowed']      = false;
					$payload['block_reason'] = sprintf(
						/* translators: %s: agent status */
						__( 'Agent is currently %s by AIGIS governance.', 'ai-governance-suite' ),
						$agent->status
					);
					$this->record_guardrail_trigger( $agent_slug, 'agent_kill_switch', 'status=' . $agent->status, 'high', $prompt );
					return $payload;
				}

				$budget = (float) $agent->budget_monthly_usd;
				if ( $budget > 0 && $this->db_agents->get_monthly_spend( $agent_slug ) >= $budget ) {
					$payload['allowed']      = false;
					$payload['block_reason'] = __( 'Agent monthly AI budget exceeded.', 'ai-governance-suite' );
					$this->record_guardrail_trigger( $agent_slug, 'monthly_budget_cap', 'budget_usd=' . $budget, 'high', $prompt );
					return $payload;
				}

				if ( ! empty( $agent->zone ) ) {
					$zone = (string) $agent->zone;
				}

				$pii_policy = (string) $agent->pii_policy;
				$this->db_agents->touch_last_active( $agent_slug );
			}
		}

		// 1. Zone & Sensitivity boundary enforcement.
		if ( $zone === 'public' && $sensitivity === 'confidential' ) {
			$payload['allowed']      = false;
			$payload['block_reason'] = __( 'Confidential data cannot be processed by a public-zone agent.', 'ai-governance-suite' );
			$this->record_guardrail_trigger( $agent_slug ?: 'unknown', 'zone_boundary_violation', 'zone=public,sensitivity=confidential', 'critical', $prompt );
			$this->db_audit->log(
				'guardrail_blocked',
				'agent',
				$agent_slug ?: 'unknown',
				'Blocked confidential payload routed to public-zone agent.'
			);
			return $payload;
		}

		// 2. Prompt-injection heuristic check (strictly enforced on public-zone agents; logged on intranet).
		$injection_hits = $this->pii->detect_prompt_injection( $prompt );
		if ( ! empty( $injection_hits ) ) {
			$matched = implode( ', ', $injection_hits );
			$this->record_guardrail_trigger( $agent_slug ?: 'unknown', 'prompt_injection', $matched, 'high', $prompt );
			$this->db_audit->log(
				'guardrail_prompt_injection',
				'agent',
				$agent_slug ?: 'unknown',
				sprintf( 'Prompt injection pattern(s) detected: %s', $matched )
			);

			if ( $zone === 'public' ) {
				$payload['allowed']      = false;
				$payload['block_reason'] = __( 'Prompt blocked by AIGIS prompt-injection guardrail.', 'ai-governance-suite' );
				return $payload;
			}
		}

		// 3. PII & Secrets DLP guardrail.
		if ( get_option( 'aigis_pii_detection_enabled', true ) && $pii_policy !== 'allow' ) {
			$findings = $this->pii->scan( $prompt );

			if ( ! empty( $findings ) ) {
				$types = implode( ', ', array_unique( array_column( $findings, 'type' ) ) );

				if ( $pii_policy === 'block' ) {
					$payload['allowed']      = false;
					$payload['block_reason'] = __( 'Prompt blocked by AIGIS PII/secrets guardrail.', 'ai-governance-suite' );
					$this->record_guardrail_trigger( $agent_slug ?: 'unknown', 'pii_dlp_block', $types, 'high', $prompt );
					$this->db_audit->log(
						'guardrail_blocked',
						'agent',
						$agent_slug ?: 'unknown',
						sprintf( 'Blocked prompt containing %d PII/secret match(es): %s.', count( $findings ), $types )
					);
				} elseif ( $pii_policy === 'redact' ) {
					$payload['prompt']       = $this->pii->redact( $prompt );
					$payload['pii_redacted'] = true;
					$this->record_guardrail_trigger( $agent_slug ?: 'unknown', 'pii_dlp_redact', $types, 'medium', $prompt );
				} elseif ( $pii_policy === 'warn' ) {
					$this->record_guardrail_trigger( $agent_slug ?: 'unknown', 'pii_dlp_warn', $types, 'low', $prompt );
				}
			}
		}

		return $payload;
	}

	/**
	 * Log completed AI calls from ReAtrium or other plugins into AIGIS usage logs.
	 * Estimates token counts and USD cost when the caller (e.g. WP 7+ AI Client)
	 * does not report exact token metrics so monthly budgets remain effective.
	 */
	public function action_after_ai_call( array $payload, array $context = [] ): void {
		$agent_slug = sanitize_key( $payload['agent_slug'] ?? ( $context['agent_slug'] ?? 'reatrium-default' ) );
		$prompt_str = (string) ( $payload['prompt'] ?? '' );
		$output_str = (string) ( $payload['output'] ?? '' );

		$tokens_in  = (int) ( $payload['tokens_in'] ?? 0 );
		$tokens_out = (int) ( $payload['tokens_out'] ?? 0 );

		if ( $tokens_in === 0 && $prompt_str !== '' ) {
			$tokens_in = max( 1, (int) ceil( mb_strlen( $prompt_str, 'UTF-8' ) / 4 ) );
		}
		if ( $tokens_out === 0 && $output_str !== '' ) {
			$tokens_out = max( 1, (int) ceil( mb_strlen( $output_str, 'UTF-8' ) / 4 ) );
		}

		$cost_usd = (float) ( $payload['cost_usd'] ?? 0.0 );
		if ( $cost_usd <= 0.0 && ( $tokens_in + $tokens_out ) > 0 && empty( $payload['error'] ) ) {
			$rate_per_1k = (float) apply_filters(
				'aigis_blended_cost_per_1k_tokens',
				(float) get_option( 'aigis_blended_cost_per_1k_tokens', 0.005 ),
				$agent_slug,
				$context
			);
			$cost_usd = round( ( ( $tokens_in + $tokens_out ) / 1000 ) * max( 0.0, $rate_per_1k ), 6 );
		}

		$this->db_usage->insert( [
			'agent_id'      => $agent_slug,
			'inventory_id'  => (int) ( $payload['inventory_id'] ?? 0 ),
			'user_id'       => (int) ( $context['user_id'] ?? get_current_user_id() ),
			'department'    => sanitize_text_field( $context['department'] ?? 'intranet' ),
			'project_tag'   => sanitize_text_field( $context['module'] ?? 'reatrium' ),
			'input_hash'    => hash( 'sha256', $prompt_str ),
			'input_tokens'  => $tokens_in,
			'output_tokens' => $tokens_out,
			'latency_ms'    => (int) round( (float) ( $payload['latency_ms'] ?? 0 ) ),
			'cost_usd'      => $cost_usd,
			'status'        => ! empty( $payload['error'] ) ? 'error' : 'success',
			'error_code'    => ! empty( $payload['error'] ) ? 'ai_error' : '',
		] );
	}

	/**
	 * Check whether an agent is allowed to execute a specific WP Ability.
	 */
	public function filter_can_agent_execute_ability( bool $allowed, string $agent_slug, string $ability_name ): bool {
		if ( ! $allowed ) {
			return false;
		}

		$agent = $this->db_agents->get_by_slug( $agent_slug );
		if ( ! $agent ) {
			return true; // Unregistered agents fall back to standard WP capability checks.
		}

		if ( $agent->status !== 'active' ) {
			return false;
		}

		return $this->db_agents->is_ability_allowed( $agent, $ability_name );
	}

	/**
	 * Allow paired plugins (like ReAtrium) to register their built-in or community
	 * agents into AIGIS automatically if the slug does not yet exist.
	 */
	public function action_register_agent_if_missing( array $agent_data ): void {
		$slug = sanitize_key( $agent_data['slug'] ?? '' );
		if ( $slug === '' ) {
			return;
		}

		$zone          = in_array( $agent_data['zone'] ?? 'intranet', [ 'intranet', 'public', 'hybrid' ], true )
			? (string) $agent_data['zone']
			: 'intranet';
		$source_module = sanitize_key( $agent_data['module'] ?? '' );

		$existing = $this->db_agents->get_by_slug( $slug );
		if ( $existing ) {
			// Backfill zone / source_module on existing records without overwriting admin policy edits.
			$updates = [];
			if ( empty( $existing->zone ) ) {
				$updates['zone'] = $zone;
			}
			if ( empty( $existing->source_module ) && $source_module !== '' ) {
				$updates['source_module'] = $source_module;
			}
			if ( ! empty( $updates ) ) {
				$this->db_agents->update( $updates, [ 'id' => (int) $existing->id ] );
			}
			return;
		}

		$allowed = is_array( $agent_data['allowed_abilities'] ?? null ) ? $agent_data['allowed_abilities'] : [ '*' ];

		$this->db_agents->insert( [
			'slug'               => $slug,
			'name'               => sanitize_text_field( $agent_data['name'] ?? $slug ),
			'description'        => sanitize_textarea_field( $agent_data['description'] ?? '' ),
			'agent_type'         => sanitize_key( $agent_data['agent_type'] ?? 'internal' ),
			'zone'               => $zone,
			'source_module'      => $source_module,
			'owner_user_id'      => (int) ( $agent_data['owner_user_id'] ?? get_current_user_id() ),
			'allowed_abilities'  => wp_json_encode( $allowed ),
			'blocked_abilities'  => wp_json_encode( [] ),
			'budget_monthly_usd' => (float) ( $agent_data['budget_monthly_usd'] ?? 25.00 ),
			'pii_policy'         => sanitize_key( $agent_data['pii_policy'] ?? 'redact' ),
			'status'             => 'active',
		] );
	}

	/**
	 * Optional Embedding Hub for ReAtrium Knowledge Base RAG.
	 * Supports OpenAI (/v1/embeddings) or local Ollama (/api/embeddings) when configured.
	 *
	 * @param mixed  $result  Previous filter value.
	 * @param string $text    Chunk or query text.
	 * @param array  $options Context hints.
	 * @return mixed
	 */
	public function filter_generate_embedding( $result, string $text, array $options = [] ) {
		if ( is_array( $result ) && ! empty( $result ) ) {
			return $result;
		}

		$provider = sanitize_key( (string) get_option( 'aigis_embedding_provider', '' ) );
		if ( $provider === '' ) {
			return $result;
		}

		$endpoint = esc_url_raw( (string) get_option( 'aigis_embedding_endpoint', '' ) );
		$model    = sanitize_text_field( (string) get_option( 'aigis_embedding_model', '' ) );
		$api_key  = (string) get_option( 'aigis_embedding_api_key', '' );

		if ( $provider === 'openai' ) {
			if ( $api_key === '' ) {
				return $result;
			}
			$url      = $endpoint !== '' ? $endpoint : 'https://api.openai.com/v1/embeddings';
			$model    = $model !== '' ? $model : 'text-embedding-3-small';
			$response = wp_remote_post(
				$url,
				[
					'timeout' => 15,
					'headers' => [
						'Authorization' => 'Bearer ' . $api_key,
						'Content-Type'  => 'application/json',
					],
					'body'    => wp_json_encode( [
						'model' => $model,
						'input' => $text,
					] ),
				]
			);

			if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
				return $result;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			$vec  = $body['data'][0]['embedding'] ?? null;
			if ( is_array( $vec ) && ! empty( $vec ) ) {
				return [
					'vector' => array_map( 'floatval', $vec ),
					'model'  => $model,
				];
			}
		} elseif ( $provider === 'ollama' ) {
			$url      = $endpoint !== '' ? $endpoint : 'http://127.0.0.1:11434/api/embeddings';
			$model    = $model !== '' ? $model : 'nomic-embed-text';
			$response = wp_remote_post(
				$url,
				[
					'timeout' => 15,
					'headers' => [ 'Content-Type' => 'application/json' ],
					'body'    => wp_json_encode( [
						'model'  => $model,
						'prompt' => $text,
					] ),
				]
			);

			if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
				return $result;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			$vec  = $body['embedding'] ?? null;
			if ( is_array( $vec ) && ! empty( $vec ) ) {
				return [
					'vector' => array_map( 'floatval', $vec ),
					'model'  => $model,
				];
			}
		}

		return $result;
	}

	/**
	 * Record a guardrail event into `aigis_guardrail_triggers` for analytics and dashboards.
	 */
	private function record_guardrail_trigger( string $agent_slug, string $guardrail_name, string $matched_rule, string $severity, string $prompt ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'aigis_guardrail_triggers';

		$wpdb->insert(
			$table,
			[
				'agent_id'        => sanitize_key( $agent_slug ),
				'inventory_id'    => 0,
				'guardrail_name'  => sanitize_text_field( $guardrail_name ),
				'input_hash'      => hash( 'sha256', $prompt ),
				'matched_rule'    => substr( sanitize_text_field( $matched_rule ), 0, 500 ),
				'risk_taxonomy'   => sanitize_key( $guardrail_name ),
				'is_keyword_only' => 1,
				'severity'        => in_array( $severity, [ 'low', 'medium', 'high', 'critical' ], true ) ? $severity : 'medium',
			],
			[ '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s' ]
		);
	}
}

