<?php
if ( PHP_SAPI !== 'cli' ) exit;
require_once __DIR__ . '/monitor.php';

$cfg = json_decode( file_get_contents( __DIR__ . '/monitor.json' ), true, 32, JSON_THROW_ON_ERROR );
$dir = getenv( 'SWG_OPS_DIR' );
$key = getenv( 'SWG_OPS_KEY' );
$url = preg_replace( '~/heartbeat/?$~D', '/recovery', $cfg['url'] ?? '', 1, $matched );
if ( ! $matched || parse_url( $url, PHP_URL_SCHEME ) !== 'https' ||
    ! preg_match( '/^[A-Za-z0-9_.-]{1,64}$/D', $cfg['galaxy'] ?? '' ) ||
    ! preg_match( '/^[A-Za-z0-9_-]{32,}$/D', $key ) || ! $dir || $dir[0] !== '/' || ! is_dir( $dir ) ) {
    throw new RuntimeException( 'Check the monitor URL, galaxy, environment and state directory.' );
}
$ctx = stream_context_create( array( 'ssl' => ops_tls_options( $cfg ), 'http' => array(
    'method' => 'POST', 'timeout' => 5, 'follow_location' => 0,
    'header' => "Content-Type: application/json\r\nX-SWG-Ops: $key\r\nX-SWG-Galaxy: " . $cfg['galaxy'] . "\r\n",
    'content' => '{}',
) ) );
$raw = @file_get_contents( $url, false, $ctx );
$headers = function_exists( 'http_get_last_response_headers' ) ? http_get_last_response_headers() : ( $http_response_header ?? array() );
if ( false === $raw || ! preg_match( '~^HTTP/\S+ 200\b~', $headers[0] ?? '' ) ||
    ! is_bool( $restart = json_decode( $raw, true )['restartMonitor'] ?? null ) ) {
    throw new RuntimeException( 'WordPress monitor recovery check failed.' );
}
if ( ! $restart ) exit;
umask( 0077 );
$lock = fopen( "$dir/control.lock", 'c' );
if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) throw new RuntimeException( 'Monitor control busy.' );
ops_require_idle( $dir );
// Only this fixed user service can be restarted. Never run a command supplied by WordPress.
passthru( '/usr/bin/systemctl --user restart swg-monitor.service', $status );
exit( $status );
