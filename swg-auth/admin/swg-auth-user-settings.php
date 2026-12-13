<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
  die;
}

// Add the User Settings HTML
add_action( 'show_user_profile', 'swg_auth_user_settings' );
add_action( 'edit_user_profile', 'swg_auth_user_settings' );
function swg_auth_user_settings( $user ) {
  if ( ! current_user_can( 'administrator' ) ) {
    return;
  }
  include( plugin_dir_path( __FILE__ ) . 'html/swg-auth-user-settings-html.php' );
}

// Save the User Settings
add_action( 'edit_user_profile_update', 'swg_auth_approved_update' );
function swg_auth_approved_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  if ( ! isset( $_POST['swg-auth-approved'] ) ) {
    return update_user_meta( $user_id, 'swg-auth-approved', null );
  }
  return update_user_meta( $user_id, 'swg-auth-approved', $_POST['swg-auth-approved'] );
}

add_action( 'edit_user_profile_update', 'swg_auth_banned_update' );
function swg_auth_banned_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  if ( ! isset( $_POST['swg-auth-banned'] ) ) {
    return update_user_meta( $user_id, 'swg-auth-banned', null );
  }
  return update_user_meta( $user_id, 'swg-auth-banned', $_POST['swg-auth-banned'] );
}

add_action( 'edit_user_profile_update', 'swg_auth_admin_level_update' );
function swg_auth_admin_level_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $admin_level = intval( $_POST['swg-auth-admin-level'] );
  if ( ! is_int( $admin_level ) || $admin_level < 0 || $admin_level > 50 ) {
    return false;
  }
  return update_user_meta( $user_id, 'swg-auth-admin-level', $admin_level );
}

add_action( 'edit_user_profile_update', 'swg_auth_expansion_jtl_update' );
function swg_auth_expansion_jtl_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  if ( ! isset( $_POST['swg-auth-expansion-jtl'] ) ) {
    return update_user_meta( $user_id, 'swg-auth-expansion-jtl', null );
  }
  return update_user_meta( $user_id, 'swg-auth-expansion-jtl', $_POST['swg-auth-expansion-jtl'] );
}

add_action( 'edit_user_profile_update', 'swg_auth_expansion_ep3_update' );
function swg_auth_expansion_ep3_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  if ( ! isset( $_POST['swg-auth-expansion-ep3'] ) ) {
    return update_user_meta( $user_id, 'swg-auth-expansion-ep3', null );
  }
  return update_user_meta( $user_id, 'swg-auth-expansion-ep3', $_POST['swg-auth-expansion-ep3'] );
}

add_action( 'edit_user_profile_update', 'swg_auth_expansion_tow_update' );
function swg_auth_expansion_tow_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  if ( ! isset( $_POST['swg-auth-expansion-tow'] ) ) {
    return update_user_meta( $user_id, 'swg-auth-expansion-tow', null );
  }
  return update_user_meta( $user_id, 'swg-auth-expansion-tow', $_POST['swg-auth-expansion-tow'] );
}

add_action( 'edit_user_profile_update', 'swg_auth_expansion_cu_update' );
function swg_auth_expansion_cu_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  if ( ! isset( $_POST['swg-auth-expansion-cu'] ) ) {
    return update_user_meta( $user_id, 'swg-auth-expansion-cu', null );
  }
  return update_user_meta( $user_id, 'swg-auth-expansion-cu', $_POST['swg-auth-expansion-cu'] );
}

add_action( 'edit_user_profile_update', 'swg_auth_expansion_nge_update' );
function swg_auth_expansion_nge_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  if ( ! isset( $_POST['swg-auth-expansion-nge'] ) ) {
    return update_user_meta( $user_id, 'swg-auth-expansion-nge', null );
  }
  return update_user_meta( $user_id, 'swg-auth-expansion-nge', $_POST['swg-auth-expansion-nge'] );
}

add_action( 'edit_user_profile_update', 'swg_auth_expansion_coa_update' );
function swg_auth_expansion_coa_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  if ( ! isset( $_POST['swg-auth-expansion-coa'] ) ) {
    return update_user_meta( $user_id, 'swg-auth-expansion-coa', null );
  }
  return update_user_meta( $user_id, 'swg-auth-expansion-coa', $_POST['swg-auth-expansion-coa'] );
}

