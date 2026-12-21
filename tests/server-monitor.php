<?php
if ( PHP_SAPI !== 'cli' ) exit;
define( 'ABSPATH', __DIR__ );
define( 'SWG_OPS_KEYS', array( 'Test'=>str_repeat('x', 32) ) );
function add_action() {}
function get_option( $key, $default=false ) { return $GLOBALS['options'][$key] ?? $default; }
function update_option( $key, $value ) { $GLOBALS['options'][$key]=$value; }
function delete_option( $key ) { unset($GLOBALS['options'][$key]); }
function sanitize_text_field( $value ) { return trim($value); }
function current_user_can( $cap ) { return 'manage_options' === $cap; }
function esc_html( $s ) { return htmlspecialchars($s); }
function esc_attr( $s ) { return htmlspecialchars($s); }
function esc_url( $s ) { return $s; }
function admin_url( $s ) { return $s; }
function wp_nonce_field() {}
function absint( $value ) { return abs((int)$value); }
function verify_ops( $condition ) {
    if ( ! $condition ) throw new Exception('Failed at line ' . debug_backtrace()[0]['line']);
}
require __DIR__ . '/../swg-auth/admin/swg-auth-server-monitor.php';
require __DIR__ . '/../c++/full-files/swg-main/ops/monitor.php';
verify_ops(!ops_command(array('monitorOnly'=>true),array('name'=>'PlanetServer','scene'=>'naboo')));
verify_ops(ops_tls_options(array())===array('verify_peer'=>true,'verify_peer_name'=>true));
$dir = sys_get_temp_dir() . '/swg-ops-' . bin2hex(random_bytes(8));
mkdir($dir,0700);
chdir($dir);
$id=md5('planet');
$central=md5('central');
$nodes = array(
    $id=>array('name'=>'PlanetServer','scene'=>'naboo','pid'=>42,'restart'=>true),
    $central=>array('name'=>'CentralServer','scene'=>'','pid'=>43,'restart'=>true),
);
$req = array('id'=>'01234567-1234-1234-1234-0123456789ab','target'=>$id,'expires'=>1045);
$sent = array();
$native = function($job,$action) use (&$sent) { $sent[]=$action; return 1000; };
$count=0;
$execute = function() use (&$count){ $count++; return true; };
$job = ops_begin($req,$nodes,1000);
verify_ops(swg_ops_warning($job['node']) === 'Restart this planet 5 mins');
ops_advance($job, array(),$nodes,1000,$native,$execute);
verify_ops($job['due']===1300 && $sent===array('warn'));
$pending=$job;
ops_advance($job,array(),$nodes,1299,$native,$execute);
verify_ops($count===0);
ops_advance($job,array(),$nodes,1300,$native,$execute);
ops_advance($job,array(),$nodes,1301,$native,$execute);
verify_ops($count===1 && $job['phase']==='checking');
$new=$nodes;
$new[md5('new')]=$nodes[$id];
unset($new[$id]);
ops_advance($job,array(),$new,1302,$native,$execute);
verify_ops($job['phase']==='complete');
ops_advance($pending,array(),$new,1300,$native,$execute);
verify_ops($pending['phase']==='changed' && $count===1);
$job=ops_begin($req,$nodes,1000);
ops_advance($job,array(),$nodes,1000,function(){return false;},$execute);
verify_ops($job['phase']==='warning_failed' && $count===1);
$req['target']=$central;
$job=ops_begin($req,$nodes,1000);
verify_ops(swg_ops_warning($job['node'])==='restart 5 min all servers');
ops_advance($job,array(),$nodes,1000,$native,$execute);
$noCommand = $job;
ops_advance($noCommand,array(),$nodes,1300,$native,$execute);
verify_ops($noCommand['phase']==='failed' && end($sent)==='warn');
ops_advance($job,array(),$nodes,1300,$native,$execute,function(){return array('mock');});
verify_ops(end($sent)==='drain' && $count===1);
ops_advance($job,array(),$nodes,1302,$native,$execute);
verify_ops($count===1);
ops_advance($job,array(),array(),1360,$native,$execute);
verify_ops($count===2 && $job['phase']==='checking');
ops_advance($job,array(),$new,1361,$native,$execute);
verify_ops($job['phase']==='checking');
$new[md5('next')]=$nodes[$central];
unset($new[$central]);
ops_advance($job,array(),$new,1362,$native,$execute);
verify_ops($job['phase']==='complete');
$request = new class {
    public $data;
    public $key = '';
    function get_header($h){return $h==='X-SWG-Galaxy'?'Test':$this->key;}
    function get_json_params(){return $this->data;}
};
verify_ops(!swg_ops_auth($request));
$request->key=SWG_OPS_KEYS['Test'];
verify_ops(swg_ops_auth($request));
$saved = array('galaxy'=>'Other','key'=>str_repeat('y',32));
update_option('swg-auth-ops',$saved);
verify_ops(swg_ops_galaxies()['Other']===$saved['key']);
update_option('swg-auth-ops',array('galaxy'=>'Test','key'=>$saved['key']));
verify_ops(swg_ops_auth($request));
delete_option('swg-auth-ops');
verify_ops(!isset(swg_ops_galaxies()['Other']));
$prefix=swg_ops_prefix('Test');
$request->data=array('nodes'=>$nodes);
swg_ops_heartbeat($request);
ob_start();
swg_ops_page();
$html=ob_get_clean();
verify_ops(strpos($html,'Restart all servers')!==false && strpos($html,'Planet · naboo')!==false);
$GLOBALS['options'][$prefix.'snapshot']['time'] -= 25;
ob_start();
swg_ops_page();
$html=ob_get_clean();
verify_ops(strpos($html,'Monitor offline')!==false && strpos($html,'name="target"')===false);
update_option($prefix.'job',array('id'=>$req['id'],'target'=>$central,'phase'=>'queued','requested'=>time()));
verify_ops(swg_ops_heartbeat($request)['job']['target']===$central);
$request->data['status']=array('id'=>$req['id'],'phase'=>'countdown','due'=>time()+300);
verify_ops(swg_ops_heartbeat($request)['job']===null);
$request->data['status']['phase']='complete';
swg_ops_heartbeat($request);
verify_ops(!get_option($prefix.'job') && get_option($prefix.'log')[0]['result']==='complete');
unlink('state.json');
chdir(sys_get_temp_dir());
rmdir($dir);
echo "Server monitor checks passed\n";
