<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
  die;
}

// Check if the swg-auth action is requested
if ( isset( $_GET['action'] ) && $_GET['action'] === 'swg-auth' ) {

  // What type of auth are we using?
  $auth_type = get_option( 'swg-auth-auth-type', 'WebAPI' );

  // Parse for the data we need
  if ( $auth_type === 'WebAPI' ) {
    $username = isset( $_POST['user_name'] ) ? sanitize_text_field( wp_unslash( $_POST['user_name'] ) ) : '';
    $password = isset( $_POST['user_password'] ) ? (string) wp_unslash( $_POST['user_password'] ) : '';
    $station_id = isset( $_POST['stationID'] ) ? absint( wp_unslash( $_POST['stationID'] ) ) : 0;
    $ip = isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
    $key = isset( $_POST['secretKey'] ) ? (string) wp_unslash( $_POST['secretKey'] ) : '';
  } elseif ( $auth_type === 'JsonWebAPI' ) {
    $data = json_decode( file_get_contents( 'php://input' ), true );
    $data = is_array( $data ) ? $data : array();
    $username = isset( $data['user_name'] ) ? sanitize_text_field( $data['user_name'] ) : '';
    $password = isset( $data['user_password'] ) ? (string) $data['user_password'] : '';
    $station_id = isset( $data['stationID'] ) ? absint( $data['stationID'] ) : 0;
    $ip = isset( $data['ip'] ) ? sanitize_text_field( $data['ip'] ) : '';
    $key = isset( $data['secretKey'] ) ? (string) $data['secretKey'] : '';
  }

  // Do we have everything we need continue?
  if ( $username === '' || $password === '' ) {
    // If not, abort the auth check and return to WordPress
    return;
  }

  // Check the secret key
  $configured_key = get_option( 'swg-auth-loginserver-key', '' );
  if ( $configured_key === '' || $key === '' || ! hash_equals( (string) $configured_key, $key ) ) {
    // If it's incorrect, stop immediately
    status_header( 401 );
    header( 'Content-Type: application/json' );
    echo wp_json_encode( array( 'message' => 'Invalid authentication configuration' ) );
    die;
  }

  // Ask WordPress to authenticate the username and userpassword
  $user = wp_authenticate_username_password( null, $username, $password );

  // Check if the authentication request returned an error
  if ( is_wp_error( $user ) ) {
    $response['message'] = 'Match your user or password douse not. says Yoda';

  // WordPress Administrators are always let in
  } elseif ( user_can( $user, 'administrator' ) ) {
    $response['message'] = 'success';

  // Check if the user is banned
  } elseif ( get_user_meta( $user->ID, 'swg-auth-banned', true ) === 'on' ) {
    $response['message'] = 'This account has been banned';

  // Check if approval is required and if the user is approved
  } elseif ( get_option( 'swg-auth-approval-required' ) === 'on' && get_user_meta( $user->ID, 'swg-auth-approved', true ) !== 'on' ) {
    $response['message'] = 'This account has not yet been approved';

  // If we're this far along, success!
  } else {
    $response['message'] = 'success';
  }

  // Extend the external-auth response. The pinned SWG-Source external-auth
  // parser currently consumes only "message"; a matching server patch can
  // read these fields and propagate them into the Connection/Game servers.
  if ( isset( $user ) && ! is_wp_error( $user ) ) {
    update_user_meta( $user->ID, 'swg-auth-station-id', $station_id );
    swg_auth_sync_account_features_to_oci( $user->ID, $station_id );

    $jtl_setting = get_user_meta( $user->ID, 'swg-auth-expansion-jtl', true );
    $ep3_setting = get_user_meta( $user->ID, 'swg-auth-expansion-ep3', true );
    $tow_setting = get_user_meta( $user->ID, 'swg-auth-expansion-tow', true );
    $cu_setting = get_user_meta( $user->ID, 'swg-auth-expansion-cu', true );
    $nge_setting = get_user_meta( $user->ID, 'swg-auth-expansion-nge', true );
    $coa_setting = get_user_meta( $user->ID, 'swg-auth-expansion-coa', true );
    $subscription_state = get_user_meta( $user->ID, 'swg-auth-subscription-state', true );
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
      if ( $jtl_enabled ) $game_bits |= 0x00000002;
      if ( $ep3_enabled ) $game_bits |= 0x00000004;
      if ( $tow_enabled ) $game_bits |= 0x00000008;
      if ( $cu_enabled ) $game_bits |= 0x00000400;
      if ( $nge_enabled ) $game_bits |= 0x00040000;
      if ( $coa_enabled ) $game_bits |= 0x00080000;
    }
    if ( $subscription_state === 'freetrial2' ) {
      $game_bits &= ~0x00000004;
      $game_bits &= ~0x00000008;
    }

    $account_created = strtotime( $user->user_registered );
    $account_age_seconds = max( 0, time() - $account_created );
    $entitlement_override = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-override', true ) );
    $entitlement_total = min( 4294967295, $account_age_seconds + $entitlement_override );

    $entitlement_entitled = 0;
    $entitlement_total_since_login = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-total-since-login', true ) );
    $entitlement_entitled_since_login = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-entitled-since-login', true ) );

    if ( extension_loaded( 'oci8' ) && $station_id > 0 ) {
      $connection = swg_auth_oci_connect();
      if ( $connection ) {
        $statement = oci_parse( $connection, 'SELECT TOTAL_ENTITLED_TIME FROM ACCOUNT_EXTRACT WHERE USER_ID = :station_id' );
        if ( $statement && oci_bind_by_name( $statement, ':station_id', $station_id ) ) {
          if ( oci_execute( $statement ) ) {
            $row = oci_fetch_array( $statement, OCI_ASSOC + OCI_RETURN_NULLS );
            if ( $row && is_numeric( $row['TOTAL_ENTITLED_TIME'] ) ) {
              $entitlement_entitled = min( 4294967295, absint( $row['TOTAL_ENTITLED_TIME'] ) );
            }
          }
        }
        if ( $statement ) oci_free_statement( $statement );
        oci_close( $connection );
      }
    }

    $entitled_meta = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-entitled', true ) );
    if ( $entitlement_entitled === 0 && $entitled_meta > 0 ) {
      $entitlement_entitled = min( 4294967295, $entitled_meta );
    }
    if ( $entitlement_entitled === 0 ) {
      $entitlement_entitled = 2592000; // 30 days of entitled time for a first login.
      update_user_meta( $user->ID, 'swg-auth-entitlement-entitled', $entitlement_entitled );
    }

    update_user_meta( $user->ID, 'swg-auth-entitlement-total', $entitlement_total );
    $veteran_milestones = min( 40, floor( $entitlement_total / 7776000 ) );
    update_user_meta( $user->ID, 'swg-auth-veteran-milestones', $veteran_milestones );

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

    $claimed_events = array();
    $veteran_claimed = get_user_meta( $user->ID, 'swg-auth-veteran-claimed', true );
    foreach ( preg_split( '/\R/', (string) $veteran_claimed ) as $line ) {
      $line = trim( $line );
      if ( $line !== '' ) $claimed_events[] = $line;
    }

    $claimed_items = array();
    $veteran_claimed_items = get_user_meta( $user->ID, 'swg-auth-veteran-claimed-items', true );
    foreach ( preg_split( '/\R/', (string) $veteran_claimed_items ) as $line ) {
      $line = trim( $line );
      if ( $line !== '' ) $claimed_items[] = $line;
    }

    swg_auth_sync_native_account_tables( $station_id, $entitlement_entitled, $claimed_events, $claimed_items, $user->ID );

    $response['subscriptionBits'] = $subscription_bits;
    $response['gameBits'] = $game_bits;
    $response['canSkipTutorial'] = $skip_tutorial === 'on';
    $response['track'] = min( 4294967295, $track );
    $response['buddyPoints'] = min( 2147483647, max( -2147483648, $buddy_points ) );
    $response['entitlementTotalTime'] = $entitlement_total;
    $response['entitlementEntitledTime'] = $entitlement_entitled;
    $response['entitlementTotalTimeSinceLastLogin'] = min( 4294967295, $entitlement_total_since_login );
    $response['entitlementEntitledTimeSinceLastLogin'] = min( 4294967295, $entitlement_entitled_since_login );
    $response['accountFeatureIds'] = $account_feature_ids;
    $response['veteranRewardMilestones'] = $veteran_milestones;
    $response['veteranRewardsClaimed'] = $claimed_events;
    $response['veteranRewardsClaimedItems'] = $claimed_items;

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