add_action( 'edit_user_profile_update', 'swg_auth_skip_tutorial_update' );
function swg_auth_skip_tutorial_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  if ( ! isset( $_POST['swg-auth-skip-tutorial'] ) ) {
    return update_user_meta( $user_id, 'swg-auth-skip-tutorial', null );
  }
  return update_user_meta( $user_id, 'swg-auth-skip-tutorial', $_POST['swg-auth-skip-tutorial'] );
}

add_action( 'edit_user_profile_update', 'swg_auth_subscription_state_update' );
function swg_auth_subscription_state_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $state = sanitize_text_field( $_POST['swg-auth-subscription-state'] );
  if ( ! in_array( $state, array( 'base', 'freetrial', 'freetrial2' ) ) ) {
    $state = 'base';
  }
  return update_user_meta( $user_id, 'swg-auth-subscription-state', $state );
}

add_action( 'edit_user_profile_update', 'swg_auth_account_extract_subscription_id_update' );
function swg_auth_account_extract_subscription_id_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) return false;
  $value = absint( $_POST['swg-auth-account-extract-subscription-id'] ?? 0 );
  return update_user_meta( $user_id, 'swg-auth-account-extract-subscription-id', $value );
}

add_action( 'edit_user_profile_update', 'swg_auth_account_extract_plan_id_update' );
function swg_auth_account_extract_plan_id_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) return false;
  $value = absint( $_POST['swg-auth-account-extract-plan-id'] ?? 0 );
  return update_user_meta( $user_id, 'swg-auth-account-extract-plan-id', $value );
}

add_action( 'edit_user_profile_update', 'swg_auth_account_extract_plan_desc_update' );
function swg_auth_account_extract_plan_desc_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) return false;
  $value = sanitize_text_field( wp_unslash( $_POST['swg-auth-account-extract-plan-desc'] ?? '' ) );
  return update_user_meta( $user_id, 'swg-auth-account-extract-plan-desc', substr( $value, 0, 255 ) );
}

add_action( 'edit_user_profile_update', 'swg_auth_account_extract_status_update' );
function swg_auth_account_extract_status_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) return false;
  $value = absint( $_POST['swg-auth-account-extract-status'] ?? 0 );
  return update_user_meta( $user_id, 'swg-auth-account-extract-status', $value );
}

add_action( 'edit_user_profile_update', 'swg_auth_account_extract_status_desc_update' );
function swg_auth_account_extract_status_desc_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) return false;
  $value = sanitize_text_field( wp_unslash( $_POST['swg-auth-account-extract-status-desc'] ?? '' ) );
  return update_user_meta( $user_id, 'swg-auth-account-extract-status-desc', substr( $value, 0, 60 ) );
}

add_action( 'edit_user_profile_update', 'swg_auth_account_extract_close_date_update' );
function swg_auth_account_extract_close_date_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) return false;
  $value = sanitize_text_field( wp_unslash( $_POST['swg-auth-account-extract-close-date'] ?? '' ) );
  if ( $value !== '' && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
    $value = '';
  }
  return update_user_meta( $user_id, 'swg-auth-account-extract-close-date', $value );
}

add_action( 'edit_user_profile_update', 'swg_auth_track_update' );
function swg_auth_track_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $track = intval( $_POST['swg-auth-track'] );
  if ( $track < 0 ) {
    $track = 0;
  }
  if ( $track > 4294967295 ) {
    $track = 4294967295;
  }
  return update_user_meta( $user_id, 'swg-auth-track', $track );
}

add_action( 'edit_user_profile_update', 'swg_auth_buddy_points_update' );
function swg_auth_buddy_points_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $points = intval( $_POST['swg-auth-buddy-points'] );
  if ( $points < 0 ) {
    $points = 0;
  }
  if ( $points > 2147483647 ) {
    $points = 2147483647;
  }
  return update_user_meta( $user_id, 'swg-auth-buddy-points', $points );
}

