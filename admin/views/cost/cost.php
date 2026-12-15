<?php
/**
 * Cost & Budgets view.
 *
 * Variables:
 *   $budgets          array
 *   $subscriptions    array
 *   $mtd_variable     float
 *   $mtd_fixed        float
 *   $mtd_total        float
 *   $active_sub_count int
 *   $total_seats      int
 *   $errors           array
 *   $notices          array
 *
 * @package AI_Governance_Suite
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$base_url   = admin_url( 'admin.php?page=aigis-cost' );
$can_manage = current_user_can( AIGIS_Capabilities::MANAGE_BUDGETS );
?>
<div class="wrap aigis-wrap">
	<h1><?php esc_html_e( 'Cost, Subscriptions & Budgets', 'ai-governance-suite' ); ?></h1>

	<?php if ( ! empty( $errors ) ) : ?>
		<div class="notice notice-error is-dismissible">
			<ul><?php foreach ( $errors as $e ) echo '<li>' . esc_html( $e ) . '</li>'; ?></ul>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $notices ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<?php foreach ( $notices as $n ) echo '<p>' . esc_html( $n ) . '</p>'; ?>
		</div>
	<?php endif; ?>

	<!-- Monthly Spend Summary KPIs -->
	<div class="aigis-kpi-grid">
		<div class="aigis-kpi-card">
			<div class="aigis-kpi-label"><?php esc_html_e( 'MTD Variable API Spend', 'ai-governance-suite' ); ?></div>
			<div class="aigis-kpi-value">$<?php echo esc_html( number_format( (float) ( $mtd_variable ?? 0 ), 2 ) ); ?></div>
		</div>
		<div class="aigis-kpi-card">
			<div class="aigis-kpi-label">
				<?php
				printf(
					/* translators: 1: active subscriptions, 2: total seats */
					esc_html__( 'Fixed Subscriptions (%1$d active, %2$d seats)', 'ai-governance-suite' ),
					(int) ( $active_sub_count ?? 0 ),
					(int) ( $total_seats ?? 0 )
				);
				?>
			</div>
			<div class="aigis-kpi-value">$<?php echo esc_html( number_format( (float) ( $mtd_fixed ?? 0 ), 2 ) ); ?></div>
		</div>
		<div class="aigis-kpi-card aigis-kpi-success">
			<div class="aigis-kpi-label"><?php esc_html_e( 'Total Monthly AI Cost', 'ai-governance-suite' ); ?></div>
			<div class="aigis-kpi-value">$<?php echo esc_html( number_format( (float) ( $mtd_total ?? 0 ), 2 ) ); ?></div>
		</div>
	</div>

	<div class="aigis-row">
		<!-- Active Budgets -->
		<div class="aigis-col-2">
			<div class="aigis-card">
				<div class="aigis-card-header">
					<h3><?php esc_html_e( 'Active Budgets (API + Fixed Subscriptions)', 'ai-governance-suite' ); ?></h3>
				</div>

				<?php if ( empty( $budgets ) ) : ?>
					<p><?php esc_html_e( 'No budgets configured yet.', 'ai-governance-suite' ); ?></p>
				<?php else : ?>
				<div class="aigis-table-wrap">
					<table class="aigis-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Label', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Scope', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Period', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Limit', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Spent', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Utilisation', 'ai-governance-suite' ); ?></th>
								<?php if ( $can_manage ) : ?>
									<th><?php esc_html_e( 'Actions', 'ai-governance-suite' ); ?></th>
								<?php endif; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $budgets as $b ) :
								$pct        = min( 100, (float) ( $b['pct_used'] ?? 0 ) );
								$bar_class  = $pct >= 100 ? 'aigis-danger' : ( $pct >= 80 ? 'aigis-warn' : '' );
								$edit_url   = add_query_arg( [ 'budget_action' => 'edit', 'budget_id' => $b['id'] ], $base_url );
								$delete_url = wp_nonce_url( add_query_arg( [ 'budget_action' => 'delete', 'budget_id' => $b['id'] ], $base_url ), 'aigis_delete_budget_' . $b['id'] );
								?>
							<tr>
								<td><?php echo esc_html( $b['label'] ); ?></td>
								<td>
									<?php echo esc_html( ucfirst( $b['scope_type'] ) ); ?>
									<?php if ( ! empty( $b['scope_value'] ) ) echo ': ' . esc_html( $b['scope_value'] ); ?>
								</td>
								<td><?php echo esc_html( ucfirst( $b['period_type'] ) ); ?></td>
								<td>$<?php echo esc_html( number_format( (float) $b['budget_usd'], 2 ) ); ?></td>
								<td>
									<strong>$<?php echo esc_html( number_format( (float) ( $b['actual_spend'] ?? 0 ), 2 ) ); ?></strong>
									<div style="font-size:.75rem;opacity:.8;">
										<?php
										printf(
											/* translators: 1: API spend, 2: fixed spend */
											esc_html__( 'API $%1$s + Subs $%2$s', 'ai-governance-suite' ),
											number_format( (float) ( $b['var_spend'] ?? 0 ), 2 ),
											number_format( (float) ( $b['fixed_spend'] ?? 0 ), 2 )
										);
										?>
									</div>
								</td>
								<td style="min-width:100px;">
									<div class="aigis-progress">
										<div class="aigis-progress-bar <?php echo esc_attr( $bar_class ); ?>"
											style="width:<?php echo esc_attr( (string) $pct ); ?>%"></div>
									</div>
									<span style="font-size:.8125rem"><?php echo esc_html( number_format( $pct, 1 ) ); ?>%</span>
								</td>
								<?php if ( $can_manage ) : ?>
									<td class="column-actions">
										<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small"><?php esc_html_e( 'Edit', 'ai-governance-suite' ); ?></a>
										<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-small aigis-confirm-delete"><?php esc_html_e( 'Delete', 'ai-governance-suite' ); ?></a>
									</td>
								<?php endif; ?>
							</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php endif; ?>
			</div>
		</div>

		<!-- Add / edit budget form -->
		<?php if ( $can_manage ) : ?>
		<div class="aigis-col">
			<div class="aigis-card">
				<h3>
					<?php echo 'edit' === ( $budget_action ?? '' )
						? esc_html__( 'Edit Budget', 'ai-governance-suite' )
						: esc_html__( 'Add Budget', 'ai-governance-suite' ); ?>
				</h3>
				<?php
				$edit_id   = 'edit' === ( $budget_action ?? '' ) ? absint( $_GET['budget_id'] ?? 0 ) : 0;
				$edit_data = [];
				if ( $edit_id ) {
					$db        = new AIGIS_DB_Cost();
					$edit_data = (array) ( $db->get( $edit_id ) ?: [] );
				}
				$f = fn( $k ) => $edit_data[ $k ] ?? '';
				?>
				<form method="post" action="<?php echo esc_url( $base_url ); ?>">
					<?php wp_nonce_field( 'aigis_save_budget', 'aigis_budget_nonce' ); ?>
					<input type="hidden" name="budget_action" value="<?php echo esc_attr( $edit_id ? 'update' : 'create' ); ?>">
					<?php if ( $edit_id ) : ?>
						<input type="hidden" name="budget_id" value="<?php echo esc_attr( (string) $edit_id ); ?>">
					<?php endif; ?>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="budget_label"><?php esc_html_e( 'Label *', 'ai-governance-suite' ); ?></label></th>
							<td><input type="text" id="budget_label" name="label" class="regular-text" required value="<?php echo esc_attr( $f( 'label' ) ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="budget_scope"><?php esc_html_e( 'Scope', 'ai-governance-suite' ); ?></label></th>
							<td>
								<select id="budget_scope" name="scope">
									<option value="global"     <?php selected( $f( 'scope_type' ), 'global' ); ?>><?php esc_html_e( 'Global', 'ai-governance-suite' ); ?></option>
									<option value="department" <?php selected( $f( 'scope_type' ), 'department' ); ?>><?php esc_html_e( 'Department', 'ai-governance-suite' ); ?></option>
									<option value="project"    <?php selected( $f( 'scope_type' ), 'project' ); ?>><?php esc_html_e( 'Project', 'ai-governance-suite' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="budget_scope_value"><?php esc_html_e( 'Scope Value', 'ai-governance-suite' ); ?></label></th>
							<td>
								<input type="text" id="budget_scope_value" name="scope_value" class="regular-text"
									value="<?php echo esc_attr( $f( 'scope_value' ) ); ?>"
									placeholder="<?php esc_attr_e( 'dept name or project tag', 'ai-governance-suite' ); ?>">
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="budget_period"><?php esc_html_e( 'Period', 'ai-governance-suite' ); ?></label></th>
							<td>
								<select id="budget_period" name="period">
									<option value="monthly" <?php selected( $f( 'period_type' ), 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'ai-governance-suite' ); ?></option>
									<option value="custom"  <?php selected( $f( 'period_type' ), 'custom' ); ?>><?php esc_html_e( 'Custom', 'ai-governance-suite' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="budget_limit"><?php esc_html_e( 'Limit (USD) *', 'ai-governance-suite' ); ?></label></th>
							<td><input type="number" id="budget_limit" name="budget_usd" step="0.01" min="0" class="small-text" required value="<?php echo esc_attr( $f( 'budget_usd' ) ); ?>"></td>
						</tr>
					</table>

					<?php submit_button( $edit_id ? __( 'Update Budget', 'ai-governance-suite' ) : __( 'Add Budget', 'ai-governance-suite' ) ); ?>
					<?php if ( $edit_id ) : ?>
						<a href="<?php echo esc_url( $base_url ); ?>" class="button"><?php esc_html_e( 'Cancel', 'ai-governance-suite' ); ?></a>
					<?php endif; ?>
				</form>
			</div>
		</div>
		<?php endif; ?>
	</div>

	<!-- Fixed AI Subscriptions & Seat Licenses -->
	<div class="aigis-row">
		<div class="aigis-col-2">
			<div class="aigis-card">
				<div class="aigis-card-header">
					<h3><?php esc_html_e( 'Fixed AI Subscriptions & Seat Licenses', 'ai-governance-suite' ); ?></h3>
				</div>
				<p style="margin-top:0;">
					<?php esc_html_e( 'Track seat-based SaaS plans (ChatGPT Team, Claude Team, Copilot), flat monthly tools, or amortized local GPU/server costs. Active subscriptions roll automatically into matching monthly budgets.', 'ai-governance-suite' ); ?>
				</p>

				<?php if ( empty( $subscriptions ) ) : ?>
					<p><?php esc_html_e( 'No fixed AI subscriptions added yet.', 'ai-governance-suite' ); ?></p>
				<?php else : ?>
				<div class="aigis-table-wrap">
					<table class="aigis-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Subscription', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Model', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Scope', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Monthly Cost', 'ai-governance-suite' ); ?></th>
								<th><?php esc_html_e( 'Status', 'ai-governance-suite' ); ?></th>
								<?php if ( $can_manage ) : ?>
									<th><?php esc_html_e( 'Actions', 'ai-governance-suite' ); ?></th>
								<?php endif; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $subscriptions as $s ) :
								$sub_edit_url = add_query_arg( [ 'sub_action' => 'edit', 'sub_id' => $s['id'] ], $base_url );
								$sub_del_url  = wp_nonce_url( add_query_arg( [ 'sub_action' => 'delete', 'sub_id' => $s['id'] ], $base_url ), 'aigis_delete_sub_' . $s['id'] );
								$model_label  = $s['billing_model'] === 'seat'
									? sprintf( '%d × $%s', (int) $s['seat_count'], number_format( (float) $s['unit_cost_usd'], 2 ) )
									: ( $s['billing_model'] === 'local_amortized' ? __( 'Local / GPU', 'ai-governance-suite' ) : __( 'Flat monthly', 'ai-governance-suite' ) );
								$badge_class  = $s['status'] === 'active' ? 'aigis-badge-active' : ( $s['status'] === 'paused' ? 'aigis-badge-warn' : 'aigis-badge-inactive' );
								?>
							<tr>
								<td>
									<strong><?php echo esc_html( $s['name'] ); ?></strong>
									<?php if ( ! empty( $s['vendor'] ) ) : ?>
										<div style="font-size:.75rem;opacity:.8;"><?php echo esc_html( $s['vendor'] ); ?></div>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $model_label ); ?></td>
								<td>
									<?php
									$scope_parts = array_filter( [ $s['department'] ?? '', $s['project_tag'] ?? '' ] );
									echo esc_html( ! empty( $scope_parts ) ? implode( ' / ', $scope_parts ) : __( 'Global', 'ai-governance-suite' ) );
									?>
								</td>
								<td><strong>$<?php echo esc_html( number_format( (float) $s['monthly_cost_usd'], 2 ) ); ?></strong></td>
								<td><span class="aigis-badge <?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( ucfirst( (string) $s['status'] ) ); ?></span></td>
								<?php if ( $can_manage ) : ?>
									<td class="column-actions">
										<a href="<?php echo esc_url( $sub_edit_url ); ?>" class="button button-small"><?php esc_html_e( 'Edit', 'ai-governance-suite' ); ?></a>
										<a href="<?php echo esc_url( $sub_del_url ); ?>" class="button button-small aigis-confirm-delete"><?php esc_html_e( 'Delete', 'ai-governance-suite' ); ?></a>
									</td>
								<?php endif; ?>
							</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( $can_manage ) : ?>
		<div class="aigis-col">
			<div class="aigis-card">
				<h3>
					<?php echo 'edit' === ( $sub_action ?? '' )
						? esc_html__( 'Edit Subscription', 'ai-governance-suite' )
						: esc_html__( 'Add AI Subscription', 'ai-governance-suite' ); ?>
				</h3>
				<?php
				$sub_edit_id   = 'edit' === ( $sub_action ?? '' ) ? absint( $_GET['sub_id'] ?? 0 ) : 0;
				$sub_edit_data = [];
				if ( $sub_edit_id ) {
					$sub_edit_data = (array) ( ( new AIGIS_DB_Subscriptions() )->get( $sub_edit_id ) ?: [] );
				}
				$sf = fn( $k, $default = '' ) => $sub_edit_data[ $k ] ?? $default;
				?>
				<form method="post" action="<?php echo esc_url( $base_url ); ?>">
					<?php wp_nonce_field( 'aigis_save_subscription', 'aigis_subscription_nonce' ); ?>
					<?php if ( $sub_edit_id ) : ?>
						<input type="hidden" name="sub_id" value="<?php echo esc_attr( (string) $sub_edit_id ); ?>">
					<?php endif; ?>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="sub_name"><?php esc_html_e( 'Plan Name *', 'ai-governance-suite' ); ?></label></th>
							<td><input type="text" id="sub_name" name="sub_name" class="regular-text" required placeholder="<?php esc_attr_e( 'e.g. ChatGPT Team', 'ai-governance-suite' ); ?>" value="<?php echo esc_attr( $sf( 'name' ) ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="sub_vendor"><?php esc_html_e( 'Vendor', 'ai-governance-suite' ); ?></label></th>
							<td><input type="text" id="sub_vendor" name="sub_vendor" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. OpenAI, Anthropic, Local', 'ai-governance-suite' ); ?>" value="<?php echo esc_attr( $sf( 'vendor' ) ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="billing_model"><?php esc_html_e( 'Billing Model', 'ai-governance-suite' ); ?></label></th>
							<td>
								<select id="billing_model" name="billing_model">
									<option value="seat"            <?php selected( $sf( 'billing_model', 'seat' ), 'seat' ); ?>><?php esc_html_e( 'Per-seat monthly', 'ai-governance-suite' ); ?></option>
									<option value="flat"            <?php selected( $sf( 'billing_model' ), 'flat' ); ?>><?php esc_html_e( 'Flat monthly fee', 'ai-governance-suite' ); ?></option>
									<option value="local_amortized" <?php selected( $sf( 'billing_model' ), 'local_amortized' ); ?>><?php esc_html_e( 'Local / GPU amortized', 'ai-governance-suite' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="seat_count"><?php esc_html_e( 'Seats', 'ai-governance-suite' ); ?></label></th>
							<td><input type="number" id="seat_count" name="seat_count" min="1" step="1" class="small-text" value="<?php echo esc_attr( (string) $sf( 'seat_count', 1 ) ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="unit_cost_usd"><?php esc_html_e( 'Price / Unit (USD) *', 'ai-governance-suite' ); ?></label></th>
							<td><input type="number" id="unit_cost_usd" name="unit_cost_usd" step="0.01" min="0" class="small-text" required value="<?php echo esc_attr( (string) $sf( 'unit_cost_usd', '' ) ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="sub_department"><?php esc_html_e( 'Department', 'ai-governance-suite' ); ?></label></th>
							<td><input type="text" id="sub_department" name="sub_department" class="regular-text" placeholder="<?php esc_attr_e( 'Optional (e.g. Engineering)', 'ai-governance-suite' ); ?>" value="<?php echo esc_attr( $sf( 'department' ) ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="sub_project_tag"><?php esc_html_e( 'Project / Module', 'ai-governance-suite' ); ?></label></th>
							<td><input type="text" id="sub_project_tag" name="sub_project_tag" class="regular-text" placeholder="<?php esc_attr_e( 'Optional project tag', 'ai-governance-suite' ); ?>" value="<?php echo esc_attr( $sf( 'project_tag' ) ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="sub_status"><?php esc_html_e( 'Status', 'ai-governance-suite' ); ?></label></th>
							<td>
								<select id="sub_status" name="sub_status">
									<option value="active"   <?php selected( $sf( 'status', 'active' ), 'active' ); ?>><?php esc_html_e( 'Active', 'ai-governance-suite' ); ?></option>
									<option value="paused"   <?php selected( $sf( 'status' ), 'paused' ); ?>><?php esc_html_e( 'Paused', 'ai-governance-suite' ); ?></option>
									<option value="canceled" <?php selected( $sf( 'status' ), 'canceled' ); ?>><?php esc_html_e( 'Canceled', 'ai-governance-suite' ); ?></option>
								</select>
							</td>
						</tr>
					</table>

					<?php submit_button( $sub_edit_id ? __( 'Update Subscription', 'ai-governance-suite' ) : __( 'Add Subscription', 'ai-governance-suite' ) ); ?>
					<?php if ( $sub_edit_id ) : ?>
						<a href="<?php echo esc_url( $base_url ); ?>" class="button"><?php esc_html_e( 'Cancel', 'ai-governance-suite' ); ?></a>
					<?php endif; ?>
				</form>
			</div>
		</div>
		<?php endif; ?>
	</div>

	<!-- Import External Usage / Billing CSV -->
	<?php if ( $can_manage ) : ?>
	<div class="aigis-card">
		<h3><?php esc_html_e( 'Import External Usage & Billing CSV', 'ai-governance-suite' ); ?></h3>
		<p>
			<?php esc_html_e( 'Import token usage and cost exports from OpenAI, Anthropic, LiteLLM, or external AI harnesses directly into AIGIS analytics and budgets. Files are parsed in memory (never stored in uploads), capped at 2 MB / 5,000 rows, and deduplicated automatically.', 'ai-governance-suite' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( $base_url ); ?>" enctype="multipart/form-data">
			<?php wp_nonce_field( 'aigis_import_usage_csv', 'aigis_csv_import_nonce' ); ?>
			<div class="aigis-filter-bar">
				<label>
					<?php esc_html_e( 'CSV File (.csv)', 'ai-governance-suite' ); ?>
					<input type="file" name="aigis_usage_csv" accept=".csv,text/csv" required>
				</label>
				<label>
					<?php esc_html_e( 'Default Department', 'ai-governance-suite' ); ?>
					<input type="text" name="import_department" placeholder="<?php esc_attr_e( 'e.g. Engineering', 'ai-governance-suite' ); ?>">
				</label>
				<label>
					<?php esc_html_e( 'Default Project Tag', 'ai-governance-suite' ); ?>
					<input type="text" name="import_project_tag" value="csv-import">
				</label>
				<label style="flex-direction:row;align-items:center;gap:6px;padding-bottom:6px;">
					<input type="checkbox" name="skip_duplicates" value="1" checked>
					<span><?php esc_html_e( 'Skip duplicate rows', 'ai-governance-suite' ); ?></span>
				</label>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Import CSV', 'ai-governance-suite' ); ?></button>
			</div>
			<p class="description">
				<?php esc_html_e( 'Recognized headers: date / timestamp, agent_id / model, department / workspace, project_tag / project, input_tokens / prompt_tokens, output_tokens / completion_tokens, total_tokens, cost_usd / cost / amount. For automated live reporting, external tools can also POST JSON (single or batched) to /wp-json/ai-governance/v1/log with X-AIGIS-API-Key.', 'ai-governance-suite' ); ?>
			</p>
		</form>
	</div>
	<?php endif; ?>

	<!-- Cost & budget charts -->
	<div class="aigis-row">
		<div class="aigis-col-2">
			<div class="aigis-card">
				<h3><?php esc_html_e( 'Daily Variable API Spend (30 Days)', 'ai-governance-suite' ); ?></h3>
				<div class="aigis-chart-wrap aigis-chart-sm">
					<canvas id="aigis-chart-cost-trend"></canvas>
				</div>
			</div>
		</div>
		<?php if ( ! empty( $budgets ) ) : ?>
		<div class="aigis-col">
			<div class="aigis-card">
				<h3><?php esc_html_e( 'Budget Utilisation', 'ai-governance-suite' ); ?></h3>
				<div class="aigis-chart-wrap aigis-chart-sm">
					<canvas id="aigis-chart-budget-utilisation"></canvas>
				</div>
			</div>
		</div>
		<?php endif; ?>
	</div>
</div>
