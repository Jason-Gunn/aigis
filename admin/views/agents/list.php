<?php
/**
 * Admin view: Registered AI Agents (SMB Agent 365 Control Plane).
 *
 * @package AI_Governance_Suite
 *
 * @var AIGIS_DB_Agents $db_agents
 * @var object[]        $agents
 * @var object|null     $edit_agent
 * @var WP_User[]       $owners
 * @var string          $message
 * @var string          $error
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$can_manage       = current_user_can( AIGIS_Capabilities::MANAGE_AI_INVENTORY );
$reatrium_active  = defined( 'REATRIUM_VERSION' );
$embed_provider   = (string) get_option( 'aigis_embedding_provider', '' );
$embed_endpoint   = (string) get_option( 'aigis_embedding_endpoint', '' );
$embed_model      = (string) get_option( 'aigis_embedding_model', '' );
$has_embed_key    = (string) get_option( 'aigis_embedding_api_key', '' ) !== '';
$blended_cost     = (float) get_option( 'aigis_blended_cost_per_1k_tokens', 0.005 );
?>
<div class="wrap aigis-wrap">
	<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
		<div>
			<h1 style="margin-bottom:4px;"><?php esc_html_e( 'Registered AI Agents', 'ai-governance-suite' ); ?></h1>
			<p class="description" style="margin-top:0;">
				<?php esc_html_e( 'Central SMB Agent 365 control plane for internal plugin agents and external MCP clients — with zone boundaries, scoped WordPress Abilities, PII/secrets DLP, and monthly budgets.', 'ai-governance-suite' ); ?>
			</p>
		</div>
		<?php if ( $reatrium_active && $can_manage ) : ?>
			<form method="post">
				<?php wp_nonce_field( 'aigis_agents_nonce' ); ?>
				<input type="hidden" name="aigis_agent_action" value="sync_reatrium">
				<button type="submit" class="button button-secondary">
					<?php esc_html_e( 'Sync ReAtrium Agents Now', 'ai-governance-suite' ); ?>
				</button>
			</form>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $message ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
	<?php endif; ?>
	<?php if ( ! empty( $error ) ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<?php if ( $edit_agent && $can_manage ) : ?>
		<?php
		$edit_allowed = json_decode( $edit_agent->allowed_abilities ?? '[]', true );
		$edit_blocked = json_decode( $edit_agent->blocked_abilities ?? '[]', true );
		?>
		<div class="card" style="max-width:740px;padding:16px 20px;margin:16px 0;">
			<h2 style="margin-top:0;">
				<?php
				/* translators: %s: agent name */
				echo esc_html( sprintf( __( 'Edit Agent: %s', 'ai-governance-suite' ), $edit_agent->name ) );
				?>
				<code style="font-size:12px;margin-left:6px;"><?php echo esc_html( $edit_agent->slug ); ?></code>
			</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=aigis-agents' ) ); ?>">
				<?php wp_nonce_field( 'aigis_agents_nonce' ); ?>
				<input type="hidden" name="aigis_agent_action" value="update">
				<input type="hidden" name="agent_id" value="<?php echo esc_attr( $edit_agent->id ); ?>">

				<table class="form-table">
					<tr>
						<th><label for="edit_name"><?php esc_html_e( 'Name', 'ai-governance-suite' ); ?></label></th>
						<td><input type="text" id="edit_name" name="agent_name" class="regular-text" value="<?php echo esc_attr( $edit_agent->name ); ?>" required></td>
					</tr>
					<tr>
						<th><label for="edit_zone"><?php esc_html_e( 'Operating Zone', 'ai-governance-suite' ); ?></label></th>
						<td>
							<select id="edit_zone" name="agent_zone">
								<option value="intranet" <?php selected( $edit_agent->zone ?? 'intranet', 'intranet' ); ?>><?php esc_html_e( 'Intranet (Internal Only)', 'ai-governance-suite' ); ?></option>
								<option value="public" <?php selected( $edit_agent->zone ?? 'intranet', 'public' ); ?>><?php esc_html_e( 'Public (Customer-Facing — Strict DLP)', 'ai-governance-suite' ); ?></option>
								<option value="hybrid" <?php selected( $edit_agent->zone ?? 'intranet', 'hybrid' ); ?>><?php esc_html_e( 'Hybrid', 'ai-governance-suite' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="edit_owner"><?php esc_html_e( 'Owner', 'ai-governance-suite' ); ?></label></th>
						<td>
							<select id="edit_owner" name="owner_user_id">
								<option value="0"><?php esc_html_e( '— Unassigned —', 'ai-governance-suite' ); ?></option>
								<?php foreach ( $owners as $owner ) : ?>
									<option value="<?php echo esc_attr( $owner->ID ); ?>" <?php selected( (int) $edit_agent->owner_user_id, (int) $owner->ID ); ?>>
										<?php echo esc_html( $owner->display_name ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="edit_allowed"><?php esc_html_e( 'Allowed Abilities', 'ai-governance-suite' ); ?></label></th>
						<td><input type="text" id="edit_allowed" name="allowed_abilities" class="large-text" value="<?php echo esc_attr( is_array( $edit_allowed ) ? implode( ', ', $edit_allowed ) : '' ); ?>"></td>
					</tr>
					<tr>
						<th><label for="edit_blocked"><?php esc_html_e( 'Blocked Abilities', 'ai-governance-suite' ); ?></label></th>
						<td><input type="text" id="edit_blocked" name="blocked_abilities" class="large-text" value="<?php echo esc_attr( is_array( $edit_blocked ) ? implode( ', ', $edit_blocked ) : '' ); ?>" placeholder="e.g. reatrium/triage-request"></td>
					</tr>
					<tr>
						<th><label for="edit_pii"><?php esc_html_e( 'PII & Secrets Policy', 'ai-governance-suite' ); ?></label></th>
						<td>
							<select id="edit_pii" name="pii_policy">
								<option value="redact" <?php selected( $edit_agent->pii_policy, 'redact' ); ?>><?php esc_html_e( 'Redact automatically', 'ai-governance-suite' ); ?></option>
								<option value="block" <?php selected( $edit_agent->pii_policy, 'block' ); ?>><?php esc_html_e( 'Block request', 'ai-governance-suite' ); ?></option>
								<option value="warn" <?php selected( $edit_agent->pii_policy, 'warn' ); ?>><?php esc_html_e( 'Warn & log only', 'ai-governance-suite' ); ?></option>
								<option value="allow" <?php selected( $edit_agent->pii_policy, 'allow' ); ?>><?php esc_html_e( 'Allow (skip scan)', 'ai-governance-suite' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="edit_budget"><?php esc_html_e( 'Monthly Budget (USD)', 'ai-governance-suite' ); ?></label></th>
						<td><input type="number" step="0.01" min="0" id="edit_budget" name="budget_monthly_usd" class="small-text" value="<?php echo esc_attr( $edit_agent->budget_monthly_usd ); ?>"></td>
					</tr>
					<tr>
						<th><label for="edit_desc"><?php esc_html_e( 'Description', 'ai-governance-suite' ); ?></label></th>
						<td><textarea id="edit_desc" name="agent_description" rows="2" class="large-text"><?php echo esc_textarea( $edit_agent->description ); ?></textarea></td>
					</tr>
				</table>
				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'ai-governance-suite' ); ?></button>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-agents' ) ); ?>" class="button"><?php esc_html_e( 'Cancel', 'ai-governance-suite' ); ?></a>
				</p>
			</form>
		</div>
	<?php endif; ?>

	<table class="wp-list-table widefat fixed striped" style="margin-top:14px;">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Agent', 'ai-governance-suite' ); ?></th>
				<th style="width:140px;"><?php esc_html_e( 'Slug', 'ai-governance-suite' ); ?></th>
				<th style="width:90px;"><?php esc_html_e( 'Zone', 'ai-governance-suite' ); ?></th>
				<th style="width:110px;"><?php esc_html_e( 'Owner', 'ai-governance-suite' ); ?></th>
				<th><?php esc_html_e( 'Allowed Abilities', 'ai-governance-suite' ); ?></th>
				<th style="width:80px;"><?php esc_html_e( 'PII', 'ai-governance-suite' ); ?></th>
				<th style="width:120px;"><?php esc_html_e( 'Monthly Budget', 'ai-governance-suite' ); ?></th>
				<th style="width:80px;"><?php esc_html_e( 'Status', 'ai-governance-suite' ); ?></th>
				<th style="width:190px;"><?php esc_html_e( 'Actions', 'ai-governance-suite' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $agents ) ) : ?>
				<tr>
					<td colspan="9"><?php esc_html_e( 'No agents registered yet.', 'ai-governance-suite' ); ?></td>
				</tr>
			<?php else : ?>
				<?php foreach ( $agents as $agent ) : ?>
					<?php
					$allowed    = json_decode( $agent->allowed_abilities ?? '[]', true );
					$spend      = $db_agents->get_monthly_spend( $agent->slug );
					$budget     = (float) $agent->budget_monthly_usd;
					$over_80    = $budget > 0 && ( $spend / $budget ) >= 0.8;
					$owner_user = ! empty( $agent->owner_user_id ) ? get_userdata( (int) $agent->owner_user_id ) : null;
					$agent_zone = $agent->zone ?? 'intranet';
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $agent->name ); ?></strong>
							<?php if ( ! empty( $agent->description ) ) : ?>
								<br><span class="description"><?php echo esc_html( $agent->description ); ?></span>
							<?php endif; ?>
						</td>
						<td><code><?php echo esc_html( $agent->slug ); ?></code></td>
						<td>
							<span style="font-size:11px;font-weight:600;padding:2px 7px;border-radius:999px;background:<?php echo $agent_zone === 'public' ? '#fef3c7;color:#92400e' : '#dcfce7;color:#166534'; ?>;">
								<?php echo esc_html( ucfirst( $agent_zone ) ); ?>
							</span>
						</td>
						<td><?php echo $owner_user ? esc_html( $owner_user->display_name ) : '<span class="description">' . esc_html__( 'Unassigned', 'ai-governance-suite' ) . '</span>'; ?></td>
						<td><code><?php echo esc_html( is_array( $allowed ) ? implode( ', ', $allowed ) : '' ); ?></code></td>
						<td><?php echo esc_html( strtoupper( $agent->pii_policy ) ); ?></td>
						<td style="<?php echo $over_80 ? 'color:#b91c1c;font-weight:600;' : ''; ?>">
							$<?php echo esc_html( number_format( $spend, 2 ) ); ?>
							/ $<?php echo esc_html( number_format( $budget, 2 ) ); ?>
						</td>
						<td><strong><?php echo esc_html( ucfirst( $agent->status ) ); ?></strong></td>
						<td>
							<?php if ( $can_manage ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=aigis-agents&edit_agent=' . (int) $agent->id ) ); ?>" class="button button-small">
									<?php esc_html_e( 'Edit', 'ai-governance-suite' ); ?>
								</a>
								<form method="post" style="display:inline-block;">
									<?php wp_nonce_field( 'aigis_agents_nonce' ); ?>
									<input type="hidden" name="aigis_agent_action" value="set_status">
									<input type="hidden" name="agent_id" value="<?php echo esc_attr( $agent->id ); ?>">
									<?php if ( $agent->status !== 'active' ) : ?>
										<button type="submit" name="new_status" value="active" class="button button-small"><?php esc_html_e( 'Activate', 'ai-governance-suite' ); ?></button>
									<?php endif; ?>
									<?php if ( $agent->status === 'active' ) : ?>
										<button type="submit" name="new_status" value="paused" class="button button-small"><?php esc_html_e( 'Pause', 'ai-governance-suite' ); ?></button>
									<?php endif; ?>
									<?php if ( $agent->status !== 'revoked' ) : ?>
										<button type="submit" name="new_status" value="revoked" class="button button-small button-link-delete"><?php esc_html_e( 'Revoke', 'ai-governance-suite' ); ?></button>
									<?php endif; ?>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $can_manage ) : ?>
		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(420px,1fr));gap:20px;margin-top:24px;">
			<div class="card" style="margin:0;padding:16px 20px;">
				<h2 style="margin-top:0;"><?php esc_html_e( 'Register New Agent', 'ai-governance-suite' ); ?></h2>
				<form method="post">
					<?php wp_nonce_field( 'aigis_agents_nonce' ); ?>
					<input type="hidden" name="aigis_agent_action" value="create">
					<table class="form-table">
						<tr>
							<th><label for="agent_name"><?php esc_html_e( 'Name', 'ai-governance-suite' ); ?></label></th>
							<td><input type="text" id="agent_name" name="agent_name" class="regular-text" required placeholder="e.g. Custom Support Agent"></td>
						</tr>
						<tr>
							<th><label for="agent_slug"><?php esc_html_e( 'Slug', 'ai-governance-suite' ); ?></label></th>
							<td><input type="text" id="agent_slug" name="agent_slug" class="regular-text" placeholder="e.g. custom-support-agent"></td>
						</tr>
						<tr>
							<th><label for="agent_zone"><?php esc_html_e( 'Zone', 'ai-governance-suite' ); ?></label></th>
							<td>
								<select id="agent_zone" name="agent_zone">
									<option value="intranet"><?php esc_html_e( 'Intranet', 'ai-governance-suite' ); ?></option>
									<option value="public"><?php esc_html_e( 'Public (Strict DLP)', 'ai-governance-suite' ); ?></option>
									<option value="hybrid"><?php esc_html_e( 'Hybrid', 'ai-governance-suite' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="agent_type"><?php esc_html_e( 'Type', 'ai-governance-suite' ); ?></label></th>
							<td>
								<select id="agent_type" name="agent_type">
									<option value="internal"><?php esc_html_e( 'Internal Plugin Agent', 'ai-governance-suite' ); ?></option>
									<option value="external_mcp"><?php esc_html_e( 'External MCP Client', 'ai-governance-suite' ); ?></option>
									<option value="workflow"><?php esc_html_e( 'Automated Workflow', 'ai-governance-suite' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="allowed_abilities"><?php esc_html_e( 'Allowed Abilities', 'ai-governance-suite' ); ?></label></th>
							<td>
								<input type="text" id="allowed_abilities" name="allowed_abilities" class="regular-text" value="reatrium/*, aigis/check-guardrail">
								<p class="description"><?php esc_html_e( 'Comma-separated WP Ability names or wildcards.', 'ai-governance-suite' ); ?></p>
							</td>
						</tr>
						<tr>
							<th><label for="pii_policy"><?php esc_html_e( 'PII & Secrets Policy', 'ai-governance-suite' ); ?></label></th>
							<td>
								<select id="pii_policy" name="pii_policy">
									<option value="redact"><?php esc_html_e( 'Redact automatically', 'ai-governance-suite' ); ?></option>
									<option value="block"><?php esc_html_e( 'Block request', 'ai-governance-suite' ); ?></option>
									<option value="warn"><?php esc_html_e( 'Warn & log only', 'ai-governance-suite' ); ?></option>
									<option value="allow"><?php esc_html_e( 'Allow (skip scan)', 'ai-governance-suite' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="budget_monthly_usd"><?php esc_html_e( 'Monthly Budget (USD)', 'ai-governance-suite' ); ?></label></th>
							<td><input type="number" step="0.01" min="0" id="budget_monthly_usd" name="budget_monthly_usd" value="25.00" class="small-text"></td>
						</tr>
						<tr>
							<th><label for="agent_description"><?php esc_html_e( 'Description', 'ai-governance-suite' ); ?></label></th>
							<td><textarea id="agent_description" name="agent_description" rows="2" class="large-text"></textarea></td>
						</tr>
					</table>
					<?php submit_button( __( 'Register Agent', 'ai-governance-suite' ) ); ?>
				</form>
			</div>

			<div class="card" style="margin:0;padding:16px 20px;">
				<h2 style="margin-top:0;"><?php esc_html_e( 'RAG Embedding Hub & Cost Estimation', 'ai-governance-suite' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Optionally connect an embedding provider to upgrade ReAtrium Knowledge Base RAG to dense vector + lexical hybrid search, and configure fallback cost estimation for WP 7+ AI Client calls.', 'ai-governance-suite' ); ?>
				</p>
				<form method="post">
					<?php wp_nonce_field( 'aigis_agents_nonce' ); ?>
					<input type="hidden" name="aigis_agent_action" value="save_embeddings">
					<table class="form-table">
						<tr>
							<th><label for="embedding_provider"><?php esc_html_e( 'Embedding Provider', 'ai-governance-suite' ); ?></label></th>
							<td>
								<select id="embedding_provider" name="embedding_provider">
									<option value="" <?php selected( $embed_provider, '' ); ?>><?php esc_html_e( 'Disabled (Lexical fallback)', 'ai-governance-suite' ); ?></option>
									<option value="openai" <?php selected( $embed_provider, 'openai' ); ?>><?php esc_html_e( 'OpenAI (/v1/embeddings)', 'ai-governance-suite' ); ?></option>
									<option value="ollama" <?php selected( $embed_provider, 'ollama' ); ?>><?php esc_html_e( 'Local Ollama (/api/embeddings)', 'ai-governance-suite' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="embedding_model"><?php esc_html_e( 'Embedding Model', 'ai-governance-suite' ); ?></label></th>
							<td><input type="text" id="embedding_model" name="embedding_model" class="regular-text" value="<?php echo esc_attr( $embed_model ); ?>" placeholder="text-embedding-3-small or nomic-embed-text"></td>
						</tr>
						<tr>
							<th><label for="embedding_endpoint"><?php esc_html_e( 'Custom Endpoint URL', 'ai-governance-suite' ); ?></label></th>
							<td><input type="url" id="embedding_endpoint" name="embedding_endpoint" class="regular-text" value="<?php echo esc_attr( $embed_endpoint ); ?>" placeholder="Optional override (e.g. http://127.0.0.1:11434/api/embeddings)"></td>
						</tr>
						<tr>
							<th><label for="embedding_api_key"><?php esc_html_e( 'API Key (OpenAI)', 'ai-governance-suite' ); ?></label></th>
							<td>
								<input type="password" id="embedding_api_key" name="embedding_api_key" class="regular-text" value="" placeholder="<?php echo $has_embed_key ? esc_attr__( '•••••••• (saved — leave blank to keep)', 'ai-governance-suite' ) : 'sk-...'; ?>">
							</td>
						</tr>
						<tr>
							<th><label for="blended_cost_per_1k"><?php esc_html_e( 'Fallback Cost / 1k Tokens (USD)', 'ai-governance-suite' ); ?></label></th>
							<td>
								<input type="number" step="0.0001" min="0" id="blended_cost_per_1k" name="blended_cost_per_1k" class="small-text" value="<?php echo esc_attr( $blended_cost ); ?>">
								<p class="description"><?php esc_html_e( 'Used to estimate spend for WP 7+ AI Client calls when exact token pricing is unavailable.', 'ai-governance-suite' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save Hub Settings', 'ai-governance-suite' ) ); ?>
				</form>
			</div>
		</div>
	<?php endif; ?>
</div>
