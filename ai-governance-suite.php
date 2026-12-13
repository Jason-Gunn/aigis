<?php
/**
 * Plugin Name:       AI Governance & Infrastructure Suite
 * Plugin URI:        https://dialogisticindustries.com/solutions/software/aigis/
 * Description:       A comprehensive AI governance platform for managing, auditing, and continuously improving Dialogistic Industries' use of AI systems.
 * Version:           2.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Dialogistic Industries
 * Author URI:        https://dialogisticindustries.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ai-governance-suite
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants
define( 'AIGIS_VERSION',    '2.0.0' );
define( 'AIGIS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AIGIS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AIGIS_PLUGIN_FILE', __FILE__ );
define( 'AIGIS_TEXT_DOMAIN', 'ai-governance-suite' );

/**
 * Load required core files.
 */
function aigis_load_dependencies(): void {
	require_once AIGIS_PLUGIN_DIR . 'includes/core/class-aigis-loader.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/core/class-aigis-activator.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/core/class-aigis-deactivator.php';

	// Helpers (loaded early — other classes depend on them)
	require_once AIGIS_PLUGIN_DIR . 'includes/helpers/class-aigis-capabilities.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/helpers/class-aigis-pii-detector.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/helpers/class-aigis-notifications.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/helpers/class-aigis-cron.php';

	// Database layer
	require_once AIGIS_PLUGIN_DIR . 'includes/db/class-aigis-db.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/db/class-aigis-db-audit.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/db/class-aigis-db-inventory.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/db/class-aigis-db-usage-log.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/db/class-aigis-db-cost.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/db/class-aigis-db-subscriptions.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/db/class-aigis-db-eval.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/db/class-aigis-db-agents.php';

	// Custom Post Types
	require_once AIGIS_PLUGIN_DIR . 'includes/cpt/class-aigis-cpt-prompt.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/cpt/class-aigis-cpt-skill.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/cpt/class-aigis-cpt-policy.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/cpt/class-aigis-cpt-workflow.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/cpt/class-aigis-cpt-incident.php';

	// Provider adapters
	require_once AIGIS_PLUGIN_DIR . 'includes/providers/class-aigis-provider-abstract.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/providers/class-aigis-provider-openai.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/providers/class-aigis-provider-anthropic.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/providers/class-aigis-provider-ollama.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/providers/class-aigis-provider-wp-core.php';

	// REST API controllers
	require_once AIGIS_PLUGIN_DIR . 'includes/api/class-aigis-rest-controller.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/api/class-aigis-rest-log.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/api/class-aigis-rest-routing.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/api/class-aigis-rest-skills.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/api/class-aigis-rest-guardrail.php';
	require_once AIGIS_PLUGIN_DIR . 'includes/api/class-aigis-rest-eval.php';

	// WordPress 7+ Abilities & In-Process Governance Bridge
	require_once AIGIS_PLUGIN_DIR . 'includes/core/class-aigis-abilities-bridge.php';

	// Admin pages
	if ( is_admin() ) {
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-admin.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-page-dashboard.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-page-agents.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-page-inventory.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-page-audit-log.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-page-settings.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-page-analytics.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-page-cost.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-page-stress-tests.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-page-eval.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/helpers/class-aigis-test-data.php';
		require_once AIGIS_PLUGIN_DIR . 'includes/admin/class-aigis-page-manual.php';
	}

	// Main plugin orchestrator (loaded last)
	require_once AIGIS_PLUGIN_DIR . 'includes/core/class-aigis-plugin.php';
}

aigis_load_dependencies();

/**
 * Register activation and deactivation hooks.
 */
register_activation_hook( __FILE__, [ 'AIGIS_Activator', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'AIGIS_Deactivator', 'deactivate' ] );

/**
 * Bootstrap the plugin early on plugins_loaded so paired plugins like ReAtrium
 * can detect AIGIS and hook into its governance bridge reliably.
 */
function run_aigis(): void {
	$plugin = new AIGIS_Plugin();
	$plugin->run();
}

add_action( 'plugins_loaded', 'run_aigis', 5 );
