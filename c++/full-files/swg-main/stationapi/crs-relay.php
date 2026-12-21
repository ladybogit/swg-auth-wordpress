<?php
// Run as a single CLI service on the StationChat host. No incoming HTTP listener.
if ( PHP_SAPI !== 'cli' ) {
    exit;
}
function crs_request( $payload ) {
    global $endpoint, $secret;
    $context = stream_context_create( array( 'http' => array(
        'method' => 'POST', 'follow_location' => 0, 'timeout' => 15,
        'header' => "Content-Type: application/json\r\nX-SWG-CRS: $secret\r\n",
        'content' => json_encode( $payload, JSON_THROW_ON_ERROR ),
    ) ) );
    $response = @file_get_contents( $endpoint, false, $context );
    $headers = function_exists( 'http_get_last_response_headers' ) ? http_get_last_response_headers() : ( $http_response_header ?? array() );
    if ( false === $response || ! preg_match( '~^HTTP/\S+ 200\b~', $headers[0] ?? '' ) ) {
        throw new RuntimeException( 'WordPress request failed. Check TLS, URL and relay key.' );
    }
    return json_decode( $response, true, 32, JSON_THROW_ON_ERROR );
}

function crs_publish( $file, $content ) {
    if ( file_put_contents( "$file.tmp", $content ) !== strlen( $content ) || ! rename( "$file.tmp", $file ) ) {
        throw new RuntimeException( 'Could not publish spool file.' );
    }
}

function crs_tick( $clusters ) {
    clearstatcache();
    if ( is_file( 'result' ) ) {
        $result = file( 'result', FILE_IGNORE_NEW_LINES );
        if ( count( $result ) !== 2 || ! ctype_digit( $result[0] ) || ! (int) $result[0] ) {
            throw new RuntimeException( 'Invalid delivery receipt.' );
        }
        $ack = crs_request( array( 'id' => (int) $result[0], 'result' => $result[1] ) );
        if ( empty( $ack['ok'] ) ) {
            throw new RuntimeException( 'Receipt rejected by WordPress.' );
        }
        if ( is_file( 'active' ) && ! unlink( 'active' ) ) {
            throw new RuntimeException( 'Cannot remove completed job.' );
        }
        unlink( 'result' );
        return;
    }
    if ( is_file( 'ready' ) || is_file( 'active' ) ) {
        return;
    }
    $job = crs_request( array( 'id' => 0 ) );
    if ( ! isset( $job['id'] ) || ! is_int( $job['id'] ) ) {
        throw new RuntimeException( 'Unexpected dispatch response.' );
    }
    if ( ! $job['id'] ) {
        return;
    }
    $cluster = $clusters[ $job['cluster'] ] ?? '';
    $name = strtolower( $job['name'] );
    if ( ! is_string( $cluster ) || ! trim( $cluster ) || preg_match( '/[\r\n\x00]/', $cluster . $name ) ) {
        crs_publish( 'result', $job['id'] . "\nunavailable\n" );
        return;
    }
    $body = preg_replace( '/[\r\n\x00]+/', ' ', $job['message'] );
    crs_publish( 'ready', implode( "\n", array( $job['id'], (int) $job['station'], 'SOE+SWG+' . $cluster, $name, $body ) ) . "\n" );
}

$endpoint = getenv( 'SWG_CRS_URL' );
$secret = getenv( 'SWG_CRS_KEY' );
$dir = getenv( 'SWG_CRS_DIR' );
$clusters = json_decode( getenv( 'SWG_CRS_CLUSTERS' ) ?: '{}', true );
umask( 0077 );
if ( ! $dir || ! chdir( $dir ) || ! is_array( $clusters ) || ! $clusters || strlen( $secret ) < 32 ||
    preg_match( '/[\r\n]/', $secret ) || ! filter_var( $endpoint, FILTER_VALIDATE_URL ) ||
    'https' !== parse_url( $endpoint, PHP_URL_SCHEME ) ) {
    fwrite( STDERR, "Check SWG_CRS_DIR, SWG_CRS_CLUSTERS, SWG_CRS_KEY and SWG_CRS_URL.\n" );
    exit( 1 );
}
$lock = fopen( 'relay.lock', 'c' );
if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
    exit( 1 );
}
while ( true ) {
    try {
        crs_tick( $clusters );
    } catch ( Throwable $error ) {
        fwrite( STDERR, $error->getMessage() . "\n" );
        sleep( 10 );
    }
    sleep( 3 );
}
