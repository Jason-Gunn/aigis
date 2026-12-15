<?php
/**
 * Admin page: Cost & Budgets, Fixed AI Subscriptions, and Usage/Billing CSV Import.
 *
 * @package AI_Governance_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIGIS_Page_Cost {

	private const MAX_CSV_BYTES = 2097152; // 2 MB
	private const MAX_CSV_ROWS  = 5000;

	private AIGIS_DB_Cost $db_cost;
	private AIGIS_DB_Subscriptions $db_subs;

	public function __construct() {
		$this->db_cost = new AIGIS_DB_Cost();
		$this->db_subs = new AIGIS_DB_Subscriptions();
	}

	public function render(): void {
		if ( ! current_user_can( AIGIS_Capabilities::VIEW_COSTS ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ai-governance-suite' ) );
		}

		$errors  = [];
		$notices = [];

		if ( ! empty( $_POST['aigis_budget_nonce'] ) ) {
			$this->handle_save_budget();
		} elseif ( ! empty( $_POST['aigis_subscription_nonce'] ) ) {
			$this->handle_save_subscription();
		} elseif ( ! empty( $_POST['aigis_csv_import_nonce'] ) ) {
			$import_result = $this->handle_csv_import();
			if ( is_wp_error( $import_result ) ) {
				$errors[] = $import_result->get_error_message();
			} else {
				$notices[] = sprintf(
					/* translators: 1: imported rows, 2: skipped duplicates, 3: total USD imported */
					__( 'Imported %1$d usage row(s) (%2$d duplicate(s) skipped) totaling $%3$s.', 'ai-governance-suite' ),
					$import_result['imported'],
					$import_result['skipped'],
					number_format( $import_result['total_cost'], 4 )
				);
			}
		}

		$budget_action = sanitize_key( $_GET['budget_action'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'delete' === $budget_action && ! empty( $_GET['budget_id'] ) && current_user_can( AIGIS_Capabilities::MANAGE_BUDGETS ) ) {
			$this->handle_delete_budget();
		}

		$sub_action = sanitize_key( $_GET['sub_action'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'delete' === $sub_action && ! empty( $_GET['sub_id'] ) && current_user_can( AIGIS_Capabilities::MANAGE_BUDGETS ) ) {
			$this->handle_delete_subscription();
		}

		$budgets       = $this->db_cost->get_active_budgets();
		$subscriptions = $this->db_subs->get_all_rows();
		$db_usage      = new AIGIS_DB_Usage_Log();
		$mtd_variable  = $db_usage->get_mtd_cost();
		$mtd_fixed     = $this->db_subs->get_monthly_total( 'global' );
		$mtd_total     = round( $mtd_variable + $mtd_fixed, 2 );
		$cost_trend    = $db_usage->get_sessions_over_time( 30 );

		$active_sub_count = 0;
		$total_seats      = 0;
		foreach ( $subscriptions as $s ) {
			if ( ( $s['status'] ?? '' ) === 'active' ) {
				$active_sub_count++;
				if ( ( $s['billing_model'] ?? 'seat' ) === 'seat' ) {
					$total_seats += (int) ( $s['seat_count'] ?? 0 );
				}
			}
		}

		// Annotate each budget with combined variable + fixed actual spend.
		foreach ( $budgets as &$budget ) {
			$parts                  = $this->db_cost->get_spend_breakdown( $budget['scope_type'], $budget['scope_value'] ?? '', $budget['period_type'] );
			$budget['actual_spend'] = $parts['total'];
			$budget['var_spend']    = $parts['variable'];
			$budget['fixed_spend']  = $parts['fixed'];
			$budget['pct_used']     = $budget['budget_usd'] > 0
				? round( ( $budget['actual_spend'] / $budget['budget_usd'] ) * 100, 1 )
				: 0;
		}
		unset( $budget );

		$budget_labels    = [];
		$budget_used      = [];
		$budget_remaining = [];
		$budget_pct       = [];
		foreach ( $budgets as $b ) {
			$limit = (float) $b['budget_usd'];
			$spent = round( (float) $b['actual_spend'], 2 );
			$budget_labels[]    = (string) $b['label'];
			$budget_used[]      = $spent;
			$budget_remaining[] = round( max( 0.0, $limit - $spent ), 2 );
			$budget_pct[]       = (float) $b['pct_used'];
		}

		wp_add_inline_script(
			'aigis-charts',
			'var aigisChartData = ' . wp_json_encode( [
				'costTrend' => [
					'labels' => wp_list_pluck( $cost_trend, 'date' ),
					'actual' => array_map( 'floatval', wp_list_pluck( $cost_trend, 'cost_usd' ) ),
				],
				'budgetUtil' => [
					'labels'    => $budget_labels,
					'used'      => $budget_used,
					'remaining' => $budget_remaining,
					'pct'       => $budget_pct,
				],
			] ) . ';',
			'before'
		);

		include AIGIS_PLUGIN_DIR . 'admin/views/cost/cost.php';
	}

	// -----------------------------------------------------------------------
	// Budgets CRUD
	// -----------------------------------------------------------------------

	private function handle_save_budget(): void {
		if ( ! wp_verify_nonce( sanitize_key( $_POST['aigis_budget_nonce'] ), 'aigis_save_budget' ) ) {
			wp_die( esc_html__( 'Nonce verification failed.', 'ai-governance-suite' ) );
		}
		if ( ! current_user_can( AIGIS_Capabilities::MANAGE_BUDGETS ) ) {
			wp_die( esc_html__( 'Permission denied.', 'ai-governance-suite' ) );
		}

		$allowed_scope_types  = [ 'global', 'department', 'project' ];
		$allowed_period_types = [ 'monthly', 'custom' ];

		$period_type_raw = sanitize_key( wp_unslash( $_POST['period'] ?? '' ) );
		$scope_type_raw  = sanitize_key( wp_unslash( $_POST['scope'] ?? '' ) );

		$period_type  = in_array( $period_type_raw, $allowed_period_types, true ) ? $period_type_raw : 'monthly';
		$period_start = $period_type === 'custom'
			? current_time( 'Y-m-d' )
			: current_time( 'Y-m-01' );
		$period_end   = $period_type === 'custom'
			? gmdate( 'Y-m-d', strtotime( $period_start . ' +29 days' ) )
			: current_time( 'Y-m-t' );

		$data = [
			'label'         => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
			'scope_type'    => in_array( $scope_type_raw, $allowed_scope_types, true ) ? $scope_type_raw : 'global',
			'scope_value'   => sanitize_text_field( wp_unslash( $_POST['scope_value'] ?? '' ) ),
			'inventory_id'  => 0,
			'period_type'   => $period_type,
			'period_start'  => $period_start,
			'period_end'    => $period_end,
			'budget_usd'    => round( max( 0.0, (float) ( $_POST['budget_usd'] ?? 0 ) ), 2 ),
			'alert_pct_80'  => 1,
			'alert_pct_100' => 1,
			'created_by'    => get_current_user_id(),
		];

		$row_id = absint( $_POST['budget_id'] ?? 0 );

		if ( $row_id ) {
			$this->db_cost->update( $data, [ 'id' => $row_id ] );
		} else {
			$this->db_cost->insert( $data );
		}

		$this->finish_request( admin_url( 'admin.php?page=aigis-cost&saved=1' ) );
	}

	private function handle_delete_budget(): void {
		$id = absint( $_GET['budget_id'] ?? 0 );
		if ( ! current_user_can( AIGIS_Capabilities::MANAGE_BUDGETS ) ) {
			wp_die( esc_html__( 'Permission denied.', 'ai-governance-suite' ) );
		}
		if ( ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ?? '' ), 'aigis_delete_budget_' . $id ) ) {
			wp_die( esc_html__( 'Nonce verification failed.', 'ai-governance-suite' ) );
		}
		$this->db_cost->delete( [ 'id' => $id ] );
		$this->finish_request( admin_url( 'admin.php?page=aigis-cost&deleted=1' ) );
	}

	// -----------------------------------------------------------------------
	// Fixed Subscriptions / Seat Licenses CRUD
	// -----------------------------------------------------------------------

	private function handle_save_subscription(): void {
		if ( ! wp_verify_nonce( sanitize_key( $_POST['aigis_subscription_nonce'] ), 'aigis_save_subscription' ) ) {
			wp_die( esc_html__( 'Nonce verification failed.', 'ai-governance-suite' ) );
		}
		if ( ! current_user_can( AIGIS_Capabilities::MANAGE_BUDGETS ) ) {
			wp_die( esc_html__( 'Permission denied.', 'ai-governance-suite' ) );
		}

		$allowed_models   = [ 'seat', 'flat', 'local_amortized' ];
		$allowed_statuses = [ 'active', 'paused', 'canceled' ];

		$billing_model = sanitize_key( wp_unslash( $_POST['billing_model'] ?? 'seat' ) );
		if ( ! in_array( $billing_model, $allowed_models, true ) ) {
			$billing_model = 'seat';
		}

		$status = sanitize_key( wp_unslash( $_POST['sub_status'] ?? 'active' ) );
		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			$status = 'active';
		}

		$seat_count    = $billing_model === 'seat' ? max( 1, absint( $_POST['seat_count'] ?? 1 ) ) : 1;
		$unit_cost_usd = round( max( 0.0, (float) ( $_POST['unit_cost_usd'] ?? 0 ) ), 2 );
		$monthly_cost  = $billing_model === 'seat'
			? round( $seat_count * $unit_cost_usd, 2 )
			: $unit_cost_usd;

		$name = sanitize_text_field( wp_unslash( $_POST['sub_name'] ?? '' ) );
		if ( $name === '' ) {
			$this->finish_request( admin_url( 'admin.php?page=aigis-cost' ) );
			return;
		}

		$data = [
			'name'             => $name,
			'vendor'           => sanitize_text_field( wp_unslash( $_POST['sub_vendor'] ?? '' ) ),
			'billing_model'    => $billing_model,
			'seat_count'       => $seat_count,
			'unit_cost_usd'    => $unit_cost_usd,
			'monthly_cost_usd' => $monthly_cost,
			'department'       => sanitize_text_field( wp_unslash( $_POST['sub_department'] ?? '' ) ),
			'project_tag'      => sanitize_text_field( wp_unslash( $_POST['sub_project_tag'] ?? '' ) ),
			'inventory_id'     => 0,
			'status'           => $status,
			'notes'            => sanitize_textarea_field( wp_unslash( $_POST['sub_notes'] ?? '' ) ),
			'created_by'       => get_current_user_id(),
		];

		$sub_id = absint( $_POST['sub_id'] ?? 0 );
		if ( $sub_id ) {
			$this->db_subs->update( $data, [ 'id' => $sub_id ] );
		} else {
			$sub_id = (int) $this->db_subs->insert( $data );
		}

		( new AIGIS_DB_Audit() )->log(
			'subscription.saved',
			'subscription',
			(string) $sub_id,
			sprintf( 'Saved AI subscription "%s" ($%s/mo, %s).', $name, number_format( $monthly_cost, 2 ), $status )
		);

		$this->finish_request( admin_url( 'admin.php?page=aigis-cost&sub_saved=1' ) );
	}

	private function handle_delete_subscription(): void {
		$id = absint( $_GET['sub_id'] ?? 0 );
		if ( ! current_user_can( AIGIS_Capabilities::MANAGE_BUDGETS ) ) {
			wp_die( esc_html__( 'Permission denied.', 'ai-governance-suite' ) );
		}
		if ( ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ?? '' ), 'aigis_delete_sub_' . $id ) ) {
			wp_die( esc_html__( 'Nonce verification failed.', 'ai-governance-suite' ) );
		}
		$this->db_subs->delete( [ 'id' => $id ] );
		( new AIGIS_DB_Audit() )->log( 'subscription.deleted', 'subscription', (string) $id, 'Deleted AI subscription.' );
		$this->finish_request( admin_url( 'admin.php?page=aigis-cost&sub_deleted=1' ) );
	}

	// -----------------------------------------------------------------------
	// Secure CSV Usage & Billing Import
	// -----------------------------------------------------------------------

	/**
	 * Parse an uploaded CSV in-memory (never persisted to uploads/) and insert
	 * normalized usage rows into `aigis_usage_logs` with duplicate protection.
	 *
	 * Supports standard AIGIS CSVs as well as OpenAI, Anthropic, and LiteLLM exports.
	 *
	 * @return array{imported: int, skipped: int, total_cost: float}|\WP_Error
	 */
	private function handle_csv_import(): array|\WP_Error {
		if ( ! wp_verify_nonce( sanitize_key( $_POST['aigis_csv_import_nonce'] ), 'aigis_import_usage_csv' ) ) {
			return new \WP_Error( 'aigis_csv_nonce', __( 'Nonce verification failed.', 'ai-governance-suite' ) );
		}
		if ( ! current_user_can( AIGIS_Capabilities::MANAGE_BUDGETS ) ) {
			return new \WP_Error( 'aigis_csv_cap', __( 'Permission denied.', 'ai-governance-suite' ) );
		}

		if ( empty( $_FILES['aigis_usage_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['aigis_usage_csv']['tmp_name'] ) ) {
			return new \WP_Error( 'aigis_csv_missing', __( 'Please choose a CSV file to import.', 'ai-governance-suite' ) );
		}

		$file = $_FILES['aigis_usage_csv'];
		if ( ! empty( $file['error'] ) && (int) $file['error'] !== UPLOAD_ERR_OK ) {
			return new \WP_Error( 'aigis_csv_upload_err', __( 'File upload failed. Please try again.', 'ai-governance-suite' ) );
		}

		$size = (int) ( $file['size'] ?? 0 );
		if ( $size <= 0 || $size > self::MAX_CSV_BYTES ) {
			return new \WP_Error( 'aigis_csv_size', __( 'CSV file must be between 1 byte and 2 MB.', 'ai-governance-suite' ) );
		}

		$filename = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
		if ( ! str_ends_with( strtolower( $filename ), '.csv' ) ) {
			return new \WP_Error( 'aigis_csv_ext', __( 'Only .csv files are accepted.', 'ai-governance-suite' ) );
		}

		$handle = fopen( $file['tmp_name'], 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return new \WP_Error( 'aigis_csv_open', __( 'Could not read uploaded CSV file.', 'ai-governance-suite' ) );
		}

		$raw_headers = fgetcsv( $handle, 0, ',', '"', '' );
		if ( ! is_array( $raw_headers ) || empty( $raw_headers ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new \WP_Error( 'aigis_csv_headers', __( 'CSV file is empty or missing a header row.', 'ai-governance-suite' ) );
		}

		// Normalize header names (strip UTF-8 BOM, lowercase, trim).
		$headers = array_map(
			static function ( $h ): string {
				$h = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h );
				return strtolower( trim( (string) $h ) );
			},
			$raw_headers
		);

		$default_dept    = sanitize_text_field( wp_unslash( $_POST['import_department'] ?? '' ) );
		$default_project = sanitize_text_field( wp_unslash( $_POST['import_project_tag'] ?? 'csv-import' ) );
		$skip_duplicates = ! empty( $_POST['skip_duplicates'] );
		$blended_rate    = max( 0.0, (float) get_option( 'aigis_blended_cost_per_1k_tokens', 0.005 ) );

		global $wpdb;
		$usage_table = $wpdb->prefix . 'aigis_usage_logs';
		$db_usage    = new AIGIS_DB_Usage_Log();

		$imported   = 0;
		$skipped    = 0;
		$total_cost = 0.0;
		$row_num    = 0;

		while ( ( $cols = fgetcsv( $handle, 0, ',', '"', '' ) ) !== false ) {
			$row_num++;
			if ( $row_num > self::MAX_CSV_ROWS ) {
				break;
			}
			if ( ! is_array( $cols ) || count( array_filter( $cols, static fn( $v ) => trim( (string) $v ) !== '' ) ) === 0 ) {
				continue;
			}

			$map = [];
			foreach ( $headers as $i => $key ) {
				if ( $key !== '' ) {
					$map[ $key ] = trim( (string) ( $cols[ $i ] ?? '' ) );
				}
			}

			$date_raw   = $this->first_col( $map, [ 'logged_at', 'date', 'timestamp', 'start_time', 'day', 'usage_date' ] );
			$agent_raw  = $this->first_col( $map, [ 'agent_id', 'agent', 'model', 'model_name', 'snapshot_id', 'line_item' ] );
			$dept_raw   = $this->first_col( $map, [ 'department', 'workspace', 'team', 'organization' ] );
			$proj_raw   = $this->first_col( $map, [ 'project_tag', 'project', 'module', 'api_key_name', 'source' ] );
			$in_raw     = $this->first_col( $map, [ 'input_tokens', 'prompt_tokens', 'n_context_tokens_total', 'input_token_count' ] );
			$out_raw    = $this->first_col( $map, [ 'output_tokens', 'completion_tokens', 'n_generated_tokens_total', 'output_token_count' ] );
			$total_raw  = $this->first_col( $map, [ 'total_tokens', 'tokens' ] );
			$cost_raw   = $this->first_col( $map, [ 'cost_usd', 'cost', 'amount', 'amount_usd', 'total_cost', 'spend' ] );
			$lat_raw    = $this->first_col( $map, [ 'latency_ms', 'latency' ] );

			$input_tokens  = max( 0, (int) preg_replace( '/[^0-9]/', '', $in_raw ) );
			$output_tokens = max( 0, (int) preg_replace( '/[^0-9]/', '', $out_raw ) );
			if ( $input_tokens === 0 && $output_tokens === 0 && $total_raw !== '' ) {
				$input_tokens = max( 0, (int) preg_replace( '/[^0-9]/', '', $total_raw ) );
			}

			$cost_clean = preg_replace( '/[^0-9.\-]/', '', $cost_raw );
			if ( $cost_clean !== '' && is_numeric( $cost_clean ) ) {
				$cost_usd = round( max( 0.0, (float) $cost_clean ), 6 );
			} elseif ( ( $input_tokens + $output_tokens ) > 0 ) {
				$cost_usd = round( ( ( $input_tokens + $output_tokens ) / 1000 ) * $blended_rate, 6 );
			} else {
				$cost_usd = 0.0;
			}

			// Skip rows that have neither tokens nor cost.
			if ( $input_tokens === 0 && $output_tokens === 0 && $cost_usd <= 0.0 ) {
				continue;
			}

			$logged_at = current_time( 'mysql', true );
			if ( $date_raw !== '' ) {
				$ts = is_numeric( $date_raw ) ? (int) $date_raw : strtotime( $date_raw );
				if ( $ts !== false && $ts > 0 ) {
					$logged_at = gmdate( 'Y-m-d H:i:s', $ts );
				}
			}

			$agent_id    = $this->sanitize_csv_label( $agent_raw !== '' ? $agent_raw : 'external-import' );
			$department  = $this->sanitize_csv_label( $dept_raw !== '' ? $dept_raw : $default_dept );
			$project_tag = $this->sanitize_csv_label( $proj_raw !== '' ? $proj_raw : $default_project );
			$latency_ms  = max( 0, (int) preg_replace( '/[^0-9]/', '', $lat_raw ) );

			$row_hash = hash(
				'sha256',
				implode( '|', [ 'csv_import', $logged_at, $agent_id, $department, $project_tag, $input_tokens, $output_tokens, number_format( $cost_usd, 6, '.', '' ) ] )
			);

			if ( $skip_duplicates ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$exists = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT id FROM `{$usage_table}` WHERE input_hash = %s LIMIT 1", $row_hash )
				);
				if ( $exists > 0 ) {
					$skipped++;
					continue;
				}
			}

			$inserted_id = $db_usage->insert( [
				'agent_id'       => substr( $agent_id, 0, 255 ),
				'inventory_id'   => 0,
				'user_id'        => get_current_user_id(),
				'prompt_post_id' => 0,
				'session_id'     => 'csv-import',
				'department'     => substr( $department, 0, 255 ),
				'project_tag'    => substr( $project_tag, 0, 255 ),
				'input_hash'     => $row_hash,
				'input_tokens'   => $input_tokens,
				'output_tokens'  => $output_tokens,
				'latency_ms'     => $latency_ms,
				'cost_usd'       => $cost_usd,
				'status'         => 'success',
				'error_code'     => '',
				'logged_at'      => $logged_at,
			] );

			if ( $inserted_id ) {
				$imported++;
				$total_cost += $cost_usd;
			}
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		( new AIGIS_DB_Audit() )->log(
			'usage.csv_imported',
			'cost',
			'0',
			sprintf( 'Imported %d usage row(s) (%d skipped, $%s) from CSV "%s".', $imported, $skipped, number_format( $total_cost, 4 ), $filename )
		);

		return [
			'imported'   => $imported,
			'skipped'    => $skipped,
			'total_cost' => round( $total_cost, 4 ),
		];
	}

	/**
	 * Return the first non-empty matching column value from a normalized CSV row.
	 *
	 * @param array<string, string> $map  Row keyed by lowercase header name.
	 * @param string[]              $keys Candidate header names.
	 */
	private function first_col( array $map, array $keys ): string {
		foreach ( $keys as $k ) {
			if ( isset( $map[ $k ] ) && $map[ $k ] !== '' ) {
				return $map[ $k ];
			}
		}
		return '';
	}

	/**
	 * Sanitize CSV text labels and neutralize spreadsheet formula prefixes (=, +, -, @).
	 */
	private function sanitize_csv_label( string $value ): string {
		$value = sanitize_text_field( $value );
		return ltrim( $value, "=+-@\t\r\n" );
	}

	private function finish_request( string $redirect_url ): void {
		if ( ! headers_sent() ) {
			wp_safe_redirect( $redirect_url );
			exit;
		}
	}
}
