<?php
/**
 * ReAtrium Integration Module: AI Governance (AIGIS).
 *
 * Loaded ONLY inside the `reatrium_register_modules` action so AIGIS remains
 * 100% standalone when ReAtrium is not installed, while becoming a first-class
 * 3-column module inside ReAtrium's `/intranet/` portal when both plugins are active.
 *
 * Features:
 * - Registers AIGIS in ReAtrium's primary sidebar & Module Registry
 * - Uses ReAtrium's 3-column Base UI (Left nav rail via render_filter_rail,
 *   Center stage workspace, Right rail KPIs/composers/tools)
 * - Inherits ReAtrium's `--ra-*` theming system and active user presets
 * - Dynamically introspects ALL active ReAtrium modules (core + community add-ons):
 *   their CPT record counts, WP Abilities, Agents, zones, and 30-day AI usage/spend
 * - Feeds live governance alerts into `reatrium_portal_alerts`
 * - Surfaces Agents & governance CPTs in `reatrium_portal_search_results`
 * - Adds a live governance status indicator in `reatrium_portal_topbar_utilities`
 *
 * @package AI_Governance_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'ReAtrium_Abstract_Module' ) ) {
	return;
}

class AIGIS_ReAtrium_Module extends ReAtrium_Abstract_Module {

	private const VIEW_SLUG = 'aigis';

	public function id(): string {
		return 'aigis';
	}

	public function name(): string {
		return __( 'AI Governance (AIGIS)', 'ai-governance-suite' );
	}

	public function description(): string {
		return __( 'Centralized AI control plane: agent registry, kill-switches, PII/DLP guardrails, active module telemetry, cost budgets, incidents, and audit trails.', 'ai-governance-suite' );
	}

	public function icon(): string {
		return '🛡️';
	}

	public function version(): string {
		return defined( 'AIGIS_VERSION' ) ? AIGIS_VERSION : '2.0.0';
	}

	public function zone(): string {
		return 'intranet';
	}

	public function is_core(): bool {
		return false;
	}

	public function default_enabled(): bool {
		return true;
	}

	/**
	 * Keep all AIGIS governance CPTs isolated from public search, feeds, sitemaps,
	 * and unauthenticated REST when ReAtrium Isolation is active.
	 *
	 * @return string[]
	 */
	public function post_types(): array {
		return [
			'aigis_prompt',
			'aigis_skill',
			'aigis_policy',
			'aigis_workflow',
			'aigis_incident',
		];
	}

	/**
	 * Core WP 7+ Abilities provided by AIGIS.
	 *
	 * @return string[]
	 */
	public function abilities(): array {
		return [
			'aigis/check-guardrail',
			'aigis/list-approved-skills',
			'aigis/report-incident',
		];
	}

	/**
	 * Wire ReAtrium portal views, alerts, global search, topbar utility, and styles.
	 */
	public function register( ReAtrium_Loader $loader ): void {
		$loader->add_filter( 'reatrium_portal_views', $this, 'register_portal_view', 20 );
		$loader->add_action( 'reatrium_portal_before_render', $this, 'handle_portal_post' );
		$loader->add_filter( 'reatrium_portal_alerts', $this, 'filter_portal_alerts', 15, 2 );
		$loader->add_filter( 'reatrium_portal_search_results', $this, 'filter_search_results', 15, 2 );
		$loader->add_action( 'reatrium_portal_topbar_utilities', $this, 'render_topbar_utility', 10, 1 );
		$loader->add_action( 'reatrium_portal_head', $this, 'output_portal_styles', 20, 1 );
	}

	// -----------------------------------------------------------------------
	// Access & URL Helpers
	// -----------------------------------------------------------------------

	private function can_access_portal(): bool {
		return current_user_can( AIGIS_Capabilities::VIEW_AI_INVENTORY ) || current_user_can( 'manage_options' );
	}

	private function can_manage_governance(): bool {
		return current_user_can( AIGIS_Capabilities::MANAGE_SETTINGS ) || current_user_can( 'manage_options' );
	}

	private function current_section(): string {
		$section = sanitize_key( wp_unslash( $_GET['section'] ?? 'overview' ) );
		$allowed = [ 'overview', 'modules', 'agents', 'guardrails', 'incidents', 'policies', 'skills', 'cost', 'audit' ];
		return in_array( $section, $allowed, true ) ? $section : 'overview';
	}

	private function section_url( string $section = 'overview', array $extra = [] ): string {
		$base = ReAtrium_Portal::portal_url( self::VIEW_SLUG );
		$args = $section === 'overview' ? [] : [ 'section' => $section ];
		$args = array_merge( $args, $extra );
		return empty( $args ) ? $base : add_query_arg( $args, $base );
	}

	// -----------------------------------------------------------------------
	// Portal View Registration
	// -----------------------------------------------------------------------

	public function register_portal_view( array $views ): array {
		if ( ! $this->can_access_portal() ) {
			return $views;
		}

		$views[ self::VIEW_SLUG ] = [
			'label'          => __( 'AI Governance', 'ai-governance-suite' ),
			'icon'           => '🛡️',
			'description'    => __( 'AIGIS control plane — agents, modules, guardrails, incidents & audit trail', 'ai-governance-suite' ),
			'callback'       => [ $this, 'render_portal_view' ],
			'left_callback'  => [ $this, 'render_left_rail' ],
			'right_callback' => [ $this, 'render_right_rail' ],
		];

		return $views;
	}

	// -----------------------------------------------------------------------
	// POST-Redirect-GET Actions inside /intranet/aigis/
	// -----------------------------------------------------------------------

	public function handle_portal_post( string $current_view ): void {
		if ( $current_view !== self::VIEW_SLUG || $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
			return;
		}

		if ( ! $this->can_access_portal() ) {
			return;
		}

		$action  = sanitize_key( wp_unslash( $_POST['aigis_portal_action'] ?? '' ) );
		$section = $this->current_section();

		if ( $action === 'toggle_agent_status' ) {
			if ( ! $this->can_manage_governance() ) {
				return;
			}
			check_admin_referer( 'aigis_portal_toggle_agent' );

			$agent_id   = absint( $_POST['agent_id'] ?? 0 );
			$new_status = sanitize_key( wp_unslash( $_POST['new_status'] ?? 'paused' ) );
			if ( ! in_array( $new_status, [ 'active', 'paused', 'disabled' ], true ) ) {
				$new_status = 'paused';
			}

			$db_agents = new AIGIS_DB_Agents();
			$agent     = $db_agents->get( $agent_id );
			if ( $agent ) {
				$old_status = (string) $agent->status;
				$db_agents->update( [ 'status' => $new_status ], [ 'id' => $agent_id ] );
				( new AIGIS_DB_Audit() )->log(
					'agent.status_changed',
					'agent',
					(string) $agent->slug,
					sprintf( 'Agent "%s" status changed from %s to %s via ReAtrium portal.', $agent->slug, $old_status, $new_status )
				);
			}

			wp_safe_redirect( $this->section_url( $section, [ 'aigis_notice' => 'agent_updated' ] ) );
			exit;
		}

		if ( $action === 'sync_reatrium_modules' ) {
			if ( ! $this->can_manage_governance() ) {
				return;
			}
			check_admin_referer( 'aigis_portal_sync_modules' );

			$synced = 0;
			if ( class_exists( 'ReAtrium_Module_Registry' ) ) {
				delete_transient( 'reatrium_aigis_agents_synced' );
				foreach ( ReAtrium_Module_Registry::instance()->collect_agents() as $agent ) {
					do_action( 'aigis_register_agent_if_missing', $agent );
					$synced++;
				}
				set_transient( 'reatrium_aigis_agents_synced', 1, DAY_IN_SECONDS );
			}

			wp_safe_redirect( $this->section_url( $section, [ 'aigis_notice' => 'synced', 'count' => $synced ] ) );
			exit;
		}

		if ( $action === 'report_incident' ) {
			check_admin_referer( 'aigis_portal_report_incident' );

			$title    = sanitize_text_field( wp_unslash( $_POST['incident_title'] ?? '' ) );
			$severity = sanitize_key( wp_unslash( $_POST['incident_severity'] ?? 'medium' ) );
			$details  = wp_kses_post( wp_unslash( $_POST['incident_details'] ?? '' ) );

			if ( ! in_array( $severity, [ 'low', 'medium', 'high', 'critical' ], true ) ) {
				$severity = 'medium';
			}

			if ( $title !== '' ) {
				$post_id = wp_insert_post( [
					'post_type'    => 'aigis_incident',
					'post_status'  => 'aigis-open',
					'post_title'   => $title,
					'post_content' => $details,
					'post_author'  => get_current_user_id(),
				] );

				if ( ! is_wp_error( $post_id ) && $post_id > 0 ) {
					update_post_meta( $post_id, '_aigis_severity', $severity );
					update_post_meta( $post_id, '_aigis_incident_severity', $severity );
					update_post_meta( $post_id, '_aigis_incident_status', 'open' );
					( new AIGIS_DB_Audit() )->log(
						'incident.reported',
						'aigis_incident',
						(string) $post_id,
						sprintf( 'Incident "%s" (%s) reported via ReAtrium portal.', $title, $severity )
					);
				}
			}

			wp_safe_redirect( $this->section_url( 'incidents', [ 'aigis_notice' => 'incident_created' ] ) );
			exit;
		}
	}

	// -----------------------------------------------------------------------
	// Cross-Portal Hooks: Alerts, Global Search, Topbar Utility, Scoped CSS
	// -----------------------------------------------------------------------

	public function filter_portal_alerts( array $alerts, string $current_view = '' ): array {
		if ( ! $this->can_access_portal() ) {
			return $alerts;
		}

		$metrics = $this->collect_summary_metrics();

		if ( $metrics['open_incidents'] > 0 ) {
			$alerts[] = [
				'module' => __( 'AIGIS Incidents', 'ai-governance-suite' ),
				'text'   => sprintf(
					/* translators: %d: number of open AI incidents */
					_n( '%d open AI incident requires attention.', '%d open AI incidents require attention.', $metrics['open_incidents'], 'ai-governance-suite' ),
					$metrics['open_incidents']
				),
				'url'    => $this->section_url( 'incidents' ),
			];
		}

		if ( $metrics['guardrails_24h'] > 0 ) {
			$alerts[] = [
				'module' => __( 'AIGIS Guardrails', 'ai-governance-suite' ),
				'text'   => sprintf(
					/* translators: %d: number of guardrail triggers in last 24h */
					_n( '%d guardrail trigger recorded in the last 24 hours.', '%d guardrail triggers recorded in the last 24 hours.', $metrics['guardrails_24h'], 'ai-governance-suite' ),
					$metrics['guardrails_24h']
				),
				'url'    => $this->section_url( 'guardrails' ),
			];
		}

		if ( $metrics['paused_agents'] > 0 ) {
			$alerts[] = [
				'module' => __( 'AIGIS Agents', 'ai-governance-suite' ),
				'text'   => sprintf(
					/* translators: %d: number of paused or disabled agents */
					_n( '%d AI agent is currently paused or disabled.', '%d AI agents are currently paused or disabled.', $metrics['paused_agents'], 'ai-governance-suite' ),
					$metrics['paused_agents']
				),
				'url'    => $this->section_url( 'agents' ),
			];
		}

		if ( $metrics['over_budget_agents'] > 0 ) {
			$alerts[] = [
				'module' => __( 'AIGIS Budgets', 'ai-governance-suite' ),
				'text'   => sprintf(
					/* translators: %d: number of agents over monthly budget */
					_n( '%d agent has reached its monthly AI budget cap.', '%d agents have reached their monthly AI budget cap.', $metrics['over_budget_agents'], 'ai-governance-suite' ),
					$metrics['over_budget_agents']
				),
				'url'    => $this->section_url( 'cost' ),
			];
		}

		return $alerts;
	}

	public function filter_search_results( array $groups, string $query ): array {
		if ( ! $this->can_access_portal() || $query === '' ) {
			return $groups;
		}

		$items = [];

		// 1. Search registered AI Agents.
		global $wpdb;
		$agents_table = $wpdb->prefix . 'aigis_agents';
		$like         = '%' . $wpdb->esc_like( $query ) . '%';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$agents = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT slug, name, status, zone FROM `{$agents_table}` WHERE name LIKE %s OR slug LIKE %s OR description LIKE %s ORDER BY name ASC LIMIT 4",
				$like,
				$like,
				$like
			)
		) ?: [];

		foreach ( $agents as $ag ) {
			$items[] = [
				'title' => $ag->name,
				'meta'  => sprintf( '%s · %s', strtoupper( (string) $ag->zone ), ucfirst( (string) $ag->status ) ),
				'url'   => $this->section_url( 'agents' ) . '#agent-' . rawurlencode( (string) $ag->slug ),
			];
		}

		// 2. Search AIGIS governance CPTs (pass reatrium_internal_query => true for isolation).
		$posts = get_posts( [
			'post_type'               => [ 'aigis_policy', 'aigis_incident', 'aigis_prompt', 'aigis_skill', 'aigis_workflow' ],
			'post_status'             => [ 'publish', 'aigis-open', 'aigis-investigating', 'aigis-approved' ],
			's'                       => $query,
			'posts_per_page'          => 5,
			'reatrium_internal_query' => true,
		] );

		$cpt_map = [
			'aigis_policy'   => [ 'label' => __( 'Policy', 'ai-governance-suite' ), 'section' => 'policies' ],
			'aigis_prompt'   => [ 'label' => __( 'Prompt', 'ai-governance-suite' ), 'section' => 'policies' ],
			'aigis_incident' => [ 'label' => __( 'Incident', 'ai-governance-suite' ), 'section' => 'incidents' ],
			'aigis_skill'    => [ 'label' => __( 'Skill', 'ai-governance-suite' ), 'section' => 'skills' ],
			'aigis_workflow' => [ 'label' => __( 'Workflow', 'ai-governance-suite' ), 'section' => 'skills' ],
		];

		foreach ( $posts as $post ) {
			$meta_info = $cpt_map[ $post->post_type ] ?? [ 'label' => 'AIGIS', 'section' => 'overview' ];
			$items[]   = [
				'title' => $post->post_title,
				'meta'  => $meta_info['label'],
				'url'   => $this->section_url( $meta_info['section'] ),
			];
		}

		if ( ! empty( $items ) ) {
			$groups[] = [
				'label' => __( 'AI Governance (AIGIS)', 'ai-governance-suite' ),
				'items' => array_slice( $items, 0, 6 ),
			];
		}

		return $groups;
	}

	public function render_topbar_utility( string $current_view = '' ): void {
		if ( ! $this->can_access_portal() ) {
			return;
		}

		$metrics    = $this->collect_summary_metrics();
		$has_alerts = $metrics['open_incidents'] > 0 || $metrics['over_budget_agents'] > 0;
		$pill_class = $has_alerts ? 'aigis-status-pill is-warn' : 'aigis-status-pill is-ok';
		$title      = $has_alerts
			? sprintf(
				/* translators: %d: open incidents */
				__( 'AIGIS Governance — %d open incident(s)', 'ai-governance-suite' ),
				$metrics['open_incidents']
			)
			: __( 'AIGIS Governance Active', 'ai-governance-suite' );
		?>
		<a class="<?php echo esc_attr( $pill_class ); ?>" href="<?php echo esc_url( $this->section_url( 'overview' ) ); ?>" title="<?php echo esc_attr( $title ); ?>">
			<img src="<?php echo esc_url( AIGIS_PLUGIN_URL . 'assets/aigis-logo.svg' ); ?>" alt="" width="14" height="14" aria-hidden="true">
			<span class="aigis-status-pill-text"><?php esc_html_e( 'AIGIS', 'ai-governance-suite' ); ?></span>
			<?php if ( $metrics['open_incidents'] > 0 ) : ?>
				<span class="aigis-status-pill-count"><?php echo esc_html( (string) $metrics['open_incidents'] ); ?></span>
			<?php endif; ?>
		</a>
		<?php
	}

	public function output_portal_styles( string $current_view = '' ): void {
		?>
		<style id="aigis-reatrium-portal-styles">
			.aigis-status-pill {
				display: inline-flex;
				align-items: center;
				gap: 6px;
				height: 30px;
				padding: 0 10px;
				border-radius: 999px;
				font-size: 11.5px;
				font-weight: 600;
				border: 1px solid var(--ra-border);
				background: var(--ra-surface);
				color: var(--ra-text-soft);
				transition: border-color 0.15s, background 0.15s, color 0.15s;
			}
			.aigis-status-pill:hover {
				border-color: var(--ra-accent);
				background: var(--ra-surface-2);
				color: var(--ra-text);
			}
			.aigis-status-pill.is-ok {
				border-color: rgba(34, 197, 94, 0.3);
			}
			.aigis-status-pill.is-warn {
				background: var(--ra-warn-bg);
				color: var(--ra-warn-fg);
				border-color: rgba(245, 158, 11, 0.35);
			}
			.aigis-status-pill-count {
				background: var(--ra-danger-bg);
				color: var(--ra-danger-fg);
				font-size: 10.5px;
				font-weight: 700;
				padding: 1px 6px;
				border-radius: 999px;
			}
			@media (max-width: 820px) {
				.aigis-status-pill-text { display: none; }
			}
			<?php if ( $current_view === self::VIEW_SLUG ) : ?>
			.aigis-portal-hero {
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 14px;
				padding: 16px 20px;
				background: var(--ra-surface);
				border: 1px solid var(--ra-border);
				border-radius: 12px;
			}
			.aigis-portal-hero-left {
				display: flex;
				align-items: center;
				gap: 12px;
				min-width: 0;
			}
			.aigis-portal-logo {
				width: 34px;
				height: 34px;
				flex-shrink: 0;
			}
			.aigis-portal-hero h2 {
				margin: 0;
				font-size: 16px;
				font-weight: 700;
				color: var(--ra-text);
			}
			.aigis-portal-hero p {
				margin: 2px 0 0;
				font-size: 12.5px;
				color: var(--ra-muted);
			}
			.aigis-portal-notice {
				padding: 10px 14px;
				border-radius: 10px;
				background: var(--ra-ok-bg);
				color: var(--ra-ok-fg);
				font-size: 12.5px;
				font-weight: 600;
			}
			.aigis-portal-kpis {
				display: grid;
				grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
				gap: 12px;
			}
			.aigis-portal-kpi {
				background: var(--ra-surface);
				border: 1px solid var(--ra-border);
				border-radius: 11px;
				padding: 14px 16px;
			}
			.aigis-portal-kpi-label {
				font-size: 11px;
				font-weight: 600;
				text-transform: uppercase;
				letter-spacing: 0.04em;
				color: var(--ra-muted);
			}
			.aigis-portal-kpi-val {
				font-size: 22px;
				font-weight: 700;
				color: var(--ra-text);
				margin-top: 4px;
				font-variant-numeric: tabular-nums;
			}
			.aigis-portal-kpi-sub {
				font-size: 11.5px;
				color: var(--ra-muted);
				margin-top: 2px;
			}
			.aigis-p-card {
				background: var(--ra-surface);
				border: 1px solid var(--ra-border);
				border-radius: 12px;
				padding: 18px 20px;
			}
			.aigis-p-card-head {
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 10px;
				margin-bottom: 14px;
			}
			.aigis-p-card-head h3 {
				margin: 0;
				font-size: 14.5px;
				font-weight: 700;
				color: var(--ra-text);
			}
			.aigis-p-table-wrap {
				overflow-x: auto;
			}
			.aigis-p-table {
				width: 100%;
				border-collapse: collapse;
				font-size: 12.5px;
			}
			.aigis-p-table th {
				text-align: left;
				padding: 8px 10px;
				font-size: 11px;
				font-weight: 700;
				text-transform: uppercase;
				letter-spacing: 0.04em;
				color: var(--ra-muted);
				border-bottom: 1px solid var(--ra-border);
				white-space: nowrap;
			}
			.aigis-p-table td {
				padding: 10px;
				border-bottom: 1px solid var(--ra-border-soft);
				color: var(--ra-text-soft);
				vertical-align: middle;
			}
			.aigis-p-table tr:last-child td { border-bottom: none; }
			.aigis-p-table tr:hover td { background: var(--ra-surface-2); }
			.aigis-p-pill {
				display: inline-flex;
				align-items: center;
				gap: 4px;
				padding: 2px 8px;
				border-radius: 999px;
				font-size: 11px;
				font-weight: 600;
				background: var(--ra-surface-2);
				color: var(--ra-text-soft);
				white-space: nowrap;
			}
			.aigis-p-pill.is-ok { background: var(--ra-ok-bg); color: var(--ra-ok-fg); }
			.aigis-p-pill.is-warn { background: var(--ra-warn-bg); color: var(--ra-warn-fg); }
			.aigis-p-pill.is-danger { background: var(--ra-danger-bg); color: var(--ra-danger-fg); }
			.aigis-p-pill.is-accent { background: var(--ra-accent-soft); color: var(--ra-accent-text); }
			.aigis-p-btn-sm {
				display: inline-flex;
				align-items: center;
				gap: 5px;
				padding: 5px 10px;
				border-radius: 7px;
				border: 1px solid var(--ra-border);
				background: var(--ra-surface-2);
				color: var(--ra-text);
				font-size: 11.5px;
				font-weight: 600;
				cursor: pointer;
				transition: background 0.14s, border-color 0.14s;
			}
			.aigis-p-btn-sm:hover {
				background: var(--ra-surface-hover);
				border-color: var(--ra-accent);
			}
			.aigis-p-btn-sm.is-danger {
				color: var(--ra-danger-fg);
				border-color: rgba(239, 68, 68, 0.3);
			}
			.aigis-p-module-grid {
				display: grid;
				grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
				gap: 12px;
			}
			.aigis-p-module-card {
				background: var(--ra-surface-2);
				border: 1px solid var(--ra-border);
				border-radius: 10px;
				padding: 14px;
				display: flex;
				flex-direction: column;
				gap: 8px;
			}
			.aigis-p-module-top {
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 8px;
			}
			.aigis-p-module-name {
				font-size: 13.5px;
				font-weight: 700;
				color: var(--ra-text);
				display: flex;
				align-items: center;
				gap: 7px;
			}
			.aigis-p-module-stats {
				display: flex;
				flex-wrap: wrap;
				gap: 6px;
				font-size: 11.5px;
				color: var(--ra-muted);
			}
			.aigis-p-empty {
				padding: 18px;
				text-align: center;
				color: var(--ra-muted);
				font-size: 13px;
			}
			.aigis-p-bar {
				width: 100%;
				height: 6px;
				border-radius: 999px;
				background: var(--ra-surface-2);
				overflow: hidden;
				margin-top: 4px;
			}
			.aigis-p-bar > span {
				display: block;
				height: 100%;
				background: var(--ra-accent);
				border-radius: 999px;
			}
			.aigis-p-bar.is-warn > span { background: var(--ra-warn-fg); }
			.aigis-p-bar.is-danger > span { background: var(--ra-danger-fg); }
			<?php endif; ?>
		</style>
		<?php
	}

	// -----------------------------------------------------------------------
	// COLUMN 1: LEFT RAIL (AIGIS Sub-Navigation via ReAtrium_Portal::render_filter_rail)
	// -----------------------------------------------------------------------

	public function render_left_rail(): void {
		$active  = $this->current_section();
		$metrics = $this->collect_summary_metrics();

		$items = [
			[
				'key'   => 'overview',
				'label' => __( 'Overview', 'ai-governance-suite' ),
				'url'   => $this->section_url( 'overview' ),
				'color' => '#7d64fa',
			],
			[
				'key'   => 'modules',
				'label' => __( 'Active Modules', 'ai-governance-suite' ),
				'url'   => $this->section_url( 'modules' ),
				'count' => $metrics['enabled_modules'],
				'color' => '#38bdf8',
			],
			[
				'key'           => 'agents',
				'label'         => __( 'AI Agents', 'ai-governance-suite' ),
				'url'           => $this->section_url( 'agents' ),
				'count'         => $metrics['total_agents'],
				'color'         => '#22c55e',
				'divider_after' => true,
			],
			[
				'key'   => 'guardrails',
				'label' => __( 'Guardrails & DLP', 'ai-governance-suite' ),
				'url'   => $this->section_url( 'guardrails' ),
				'count' => $metrics['guardrails_30d'],
				'color' => '#f59e0b',
			],
			[
				'key'   => 'incidents',
				'label' => __( 'Incidents', 'ai-governance-suite' ),
				'url'   => $this->section_url( 'incidents' ),
				'count' => $metrics['open_incidents'],
				'color' => $metrics['open_incidents'] > 0 ? '#ef4444' : '#94a3b8',
			],
			[
				'key'   => 'policies',
				'label' => __( 'Policies & Prompts', 'ai-governance-suite' ),
				'url'   => $this->section_url( 'policies' ),
				'count' => $metrics['policies_prompts'],
				'color' => '#a78bfa',
			],
			[
				'key'           => 'skills',
				'label'         => __( 'Skills & Workflows', 'ai-governance-suite' ),
				'url'           => $this->section_url( 'skills' ),
				'count'         => $metrics['skills_workflows'],
				'color'         => '#14b8a6',
				'divider_after' => true,
			],
			[
				'key'   => 'cost',
				'label' => __( 'Cost & Usage', 'ai-governance-suite' ),
				'url'   => $this->section_url( 'cost' ),
				'color' => '#ec4899',
			],
			[
				'key'   => 'audit',
				'label' => __( 'Audit Log', 'ai-governance-suite' ),
				'url'   => $this->section_url( 'audit' ),
				'color' => '#94a3b8',
			],
		];

		ReAtrium_Portal::render_filter_rail(
			$items,
			$active,
			__( 'Select AIGIS section', 'ai-governance-suite' )
		);

		if ( $this->can_manage_governance() ) {
			?>
			<div class="ra-filter-divider"></div>
			<a class="ra-filter-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-settings' ) ); ?>">
				<span class="ra-filter-label">
					<span>⚙</span>
					<span><?php esc_html_e( 'WP Admin Settings', 'ai-governance-suite' ); ?></span>
				</span>
			</a>
			<?php
		}
	}

	// -----------------------------------------------------------------------
	// COLUMN 2: CENTER STAGE (Main Content by Active Section)
	// -----------------------------------------------------------------------

	public function render_portal_view(): void {
		$section = $this->current_section();
		$notice  = sanitize_key( wp_unslash( $_GET['aigis_notice'] ?? '' ) );

		$section_titles = [
			'overview'   => [ __( 'AI Governance Control Plane', 'ai-governance-suite' ), __( 'Live governance across ReAtrium modules, AI agents, guardrails, and spend.', 'ai-governance-suite' ) ],
			'modules'    => [ __( 'Active ReAtrium Modules', 'ai-governance-suite' ), __( 'Real-time introspection of all enabled core and community modules, CPTs, abilities, and AI usage.', 'ai-governance-suite' ) ],
			'agents'     => [ __( 'Registered AI Agents', 'ai-governance-suite' ), __( 'Manage kill-switches, zone boundaries, DLP policies, abilities, and monthly budgets.', 'ai-governance-suite' ) ],
			'guardrails' => [ __( 'Guardrails & DLP Triggers', 'ai-governance-suite' ), __( 'Recent PII redactions, prompt-injection detections, zone violations, and budget blocks.', 'ai-governance-suite' ) ],
			'incidents'  => [ __( 'AI Safety & Policy Incidents', 'ai-governance-suite' ), __( 'Track open investigations and postmortems across your intranet and public AI.', 'ai-governance-suite' ) ],
			'policies'   => [ __( 'Policies & Approved Prompts', 'ai-governance-suite' ), __( 'Active governance policies and version-controlled prompt templates.', 'ai-governance-suite' ) ],
			'skills'     => [ __( 'Skills & Workflows', 'ai-governance-suite' ), __( 'Production-approved agent skills and governed AI workflows.', 'ai-governance-suite' ) ],
			'cost'       => [ __( 'Cost & Usage Breakdown', 'ai-governance-suite' ), __( '30-day token volume, latency, and estimated USD spend by agent and module.', 'ai-governance-suite' ) ],
			'audit'      => [ __( 'Append-Only Audit Trail', 'ai-governance-suite' ), __( 'Immutable governance log of agent actions, WP Ability executions, and policy changes.', 'ai-governance-suite' ) ],
		];

		[ $heading, $subheading ] = $section_titles[ $section ] ?? $section_titles['overview'];
		?>
		<div class="aigis-portal-hero">
			<div class="aigis-portal-hero-left">
				<img class="aigis-portal-logo" src="<?php echo esc_url( AIGIS_PLUGIN_URL . 'assets/aigis-logo.svg' ); ?>" alt="AIGIS">
				<div>
					<h2><?php echo esc_html( $heading ); ?></h2>
					<p><?php echo esc_html( $subheading ); ?></p>
				</div>
			</div>
			<a class="aigis-p-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-dashboard' ) ); ?>">
				<?php esc_html_e( 'Full Console ↗', 'ai-governance-suite' ); ?>
			</a>
		</div>

		<?php if ( $notice === 'agent_updated' ) : ?>
			<div class="aigis-portal-notice"><?php esc_html_e( 'Agent governance status updated and recorded in the audit log.', 'ai-governance-suite' ); ?></div>
		<?php elseif ( $notice === 'synced' ) : ?>
			<div class="aigis-portal-notice">
				<?php
				printf(
					/* translators: %d: synced agent count */
					esc_html__( 'Synced %d agent(s) from active ReAtrium modules.', 'ai-governance-suite' ),
					absint( $_GET['count'] ?? 0 )
				);
				?>
			</div>
		<?php elseif ( $notice === 'incident_created' ) : ?>
			<div class="aigis-portal-notice"><?php esc_html_e( 'AI incident logged and added to the governance queue.', 'ai-governance-suite' ); ?></div>
		<?php endif; ?>

		<?php
		switch ( $section ) {
			case 'modules':
				$this->render_section_modules();
				break;
			case 'agents':
				$this->render_section_agents();
				break;
			case 'guardrails':
				$this->render_section_guardrails();
				break;
			case 'incidents':
				$this->render_section_incidents();
				break;
			case 'policies':
				$this->render_section_policies();
				break;
			case 'skills':
				$this->render_section_skills();
				break;
			case 'cost':
				$this->render_section_cost();
				break;
			case 'audit':
				$this->render_section_audit();
				break;
			case 'overview':
			default:
				$this->render_section_overview();
				break;
		}
	}

	private function render_section_overview(): void {
		$metrics = $this->collect_summary_metrics();
		$modules = $this->introspect_active_modules();
		?>
		<div class="aigis-portal-kpis">
			<div class="aigis-portal-kpi">
				<div class="aigis-portal-kpi-label"><?php esc_html_e( 'Active Agents', 'ai-governance-suite' ); ?></div>
				<div class="aigis-portal-kpi-val"><?php echo esc_html( (string) $metrics['active_agents'] ); ?></div>
				<div class="aigis-portal-kpi-sub"><?php printf( esc_html__( '%d total registered', 'ai-governance-suite' ), $metrics['total_agents'] ); ?></div>
			</div>
			<div class="aigis-portal-kpi">
				<div class="aigis-portal-kpi-label"><?php esc_html_e( 'AI Calls (30d)', 'ai-governance-suite' ); ?></div>
				<div class="aigis-portal-kpi-val"><?php echo esc_html( number_format( $metrics['calls_30d'] ) ); ?></div>
				<div class="aigis-portal-kpi-sub"><?php printf( esc_html__( '%s tokens', 'ai-governance-suite' ), number_format( $metrics['tokens_30d'] ) ); ?></div>
			</div>
			<div class="aigis-portal-kpi">
				<div class="aigis-portal-kpi-label"><?php esc_html_e( 'MTD Spend', 'ai-governance-suite' ); ?></div>
				<div class="aigis-portal-kpi-val">$<?php echo esc_html( number_format( $metrics['mtd_cost'], 2 ) ); ?></div>
				<div class="aigis-portal-kpi-sub"><?php printf( esc_html__( '%d guardrails (30d)', 'ai-governance-suite' ), $metrics['guardrails_30d'] ); ?></div>
			</div>
			<div class="aigis-portal-kpi">
				<div class="aigis-portal-kpi-label"><?php esc_html_e( 'Open Incidents', 'ai-governance-suite' ); ?></div>
				<div class="aigis-portal-kpi-val"><?php echo esc_html( (string) $metrics['open_incidents'] ); ?></div>
				<div class="aigis-portal-kpi-sub"><?php printf( esc_html__( '%d active modules', 'ai-governance-suite' ), $metrics['enabled_modules'] ); ?></div>
			</div>
		</div>

		<div class="aigis-p-card">
			<div class="aigis-p-card-head">
				<h3><?php esc_html_e( 'Connected ReAtrium Modules', 'ai-governance-suite' ); ?></h3>
				<a class="aigis-p-btn-sm" href="<?php echo esc_url( $this->section_url( 'modules' ) ); ?>">
					<?php esc_html_e( 'Inspect All', 'ai-governance-suite' ); ?>
				</a>
			</div>
			<?php if ( empty( $modules ) ) : ?>
				<div class="aigis-p-empty"><?php esc_html_e( 'No active ReAtrium modules detected.', 'ai-governance-suite' ); ?></div>
			<?php else : ?>
				<div class="aigis-p-table-wrap">
					<table class="aigis-p-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Module', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Zone', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Records', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Abilities', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Agents', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( '30d Calls / Spend', 'ai-governance-suite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $modules as $mod ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( $mod['icon'] . ' ' . $mod['name'] ); ?></strong>
										<?php if ( ! $mod['is_core'] ) : ?>
											<span class="aigis-p-pill is-accent"><?php esc_html_e( 'Add-on', 'ai-governance-suite' ); ?></span>
										<?php endif; ?>
									</td>
									<td><span class="aigis-p-pill"><?php echo esc_html( ucfirst( $mod['zone'] ) ); ?></span></td>
									<td><?php echo esc_html( number_format( $mod['record_count'] ) ); ?></td>
									<td><?php echo esc_html( (string) count( $mod['abilities'] ) ); ?></td>
									<td><?php echo esc_html( (string) count( $mod['agents'] ) ); ?></td>
									<td><?php echo esc_html( number_format( $mod['calls_30d'] ) . ' · $' . number_format( $mod['spend_30d'], 2 ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
		$this->render_section_guardrails( 5 );
	}

	private function render_section_modules(): void {
		$modules = $this->introspect_active_modules();
		?>
		<div class="aigis-p-card">
			<div class="aigis-p-card-head">
				<h3><?php esc_html_e( 'Active Module Telemetry & Data Access', 'ai-governance-suite' ); ?></h3>
				<span class="aigis-p-pill is-accent"><?php printf( esc_html__( '%d Enabled', 'ai-governance-suite' ), count( $modules ) ); ?></span>
			</div>
			<?php if ( empty( $modules ) ) : ?>
				<div class="aigis-p-empty"><?php esc_html_e( 'No active ReAtrium modules found.', 'ai-governance-suite' ); ?></div>
			<?php else : ?>
				<div class="aigis-p-module-grid">
					<?php foreach ( $modules as $mod ) : ?>
						<div class="aigis-p-module-card">
							<div class="aigis-p-module-top">
								<div class="aigis-p-module-name">
									<span><?php echo esc_html( $mod['icon'] ); ?></span>
									<span><?php echo esc_html( $mod['name'] ); ?></span>
								</div>
								<span class="aigis-p-pill <?php echo $mod['zone'] === 'public' ? 'is-warn' : 'is-ok'; ?>">
									<?php echo esc_html( ucfirst( $mod['zone'] ) ); ?>
								</span>
							</div>
							<div style="font-size:12px;color:var(--ra-muted);">
								<?php echo esc_html( $mod['description'] ); ?>
							</div>
							<div class="aigis-p-module-stats">
								<span class="aigis-p-pill"><?php printf( esc_html__( 'Records: %d', 'ai-governance-suite' ), $mod['record_count'] ); ?></span>
								<span class="aigis-p-pill"><?php printf( esc_html__( 'Abilities: %d', 'ai-governance-suite' ), count( $mod['abilities'] ) ); ?></span>
								<span class="aigis-p-pill"><?php printf( esc_html__( 'Agents: %d', 'ai-governance-suite' ), count( $mod['agents'] ) ); ?></span>
								<span class="aigis-p-pill"><?php printf( esc_html__( '30d: %d calls ($%s)', 'ai-governance-suite' ), $mod['calls_30d'], number_format( $mod['spend_30d'], 2 ) ); ?></span>
							</div>
							<?php if ( ! empty( $mod['post_types'] ) ) : ?>
								<div style="font-size:11.5px;color:var(--ra-muted);">
									<strong><?php esc_html_e( 'CPTs:', 'ai-governance-suite' ); ?></strong>
									<?php echo esc_html( implode( ', ', $mod['post_types'] ) ); ?>
								</div>
							<?php endif; ?>
							<?php if ( ! empty( $mod['abilities'] ) ) : ?>
								<div style="font-size:11.5px;color:var(--ra-muted);">
									<strong><?php esc_html_e( 'Abilities:', 'ai-governance-suite' ); ?></strong>
									<code><?php echo esc_html( implode( ', ', $mod['abilities'] ) ); ?></code>
								</div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_section_agents(): void {
		$db_agents = new AIGIS_DB_Agents();
		$agents    = $db_agents->get_all( 'name', 'ASC', 100 );
		?>
		<div class="aigis-p-card">
			<div class="aigis-p-card-head">
				<h3><?php esc_html_e( 'Governed AI Agents', 'ai-governance-suite' ); ?></h3>
				<a class="aigis-p-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-agents' ) ); ?>">
					<?php esc_html_e( 'Edit in WP Admin', 'ai-governance-suite' ); ?>
				</a>
			</div>
			<?php if ( empty( $agents ) ) : ?>
				<div class="aigis-p-empty"><?php esc_html_e( 'No AI agents registered yet. Use "Sync Module Agents" in the right rail to import agents from active ReAtrium modules.', 'ai-governance-suite' ); ?></div>
			<?php else : ?>
				<div class="aigis-p-table-wrap">
					<table class="aigis-p-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Agent', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Module / Zone', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'DLP', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'MTD Budget', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Status', 'ai-governance-suite' ); ?></th>
								<?php if ( $this->can_manage_governance() ) : ?>
									<th><?php esc_html_e( 'Control', 'ai-governance-suite' ); ?></th>
								<?php endif; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $agents as $ag ) :
								$spend      = $db_agents->get_monthly_spend( (string) $ag->slug );
								$budget     = (float) $ag->budget_monthly_usd;
								$pct        = $budget > 0 ? min( 100, ( $spend / $budget ) * 100 ) : 0;
								$bar_class  = $pct >= 100 ? 'is-danger' : ( $pct >= 80 ? 'is-warn' : '' );
								$is_active  = $ag->status === 'active';
								$pill_class = $is_active ? 'is-ok' : ( $ag->status === 'paused' ? 'is-warn' : 'is-danger' );
								?>
								<tr id="agent-<?php echo esc_attr( $ag->slug ); ?>">
									<td>
										<strong style="color:var(--ra-text);"><?php echo esc_html( $ag->name ); ?></strong>
										<div style="font-size:11px;color:var(--ra-muted);"><code><?php echo esc_html( $ag->slug ); ?></code></div>
									</td>
									<td>
										<span class="aigis-p-pill"><?php echo esc_html( $ag->source_module ?: 'standalone' ); ?></span>
										<span class="aigis-p-pill <?php echo $ag->zone === 'public' ? 'is-warn' : ''; ?>"><?php echo esc_html( ucfirst( (string) ( $ag->zone ?: 'intranet' ) ) ); ?></span>
									</td>
									<td><span class="aigis-p-pill"><?php echo esc_html( strtoupper( (string) $ag->pii_policy ) ); ?></span></td>
									<td style="min-width:120px;">
										<span>$<?php echo esc_html( number_format( $spend, 2 ) ); ?> / <?php echo $budget > 0 ? '$' . esc_html( number_format( $budget, 2 ) ) : esc_html__( 'No cap', 'ai-governance-suite' ); ?></span>
										<?php if ( $budget > 0 ) : ?>
											<div class="aigis-p-bar <?php echo esc_attr( $bar_class ); ?>"><span style="width:<?php echo esc_attr( (string) round( $pct, 1 ) ); ?>%;"></span></div>
										<?php endif; ?>
									</td>
									<td><span class="aigis-p-pill <?php echo esc_attr( $pill_class ); ?>"><?php echo esc_html( ucfirst( (string) $ag->status ) ); ?></span></td>
									<?php if ( $this->can_manage_governance() ) : ?>
										<td>
											<form method="post" action="<?php echo esc_url( $this->section_url( 'agents' ) ); ?>" style="display:inline;">
												<?php wp_nonce_field( 'aigis_portal_toggle_agent' ); ?>
												<input type="hidden" name="aigis_portal_action" value="toggle_agent_status">
												<input type="hidden" name="agent_id" value="<?php echo esc_attr( (string) $ag->id ); ?>">
												<input type="hidden" name="new_status" value="<?php echo $is_active ? 'paused' : 'active'; ?>">
												<button type="submit" class="aigis-p-btn-sm <?php echo $is_active ? 'is-danger' : ''; ?>">
													<?php echo $is_active ? esc_html__( 'Pause', 'ai-governance-suite' ) : esc_html__( 'Resume', 'ai-governance-suite' ); ?>
												</button>
											</form>
										</td>
									<?php endif; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_section_guardrails( int $limit = 30 ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'aigis_guardrail_triggers';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d",
				$limit
			)
		) ?: [];
		?>
		<div class="aigis-p-card">
			<div class="aigis-p-card-head">
				<h3><?php esc_html_e( 'Recent Guardrail & DLP Triggers', 'ai-governance-suite' ); ?></h3>
				<?php if ( $limit < 30 ) : ?>
					<a class="aigis-p-btn-sm" href="<?php echo esc_url( $this->section_url( 'guardrails' ) ); ?>">
						<?php esc_html_e( 'View All', 'ai-governance-suite' ); ?>
					</a>
				<?php endif; ?>
			</div>
			<?php if ( empty( $rows ) ) : ?>
				<div class="aigis-p-empty"><?php esc_html_e( 'No guardrail triggers recorded yet.', 'ai-governance-suite' ); ?></div>
			<?php else : ?>
				<div class="aigis-p-table-wrap">
					<table class="aigis-p-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Guardrail', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Agent', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Severity', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Matched Rule', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Time', 'ai-governance-suite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $r ) :
								$sev_class = in_array( $r->severity, [ 'high', 'critical' ], true ) ? 'is-danger' : ( $r->severity === 'medium' ? 'is-warn' : '' );
								$ts        = $r->triggered_at ?? ( $r->created_at ?? '' );
								?>
								<tr>
									<td><strong style="color:var(--ra-text);"><?php echo esc_html( $r->guardrail_name ); ?></strong></td>
									<td><code><?php echo esc_html( $r->agent_id ?: 'unknown' ); ?></code></td>
									<td><span class="aigis-p-pill <?php echo esc_attr( $sev_class ); ?>"><?php echo esc_html( ucfirst( (string) $r->severity ) ); ?></span></td>
									<td><?php echo esc_html( $r->matched_rule ); ?></td>
									<td style="white-space:nowrap;"><?php echo esc_html( $ts ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_section_incidents(): void {
		$incidents = get_posts( [
			'post_type'               => 'aigis_incident',
			'post_status'             => [ 'aigis-open', 'aigis-investigating', 'aigis-resolved', 'publish' ],
			'posts_per_page'          => 25,
			'orderby'                 => 'date',
			'order'                   => 'DESC',
			'reatrium_internal_query' => true,
		] );
		?>
		<div class="aigis-p-card">
			<div class="aigis-p-card-head">
				<h3><?php esc_html_e( 'AI Incidents', 'ai-governance-suite' ); ?></h3>
				<a class="aigis-p-btn-sm" href="<?php echo esc_url( admin_url( 'edit.php?post_type=aigis_incident' ) ); ?>">
					<?php esc_html_e( 'Manage in WP Admin', 'ai-governance-suite' ); ?>
				</a>
			</div>
			<?php if ( empty( $incidents ) ) : ?>
				<div class="aigis-p-empty"><?php esc_html_e( 'No AI incidents logged. Use "Report AI Incident" in the right rail if an issue arises.', 'ai-governance-suite' ); ?></div>
			<?php else : ?>
				<div class="aigis-p-table-wrap">
					<table class="aigis-p-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Incident', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Severity', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Status', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Reported', 'ai-governance-suite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $incidents as $inc ) :
								$sev       = (string) ( get_post_meta( $inc->ID, '_aigis_severity', true ) ?: get_post_meta( $inc->ID, '_aigis_incident_severity', true ) ?: 'medium' );
								$sev_class = in_array( $sev, [ 'high', 'critical' ], true ) ? 'is-danger' : ( $sev === 'medium' ? 'is-warn' : '' );
								$status    = str_replace( 'aigis-', '', (string) $inc->post_status );
								$st_class  = $status === 'resolved' ? 'is-ok' : 'is-warn';
								?>
								<tr>
									<td>
										<a href="<?php echo esc_url( get_edit_post_link( $inc->ID ) ?: '#' ); ?>" style="color:var(--ra-text);font-weight:600;">
											<?php echo esc_html( $inc->post_title ); ?>
										</a>
									</td>
									<td><span class="aigis-p-pill <?php echo esc_attr( $sev_class ); ?>"><?php echo esc_html( ucfirst( $sev ) ); ?></span></td>
									<td><span class="aigis-p-pill <?php echo esc_attr( $st_class ); ?>"><?php echo esc_html( ucfirst( $status ) ); ?></span></td>
									<td><?php echo esc_html( get_the_date( 'M j, Y', $inc ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_section_policies(): void {
		$this->render_cpt_card(
			'aigis_policy',
			__( 'AI Governance Policies', 'ai-governance-suite' ),
			[ 'publish', 'aigis-approved', 'aigis-review', 'draft' ]
		);
		$this->render_cpt_card(
			'aigis_prompt',
			__( 'Governed Prompts', 'ai-governance-suite' ),
			[ 'publish', 'aigis-production', 'aigis-staging', 'draft' ]
		);
	}

	private function render_section_skills(): void {
		$this->render_cpt_card(
			'aigis_skill',
			__( 'Agent Skills Repository', 'ai-governance-suite' ),
			[ 'publish', 'draft' ]
		);
		$this->render_cpt_card(
			'aigis_workflow',
			__( 'AI Workflows', 'ai-governance-suite' ),
			[ 'publish', 'draft' ]
		);
	}

	private function render_cpt_card( string $post_type, string $title, array $statuses ): void {
		$posts = get_posts( [
			'post_type'               => $post_type,
			'post_status'             => $statuses,
			'posts_per_page'          => 15,
			'orderby'                 => 'modified',
			'order'                   => 'DESC',
			'reatrium_internal_query' => true,
		] );
		?>
		<div class="aigis-p-card">
			<div class="aigis-p-card-head">
				<h3><?php echo esc_html( $title ); ?></h3>
				<a class="aigis-p-btn-sm" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $post_type ) ); ?>">
					<?php esc_html_e( 'Open in WP Admin', 'ai-governance-suite' ); ?>
				</a>
			</div>
			<?php if ( empty( $posts ) ) : ?>
				<div class="aigis-p-empty"><?php esc_html_e( 'No records found.', 'ai-governance-suite' ); ?></div>
			<?php else : ?>
				<div class="aigis-p-table-wrap">
					<table class="aigis-p-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Title', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Status', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Updated', 'ai-governance-suite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $posts as $post ) :
								$status = str_replace( 'aigis-', '', (string) $post->post_status );
								?>
								<tr>
									<td>
										<a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ?: '#' ); ?>" style="color:var(--ra-text);font-weight:600;">
											<?php echo esc_html( $post->post_title ); ?>
										</a>
									</td>
									<td><span class="aigis-p-pill is-accent"><?php echo esc_html( ucfirst( $status ) ); ?></span></td>
									<td><?php echo esc_html( get_the_modified_date( 'M j, Y', $post ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_section_cost(): void {
		global $wpdb;
		$metrics     = $this->collect_summary_metrics();
		$usage_table = $wpdb->prefix . 'aigis_usage_logs';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$by_agent = $wpdb->get_results(
			"SELECT agent_id, project_tag, COUNT(*) AS calls,
				COALESCE(SUM(input_tokens + output_tokens), 0) AS tokens,
				COALESCE(AVG(latency_ms), 0) AS avg_latency,
				COALESCE(SUM(cost_usd), 0) AS cost_usd
			 FROM `{$usage_table}`
			 WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
			 GROUP BY agent_id, project_tag
			 ORDER BY cost_usd DESC, calls DESC
			 LIMIT 30"
		) ?: [];
		$subscriptions = class_exists( 'AIGIS_DB_Subscriptions' ) ? ( new AIGIS_DB_Subscriptions() )->get_active() : [];
		?>
		<div class="aigis-portal-kpis">
			<div class="aigis-portal-kpi">
				<div class="aigis-portal-kpi-label"><?php esc_html_e( 'MTD API Spend', 'ai-governance-suite' ); ?></div>
				<div class="aigis-portal-kpi-val">$<?php echo esc_html( number_format( (float) $metrics['mtd_variable'], 2 ) ); ?></div>
				<div class="aigis-portal-kpi-sub"><?php esc_html_e( 'Variable token usage', 'ai-governance-suite' ); ?></div>
			</div>
			<div class="aigis-portal-kpi">
				<div class="aigis-portal-kpi-label"><?php esc_html_e( 'Fixed Subscriptions', 'ai-governance-suite' ); ?></div>
				<div class="aigis-portal-kpi-val">$<?php echo esc_html( number_format( (float) $metrics['mtd_fixed'], 2 ) ); ?></div>
				<div class="aigis-portal-kpi-sub"><?php printf( esc_html__( '%d active plan(s)', 'ai-governance-suite' ), count( $subscriptions ) ); ?></div>
			</div>
			<div class="aigis-portal-kpi">
				<div class="aigis-portal-kpi-label"><?php esc_html_e( 'Total Monthly Cost', 'ai-governance-suite' ); ?></div>
				<div class="aigis-portal-kpi-val">$<?php echo esc_html( number_format( (float) $metrics['mtd_cost'], 2 ) ); ?></div>
				<div class="aigis-portal-kpi-sub"><?php esc_html_e( 'API + fixed licenses', 'ai-governance-suite' ); ?></div>
			</div>
		</div>

		<?php if ( ! empty( $subscriptions ) ) : ?>
			<div class="aigis-p-card">
				<div class="aigis-p-card-head">
					<h3><?php esc_html_e( 'Active Fixed AI Subscriptions', 'ai-governance-suite' ); ?></h3>
					<a class="aigis-p-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-cost' ) ); ?>">
						<?php esc_html_e( 'Manage Subscriptions', 'ai-governance-suite' ); ?>
					</a>
				</div>
				<div class="aigis-p-table-wrap">
					<table class="aigis-p-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Plan', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Billing', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Scope', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Monthly', 'ai-governance-suite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $subscriptions as $s ) :
								$billing = $s['billing_model'] === 'seat'
									? sprintf( '%d × $%s', (int) $s['seat_count'], number_format( (float) $s['unit_cost_usd'], 2 ) )
									: ( $s['billing_model'] === 'local_amortized' ? __( 'Local / GPU', 'ai-governance-suite' ) : __( 'Flat', 'ai-governance-suite' ) );
								$scope   = implode( ' / ', array_filter( [ $s['department'] ?? '', $s['project_tag'] ?? '' ] ) ) ?: __( 'Global', 'ai-governance-suite' );
								?>
								<tr>
									<td>
										<strong style="color:var(--ra-text);"><?php echo esc_html( $s['name'] ); ?></strong>
										<?php if ( ! empty( $s['vendor'] ) ) : ?>
											<div style="font-size:11px;color:var(--ra-muted);"><?php echo esc_html( $s['vendor'] ); ?></div>
										<?php endif; ?>
									</td>
									<td><span class="aigis-p-pill"><?php echo esc_html( $billing ); ?></span></td>
									<td><?php echo esc_html( $scope ); ?></td>
									<td><strong style="color:var(--ra-text);">$<?php echo esc_html( number_format( (float) $s['monthly_cost_usd'], 2 ) ); ?></strong></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>

		<div class="aigis-p-card">
			<div class="aigis-p-card-head">
				<h3><?php esc_html_e( '30-Day AI Spend by Agent & Module', 'ai-governance-suite' ); ?></h3>
				<a class="aigis-p-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-cost' ) ); ?>">
					<?php esc_html_e( 'Full Cost & Budgets', 'ai-governance-suite' ); ?>
				</a>
			</div>
			<?php if ( empty( $by_agent ) ) : ?>
				<div class="aigis-p-empty"><?php esc_html_e( 'No AI usage recorded in the last 30 days.', 'ai-governance-suite' ); ?></div>
			<?php else : ?>
				<div class="aigis-p-table-wrap">
					<table class="aigis-p-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Agent', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Module', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Calls', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Tokens', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Avg Latency', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Est. Cost', 'ai-governance-suite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $by_agent as $row ) : ?>
								<tr>
									<td><code><?php echo esc_html( $row->agent_id ?: 'default' ); ?></code></td>
									<td><span class="aigis-p-pill"><?php echo esc_html( $row->project_tag ?: 'core' ); ?></span></td>
									<td><?php echo esc_html( number_format( (int) $row->calls ) ); ?></td>
									<td><?php echo esc_html( number_format( (int) $row->tokens ) ); ?></td>
									<td><?php echo esc_html( number_format( (float) $row->avg_latency, 0 ) . ' ms' ); ?></td>
									<td><strong style="color:var(--ra-text);">$<?php echo esc_html( number_format( (float) $row->cost_usd, 4 ) ); ?></strong></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_section_audit(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'aigis_audit_trail';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY id DESC LIMIT 40" ) ?: [];
		?>
		<div class="aigis-p-card">
			<div class="aigis-p-card-head">
				<h3><?php esc_html_e( 'Recent Audit Events', 'ai-governance-suite' ); ?></h3>
				<a class="aigis-p-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-audit-log' ) ); ?>">
					<?php esc_html_e( 'Full Audit Log', 'ai-governance-suite' ); ?>
				</a>
			</div>
			<?php if ( empty( $rows ) ) : ?>
				<div class="aigis-p-empty"><?php esc_html_e( 'No audit events recorded yet.', 'ai-governance-suite' ); ?></div>
			<?php else : ?>
				<div class="aigis-p-table-wrap">
					<table class="aigis-p-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Event', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Target', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Summary', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Time (UTC)', 'ai-governance-suite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $r ) : ?>
								<tr>
									<td><span class="aigis-p-pill is-accent"><?php echo esc_html( $r->event_type ); ?></span></td>
									<td><code><?php echo esc_html( $r->object_type . ':' . $r->object_id ); ?></code></td>
									<td><?php echo esc_html( $r->summary ); ?></td>
									<td style="white-space:nowrap;"><?php echo esc_html( $r->occurred_at ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	// -----------------------------------------------------------------------
	// COLUMN 3: RIGHT RAIL (Borderless: Primary Action, At a Glance, Modal, Tools)
	// -----------------------------------------------------------------------

	public function render_right_rail(): void {
		$metrics = $this->collect_summary_metrics();
		?>
		<div class="ra-widget">
			<?php if ( $this->can_manage_governance() ) : ?>
				<form method="post" action="<?php echo esc_url( $this->section_url( $this->current_section() ) ); ?>">
					<?php wp_nonce_field( 'aigis_portal_sync_modules' ); ?>
					<input type="hidden" name="aigis_portal_action" value="sync_reatrium_modules">
					<button type="submit" class="ra-btn-primary">
						↻ <?php esc_html_e( 'Sync module agents', 'ai-governance-suite' ); ?>
					</button>
				</form>
				<p class="ra-widget-desc">
					<?php
					printf(
						/* translators: %d: number of enabled ReAtrium modules */
						esc_html__( 'Monitoring %d active ReAtrium module(s). Pull newly declared agents into AIGIS.', 'ai-governance-suite' ),
						$metrics['enabled_modules']
					);
					?>
				</p>
			<?php else : ?>
				<button class="ra-btn-primary" type="button" data-ra-modal-open="aigisIncidentModal">
					+ <?php esc_html_e( 'Report an AI incident', 'ai-governance-suite' ); ?>
				</button>
				<p class="ra-widget-desc"><?php esc_html_e( 'Log an AI safety, privacy, or policy issue for governance review.', 'ai-governance-suite' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="ra-widget">
			<h3><?php esc_html_e( 'At a glance', 'ai-governance-suite' ); ?></h3>
			<div class="ra-stat-list">
				<div class="ra-stat-row">
					<span class="ra-stat-label">
						<span class="ra-dot" style="background:#22c55e;"></span>
						<span><?php esc_html_e( 'Active agents', 'ai-governance-suite' ); ?></span>
					</span>
					<span class="ra-stat-val is-accent"><?php echo esc_html( (string) $metrics['active_agents'] ); ?></span>
				</div>
				<div class="ra-stat-row">
					<span class="ra-stat-label">
						<span class="ra-dot" style="background:<?php echo $metrics['open_incidents'] > 0 ? '#ef4444' : '#94a3b8'; ?>;"></span>
						<span><?php esc_html_e( 'Open incidents', 'ai-governance-suite' ); ?></span>
					</span>
					<span class="ra-stat-val<?php echo $metrics['open_incidents'] > 0 ? ' is-accent' : ''; ?>"><?php echo esc_html( (string) $metrics['open_incidents'] ); ?></span>
				</div>
				<div class="ra-stat-row">
					<span class="ra-stat-label">
						<span class="ra-dot" style="background:#f59e0b;"></span>
						<span><?php esc_html_e( 'Guardrails (30d)', 'ai-governance-suite' ); ?></span>
					</span>
					<span class="ra-stat-val"><?php echo esc_html( (string) $metrics['guardrails_30d'] ); ?></span>
				</div>
				<div class="ra-stat-row">
					<span class="ra-stat-label">
						<span class="ra-dot" style="background:#7d64fa;"></span>
						<span><?php esc_html_e( 'MTD spend', 'ai-governance-suite' ); ?></span>
					</span>
					<span class="ra-stat-val">$<?php echo esc_html( number_format( $metrics['mtd_cost'], 2 ) ); ?></span>
				</div>
			</div>
		</div>

		<?php if ( $this->can_manage_governance() ) : ?>
			<div class="ra-widget">
				<button class="ra-rail-action" type="button" data-ra-modal-open="aigisIncidentModal">
					<span><?php esc_html_e( 'Report an AI incident', 'ai-governance-suite' ); ?></span>
					<span class="ra-rail-action-plus">+</span>
				</button>
			</div>
		<?php endif; ?>

		<div class="ra-widget">
			<h3><?php esc_html_e( 'Governance tools', 'ai-governance-suite' ); ?></h3>
			<div class="ra-filter-list">
				<a class="ra-filter-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-inventory' ) ); ?>">
					<span class="ra-filter-label"><span><?php esc_html_e( 'AI Inventory', 'ai-governance-suite' ); ?></span></span>
					<span class="ra-count">↗</span>
				</a>
				<a class="ra-filter-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-analytics' ) ); ?>">
					<span class="ra-filter-label"><span><?php esc_html_e( 'Analytics Charts', 'ai-governance-suite' ); ?></span></span>
					<span class="ra-count">↗</span>
				</a>
				<a class="ra-filter-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-eval' ) ); ?>">
					<span class="ra-filter-label"><span><?php esc_html_e( 'Evaluations', 'ai-governance-suite' ); ?></span></span>
					<span class="ra-count">↗</span>
				</a>
				<a class="ra-filter-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-stress-tests' ) ); ?>">
					<span class="ra-filter-label"><span><?php esc_html_e( 'Stress Tests', 'ai-governance-suite' ); ?></span></span>
					<span class="ra-count">↗</span>
				</a>
			</div>
		</div>

		<dialog class="ra-modal" id="aigisIncidentModal" aria-labelledby="aigisIncidentModalTitle">
			<div class="ra-modal-head">
				<h2 id="aigisIncidentModalTitle"><?php esc_html_e( 'Report an AI incident', 'ai-governance-suite' ); ?></h2>
				<button class="ra-modal-close" type="button" data-ra-modal-close aria-label="<?php esc_attr_e( 'Close', 'ai-governance-suite' ); ?>">✕</button>
			</div>
			<form method="post" action="<?php echo esc_url( $this->section_url( 'incidents' ) ); ?>">
				<?php wp_nonce_field( 'aigis_portal_report_incident' ); ?>
				<input type="hidden" name="aigis_portal_action" value="report_incident">
				<div class="ra-modal-body">
					<div class="ra-modal-field">
						<label for="aigisIncidentTitle"><?php esc_html_e( 'Incident title', 'ai-governance-suite' ); ?></label>
						<input type="text" id="aigisIncidentTitle" name="incident_title" placeholder="<?php esc_attr_e( 'e.g. Unexpected PII in assistant summary', 'ai-governance-suite' ); ?>" required>
					</div>
					<div class="ra-modal-field">
						<label for="aigisIncidentSeverity"><?php esc_html_e( 'Severity', 'ai-governance-suite' ); ?></label>
						<select id="aigisIncidentSeverity" name="incident_severity">
							<option value="low"><?php esc_html_e( 'Low', 'ai-governance-suite' ); ?></option>
							<option value="medium" selected><?php esc_html_e( 'Medium', 'ai-governance-suite' ); ?></option>
							<option value="high"><?php esc_html_e( 'High', 'ai-governance-suite' ); ?></option>
							<option value="critical"><?php esc_html_e( 'Critical', 'ai-governance-suite' ); ?></option>
						</select>
					</div>
					<div class="ra-modal-field">
						<label for="aigisIncidentDetails"><?php esc_html_e( 'Details', 'ai-governance-suite' ); ?></label>
						<textarea id="aigisIncidentDetails" name="incident_details" rows="5" placeholder="<?php esc_attr_e( 'Describe what happened and which module or agent was involved…', 'ai-governance-suite' ); ?>"></textarea>
					</div>
				</div>
				<div class="ra-modal-foot">
					<button class="ra-btn-ghost" type="button" data-ra-modal-close><?php esc_html_e( 'Cancel', 'ai-governance-suite' ); ?></button>
					<button type="submit" class="ra-btn-solid"><?php esc_html_e( 'Log incident', 'ai-governance-suite' ); ?></button>
				</div>
			</form>
		</dialog>
		<?php
	}

	// -----------------------------------------------------------------------
	// Dynamic Introspection of All Active ReAtrium Modules & Metrics
	// -----------------------------------------------------------------------

	/**
	 * Introspect every enabled ReAtrium module (core + community add-ons) so AIGIS
	 * has live visibility into their data counts, abilities, agents, and AI spend.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function introspect_active_modules(): array {
		if ( ! class_exists( 'ReAtrium_Module_Registry' ) ) {
			return [];
		}

		global $wpdb;
		$usage_table = $wpdb->prefix . 'aigis_usage_logs';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$usage_rows = $wpdb->get_results(
			"SELECT project_tag, COUNT(*) AS calls, COALESCE(SUM(cost_usd), 0) AS spend
			 FROM `{$usage_table}`
			 WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
			 GROUP BY project_tag"
		) ?: [];

		$usage_by_mod = [];
		foreach ( $usage_rows as $u ) {
			$usage_by_mod[ sanitize_key( (string) $u->project_tag ) ] = [
				'calls' => (int) $u->calls,
				'spend' => (float) $u->spend,
			];
		}

		$result = [];
		foreach ( ReAtrium_Module_Registry::instance()->enabled() as $module ) {
			$mod_id     = $module->id();
			$post_types = $module->post_types();
			$records    = 0;

			foreach ( $post_types as $cpt ) {
				$counts = wp_count_posts( $cpt );
				if ( is_object( $counts ) ) {
					foreach ( [ 'publish', 'aigis-open', 'aigis-investigating', 'aigis-approved', 'aigis-production' ] as $st ) {
						if ( isset( $counts->$st ) ) {
							$records += (int) $counts->$st;
						}
					}
				}
			}

			$u = $usage_by_mod[ sanitize_key( $mod_id ) ] ?? [ 'calls' => 0, 'spend' => 0.0 ];

			$result[] = [
				'id'           => $mod_id,
				'name'         => $module->name(),
				'description'  => $module->description(),
				'icon'         => $module->icon(),
				'version'      => $module->version(),
				'zone'         => $module->zone(),
				'is_core'      => $module->is_core(),
				'post_types'   => $post_types,
				'abilities'    => $module->abilities(),
				'agents'       => $module->agents(),
				'record_count' => $records,
				'calls_30d'    => $u['calls'],
				'spend_30d'    => $u['spend'],
			];
		}

		return $result;
	}

	/**
	 * Collect cached summary metrics for Left Rail counts, Right Rail KPIs, and Alerts.
	 *
	 * @return array<string, mixed>
	 */
	private function collect_summary_metrics(): array {
		static $cache = null;
		if ( is_array( $cache ) ) {
			return $cache;
		}

		global $wpdb;
		$db_agents = new AIGIS_DB_Agents();
		$db_usage  = new AIGIS_DB_Usage_Log();

		$agents             = $db_agents->get_all( 'id', 'DESC', 500 );
		$active_agents      = 0;
		$paused_agents      = 0;
		$over_budget_agents = 0;

		foreach ( $agents as $ag ) {
			if ( $ag->status === 'active' ) {
				$active_agents++;
			} else {
				$paused_agents++;
			}
			$budget = (float) $ag->budget_monthly_usd;
			if ( $budget > 0 && $db_agents->get_monthly_spend( (string) $ag->slug ) >= $budget ) {
				$over_budget_agents++;
			}
		}

		$kpi_raw      = $db_usage->get_kpi_stats( 30 );
		$mtd_variable = $db_usage->get_mtd_cost();
		$mtd_fixed    = class_exists( 'AIGIS_DB_Subscriptions' )
			? ( new AIGIS_DB_Subscriptions() )->get_monthly_total( 'global' )
			: 0.0;
		$mtd_cost     = round( $mtd_variable + $mtd_fixed, 2 );

		$gt_table = $wpdb->prefix . 'aigis_guardrail_triggers';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$guardrails_30d = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$gt_table}` WHERE triggered_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)" );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$guardrails_24h = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$gt_table}` WHERE triggered_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)" );

		$open_incidents = count( get_posts( [
			'post_type'               => 'aigis_incident',
			'post_status'             => [ 'aigis-open', 'aigis-investigating' ],
			'posts_per_page'          => 100,
			'fields'                  => 'ids',
			'reatrium_internal_query' => true,
		] ) );

		$policies_prompts = count( get_posts( [
			'post_type'               => [ 'aigis_policy', 'aigis_prompt' ],
			'post_status'             => [ 'publish', 'aigis-approved', 'aigis-production' ],
			'posts_per_page'          => 200,
			'fields'                  => 'ids',
			'reatrium_internal_query' => true,
		] ) );

		$skills_workflows = count( get_posts( [
			'post_type'               => [ 'aigis_skill', 'aigis_workflow' ],
			'post_status'             => [ 'publish' ],
			'posts_per_page'          => 200,
			'fields'                  => 'ids',
			'reatrium_internal_query' => true,
		] ) );

		$enabled_modules = class_exists( 'ReAtrium_Module_Registry' )
			? count( ReAtrium_Module_Registry::instance()->enabled() )
			: 0;

		$cache = [
			'total_agents'       => count( $agents ),
			'active_agents'      => $active_agents,
			'paused_agents'      => $paused_agents,
			'over_budget_agents' => $over_budget_agents,
			'calls_30d'          => (int) ( $kpi_raw->total_calls ?? 0 ),
			'tokens_30d'         => (int) ( $kpi_raw->total_tokens ?? 0 ),
			'mtd_variable'       => (float) $mtd_variable,
			'mtd_fixed'          => (float) $mtd_fixed,
			'mtd_cost'           => (float) $mtd_cost,
			'guardrails_30d'     => $guardrails_30d,
			'guardrails_24h'     => $guardrails_24h,
			'open_incidents'     => $open_incidents,
			'policies_prompts'   => $policies_prompts,
			'skills_workflows'   => $skills_workflows,
			'enabled_modules'    => $enabled_modules,
		];

		return $cache;
	}
}
