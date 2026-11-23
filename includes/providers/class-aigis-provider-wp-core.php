<?php
/**
 * WordPress 7+ Native AI Client provider adapter.
 *
 * Routes prompts through WordPress core's wp_ai_client_prompt() API,
 * using the site owner's configured Connectors (Settings > Connectors).
 *
 * @package AI_Governance_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIGIS_Provider_WP_Core extends AIGIS_Provider_Abstract {

	public function send_prompt( string $prompt, array $options = [] ): array {
		$result = $this->default_response();

		if ( ! function_exists( 'wp_supports_ai' ) || ! function_exists( 'wp_ai_client_prompt' ) ) {
			$result['error'] = __( 'WordPress 7.0+ AI Client API is not available in this environment.', 'ai-governance-suite' );
			return $result;
		}

		if ( ! wp_supports_ai() ) {
			$result['error'] = __( 'WordPress AI support is disabled via WP_AI_SUPPORT or wp_supports_ai filter.', 'ai-governance-suite' );
			return $result;
		}

		$start   = microtime( true );
		$builder = wp_ai_client_prompt( $prompt );

		if ( ! empty( $options['system'] ) ) {
			$builder->using_system_instruction( (string) $options['system'] );
		}

		if ( isset( $options['temperature'] ) && is_numeric( $options['temperature'] ) ) {
			$builder->using_temperature( (float) $options['temperature'] );
		}

		if ( isset( $options['max_tokens'] ) && is_numeric( $options['max_tokens'] ) ) {
			$builder->using_max_tokens( (int) $options['max_tokens'] );
		}

		if ( ! empty( $options['provider'] ) ) {
			$builder->using_provider( (string) $options['provider'] );
		}

		if ( method_exists( $builder, 'is_supported_for_text_generation' ) && ! $builder->is_supported_for_text_generation() ) {
			$result['error'] = __( 'No AI connector is configured for text generation under Settings > Connectors.', 'ai-governance-suite' );
			return $result;
		}

		try {
			$generated = $builder->generate_text();
		} catch ( Throwable $e ) {
			$generated = new WP_Error( 'aigis_wp_core_exception', $e->getMessage() );
		}

		$result['latency_ms'] = round( ( microtime( true ) - $start ) * 1000, 2 );

		if ( is_wp_error( $generated ) ) {
			$result['error'] = $generated->get_error_message();
			return $result;
		}

		if ( ! is_string( $generated ) ) {
			$result['error'] = __( 'Unexpected empty response from WordPress AI Client.', 'ai-governance-suite' );
			return $result;
		}

		$result['output'] = $generated;
		$result['model']  = $this->model['model_name'] ?? 'wp-core-connector';

		return $result;
	}

	public function list_models(): array {
		if ( ! function_exists( 'wp_get_connectors' ) ) {
			return [];
		}

		$connectors = wp_get_connectors();
		$models     = [];

		foreach ( $connectors as $id => $connector ) {
			$label    = is_array( $connector ) && ! empty( $connector['name'] ) ? $connector['name'] : (string) $id;
			$models[] = [
				'id'   => (string) $id,
				'name' => $label,
			];
		}

		return $models;
	}
}