add_action( 'edit_user_profile_update', 'swg_auth_entitlement_override_update' );
function swg_auth_entitlement_override_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $time = intval( $_POST['swg-auth-entitlement-override'] );
  if ( $time < 0 ) {
    $time = 0;
  }
  if ( $time > 4294967295 ) {
    $time = 4294967295;
  }
  
  // Save the override
  update_user_meta( $user_id, 'swg-auth-entitlement-override', $time );
  
  // Recalculate total entitlement and milestones
  $user = get_userdata( $user_id );
  $account_created = strtotime( $user->user_registered );
  $current_time = time();
  $account_age_seconds = $current_time - $account_created;
  $total_entitlement = $account_age_seconds + $time;
  $milestones = floor( $total_entitlement / 7776000 );
  
  // Update the calculated values
  update_user_meta( $user_id, 'swg-auth-entitlement-total', $total_entitlement );
  update_user_meta( $user_id, 'swg-auth-veteran-milestones', $milestones );
  
  return true;
}

// Removed swg_auth_entitlement_total_update - it was overwriting the auto-calculated value

add_action( 'edit_user_profile_update', 'swg_auth_entitlement_entitled_update' );
function swg_auth_entitlement_entitled_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $time = intval( $_POST['swg-auth-entitlement-entitled'] );
  if ( $time < 0 ) {
    $time = 0;
  }
  if ( $time > 4294967295 ) {
    $time = 4294967295;
  }
  return update_user_meta( $user_id, 'swg-auth-entitlement-entitled', $time );
}

add_action( 'edit_user_profile_update', 'swg_auth_entitlement_total_since_login_update' );
function swg_auth_entitlement_total_since_login_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $time = intval( $_POST['swg-auth-entitlement-total-since-login'] );
  if ( $time < 0 ) {
    $time = 0;
  }
  if ( $time > 4294967295 ) {
    $time = 4294967295;
  }
  return update_user_meta( $user_id, 'swg-auth-entitlement-total-since-login', $time );
}

add_action( 'edit_user_profile_update', 'swg_auth_entitlement_entitled_since_login_update' );
function swg_auth_entitlement_entitled_since_login_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $time = intval( $_POST['swg-auth-entitlement-entitled-since-login'] );
  if ( $time < 0 ) {
    $time = 0;
  }
  if ( $time > 4294967295 ) {
    $time = 4294967295;
  }
  return update_user_meta( $user_id, 'swg-auth-entitlement-entitled-since-login', $time );
}

add_action( 'edit_user_profile_update', 'swg_auth_feature_ids_update' );
function swg_auth_feature_ids_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $feature_ids = sanitize_textarea_field( $_POST['swg-auth-feature-ids'] );
  return update_user_meta( $user_id, 'swg-auth-feature-ids', $feature_ids );
}

add_action( 'edit_user_profile_update', 'swg_auth_veteran_milestones_update' );
function swg_auth_veteran_milestones_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $milestones = intval( $_POST['swg-auth-veteran-milestones'] );
  if ( $milestones < 0 ) {
    $milestones = 0;
  }
  if ( $milestones > 40 ) {
    $milestones = 40;
  }
  return update_user_meta( $user_id, 'swg-auth-veteran-milestones', $milestones );
}

add_action( 'edit_user_profile_update', 'swg_auth_veteran_claimed_update' );
function swg_auth_veteran_claimed_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $claimed = sanitize_textarea_field( $_POST['swg-auth-veteran-claimed'] );
  return update_user_meta( $user_id, 'swg-auth-veteran-claimed', $claimed );
}

add_action( 'edit_user_profile_update', 'swg_auth_veteran_claimed_items_update' );
function swg_auth_veteran_claimed_items_update( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return false;
  }
  $claimed_items = sanitize_textarea_field( isset( $_POST['swg-auth-veteran-claimed-items'] ) ? $_POST['swg-auth-veteran-claimed-items'] : '' );
  return update_user_meta( $user_id, 'swg-auth-veteran-claimed-items', $claimed_items );
}

// User Settings Errors
add_filter( 'user_profile_update_errors', 'swg_auth_user_settings_errors' );
function swg_auth_user_settings_errors( $errors ) {
  $admin_level = intval( $_POST['swg-auth-admin-level'] );
  if ( ! is_int( $admin_level ) || $admin_level < 0 || $admin_level > 50 ) {
    $errors->add( 'swg-auth-invalid-admin-level', '<strong>ERROR:</strong> Admin Level must be between 0 and 50.' );
  }
  return $errors;
}

