<?php
// Run with php -n tests/galaxy-config.php from the plugin directory.
if (PHP_SAPI !== 'cli') exit;
if (extension_loaded('oci8')) exit("Use php -n to run without OCI8.\n");
define('ABSPATH', __DIR__);
function verify_cluster($ok) {
    if (!$ok) throw new RuntimeException('Cluster check failed at '.debug_backtrace()[0]['line']);
}
function swg_auth_oci_connect(){return true;}
if (!function_exists('oci_parse')) {
    function oci_parse($db,$sql){return (object)['names'=>['Alpha','Beta']];}
    function oci_execute($stmt){return true;}
    function oci_fetch_assoc($stmt){return $stmt->names ? ['NAME'=>array_shift($stmt->names)] : false;}
    function oci_error($stmt){return false;}
    function oci_free_statement($stmt){}
}
function add_action(...$args){}
function add_filter($key,$fn,$priority){$GLOBALS['hooks'][$key]=$fn;}
function remove_filter($key,$fn,$priority){unset($GLOBALS['hooks'][$key]);}
function get_option($key,$default=false){
    $fn=$GLOBALS['hooks']['pre_option_'.$key]??null;
    return $fn ? $fn() : ($GLOBALS['data'][$key]??$default);
}
function update_option($key,$value,$autoload){
    if ($key===($GLOBALS['failWrite']??null)) return false;
    $GLOBALS['data'][$key]=$value;
    return true;
}
function esc_html($text){return htmlspecialchars($text);}
function get_registered_settings(){return $GLOBALS['registered'];}
function register_setting($group,$key,$args){$GLOBALS['registered'][$key]=['group'=>$group]+$args;}
function add_settings_section(...$args){}
function add_settings_field(...$args){}
function sanitize_option($key,$value){
    $fn=$GLOBALS['registered'][$key]['sanitize_callback']??null;
    return is_callable($fn) ? $fn($value) : $value;
}
function absint($v){return abs((int)$v);}
function current_datetime(){return new DateTimeImmutable('2026-12-24');}
function add_settings_error(...$args){}
function get_site_url(){return 'https://example.test';}
function nocache_headers(){}
function current_user_can($cap){return false;}
function is_ssl(){return true;}
function wp_unslash($v){return $v;}
require __DIR__.'/../includes/swg-galaxy-config.php';
require __DIR__.'/../includes/swg-event-calendar.php';
require __DIR__.'/../admin/swg-auth-server-monitor.php';
require __DIR__.'/../admin/swg-auth-server-settings.php';
require __DIR__.'/../admin/swg-auth-settings.php';
swg_auth_server_settings();
register_setting('swg-event-calendar','swg_event_calendar',['sanitize_callback'=>'swg_event_validate']);
verify_cluster(swg_cluster_names()===['Alpha','Beta']);
$data=['swg-auth-xpMultiplier'=>'1','swg-auth-ops'=>['galaxy'=>'Alpha','key'=>str_repeat('a',32)]];
$group='swg-auth-general-server-settings';
verify_cluster(!swg_cluster_save_tab('Unknown',$group,[]));
verify_cluster(swg_cluster_save_tab('Alpha',$group,['swg-auth-xpMultiplier'=>'2','swg-auth-cluster-name'=>'Beta']));
verify_cluster(swg_with_cluster('Beta',function(){return get_option('swg-auth-xpMultiplier');})==='1');
verify_cluster(swg_cluster_save_tab('Beta',$group,['swg-auth-xpMultiplier'=>'3']));
verify_cluster(swg_cluster_save_tab('Alpha','swg-event-calendar',['swg_event_calendar'=>['life'=>['auto'=>1]]]));
verify_cluster(swg_cluster_save_tab('Beta','swg-auth-custom-server-settings',['swg-auth-custom-server-setting'=>'betaOnly=true']));
foreach (['Alpha'=>'2','Beta'=>'3'] as $name=>$xp) {
    swg_with_cluster($name,function() use ($name,$xp) {
        verify_cluster(get_option('swg-auth-cluster-name')===$name);
        verify_cluster(get_option('swg-auth-xpMultiplier')===$xp);
        $scheduled=swg_cfg_scheduled_values();
        verify_cluster(isset($scheduled['GameServer.lifeday'])===($name==='Alpha'));
        $proposals=swg_cfg_proposals(['GameServer.xpMultiplier'=>['1','exe/linux/localOptions.cfg']]);
        verify_cluster($proposals['GameServer.xpMultiplier']===['1',$xp]);
    });
}
verify_cluster(empty($hooks) && get_option('swg-auth-xpMultiplier')==='1');
$data['swg-auth-ops']=swg_auth_validate_ops(['keys'=>['Beta'=>str_repeat('b',32)]]);
verify_cluster(count(swg_ops_galaxies())===2 && swg_ops_galaxies()['Alpha']===str_repeat('a',32));
$configured=swg_ops_galaxies();
$prefix=swg_ops_prefix('Beta');
$archive=$prefix.'live_archive';
$data[$prefix.'alerts']=['old'];
verify_cluster(swg_ops_filter_live($configured,[])===$configured && !isset($data[$archive]));
$failWrite=$archive;
ob_start();
verify_cluster(swg_ops_filter_live($configured,['Alpha'])===$configured);
verify_cluster(strpos(ob_get_clean(),'remains visible')!==false);
unset($failWrite);
verify_cluster(array_keys(swg_ops_filter_live($configured,['Alpha']))===['Alpha']);
verify_cluster($data[$archive]['alerts']===['old'] && $data[$archive]['settings']['general']['swg-auth-xpMultiplier']==='3');
verify_cluster(strpos(serialize($data[$archive]),$configured['Beta'])===false);
$data[$prefix.'alerts']=['new'];
verify_cluster(array_keys(swg_ops_filter_live($configured,[]))===['Alpha']);
verify_cluster(array_keys(swg_ops_filter_live($configured,['Alpha']))===['Alpha'] && $data[$archive]['alerts']===['old']);
verify_cluster(swg_ops_live_galaxies()===$configured && !$data[$archive]['hidden']);
verify_cluster(swg_ops_filter_live($configured,[])===$configured && swg_ops_galaxies()===$configured);
swg_ops_filter_live($configured,['Alpha']);
verify_cluster($data[$archive]['alerts']===['new']);
verify_cluster(swg_ops_live_galaxies()===$configured);
verify_cluster(swg_auth_validate_ops(['keys'=>['Beta'=>str_repeat('a',32)]])===$data['swg-auth-ops']);
$_GET=['action'=>'swg-auth-webcfg','galaxy'=>'Beta'];
verify_cluster(!swg_cluster_can_export('Beta'));
$_SERVER['HTTP_X_SWG_OPS']=str_repeat('b',32);
verify_cluster(!swg_cluster_can_export('Alpha') && swg_cluster_can_export('Beta'));
ob_start();
register_shutdown_function(function(){
    $cfg=ob_get_clean();
    verify_cluster(substr_count($cfg,'clusterName=Beta')===3 && strpos($cfg,'clusterName=Alpha')===false);
    verify_cluster(strpos($cfg,'xpMultiplier=3')!==false && strpos($cfg,'betaOnly=true')!==false);
    echo "Two-galaxy config, calendar, monitor and WebCFG checks passed\n";
});
swg_cluster_webcfg();
