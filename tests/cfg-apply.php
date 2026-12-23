<?php
define('ABSPATH',__DIR__);
define('SWG_OPS_KEYS',['Test'=>str_repeat('a',32)]);
function add_action(...$args){}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function add_option($key,$value,...$args){
    if (isset($GLOBALS['opts'][$key])) return false;
    $GLOBALS['opts'][$key]=$value;
    return true;
}
function current_datetime(){return new DateTimeImmutable('2026-12-22');}
function wp_generate_uuid4(){return '12345678-1111-4444-8888-123456789012';}
function wp_nonce_field($action){echo htmlspecialchars($action);}
function current_user_can($cap){return $cap==='manage_options';}
function admin_url($s){return $s;}
function add_query_arg($a,$s){return $s.'?'.http_build_query($a);}
function esc_html($s){return htmlspecialchars($s);}
function esc_url($s){return esc_html($s);}
function esc_attr($s){return esc_html($s);}
function wp_json_encode($s){return json_encode($s);}
function settings_errors(){}
function verify_apply($ok){
    if (!$ok) throw new RuntimeException('Apply check failed at '.debug_backtrace()[0]['line']);
}
function preview_apply(){
    ob_start();
    require __DIR__.'/../swg-auth/admin/html/swg-auth-server-settings-html.php';
    return ob_get_clean();
}
require __DIR__.'/../swg-auth/includes/swg-event-calendar.php';
require __DIR__.'/../swg-auth/admin/swg-auth-server-monitor.php';
$prefix=swg_ops_prefix('Test');
$file='exe/linux/localOptions.cfg';
$opts=[
    'swg_event_calendar'=>['life'=>['auto'=>true]],
    'swg-auth-validateStationKey'=>'on',
    $prefix.'snapshot'=>['time'=>time(),'postgresql'=>['state'=>'ready','checked'=>time(),'ms'=>5],'cfgWrite'=>true,'nodes'=>[
        str_repeat('b',32)=>['name'=>'CentralServer','pid'=>90,'restart'=>true]
    ]],
    $prefix.'live_cfg'=>['time'=>time(),'files'=>[$file],'values'=>[
        'GameServer.lifeday'=>['off',$file],
        'GameServer.grantGift'=>['on',$file],
        'ConnectionServer.validateStationKey'=>['off',$file],
    ]]
];
$html=preview_apply();
verify_apply(substr_count($html,'name="changes[]"')===3);
verify_apply(substr_count($html,'<small>Scheduled</small>')===2);
verify_apply(!swg_cfg_queue('Test',[json_encode(['GameServer.lifeday',['on','off']])],'tester'));
$selected=[json_encode(['GameServer.lifeday',['off','on']]),json_encode(['GameServer.grantGift',['on','off']])];
$opts[$prefix.'snapshot']['time']-=40;
verify_apply(!swg_cfg_queue('Test',$selected,'tester'));
$opts[$prefix.'snapshot']['time']=time();
$opts[$prefix.'snapshot']['postgresql']['state']='readonly';
verify_apply(!swg_cfg_queue('Test',$selected,'tester'));
verify_apply(strpos(preview_apply(),'name="changes[]"')===false);
$opts[$prefix.'snapshot']['postgresql']['state']='ready';
verify_apply(swg_cfg_queue('Test',$selected,'tester'));
verify_apply(!swg_cfg_queue('Test',$selected,'tester'));
verify_apply(array_keys(get_option($prefix.'job')['edits'])===['GameServer.lifeday','GameServer.grantGift']);
verify_apply(strpos(preview_apply(),'name="changes[]"')===false);
require __DIR__.'/../c++/full-files/swg-main/ops/monitor.php';
$job=['before'=>['a'=>'CentralServer:','b'=>'stationchat:'],'node'=>['name'=>'CentralServer'],'target'=>'a'];
$central=['name'=>'CentralServer','scene'=>'','pid'=>10];
$chat=['name'=>'stationchat','scene'=>'','pid'=>11];
verify_apply(!ops_replaced($job,['c'=>$central,'b'=>$chat]));
verify_apply(ops_replaced($job,['c'=>$central,'d'=>$chat]));
verify_apply(!ops_replaced($job,['a'=>$central,'b'=>$chat]));
verify_apply(!ops_replaced($job,['c'=>$central]));
echo "CFG selection, queue and restart checks passed\n";
