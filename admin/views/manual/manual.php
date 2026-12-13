<?php
/**
 * Built-in User & Administrator Manual view.
 *
 * Mirrors docs/USER-GUIDE.md inside WP Admin and inherits ReAtrium's --ra-* theme tokens.
 *
 * @package AI_Governance_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tabs = [
	'overview'        => __( 'Overview', 'ai-governance-suite' ),
	'getting-started' => __( 'Getting Started', 'ai-governance-suite' ),
	'agents'          => __( 'AI Agents', 'ai-governance-suite' ),
	'reatrium'        => __( 'ReAtrium Portal', 'ai-governance-suite' ),
	'inventory'       => __( 'AI Inventory', 'ai-governance-suite' ),
	'prompts'         => __( 'Prompts', 'ai-governance-suite' ),
	'skills'          => __( 'Agent Skills', 'ai-governance-suite' ),
	'policies'        => __( 'Policies & Incidents', 'ai-governance-suite' ),
	'workflows'       => __( 'Workflows', 'ai-governance-suite' ),
	'analytics'       => __( 'Analytics & Cost', 'ai-governance-suite' ),
	'evaluation'      => __( 'Guardrails & Eval', 'ai-governance-suite' ),
	'audit'           => __( 'Audit Log', 'ai-governance-suite' ),
	'rest-api'        => __( 'REST API & Abilities', 'ai-governance-suite' ),
	'roles'           => __( 'Roles & Permissions', 'ai-governance-suite' ),
];

$active_tab = isset( $_GET['manual_tab'] ) ? sanitize_key( wp_unslash( $_GET['manual_tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( ! array_key_exists( $active_tab, $tabs ) ) {
	$active_tab = 'overview';
}
?>
<div class="wrap aigis-wrap aigis-manual">
	<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;flex-wrap:wrap;">
		<h1 style="display:flex;align-items:center;gap:10px;margin:0;padding:0;">
			<img src="<?php echo esc_url( AIGIS_PLUGIN_URL . 'assets/aigis-logo.svg' ); ?>" alt="AIGIS" width="28" height="28">
			<span><?php esc_html_e( 'AIGIS User & Administrator Manual', 'ai-governance-suite' ); ?></span>
		</h1>
		<?php if ( class_exists( 'ReAtrium_Portal' ) ) : ?>
			<a href="<?php echo esc_url( ReAtrium_Portal::portal_url( 'aigis' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'Open in ReAtrium Portal ↗', 'ai-governance-suite' ); ?>
			</a>
		<?php endif; ?>
	</div>

	<div style="display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap;">

		<nav style="flex:0 0 210px;background:var(--ra-surface);border:1px solid var(--ra-border);border-radius:10px;padding:8px 0;">
			<?php foreach ( $tabs as $slug => $label ) :
				$url       = add_query_arg( [ 'manual_tab' => $slug ] );
				$is_active = $active_tab === $slug;
				?>
				<a href="<?php echo esc_url( $url ); ?>" style="display:block;padding:8px 14px;font-size:.875rem;text-decoration:none;border-left:3px solid <?php echo esc_attr( $is_active ? 'var(--ra-accent)' : 'transparent' ); ?>;color:<?php echo esc_attr( $is_active ? 'var(--ra-accent-text)' : 'var(--ra-text-soft)' ); ?>;font-weight:<?php echo esc_attr( $is_active ? '600' : '400' ); ?>;background:<?php echo esc_attr( $is_active ? 'var(--ra-accent-soft)' : 'transparent' ); ?>;">
					<?php echo esc_html( $label ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<div class="aigis-card" style="flex:1;min-width:280px;max-width:860px;margin-bottom:0;">

		<?php if ( 'overview' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'Overview', 'ai-governance-suite' ); ?></h2>
			<p><?php esc_html_e( 'AI Governance & Infrastructure Suite (AIGIS) is a self-hosted AI governance control plane for WordPress. It gives teams a central place to register AI agents, enforce PII and prompt-injection guardrails, track variable token spend alongside fixed SaaS subscriptions, manage prompts and skills, handle incidents, and maintain an immutable audit trail.', 'ai-governance-suite' ); ?></p>

			<h3><?php esc_html_e( 'Dual-Mode Architecture', 'ai-governance-suite' ); ?></h3>
			<ul>
				<li><strong><?php esc_html_e( 'Standalone Mode:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Runs on any WordPress 6.4+ site with full governance controls in WP Admin and via the REST API.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'ReAtrium Mode:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'When paired with ReAtrium on WordPress 7.0+, AIGIS automatically registers as a first-class 3-column intranet module at /intranet/aigis/, inherits your active ReAtrium theme preset, monitors all enabled modules, and feeds alerts and search results into the portal.', 'ai-governance-suite' ); ?></li>
			</ul>

			<h3><?php esc_html_e( 'Core Layers', 'ai-governance-suite' ); ?></h3>
			<ol>
				<li><strong><?php esc_html_e( 'Custom Post Types (5):', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Prompts, Agent Skills, Policies, Workflows, and Incidents.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Custom Database Tables (10):', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Agents, AI Inventory, Usage Logs, Audit Trail, Cost Budgets, Fixed Subscriptions, Stress Test Variations, Stress Test Runs, Evaluation Results, and Guardrail Triggers.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'WP 7+ Abilities & In-Process Bridge:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Registers native WordPress Abilities and filters pre/post AI calls in process.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'REST API:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Authenticated endpoints for external apps, AI proxies, and local model harnesses.', 'ai-governance-suite' ); ?></li>
			</ol>

		<?php elseif ( 'getting-started' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'Getting Started', 'ai-governance-suite' ); ?></h2>
			<ol>
				<li><strong><?php esc_html_e( 'Activate & Copy Your API Key:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'On first activation, AIGIS creates all 10 database tables, 5 CPTs, 4 custom roles, scheduled cron jobs, and a one-time X-AIGIS-API-Key. Copy and store that key safely (you can rotate it later under Settings).', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Configure Providers (Optional):', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Under AI Governance → Settings, enter OpenAI, Anthropic, or Ollama credentials for Prompt Sandbox testing, and set your blended fallback token cost rate.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Register Models & Agents:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Add models in AI Inventory and agents in AI Agents (or click Sync Module Agents to import all active ReAtrium module agents automatically).', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Explore with Sample Data:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Go to Settings → Developer Tools and click Generate Test Data to populate sample records across every section. Use Remove Test Data to purge only tracked sample records.', 'ai-governance-suite' ); ?></li>
			</ol>

		<?php elseif ( 'agents' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'AI Agents Control Plane', 'ai-governance-suite' ); ?></h2>
			<p><?php esc_html_e( 'Manage every internal, public, or hybrid AI agent from AI Governance → Agents (or /intranet/aigis/?section=agents in ReAtrium).', 'ai-governance-suite' ); ?></p>
			<ul>
				<li><strong><?php esc_html_e( 'Instant Kill-Switch:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Pause or disable any agent to immediately block its pre-flight AI calls and log a guardrail trigger.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Zones (intranet / public / hybrid):', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Public-zone agents automatically block confidential payloads and strictly enforce prompt-injection blocking.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'PII / DLP Policy:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Choose redact, block, warn, or allow per agent.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Monthly Budget Cap:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Hard monthly USD limit enforced before each AI call.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'WP 7+ Ability Allow/Block Lists:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Restrict which abilities an agent may invoke (supports trailing wildcards like reatrium/*). Blocked rules take priority.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Optional Embedding Hub:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Configure OpenAI or local Ollama embeddings on the Agents page to power dense vector RAG in ReAtrium.', 'ai-governance-suite' ); ?></li>
			</ul>

		<?php elseif ( 'reatrium' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'ReAtrium Intranet Integration', 'ai-governance-suite' ); ?></h2>
			<p><?php esc_html_e( 'When ReAtrium is active on the same site, AIGIS registers automatically via reatrium_register_modules and appears in the main intranet sidebar for users with AIGIS permissions.', 'ai-governance-suite' ); ?></p>
			<ul>
				<li><strong><?php esc_html_e( '3-Column Workspace (/intranet/aigis/):', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Left rail sub-navigation (collapses to a mobile dropdown below 820px), stretching center stage, and borderless right rail with primary sync action, At a glance stats, and a native Report an AI incident modal.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Active Module Telemetry:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Dynamically inspects every enabled ReAtrium core and community module for its zone, live CPT record counts, registered WP 7+ Abilities, declared agents, and 30-day AI usage/spend.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Alerts, Topbar Pill & Global Search:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Feeds open incidents, 24h guardrail triggers, paused agents, and over-budget warnings into ReAtrium\'s bell popover, and indexes agents and governance CPTs in Ctrl K search.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Shared Theming:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Both /intranet/aigis/ and AIGIS WP Admin pages inherit the active user\'s ReAtrium theme preset via --ra-* CSS variables.', 'ai-governance-suite' ); ?></li>
			</ul>

		<?php elseif ( 'inventory' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'AI Inventory', 'ai-governance-suite' ); ?></h2>
			<p><?php esc_html_e( 'Your organization\'s register of every AI model, vendor, and integration (API Model, Custom Agent, or On-Premises such as Ollama/vLLM). Track version checkpoints, data categories, risk levels (Low, Medium, High), and operational status (Active, Under Review, Deprecated).', 'ai-governance-suite' ); ?></p>

		<?php elseif ( 'prompts' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'Prompt Library', 'ai-governance-suite' ); ?></h2>
			<p><?php esc_html_e( 'Manage reusable prompts as version-controlled WordPress posts (aigis_prompt) with linked models, temperature/token settings, an inline live Sandbox tester, and capability-gated promotion from Development to Staging and Production.', 'ai-governance-suite' ); ?></p>

		<?php elseif ( 'skills' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'Agent Skills Repository', 'ai-governance-suite' ); ?></h2>
			<p><?php esc_html_e( 'Store structured agent skills (aigis_skill) with trigger phrases, output contracts, edge cases, examples, readiness scoring, lifecycle transitions (Draft → Pending Review → Staging → Production), relationship mapping, and Markdown import/export. Production-approved skills are discoverable via REST and the aigis/list-approved-skills Ability.', 'ai-governance-suite' ); ?></p>

		<?php elseif ( 'policies' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'Policies & Incident Management', 'ai-governance-suite' ); ?></h2>
			<ul>
				<li><strong><?php esc_html_e( 'Policies (aigis_policy):', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Document formal AI-use policies with approval status and expiry dates. Scheduled cron checks alert admins before policies lapse.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Incidents (aigis_incident):', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Log safety, privacy, or policy incidents from WP Admin, the ReAtrium portal modal, or the aigis/report-incident Ability. Track severity, investigation notes, linked policies, and postmortems.', 'ai-governance-suite' ); ?></li>
			</ul>

		<?php elseif ( 'workflows' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'Workflow Designer', 'ai-governance-suite' ); ?></h2>
			<p><?php esc_html_e( 'Document multi-step AI pipelines (aigis_workflow) with visual Mermaid.js diagrams, node metadata, and human-in-the-loop review checkpoints.', 'ai-governance-suite' ); ?></p>

		<?php elseif ( 'analytics' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'Analytics, Cost, Subscriptions & Budgets', 'ai-governance-suite' ); ?></h2>
			<ul>
				<li><strong><?php esc_html_e( 'Analytics (7 / 30 / 90 days):', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Review total calls, tokens, latency, model distribution, department spend, and top prompts.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Combined Monthly Spend:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Cost & Budgets combines MTD Variable API Spend (aigis_usage_logs) with Active Fixed Subscriptions (aigis_subscriptions) for a true total monthly AI cost.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Fixed Subscriptions & Seat Licenses:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Track per-seat plans (ChatGPT Team, Claude Team, Copilot), flat monthly tools, and amortized local GPU/server costs. Active plans roll automatically into matching Global, Department, and Project budgets.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'CSV Usage & Billing Import:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Import OpenAI, Anthropic, LiteLLM, or generic harness usage CSVs directly into analytics and budgets. Files are parsed in memory (never written to uploads), capped at 2 MB / 5,000 rows, sanitized against formula injection, and deduplicated via SHA-256 hashes.', 'ai-governance-suite' ); ?></li>
			</ul>

		<?php elseif ( 'evaluation' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'Guardrails, Stress Tests & Evaluation', 'ai-governance-suite' ); ?></h2>
			<ul>
				<li><strong><?php esc_html_e( 'Guardrails & DLP:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Scans prompts for PII, secrets, prompt-injection patterns, and zone boundary violations, recording every hit in aigis_guardrail_triggers.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Stress Tests:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Run structured prompt variations to test safety boundaries and consistency.', 'ai-governance-suite' ); ?></li>
				<li><strong><?php esc_html_e( 'Evaluation:', 'ai-governance-suite' ); ?></strong> <?php esc_html_e( 'Score AI outputs as pass, fail, or pending-review and flag false negatives.', 'ai-governance-suite' ); ?></li>
			</ul>

		<?php elseif ( 'audit' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'Immutable Audit Log', 'ai-governance-suite' ); ?></h2>
			<p><?php esc_html_e( 'The aigis_audit_trail table is strictly append-only (update and delete operations are blocked at the DB layer; only the retention cron job prunes expired entries). It records logins, agent kill-switch changes, guardrail blocks, WP 7+ Ability executions, incident reports, subscription changes, and CSV imports.', 'ai-governance-suite' ); ?></p>

		<?php elseif ( 'rest-api' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'REST API & WordPress 7+ Abilities', 'ai-governance-suite' ); ?></h2>
			<p><?php esc_html_e( 'Base namespace: /wp-json/ai-governance/v1/. Authenticate external callers with the X-AIGIS-API-Key header, or use WordPress cookie / Application Password authentication with the required AIGIS capability.', 'ai-governance-suite' ); ?></p>
			<table class="aigis-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Method', 'ai-governance-suite' ); ?></th>
						<th><?php esc_html_e( 'Endpoint', 'ai-governance-suite' ); ?></th>
						<th><?php esc_html_e( 'Description', 'ai-governance-suite' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr><td><code>POST</code></td><td><code>/log</code></td><td><?php esc_html_e( 'Push single or batched (up to 100) usage entries from external apps, proxies, or local models.', 'ai-governance-suite' ); ?></td></tr>
					<tr><td><code>GET</code></td><td><code>/routing</code></td><td><?php esc_html_e( 'Fetch model routing rules.', 'ai-governance-suite' ); ?></td></tr>
					<tr><td><code>GET</code></td><td><code>/skills</code></td><td><?php esc_html_e( 'List production-approved agent skills.', 'ai-governance-suite' ); ?></td></tr>
					<tr><td><code>GET</code></td><td><code>/skills/{slug-or-id}</code></td><td><?php esc_html_e( 'Fetch a single approved skill with relationships and Markdown export.', 'ai-governance-suite' ); ?></td></tr>
					<tr><td><code>POST</code></td><td><code>/guardrail/check</code></td><td><?php esc_html_e( 'Scan prompt text for PII, secrets, and policy violations.', 'ai-governance-suite' ); ?></td></tr>
					<tr><td><code>POST</code></td><td><code>/eval</code></td><td><?php esc_html_e( 'Submit an evaluation result.', 'ai-governance-suite' ); ?></td></tr>
				</tbody>
			</table>
			<h3 style="margin-top:16px;"><?php esc_html_e( 'WordPress 7+ Abilities', 'ai-governance-suite' ); ?></h3>
			<ul>
				<li><code>aigis/check-guardrail</code></li>
				<li><code>aigis/list-approved-skills</code></li>
				<li><code>aigis/report-incident</code></li>
			</ul>

		<?php elseif ( 'roles' === $active_tab ) : ?>

			<h2><?php esc_html_e( 'Roles & Permissions', 'ai-governance-suite' ); ?></h2>
			<p><?php esc_html_e( 'AIGIS registers 4 dedicated roles (aigis_super_admin, aigis_ai_manager, aigis_ai_developer, aigis_ai_reviewer) and assigns default capabilities to WordPress Administrators and Editors. Key capability groups cover AI Inventory, Prompts, Skills, Policies, Workflows, Incidents, Analytics, Costs & Budgets, Evaluation, Stress Tests, Audit Log, API Keys, and Settings.', 'ai-governance-suite' ); ?></p>

		<?php endif; ?>

		</div>
	</div>
</div>