add_action( 'edit_user_profile_update', 'swg_auth_sync_profile_account_features', 999 );
function swg_auth_sync_profile_account_features( $user_id ) {
  if ( ! current_user_can( 'edit_user', $user_id ) ) {
    return;
  }

  $station_id = absint( get_user_meta( $user_id, 'swg-auth-station-id', true ) );
  if ( $station_id > 0 ) {
    swg_auth_sync_account_features_to_oci( $user_id, $station_id );
    $entitled = absint( get_user_meta( $user_id, 'swg-auth-entitlement-entitled', true ) );
    $claimed = array_filter( array_map( 'trim', preg_split( '/\R/', (string) get_user_meta( $user_id, 'swg-auth-veteran-claimed', true ) ) ) );
    $claimed_items = array_filter( array_map( 'trim', preg_split( '/\R/', (string) get_user_meta( $user_id, 'swg-auth-veteran-claimed-items', true ) ) ) );
    swg_auth_sync_native_account_tables( $station_id, $entitled, $claimed, $claimed_items, $user_id );
  }
}

/**
 * Send a ban/unban command to the optional SWG admin-command bridge.
 *
 * @param string $command Bridge command name.
 * @param WP_User $user WordPress user.
 * @return string
 */
function swg_auth_send_player_ban_bridge( $command, $user ) {
	if ( get_option( 'swg-auth-commandsEnabled', 'on' ) !== 'on' ) {
		return 'Local only: admin-command bridge is disabled.';
	}

	$bridge_url = get_site_url() . '/?action=swg-auth-admin-command';
	$bridge_key = (string) get_option( 'swg-auth-admin-command-bridge-key', '' );
	if ( $bridge_url === '' || $bridge_key === '' ) {
		return 'Local only: admin-command bridge is not configured.';
	}

	$administrator = wp_get_current_user();
	$payload = array(
		'command' => $command,
		'target' => $user->user_login,
		'value' => $command === 'ban_account' ? 'banned' : 'active',
		'administrator' => $administrator->user_login,
		'timestamp' => time(),
	);
	$body = wp_json_encode( $payload );
	$response = wp_remote_post(
		$bridge_url,
		array(
			'timeout' => 15,
			'headers' => array(
				'Content-Type' => 'application/json',
				'X-SWG-Auth-Signature' => hash_hmac( 'sha256', $body, $bridge_key ),
			),
			'body' => $body,
		)
	);

	if ( is_wp_error( $response ) ) {
		return 'Bridge error: ' . $response->get_error_message();
	}

	$status = wp_remote_retrieve_response_code( $response );
	$response_body = wp_remote_retrieve_body( $response );
	return 'HTTP ' . $status . ' ' . substr( $response_body, 0, 300 );
}

/**
 * Handle quick ban/unban actions from WordPress Manage Users.
 *
 * @return void
 */
