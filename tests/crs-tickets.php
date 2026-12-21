<?php
// Standalone PHP test without a live WordPress database or galaxy.
if ( PHP_SAPI !== 'cli' ) exit;
define( 'ABSPATH', __DIR__ );
define( 'SWG_CRS_KEY', str_repeat( 'x', 32 ) );
function add_action() {}
function add_shortcode() {}
function absint( $n ) { return abs( (int) $n ); }
function get_current_user_id() { return 7; }
function get_user_meta() { return 42; }
function current_user_can() { return false; }
function swg_auth_get_native_account_data( $station ) {
    return array( 'characters' => array(
        array( 'ENABLED'=>'Y', 'OBJECT_ID'=>'999', 'CLUSTER_ID'=>'2', 'CHARACTER_NAME'=>'Pilot Example' ),
        array( 'ENABLED'=>'N', 'OBJECT_ID'=>'998', 'CLUSTER_ID'=>'2', 'CHARACTER_NAME'=>'Disabled' ),
    ) );
}
function check_crs( $ok ) {
    if ( ! $ok ) throw new Exception( 'Failed at ' . debug_backtrace()[0]['line'] );
}
class CrsRequest {
    public $params = array();
    public $key = '';
    function get_param( $key ) { return $this->params[ $key ] ?? null; }
    function get_header() { return $this->key; }
}
class CrsDb {
    public $prefix = 'wp_';
    public $state = 'queued';
    public $ticket;
    function prepare( $q, $v ) { return sprintf( $q, $v ); }
    function get_row( $q ) {
        if ( false !== strpos( $q, "state='queued'" ) ) {
            return 'queued' === $this->state ? (object) array( 'id'=>9, 'parent'=>1, 'body'=>'Hello' ) : null;
        }
        return $this->ticket;
    }
    function update( $table, $data, $where ) {
        if ( 9 !== $where['id'] || ( isset( $where['state'] ) && $where['state'] !== $this->state ) ) return 0;
        $this->state = $data['state'];
        return 1;
    }
    function get_var() { return $this->state; }
}
require __DIR__ . '/../swg-auth/includes/swg-auth-tickets.php';
$wpdb = new CrsDb();
$wpdb->ticket = (object) array( 'id'=>1, 'author'=>7, 'station'=>42, 'galaxy'=>2, 'object_id'=>'999', 'avatar'=>'Pilot Example' );
$r = new CrsRequest();
check_crs( ! swg_crs_bridge_auth( $r ) );
$r->key = SWG_CRS_KEY;
check_crs( swg_crs_bridge_auth( $r ) );
check_crs( count( swg_crs_characters( 42 ) ) === 1 );
check_crs( swg_crs_thread( 1, false ) === $wpdb->ticket );
check_crs( ! swg_crs_thread( 1, true ) );
$wpdb->ticket->author = 8;
check_crs( ! swg_crs_thread( 1, false ) );
$wpdb->ticket->author = 7;
$job = swg_crs_dispatch( $r );
check_crs( $job === array( 'id'=>9, 'station'=>42, 'cluster'=>2, 'name'=>'Pilot', 'message'=>'[CRS #1] Hello' ) );
check_crs( swg_crs_dispatch( $r )['id'] === 0 );
$r->params = array( 'id'=>9, 'result'=>'offline_mail' );
check_crs( swg_crs_dispatch( $r )['ok'] && swg_crs_dispatch( $r )['ok'] );
check_crs( 'offline_mail' === $wpdb->state );
$r->params = array();
$wpdb->state = 'queued';
$wpdb->ticket->station = 43;
check_crs( ! swg_crs_dispatch( $r )['id'] && 'unverified' === $wpdb->state );
echo "Ticket ownership, character mapping, dispatch and receipt checks passed.\n";
