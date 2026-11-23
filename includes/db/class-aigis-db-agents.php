<?php
/**
 * Database layer for the Agent Registry (AIGIS Agent 365 control plane).
 *
 * @package AI_Governance_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIGIS_DB_Agents extends AIGIS_DB {

	protected function get_table_slug(): string {
		return 'aigis_agents';
	}

	/**
	 * Fetch a single agent record by its unique slug.
	 */
	public function get_by_slug( string $slug ): ?object {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$this->table}` WHERE slug = %s LIMIT 1",
				sanitize_key( $slug )
			)
		);
	}

	/**
	 * Fetch all active agents.
	 *
	 * @return object[]
	 */
	public function get_active(): array {
		global $wpdb;
		return $wpdb->get_results(
			"SELECT * FROM `{$this->table}` WHERE status = 'active' ORDER BY name ASC"
		) ?: [];
	}

	/**
	 * Touch last_active_at timestamp for an agent.
	 */
	public function touch_last_active( string $slug ): void {
		global $wpdb;
		$wpdb->update(
			$this->table,
			[ 'last_active_at' => current_time( 'mysql' ) ],
			[ 'slug' => sanitize_key( $slug ) ]
		);
	}

	/**
	 * Get current calendar-month spend (USD) for an agent slug.
	 */
	public function get_monthly_spend( string $slug ): float {
		global $wpdb;
		$usage_table = $wpdb->prefix . 'aigis_usage_logs';
		$month_start = gmdate( 'Y-m-01 00:00:00' );

		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(cost_usd), 0) FROM `{$usage_table}` WHERE agent_id = %s AND logged_at >= %s",
				sanitize_key( $slug ),
				$month_start
			)
		);

		return (float) $total;
	}

	/**
	 * Check whether an agent is permitted to invoke a given WP Ability name.
	 *
	 * Supports exact matches and trailing wildcard patterns (e.g. 'reatrium/*').
	 */
	public function is_ability_allowed( object $agent, string $ability_name ): bool {
		$blocked = json_decode( $agent->blocked_abilities ?? '[]', true );
		if ( is_array( $blocked ) && self::matches_pattern_list( $ability_name, $blocked ) ) {
			return false;
		}

		$allowed = json_decode( $agent->allowed_abilities ?? '[]', true );
		if ( ! is_array( $allowed ) || empty( $allowed ) ) {
			return false;
		}

		return self::matches_pattern_list( $ability_name, $allowed );
	}

	/**
	 * Match an ability name against a list of exact names or wildcard patterns.
	 *
	 * @param string   $name     Ability name (e.g. 'reatrium/search-handbook').
	 * @param string[] $patterns Patterns (e.g. ['reatrium/*', 'aigis/check-guardrail']).
	 */
	private static function matches_pattern_list( string $name, array $patterns ): bool {
		foreach ( $patterns as $pattern ) {
			$pattern = trim( (string) $pattern );
			if ( $pattern === '' ) {
				continue;
			}
			if ( $pattern === '*' || $pattern === $name ) {
				return true;
			}
			if ( str_ends_with( $pattern, '*' ) ) {
				$prefix = substr( $pattern, 0, -1 );
				if ( str_starts_with( $name, $prefix ) ) {
					return true;
				}
			}
		}
		return false;
	}
}