function swg_auth_handle_manage_user_ban_action() {
	if ( ! is_admin() || ! isset( $_GET['swg-auth-user-action'] ) ) {
		return;
	}

	$action = sanitize_key( wp_unslash( $_GET['swg-auth-user-action'] ) );
	if ( ! in_array( $action, array( 'ban', 'unban' ), true ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to change SWG player access.', 'swg-auth' ) );
	}

	$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0;
	check_admin_referer( 'swg_auth_manage_player_' . $action . '_' . $user_id );

	$user = get_userdata( $user_id );
	if ( ! $user ) {
		wp_die( esc_html__( 'The selected WordPress account does not exist.', 'swg-auth' ) );
	}
	if ( user_can( $user, 'administrator' ) ) {
		wp_die( esc_html__( 'WordPress administrators cannot be banned.', 'swg-auth' ) );
	}

	if ( $action === 'ban' ) {
		update_user_meta( $user_id, 'swg-auth-banned', 'on' );
		$bridge_result = swg_auth_send_player_ban_bridge( 'ban_account', $user );
		$message = 'swg_player_banned';
	} else {
		update_user_meta( $user_id, 'swg-auth-banned', '' );
		$bridge_result = swg_auth_send_player_ban_bridge( 'unban_account', $user );
		$message = 'swg_player_unbanned';
	}

	$station_id = absint( get_user_meta( $user_id, 'swg-auth-station-id', true ) );
	if ( $station_id > 0 ) {
		swg_auth_sync_account_features_to_oci( $user_id, $station_id );
		$entitled = absint( get_user_meta( $user_id, 'swg-auth-entitlement-entitled', true ) );
		$claimed = array_filter( array_map( 'trim', preg_split( '/\R/', (string) get_user_meta( $user_id, 'swg-auth-veteran-claimed', true ) ) ) );
		$claimed_items = array_filter( array_map( 'trim', preg_split( '/\R/', (string) get_user_meta( $user_id, 'swg-auth-veteran-claimed-items', true ) ) ) );
		swg_auth_sync_native_account_tables( $station_id, $entitled, $claimed, $claimed_items, $user_id );
	}

	if ( function_exists( 'swg_auth_admin_command_history_add' ) ) {
		swg_auth_admin_command_history_add(
			array(
				'administrator' => wp_get_current_user()->user_login,
				'command' => $action === 'ban' ? 'ban_account' : 'unban_account',
				'target' => $user->user_login,
				'result' => $bridge_result,
			)
		);
	}

	$return_url = isset( $_GET['return_url'] ) ? esc_url_raw( wp_unslash( $_GET['return_url'] ) ) : '';
	if ( $return_url === '' ) {
		$return_url = admin_url( 'users.php' );
	}
	$redirect_host = wp_parse_url( $return_url, PHP_URL_HOST );
	$admin_host = wp_parse_url( admin_url(), PHP_URL_HOST );
	if ( $redirect_host !== $admin_host ) {
		$return_url = admin_url( 'users.php' );
	}
	wp_safe_redirect( add_query_arg( $message, '1', $return_url ) );
	exit;
}
add_action( 'admin_init', 'swg_auth_handle_manage_user_ban_action' );

/**
 * Add quick Ban/Unban player actions to the Manage Users table.
 *
 * @param array $actions Existing row actions.
 * @param WP_User $user User object.
 * @return array
 */
function swg_auth_manage_user_row_actions( $actions, $user ) {
	if ( ! current_user_can( 'manage_options' ) || user_can( $user, 'administrator' ) ) {
		return $actions;
	}

	$is_banned = get_user_meta( $user->ID, 'swg-auth-banned', true ) === 'on';
	if ( $is_banned ) {
		$action = 'unban';
		$label = __( 'Unban Player', 'swg-auth' );
	} else {
		$action = 'ban';
		$label = __( 'Ban Player', 'swg-auth' );
	}

	$url = wp_nonce_url(
		add_query_arg(
			array(
				'swg-auth-user-action' => $action,
				'user_id' => $user->ID,
			),
			admin_url( 'users.php' )
		),
		'swg_auth_manage_player_' . $action . '_' . $user->ID
	);

	$actions['swg-auth-player'] = '<a href="' . esc_url( $url ) . '" onclick="return confirm(\'' . esc_js( $label . '?' ) . '\');">' . esc_html( $label ) . '</a>';
	return $actions;
}
add_filter( 'user_row_actions', 'swg_auth_manage_user_row_actions', 10, 2 );

/**
 * Add SWG access status to Manage Users.
 *
 * @param array $columns Existing columns.
 * @return array
 */
function swg_auth_manage_users_columns( $columns ) {
	$columns['swg-auth-status'] = __( 'SWG Access', 'swg-auth' );
	return $columns;
}
add_filter( 'manage_users_columns', 'swg_auth_manage_users_columns' );

/**
 * Render SWG access status in Manage Users.
 *
 * @param string $output Existing output.
 * @param string $column_name Column name.
 * @param int $user_id User ID.
 * @return string
 */
function swg_auth_manage_users_custom_column( $output, $column_name, $user_id ) {
	if ( $column_name !== 'swg-auth-status' ) {
		return $output;
	}
	if ( user_can( $user_id, 'administrator' ) ) {
		return '<strong>Administrator</strong>';
	}
	return get_user_meta( $user_id, 'swg-auth-banned', true ) === 'on'
		? '<span style="color:#b32d2e;font-weight:600;">Banned</span>'
		: '<span style="color:#217821;font-weight:600;">Allowed</span>';
}
add_filter( 'manage_users_custom_column', 'swg_auth_manage_users_custom_column', 10, 3 );

/**
 * Show quick ban/unban success notices.
 *
 * @return void
 */
function swg_auth_manage_users_admin_notices() {
	if ( isset( $_GET['swg_player_banned'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Player banned.', 'swg-auth' ) . '</p></div>';
	}
	if ( isset( $_GET['swg_player_unbanned'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Player unbanned.', 'swg-auth' ) . '</p></div>';
	}
}
add_action( 'admin_notices', 'swg_auth_manage_users_admin_notices' );
