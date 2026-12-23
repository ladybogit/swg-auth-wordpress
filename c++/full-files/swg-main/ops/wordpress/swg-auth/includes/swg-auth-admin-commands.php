<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Add an auditable, allow-listed admin-command history entry.
 *
 * @param array $entry Entry values.
 * @return void
 */
function swg_auth_admin_command_history_add( $entry ) {
	$history = get_option( 'swg-auth-admin-command-history', array() );
	if ( ! is_array( $history ) ) {
		$history = array();
	}

	$history[] = array(
		'time'          => current_time( 'mysql' ),
		'administrator' => isset( $entry['administrator'] ) ? sanitize_text_field( $entry['administrator'] ) : '',
		'command'       => sanitize_key( $entry['command'] ?? '' ),
		'target'        => sanitize_text_field( $entry['target'] ?? '' ),
		'result'        => substr( sanitize_text_field( $entry['result'] ?? '' ), 0, 500 ),
	);

	if ( count( $history ) > 100 ) {
		$history = array_slice( $history, -100 );
	}
	update_option( 'swg-auth-admin-command-history', $history, false );
}

/**
 * Process the admin-command page submission.
 *
 * @return void
 */
function swg_auth_process_admin_commands() {
	if ( ! is_admin() || ! isset( $_POST['swg_auth_run_admin_command'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to run SWG admin commands.', 'swg-auth' ) );
	}
	check_admin_referer( 'swg_auth_run_admin_command', 'swg_auth_admin_command_nonce' );

	if ( get_option( 'swg-auth-commandsEnabled', 'on' ) !== 'on' ) {
		add_settings_error( 'swg_auth_admin_commands', 'disabled', 'Server commands are disabled.', 'error' );
		return;
	}

	if ( ! isset( $_POST['swg_auth_admin_confirm'] ) || $_POST['swg_auth_admin_confirm'] !== '1' ) {
		add_settings_error( 'swg_auth_admin_commands', 'confirm', 'Confirm the command before running it.', 'error' );
		return;
	}

	$command = isset( $_POST['swg_auth_admin_command'] ) ? sanitize_key( wp_unslash( $_POST['swg_auth_admin_command'] ) ) : '';
	$target = isset( $_POST['swg_auth_admin_target'] ) ? sanitize_text_field( wp_unslash( $_POST['swg_auth_admin_target'] ) ) : '';
	$value = isset( $_POST['swg_auth_admin_value'] ) ? sanitize_textarea_field( wp_unslash( $_POST['swg_auth_admin_value'] ) ) : '';

	$allowed = array(
		'broadcast',
		'status',
		'reload_admins',
		'reload_config',
		'ban_account',
		'unban_account',
		'set_tutorial',
		'grant_feature',
		'revoke_feature',
		'set_extra_slots',
		'restart_server',
	);

	if ( ! in_array( $command, $allowed, true ) ) {
		add_settings_error( 'swg_auth_admin_commands', 'command', 'That command is not allow-listed.', 'error' );
		return;
	}

	if ( in_array( $command, array( 'ban_account', 'unban_account', 'set_tutorial', 'grant_feature', 'revoke_feature', 'set_extra_slots' ), true ) && $target === '' ) {
		add_settings_error( 'swg_auth_admin_commands', 'target', 'A target is required for this command.', 'error' );
		return;
	}

	if ( in_array( $command, array( 'broadcast', 'grant_feature', 'revoke_feature', 'set_extra_slots' ), true ) && $value === '' ) {
		add_settings_error( 'swg_auth_admin_commands', 'value', 'A value is required for this command.', 'error' );
		return;
	}

	$bridge_url = get_site_url() . '/?action=swg-auth-admin-command';
	$bridge_key = (string) get_option( 'swg-auth-admin-command-bridge-key', '' );
	if ( $bridge_url === '' || $bridge_key === '' ) {
		add_settings_error( 'swg_auth_admin_commands', 'bridge', 'Configure the admin-command bridge URL and key first.', 'error' );
		return;
	}

	$user = wp_get_current_user();
	$payload = array(
		'command' => $command,
		'target' => $target,
		'value' => $value,
		'administrator' => $user->user_login,
		'timestamp' => time(),
	);

	$body = wp_json_encode( $payload );
	$signature = hash_hmac( 'sha256', $body, $bridge_key );

	$response = wp_remote_post(
		$bridge_url,
		array(
			'timeout' => 15,
			'headers' => array(
				'Content-Type' => 'application/json',
				'X-SWG-Auth-Signature' => $signature,
			),
			'body' => $body,
		)
	);

	if ( is_wp_error( $response ) ) {
		$result = 'Bridge error: ' . $response->get_error_message();
		add_settings_error( 'swg_auth_admin_commands', 'bridge_error', $result, 'error' );
	} else {
		$status = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );
		$result = 'HTTP ' . $status . ' ' . substr( $response_body, 0, 300 );

		if ( $status >= 200 && $status < 300 ) {
			add_settings_error( 'swg_auth_admin_commands', 'success', 'Admin command submitted successfully.', 'updated' );
		} else {
			add_settings_error( 'swg_auth_admin_commands', 'failure', 'Admin command was rejected by the bridge.', 'error' );
		}
	}

	swg_auth_admin_command_history_add(
		array(
			'administrator' => $user->user_login,
			'command' => $command,
			'target' => $target,
			'result' => $result,
		)
	);

	// Apply local account state for account-oriented commands.
	if ( in_array( $command, array( 'ban_account', 'unban_account', 'set_tutorial' ), true ) ) {
		$account = get_user_by( 'login', $target );
		if ( $account ) {
			if ( $command === 'ban_account' ) {
				update_user_meta( $account->ID, 'swg-auth-banned', 'on' );
			} elseif ( $command === 'unban_account' ) {
				update_user_meta( $account->ID, 'swg-auth-banned', '' );
			} elseif ( $command === 'set_tutorial' ) {
				update_user_meta( $account->ID, 'swg-auth-skip-tutorial', $value === 'completed' || $value === 'on' ? 'on' : '' );
			}
			$station_id = absint( get_user_meta( $account->ID, 'swg-auth-station-id', true ) );
			if ( $station_id > 0 ) {
				swg_auth_sync_account_features_to_pgsql( $account->ID, $station_id );
			}
		}
	}
}
add_action( 'admin_init', 'swg_auth_process_admin_commands' );
