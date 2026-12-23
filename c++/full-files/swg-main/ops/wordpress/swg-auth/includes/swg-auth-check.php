<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
  die;
}

// Check if the swg-auth action is requested
if ( isset( $_GET['action'] ) && $_GET['action'] === 'swg-auth' ) {

  // What type of auth are we using?
  $auth_type = get_option( 'swg-auth-auth-type', 'WebAPI' );

  nocache_headers();
  if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
    wp_send_json( array( 'message' => 'POST required' ), 405 );
  }
  if ( 'WebAPI' === $auth_type ) {
    $data = wp_unslash( $_POST );
  } elseif ( 'JsonWebAPI' === $auth_type ) {
    $data = json_decode( file_get_contents( 'php://input' ), true );
  }
  if ( ! isset( $data ) || ! is_array( $data ) || ! is_string( $data['user_name'] ?? null )
      || ! is_string( $data['user_password'] ?? null ) || ! is_string( $data['secretKey'] ?? null )
      || '' === $data['user_name'] || '' === $data['user_password'] ) {
    wp_send_json( array( 'message' => 'Invalid authentication request' ), 400 );
  }
  $username = $data['user_name'];
  $password = $data['user_password'];
  $key = $data['secretKey'];
  $ip = is_string( $data['ip'] ?? null ) ? $data['ip'] : '';
  $station_id = swg_auth_station_id_from_wire( $data['stationID'] ?? null );
  // Check the secret key
  $configured_key = get_option( 'swg-auth-loginserver-key', '' );
  if ( $configured_key === '' || $key === '' || ! hash_equals( (string) $configured_key, $key ) ) {
    // If it's incorrect, stop immediately
    status_header( 401 );
    header( 'Content-Type: application/json' );
    echo wp_json_encode( array( 'message' => 'A problem with the login settings, there is. Contact an administrator, you must.' ) );
    die;
  }

  // Only the authenticated LoginServer can supply a player address.
  $source = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : strtolower( $username );
  $attempt_key = swg_auth_attempt_key( 'game', $source );
  if ( get_transient( $attempt_key ) >= 10 ) {
    wp_send_json( array( 'message' => swg_auth_wait_error()->get_error_message() ) );
  }
  // Keep game authentication username-only and independent of browser cookies.
  $user = wp_authenticate_username_password( null, $username, $password );

  // Check if the authentication request returned an error
  if ( ! ( $user instanceof WP_User ) || 0 !== strcasecmp( $username, $user->user_login ) ) {
    swg_auth_record_attempt( $attempt_key );
    $response['message'] = 'Incorrect, your username or password is. Try again, you must.';

  // WordPress Administrators are always let in
  } elseif ( user_can( $user, 'administrator' ) ) {
    $response['message'] = 'success';

  // Check if the user is banned
  } elseif ( get_user_meta( $user->ID, 'swg-auth-banned', true ) === 'on' ) {
    $response['message'] = 'Banned, this account has been.';

  // Check if approval is required and if the user is approved
  } elseif ( get_option( 'swg-auth-approval-required' ) === 'on' && get_user_meta( $user->ID, 'swg-auth-approved', true ) !== 'on' ) {
    $response['message'] = 'Approved, your account is not yet. Patience, young Padawan.';

  // If we're this far along, success!
  } else {
    $response['message'] = 'success';
  }

  // Extend the external-auth response. The pinned SWG-Source external-auth
  // parser currently consumes only "message"; a matching server patch can
  // read these fields and propagate them into the Connection/Game servers.
  if ( 'success' === $response['message'] ) {
    $login_time = time();
    $entitlement_entitled = swg_auth_refresh_veteran_time( $user, $login_time );
    swg_auth_renew_subscription( $user->ID, $login_time );
    $response['subscriptionSecondsRemaining'] = swg_auth_subscription_remaining( $user->ID );
    $access = swg_auth_email_access( $user->ID );
    swg_buddy_credit($user->ID);
    if ( $station_id > 0 ) {
      update_user_meta( $user->ID, 'swg-auth-station-id', $station_id );
      swg_auth_index_station( $station_id, $user->ID );
      swg_auth_sync_account_features_to_pgsql( $user->ID, $station_id, $entitlement_entitled, $access );
    }

    $jtl_setting = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-jtl', $access );
    $ep3_setting = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-ep3', $access );
    $tow_setting = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-tow', $access );
    $cu_setting = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-cu', $access );
    $nge_setting = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-nge', $access );
    $coa_setting = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-coa', $access );
    $subscription_state = swg_auth_game_setting( $user->ID, 'swg-auth-subscription-state', $access );
    $skip_tutorial = get_user_meta( $user->ID, 'swg-auth-skip-tutorial', true );
    $track = absint( get_user_meta( $user->ID, 'swg-auth-track', true ) );
    $buddy_points = intval( get_user_meta( $user->ID, 'swg-auth-buddy-points', true ) );

    $jtl_enabled = ( $jtl_setting === '' || $jtl_setting === 'on' );
    $ep3_enabled = ( $ep3_setting === '' || $ep3_setting === 'on' );
    $tow_enabled = ( $tow_setting === '' || $tow_setting === 'on' );
    $cu_enabled = ( $cu_setting === '' || $cu_setting === 'on' );
    $nge_enabled = ( $nge_setting === '' || $nge_setting === 'on' );
    $coa_enabled = ( $coa_setting === '' || $coa_setting === 'on' );

    $response['expansion_jtl'] = $jtl_enabled ? 1 : 0;
    $response['expansion_ep3'] = $ep3_enabled ? 1 : 0;
    $response['expansion_tow'] = $tow_enabled ? 1 : 0;
    $response['expansion_cu'] = $cu_enabled ? 1 : 0;
    $response['expansion_nge'] = $nge_enabled ? 1 : 0;
    $response['expansion_coa'] = $coa_enabled ? 1 : 0;

    if ( $subscription_state === 'freetrial' ) {
      $subscription_bits = 0x02;
    } elseif ( $subscription_state === 'freetrial2' ) {
      $subscription_bits = 0x20;
    } else {
      $subscription_bits = 0x01;
    }

    $game_bits = 0xFFFFFFFF;
    if ( ! $jtl_enabled || ! $ep3_enabled || ! $tow_enabled || ! $cu_enabled || ! $nge_enabled || ! $coa_enabled ) {
      $game_bits = 0x00000001;
      if ( $jtl_enabled ) $game_bits |= 0x00000010;
      if ( $ep3_enabled ) $game_bits |= 0x00000200;
      if ( $tow_enabled ) $game_bits |= 0x00008000;
      if ( $cu_enabled ) $game_bits |= 0x00000400;
      if ( $coa_enabled ) $game_bits |= 0x00080000;
      // NGE has no separate PlatformFeatureBits constant in SWG-Source.
    }
    if ( $subscription_state === 'freetrial2' ) {
      $game_bits &= ~0x00000200;
      $game_bits &= ~0x00008000;
      $game_bits |= 0x00040000;
    }

    $entitlement_total = $entitlement_entitled;
    $entitlement_total_since_login = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-total-since-login', true ) );
    $entitlement_entitled_since_login = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-entitled-since-login', true ) );

    $feature_ids_text = get_user_meta( $user->ID, 'swg-auth-feature-ids', true );
    $account_feature_ids = new stdClass();
    foreach ( preg_split( '/\R/', (string) $feature_ids_text ) as $line ) {
      $parts = explode( ':', trim( $line ), 2 );
      if ( count( $parts ) === 2 ) {
        $feature_id = absint( $parts[0] );
        $amount = intval( trim( $parts[1] ) );
        if ( $feature_id > 0 ) {
          $account_feature_ids->$feature_id = min( 2147483647, max( -2147483648, $amount ) );
        }
      }
    }


    $response['subscriptionBits'] = $subscription_bits;
    $response['gameBits'] = $game_bits;
    $response['canSkipTutorial'] = $skip_tutorial === 'on';
    $response['track'] = min( 4294967295, $track );
    $response['buddyPoints'] = min( 2147483647, max( -2147483648, $buddy_points ) );
    $response['entitlementTotalTime'] = $entitlement_total;
    $response['entitlementEntitledTime'] = swg_auth_veteran_days( $entitlement_entitled );
    $response['entitlementTotalTimeSinceLastLogin'] = min( 4294967295, $entitlement_total_since_login );
    $response['entitlementEntitledTimeSinceLastLogin'] = min( 4294967295, $entitlement_entitled_since_login );
    $response['accountFeatureIds'] = $account_feature_ids;

    $is_admin = user_can( $user, 'administrator' );
    $admin_level = absint( get_user_meta( $user->ID, 'swg-auth-admin-level', true ) );
    $response['isSecure'] = $is_admin;
    $response['adminLevel'] = $is_admin ? 50 : min( 50, $admin_level );
  }

  // JSON Encode our response so that the SWG server can understand it
  header('Content-type: application/json');
  echo json_encode( $response, JSON_UNESCAPED_SLASHES );

  // Once we've responded, we don't want WordPress to continue
  die;

}
