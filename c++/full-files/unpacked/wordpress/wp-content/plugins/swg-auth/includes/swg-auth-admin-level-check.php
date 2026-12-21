<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
  die;
}

// Check if the swg-auth-admin-level action is requested and that a user_name is provided
if ( isset( $_GET['action'] ) && $_GET['action'] === 'swg-auth-admin-level' && isset( $_POST['user_name'] ) ) {

  // Check the secret key
  $configured_key = get_option( 'swg-auth-serverutility-key', '' );
  $provided_key = isset( $_POST['secretKey'] ) ? (string) wp_unslash( $_POST['secretKey'] ) : '';
  if ( $configured_key === '' || $provided_key === '' || ! hash_equals( (string) $configured_key, $provided_key ) ) {
    // If it's incorrect, stop immediately
    status_header( 401 );
    header( 'Content-Type: application/json' );
    echo wp_json_encode( array( 'message' => 'Invalid server utility key' ) );
    die;
  }

  // Look up the user
  $username = sanitize_text_field( wp_unslash( $_POST['user_name'] ) );
  $user = $username !== '' ? get_user_by( 'login', $username ) : false;
	// If user not found, return 0
	if ( ! $user ) {
		$response['message'] = '0';
		echo json_encode( $response );
		die;
	}
  // Look up the user's Admin level
  $level = get_user_meta( $user->ID, 'swg-auth-admin-level', true );

  // If the user is a WordPress Admin, send back level 50
  if ( user_can( $user, 'administrator' ) ) {
    $response['message'] = '50';

  // If an Admin Level exists in the user's metadata, send that value
  } elseif ( $level !== '' ) {
    $response['message'] = strval( absint( $level ) );

  // Not an Admin
  } else {
    $response['message'] = '0';
  }

  // JSON Encode our response so that the SWG server can understand it
  echo json_encode( $response );

  // Once we've responded, we don't want WordPress to continue
  die;

}
