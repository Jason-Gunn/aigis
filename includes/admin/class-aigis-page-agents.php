<?php
/**
 * Admin page controller for the Agent Registry (SMB Agent 365 Control Plane).
 *
 * Supports creating, editing, pausing/revoking agents, manually syncing
 * ReAtrium agents, and configuring the optional Embedding Hub for RAG.
 *
 * @package AI_Governance_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIGIS_Page_Agents {

	public function render(): void {
		if ( ! current_user_can( AIGIS_Capabilities::VIEW_AI_INVENTORY ) ) {
			wp_die( esc_html__( 'You do not have permission to view registered agents.', 'ai-governance-suite' ) );
		}

		$db_agents = new AIGIS_DB_Agents();
		$db_audit  = new AIGIS_DB_Audit();
		$message   = '';
		$error     = '';

		// Handle create / edit / status / sync / embedding hub actions.
		if ( isset( $_POST['aigis_agent_action'] ) && check_admin_referer( 'aigis_agents_nonce' ) ) {
			if ( ! current_user_can( AIGIS_Capabilities::MANAGE_AI_INVENTORY ) ) {
				wp_die( esc_html__( 'You do not have permission to manage agents.', 'ai-governance-suite' ) );
			}

			$action = sanitize_key( wp_unslash( $_POST['aigis_agent_action'] ) );

			if ( $action === 'create' ) {
				$name = sanitize_text_field( wp_unslash( $_POST['agent_name'] ?? '' ) );
				$slug = sanitize_key( wp_unslash( $_POST['agent_slug'] ?? '' ) );
				if ( $slug === '' && $name !== '' ) {
					$slug = sanitize_key( str_replace( ' ', '-', strtolower( $name ) ) );
				}

				if ( $name === '' || $slug === '' ) {
					$error = __( 'Agent name and slug are required.', 'ai-governance-suite' );
				} elseif ( $db_agents->get_by_slug( $slug ) ) {
					$error = __( 'An agent with that slug already exists.', 'ai-governance-suite' );
				} else {
					$allowed_raw = sanitize_textarea_field( wp_unslash( $_POST['allowed_abilities'] ?? 'reatrium/*' ) );
					$blocked_raw = sanitize_textarea_field( wp_unslash( $_POST['blocked_abilities'] ?? '' ) );
					$allowed     = array_values( array_filter( array_map( 'trim', explode( ',', $allowed_raw ) ) ) );
					$blocked     = array_values( array_filter( array_map( 'trim', explode( ',', $blocked_raw ) ) ) );
					$zone        = in_array( $_POST['agent_zone'] ?? 'intranet', [ 'intranet', 'public', 'hybrid' ], true )
						? sanitize_key( wp_unslash( $_POST['agent_zone'] ) )
						: 'intranet';

					$id = $db_agents->insert( [
						'slug'               => $slug,
						'name'               => $name,
						'description'        => sanitize_textarea_field( wp_unslash( $_POST['agent_description'] ?? '' ) ),
						'agent_type'         => sanitize_key( wp_unslash( $_POST['agent_type'] ?? 'internal' ) ),
						'zone'               => $zone,
						'source_module'      => 'manual',
						'owner_user_id'      => absint( $_POST['owner_user_id'] ?? get_current_user_id() ),
						'allowed_abilities'  => wp_json_encode( $allowed ),
						'blocked_abilities'  => wp_json_encode( $blocked ),
						'budget_monthly_usd' => (float) ( $_POST['budget_monthly_usd'] ?? 25.00 ),
						'pii_policy'         => sanitize_key( wp_unslash( $_POST['pii_policy'] ?? 'redact' ) ),
						'status'             => 'active',
					] );

					if ( $id ) {
						$db_audit->log( 'agent_registered', 'agent', $slug, sprintf( 'Registered agent "%s".', $name ) );
						$message = __( 'Agent registered.', 'ai-governance-suite' );
					}
				}
			} elseif ( $action === 'update' ) {
				$agent_id = absint( $_POST['agent_id'] ?? 0 );
				if ( $agent_id > 0 ) {
					$allowed_raw = sanitize_textarea_field( wp_unslash( $_POST['allowed_abilities'] ?? '' ) );
					$blocked_raw = sanitize_textarea_field( wp_unslash( $_POST['blocked_abilities'] ?? '' ) );
					$allowed     = array_values( array_filter( array_map( 'trim', explode( ',', $allowed_raw ) ) ) );
					$blocked     = array_values( array_filter( array_map( 'trim', explode( ',', $blocked_raw ) ) ) );
					$zone        = in_array( $_POST['agent_zone'] ?? 'intranet', [ 'intranet', 'public', 'hybrid' ], true )
						? sanitize_key( wp_unslash( $_POST['agent_zone'] ) )
						: 'intranet';
					$pii_policy  = in_array( $_POST['pii_policy'] ?? 'redact', [ 'redact', 'block', 'warn', 'allow' ], true )
						? sanitize_key( wp_unslash( $_POST['pii_policy'] ) )
						: 'redact';

					$db_agents->update(
						[
							'name'               => sanitize_text_field( wp_unslash( $_POST['agent_name'] ?? '' ) ),
							'description'        => sanitize_textarea_field( wp_unslash( $_POST['agent_description'] ?? '' ) ),
							'zone'               => $zone,
							'owner_user_id'      => absint( $_POST['owner_user_id'] ?? 0 ),
							'allowed_abilities'  => wp_json_encode( $allowed ),
							'blocked_abilities'  => wp_json_encode( $blocked ),
							'budget_monthly_usd' => max( 0.0, (float) ( $_POST['budget_monthly_usd'] ?? 25.00 ) ),
							'pii_policy'         => $pii_policy,
						],
						[ 'id' => $agent_id ]
					);

					$db_audit->log( 'agent_updated', 'agent', (string) $agent_id, 'Updated agent governance policy.' );
					$message = __( 'Agent settings updated.', 'ai-governance-suite' );
				}
			} elseif ( $action === 'set_status' ) {
				$agent_id   = absint( $_POST['agent_id'] ?? 0 );
				$new_status = sanitize_key( wp_unslash( $_POST['new_status'] ?? 'active' ) );
				if ( $agent_id > 0 && in_array( $new_status, [ 'active', 'paused', 'revoked' ], true ) ) {
					$db_agents->update( [ 'status' => $new_status ], [ 'id' => $agent_id ] );
					$db_audit->log( 'agent_status_changed', 'agent', (string) $agent_id, sprintf( 'Agent status set to %s.', $new_status ) );
					$message = __( 'Agent status updated.', 'ai-governance-suite' );
				}
			} elseif ( $action === 'sync_reatrium' ) {
				if ( class_exists( 'ReAtrium_Module_Registry' ) ) {
					delete_transient( 'reatrium_aigis_agents_synced' );
					$synced = 0;
					foreach ( ReAtrium_Module_Registry::instance()->collect_agents() as $agent ) {
						do_action( 'aigis_register_agent_if_missing', $agent );
						$synced++;
					}
					set_transient( 'reatrium_aigis_agents_synced', 1, DAY_IN_SECONDS );
					$message = sprintf(
						/* translators: %d: number of ReAtrium agents synced */
						__( 'Synced %d agent(s) from enabled ReAtrium modules.', 'ai-governance-suite' ),
						$synced
					);
				}
			} elseif ( $action === 'save_embeddings' ) {
				$provider = sanitize_key( wp_unslash( $_POST['embedding_provider'] ?? '' ) );
				if ( ! in_array( $provider, [ '', 'openai', 'ollama' ], true ) ) {
					$provider = '';
				}
				update_option( 'aigis_embedding_provider', $provider );
				update_option( 'aigis_embedding_endpoint', esc_url_raw( trim( (string) wp_unslash( $_POST['embedding_endpoint'] ?? '' ) ) ) );
				update_option( 'aigis_embedding_model', sanitize_text_field( wp_unslash( $_POST['embedding_model'] ?? '' ) ) );

				$new_key = trim( (string) wp_unslash( $_POST['embedding_api_key'] ?? '' ) );
				if ( $new_key !== '' ) {
					update_option( 'aigis_embedding_api_key', $new_key );
				} elseif ( $provider === '' ) {
					delete_option( 'aigis_embedding_api_key' );
				}

				$cost_rate = max( 0.0, (float) ( $_POST['blended_cost_per_1k'] ?? 0.005 ) );
				update_option( 'aigis_blended_cost_per_1k_tokens', $cost_rate );

				$message = __( 'Embedding & cost estimation settings saved.', 'ai-governance-suite' );
			}
		}

		$edit_id    = absint( $_GET['edit_agent'] ?? 0 );
		$edit_agent = $edit_id > 0 ? $db_agents->get( $edit_id ) : null;
		$agents     = $db_agents->get_all( 'name', 'ASC' );
		$owners     = get_users( [ 'role__in' => [ 'administrator', 'editor' ], 'orderby' => 'display_name' ] );

		include AIGIS_PLUGIN_DIR . 'admin/views/agents/list.php';
	}
}
