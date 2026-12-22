<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

// LoginServer form posts use uint32, while the C++ JSON bridge sends int32.
// Preserve the same 32 bits in both representations. Zero is not a Station ID.
function swg_auth_station_id_from_wire( $raw ) {
	if ( ! is_int( $raw ) && ! is_string( $raw ) ) return 0;
	$id = filter_var( $raw, FILTER_VALIDATE_INT, array(
		'options' => array( 'min_range' => -2147483648, 'max_range' => 4294967295 ),
	) );
	if ( false === $id ) return 0;
	return $id < 0 ? $id + 4294967296 : $id;
}

// Cache only the lookup, never permissions. Revalidate links after account edits.
function swg_auth_index_station( $station_id, $user_id ) {
	$key = 'swg_station_' . $station_id;
	if ( (int) get_transient( $key ) !== (int) $user_id ) {
		set_transient( $key, (int) $user_id, DAY_IN_SECONDS );
	}
}

function swg_auth_station_user( $station_id ) {
	$id = (int) get_transient( 'swg_station_' . $station_id );
	if ( $id && (string) get_user_meta( $id, 'swg-auth-station-id', true ) === (string) $station_id ) {
		$user = get_userdata( $id );
		if ( $user ) return $user;
	}
	$users = get_users( array(
		'meta_key' => 'swg-auth-station-id', 'meta_value' => (string) $station_id, 'number' => 1,
	) );
	if ( empty( $users ) ) return false;
	swg_auth_index_station( $station_id, $users[0]->ID );
	return $users[0];
}

/**
 * Return per-account game and subscription feature bits.
 *
 * This endpoint is for the SWG ConnectionServer account-bits bridge.
 * It requires an account-bits secret and a Station ID.
 */
function swg_auth_account_bits_listener() {
	if ( ! isset( $_GET['action'] ) || $_GET['action'] !== 'swg-auth-account-bits' ) {
		return;
	}

	$data = json_decode( file_get_contents( 'php://input' ), true );
	$data = is_array( $data ) ? $data : array();
	if ( isset( $_POST['stationID'] ) ) {
		$data['stationID'] = wp_unslash( $_POST['stationID'] );
	}
	if ( isset( $_POST['secretKey'] ) ) {
		$data['secretKey'] = wp_unslash( $_POST['secretKey'] );
	}
	if ( isset( $_POST['ip'] ) ) {
		$data['ip'] = wp_unslash( $_POST['ip'] );
	}

	$configured_key = (string) get_option( 'swg-auth-account-bits-key', '' );
	$provided_key = isset( $data['secretKey'] ) ? (string) $data['secretKey'] : '';
	if ( $configured_key === '' || $provided_key === '' || ! hash_equals( $configured_key, $provided_key ) ) {
		status_header( 401 );
		header( 'Content-Type: application/json' );
		echo wp_json_encode( array( 'message' => 'Invalid account-bits key' ) );
		die;
	}

	$station_id = swg_auth_station_id_from_wire( $data['stationID'] ?? null );
	if ( $station_id < 1 ) {
		status_header( 400 );
		header( 'Content-Type: application/json' );
		echo wp_json_encode( array( 'message' => 'Invalid Station ID' ) );
		die;
	}

	$user = swg_auth_station_user( $station_id );
	if ( ! $user ) {
		status_header( 404 );
		header( 'Content-Type: application/json' );
		echo wp_json_encode(
			array(
				'message' => 'Unknown account',
			)
		);
		die;
	}

	$access = swg_auth_email_access( $user->ID );
	$jtl = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-jtl', $access );
	$ep3 = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-ep3', $access );
	$tow = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-tow', $access );
	$cu = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-cu', $access );
	$nge = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-nge', $access );
	$coa = swg_auth_game_setting( $user->ID, 'swg-auth-expansion-coa', $access );
	$subscription_state = swg_auth_game_setting( $user->ID, 'swg-auth-subscription-state', $access );

	$jtl_enabled = $jtl === '' || $jtl === 'on';
	$ep3_enabled = $ep3 === '' || $ep3 === 'on';
	$tow_enabled = $tow === '' || $tow === 'on';
	$cu_enabled = $cu === '' || $cu === 'on';
	$nge_enabled = $nge === '' || $nge === 'on';
	$coa_enabled = $coa === '' || $coa === 'on';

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
	}
	if ( $subscription_state === 'freetrial2' ) {
		$game_bits &= ~0x00000200;
		$game_bits &= ~0x00008000;
		$game_bits |= 0x00040000;
	}

	// The successful LoginServer request already saved the entitlement for this login.
	// Standalone lookups still compute current age without writing it back.
	$renewed = (int) get_user_meta( $user->ID, 'swg-auth-subscription-until', true ) - SWG_AUTH_SUBSCRIPTION_SECONDS;
	$elapsed = time() - $renewed;
	$saved = get_user_meta( $user->ID, 'swg-auth-entitlement-entitled', true );
	$entitlement_entitled = $elapsed >= 0 && $elapsed < 60 && is_numeric( $saved )
		? min( 4294967295, max( 0, (int) $saved ) + $elapsed )
		: swg_auth_veteran_seconds( $user );
	$entitlement_total = $entitlement_entitled;
	$entitlement_total_since_login = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-total-since-login', true ) );
	$entitlement_entitled_since_login = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-entitled-since-login', true ) );

	update_user_meta( $user->ID, 'swg-auth-last-bits-report', array(
		'time' => time(), 'bits' => $game_bits, 'veteran_days' => swg_auth_veteran_days($entitlement_entitled),
	) );

	header( 'Content-Type: application/json' );
	echo wp_json_encode(
		array(
			'message' => 'success',
			'gameBits' => $game_bits,
			'subscriptionBits' => $subscription_bits,
			'subscriptionSecondsRemaining' => swg_auth_subscription_remaining( $user->ID ),
			'entitlementTotalTime' => min( 4294967295, $entitlement_total ),
			'entitlementEntitledTime' => swg_auth_veteran_days( $entitlement_entitled ),
			'entitlementTotalTimeSinceLastLogin' => min( 4294967295, $entitlement_total_since_login ),
			'entitlementEntitledTimeSinceLastLogin' => min( 4294967295, $entitlement_entitled_since_login ),
			'buddyPoints' => min( 2147483647, max( -2147483648, intval( get_user_meta( $user->ID, 'swg-auth-buddy-points', true ) ) ) ),
			'canSkipTutorial' => get_user_meta( $user->ID, 'swg-auth-skip-tutorial', true ) === 'on',
			'isSecure' => user_can( $user, 'administrator' ),
			'adminLevel' => user_can( $user, 'administrator' ) ? 50 : min( 50, absint( get_user_meta( $user->ID, 'swg-auth-admin-level', true ) ) ),
		)
	);
	die;
}
add_action( 'wp_loaded', 'swg_auth_account_bits_listener' );
