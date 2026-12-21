<?php
// Offline checks only. No WordPress, mail, or Oracle connections.
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function wp_hash( $value ) { return md5( $value ); }
function get_transient( $key ) { return $GLOBALS['counts'][$key] ?? false; }
function set_transient( $key, $value, $ttl ) {
    if ( 600 !== $ttl ) throw new Exception( 'Unexpected cooldown' );
    $GLOBALS['counts'][$key] = $value;
}
function esc_html( $text ) { return $text; }
function wp_die( $text, $title, $args ) { throw new RuntimeException( $text, $args['response'] ); }
class WP_Error {
    function get_error_message() { return 'Wait'; }
}
class WP_User { public $ID = 1, $user_login = 'fixture'; }
function wp_unslash( $value ) { return $value; }
function get_option( $key, $default = '' ) {
    return array( 'swg-auth-loginserver-key' => 'fixture', 'swg-auth-approval-required' => 'on' )[$key] ?? $default;
}
function nocache_headers() {}
function wp_authenticate_username_password() { return new WP_User(); }
function user_can() { return false; }
function get_user_meta( $id, $key ) { return 'swg-auth-banned' === $key && 'banned' === $GLOBALS['case'] ? 'on' : ''; }
function update_user_meta() { throw new Exception( 'Denied user was modified' ); }
require __DIR__ . '/../swg-auth/includes/swg-auth-login.php';
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
for ( $i = 0; $i < 10; $i++ ) swg_auth_check_web_limit( 'register' );
try {
    swg_auth_check_web_limit( 'register' );
    throw new Exception( 'Registration limit missing' );
} catch ( RuntimeException $e ) {
    if ( 429 !== $e->getCode() ) throw $e;
}
swg_auth_check_web_limit( 'login' );
$case = $argv[1] ?? 'banned';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_GET['action'] = 'swg-auth';
$_POST = array( 'user_name' => 'fixture', 'user_password' => 'fixture', 'secretKey' => 'fixture', 'stationID' => 123 );
ob_start();
register_shutdown_function( function () use ( $case ) {
    $result = json_decode( ob_get_clean(), true );
    $expected = 'banned' === $case ? 'This account has been banned' : 'This account has not yet been approved';
    if ( array( 'message' => $expected ) !== $result ) exit( 1 );
    echo "Rate limit and $case checks passed\n";
} );
require __DIR__ . '/../swg-auth/includes/swg-auth-check.php';
