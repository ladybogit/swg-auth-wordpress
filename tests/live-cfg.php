<?php
require __DIR__.'/../swg-auth/admin/swg-live-cfg.php';
function verify_cfg($ok) { if (!$ok) throw new RuntimeException('CFG check failed at '.debug_backtrace()[0]['line']); }
$root=sys_get_temp_dir().'/cfg-'.bin2hex(random_bytes(6));
$dir=$root.'/exe/linux';
mkdir($dir,0700,true);
try {
    file_put_contents($dir.'/servercommon.cfg',"[GameServer]\nxpMultiplier=1\npassword=private\n.include \"localOptions.cfg\"\n");
    file_put_contents($dir.'/localOptions.cfg',"[GameServer]\nxpMultiplier=2.5\nspaceGcwNabooActive=false\n[CentralServer]\nstartPlanet=naboo\nstartPlanet=rori\n.include servercommon.cfg\n");
    $report=swg_cfg_scan($root);
    verify_cfg($report['skipped']===1 && count($report['values'])===4);
    verify_cfg($report['values']['GameServer.xpMultiplier']===array('2.5','exe/linux/localOptions.cfg'));
    verify_cfg($report['values']['GameServer.spaceGcwNabooActive'][0]==='off');
    verify_cfg(strpos(json_encode($report),'private')===false);
    $report['values']['unknown']=array('x','exe/linux/localOptions.cfg');
    verify_cfg(count(swg_cfg_clean($report)['values'])===4);
} finally {
    unlink($dir.'/localOptions.cfg');
    unlink($dir.'/servercommon.cfg');
    rmdir($dir); rmdir($root.'/exe'); rmdir($root);
}
define('ABSPATH',__DIR__);
function current_user_can($cap){return $cap==='manage_options';}
function swg_ops_galaxies(){return ['Test'=>''];}
function swg_ops_prefix($g){return 'test_';}
function swg_cfg_scheduled_values(){return [];}
function get_option($k,$default=''){
    global $report,$age,$filters;
    if ($k==='test_live_cfg') return $report+['time'=>time()-$age];
    if ($k==='test_snapshot') return ['time'=>time()];
    return isset($filters['pre_option_'.$k]) ? $filters['pre_option_'.$k]() : $default;
}
function admin_url($s){return $s;}
function add_query_arg($a,$b){return $b.'?'.http_build_query($a);}
function esc_attr($s){return htmlspecialchars($s);}
function esc_html($s){return htmlspecialchars($s);}
function esc_url($s){return htmlspecialchars($s);}
function wp_json_encode($s){return json_encode($s);}
function settings_errors(){}
function settings_fields($s){}
function submit_button($s){}
function add_filter($k,$f){$GLOBALS['filters'][$k]=$f;}
function remove_filter($k,$f){unset($GLOBALS['filters'][$k]);}
function do_settings_sections($s){echo 'XP='.get_option('swg-auth-xpMultiplier','1').'!';}
function render_cfg($page,$query=[]){
    $_GET=['tab'=>$page]+$query;
    ob_start();
    include __DIR__.'/../swg-auth/admin/html/swg-auth-server-settings-html.php';
    return ob_get_clean();
}
$age=0;
verify_cfg(strpos(render_cfg('live'),'exe/linux/localOptions.cfg')!==false);
verify_cfg(strpos(render_cfg('general'),'XP=1!')!==false);
verify_cfg(strpos(render_cfg('general',['source'=>'live','settings-updated'=>'true']),'XP=1!')!==false);
verify_cfg(strpos(render_cfg('general',['source'=>'live']),'XP=2.5!')!==false && empty($filters));
$age=100;
verify_cfg(strpos(render_cfg('general',['source'=>'live']),'XP=1!')!==false);
$map=swg_cfg_map();
verify_cfg($map['Custom.reverseEngineeringBonusMultiplier'][0]==='swg-auth-reverseEngineeringBonusMultiplier');
verify_cfg($map['GameServer.spawnAllResources'][0]==='swg-auth-spawnAllResources');
function add_action(...$args){}
require __DIR__.'/../swg-auth/admin/swg-auth-server-settings.php';
ob_start();
swg_auth_spaceGcwPrepatoryTime_html([]);
verify_cfg(strpos(ob_get_clean(),'name="swg-auth-spaceGcwPrepatoryTime"')!==false);
echo "Live CFG checks passed\n";
function swg_ops_pg_state($snapshot){return 'ready';}
function swg_ops_pg_summary($snapshot){return 'PostgreSQL ready';}
