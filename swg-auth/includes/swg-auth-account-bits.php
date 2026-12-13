<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
	die;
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

	$station_id = isset( $data['stationID'] ) ? absint( $data['stationID'] ) : 0;
	if ( $station_id < 1 ) {
		status_header( 400 );
		header( 'Content-Type: application/json' );
		echo wp_json_encode( array( 'message' => 'Invalid Station ID' ) );
		die;
	}

	$users = get_users(
		array(
			'meta_key' => 'swg-auth-station-id',
			'meta_value' => strval( $station_id ),
			'number' => 1,
		)
	);

	if ( empty( $users ) ) {
		status_header( 404 );
		header( 'Content-Type: application/json' );
		echo wp_json_encode(
			array(
				'message' => 'Unknown account',
				'gameBits' => 0xFFFFFFFF,
				'subscriptionBits' => 0xFFFFFFFF,
			)
		);
		die;
	}

	$user = $users[0];
	$jtl = get_user_meta( $user->ID, 'swg-auth-expansion-jtl', true );
	$ep3 = get_user_meta( $user->ID, 'swg-auth-expansion-ep3', true );
	$tow = get_user_meta( $user->ID, 'swg-auth-expansion-tow', true );
	$cu = get_user_meta( $user->ID, 'swg-auth-expansion-cu', true );
	$nge = get_user_meta( $user->ID, 'swg-auth-expansion-nge', true );
	$coa = get_user_meta( $user->ID, 'swg-auth-expansion-coa', true );
	$subscription_state = get_user_meta( $user->ID, 'swg-auth-subscription-state', true );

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

	$entitlement_entitled = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-entitled', true ) );
	$entitlement_total = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-total', true ) );
	$entitlement_total_since_login = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-total-since-login', true ) );
	$entitlement_entitled_since_login = absint( get_user_meta( $user->ID, 'swg-auth-entitlement-entitled-since-login', true ) );

	header( 'Content-Type: application/json' );
	echo wp_json_encode(
		array(
			'message' => 'success',
			'gameBits' => $game_bits,
			'subscriptionBits' => $subscription_bits,
			'entitlementTotalTime' => min( 4294967295, $entitlement_total ),
			'entitlementEntitledTime' => min( 4294967295, $entitlement_entitled ),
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
