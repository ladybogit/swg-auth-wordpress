<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
  die;
}

// Check if metrics are being sent
if ( isset( $_GET['action'] ) && $_GET['action'] === 'swg-auth-metrics' ) {

  // Decode the metrics data
  $data = json_decode( file_get_contents( 'php://input' ), true );
  $data = is_array( $data ) ? $data : array();

  // Check the secret key
  $configured_key = get_option( 'swg-auth-centralserver-key', '' );
  $provided_key = isset( $data['secretKey'] ) ? (string) $data['secretKey'] : '';
  if ( $configured_key === '' || $provided_key === '' || ! hash_equals( (string) $configured_key, $provided_key ) ) {
    // If it's incorrect, stop immediately
    status_header( 401 );
    header( 'Content-Type: application/json' );
    echo wp_json_encode( array( 'message' => 'Invalid metrics key' ) );
    die;
  }

  if ( ! isset( $data['totalPlayerCount'] ) || ! is_numeric( $data['totalPlayerCount'] ) ) {
    status_header( 400 );
    header( 'Content-Type: application/json' );
    echo wp_json_encode( array( 'message' => 'Invalid metrics payload' ) );
    die;
  }

  $data['totalPlayerCount'] = absint( $data['totalPlayerCount'] );

  // Add our own timestamp so that we know when this data was received
  $data['timestamp'] = time();
  // Keep only the readiness fields for each configured galaxy.
  foreach ( swg_ops_galaxies() as $galaxy => $unused ) {
    if ( is_string( $data['clusterName'] ?? null ) && 0 === strcasecmp( trim( $data['clusterName'] ), trim( $galaxy ) ) ) {
      swg_health_population(swg_ops_prefix($galaxy),$data['timestamp'],$data['totalPlayerCount']);
      $fields = array( 'timestamp', 'clusterName', 'webUpdateIntervalSeconds', 'clusterStartupTime',
        'timeClusterWentIntoLoadingState', 'preloadFinished', 'readyPlanetScenes', 'readyGameScenes', 'connectedServices' );
      update_option( swg_ops_prefix( $galaxy ) . 'readiness', array_intersect_key( $data, array_flip( $fields ) ), false );
    }
  }

  // Have we set a new record for the highest population?
  $old_data = get_option( 'swg-auth-metrics-data' );
	if ( ! is_array( $old_data ) || ! array_key_exists( 'highestPlayerCount', $old_data ) || $old_data['highestPlayerCount'] < $data['totalPlayerCount'] ) {
    // If so, save the data for our new record
    $data['highestPlayerCount'] = $data['totalPlayerCount'];
    $data['highestPlayerCountTimestamp'] = $data['timestamp'];
  } else {
    // If not, save the data from our most recent record
    $data['highestPlayerCount'] = $old_data['highestPlayerCount'];
    $data['highestPlayerCountTimestamp'] = $old_data['highestPlayerCountTimestamp'];
  }

  // Put the data into the database for later
  update_option( 'swg-auth-metrics-data', $data );

  // We're all done. We don't want WordPress to continue
  die;

}
