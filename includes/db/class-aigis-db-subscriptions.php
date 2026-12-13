<?php
/**
 * Fixed AI Subscriptions & Seat Licenses database class.
 *
 * Tracks recurring monthly AI subscriptions (e.g. ChatGPT Team, Claude Team,
 * GitHub Copilot, Microsoft 365 Copilot, or amortized local GPU/server costs)
 * so Cost & Budgets reflects total AI spend alongside variable token API usage.
 *
 * @package AI_Governance_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIGIS_DB_Subscriptions extends AIGIS_DB {

	protected function get_table_slug(): string {
		return 'aigis_subscriptions';
	}

	/**
	 * Return all active subscriptions ordered by monthly cost descending.
	 *
	 * @return array[]
	 */
	public function get_active(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			"SELECT * FROM `{$this->table}` WHERE status = 'active' ORDER BY monthly_cost_usd DESC, name ASC",
			ARRAY_A
		) ?: [];
	}

	/**
	 * Return all subscriptions (active, paused, canceled) for admin management.
	 *
	 * @return array[]
	 */
	public function get_all_rows(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			"SELECT * FROM `{$this->table}` ORDER BY FIELD(status, 'active', 'paused', 'canceled'), monthly_cost_usd DESC, name ASC",
			ARRAY_A
		) ?: [];
	}

	/**
	 * Total active monthly fixed subscription spend for a given scope.
	 *
	 * @param string $scope_type  'global'|'department'|'project'
	 * @param string $scope_value Department name or project tag.
	 * @return float
	 */
	public function get_monthly_total( string $scope_type = 'global', string $scope_value = '' ): float {
		global $wpdb;

		if ( $scope_type === 'department' && $scope_value !== '' ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return (float) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(monthly_cost_usd), 0) FROM `{$this->table}` WHERE status = 'active' AND department = %s",
					$scope_value
				)
			);
		}

		if ( $scope_type === 'project' && $scope_value !== '' ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return (float) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(monthly_cost_usd), 0) FROM `{$this->table}` WHERE status = 'active' AND project_tag = %s",
					$scope_value
				)
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (float) $wpdb->get_var(
			"SELECT COALESCE(SUM(monthly_cost_usd), 0) FROM `{$this->table}` WHERE status = 'active'"
		);
	}
}
