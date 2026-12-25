<?php
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
define('SWG_OPS_KEYS',['Alpha'=>str_repeat('z',32)]);
function add_action(...$args){}
function get_option($k,$default=false){return $GLOBALS['db'][$k]??$default;}
function update_option($k,$v,$autoload=false){$GLOBALS['db'][$k]=$v;return true;}
function delete_option($k){if (!isset($GLOBALS['db'][$k])) return false; unset($GLOBALS['db'][$k]);return true;}
function add_option($k,$v,...$args){return !isset($GLOBALS['db'][$k]) && update_option($k,$v);}
function wp_get_current_user(){return (object)['user_login'=>'tester'];}
function wp_generate_uuid4(){return '12345678-1111-4444-8888-123456789012';}
function swg_cluster_names(){return ['Alpha'];}
function swg_cluster_groups(){return ['settings'=>'general'];}
function swg_cluster_option($g,$tab){return $g.'_'.$tab;}
function get_registered_settings(){return ['swg-auth-xpMultiplier'=>['group'=>'settings']];}
function sanitize_option($k,$v){return $v;}
function verify_health($ok){if (!$ok) throw new Exception('Health test failed at '.debug_backtrace()[0]['line']);}
require __DIR__.'/../swg-auth/admin/swg-auth-server-monitor.php';
require __DIR__.'/../c++/full-files/swg-main/ops/monitor.php';
$p=swg_ops_prefix('Alpha');
$now=time();
$id=md5('central');
$node=['name'=>'CentralServer','scene'=>'','restart'=>true,'pid'=>12];
$s=['time'=>$now,'nodes'=>[$id=>$node],'postgresql'=>['state'=>'ready','ms'=>2,'checked'=>$now]];
$raw=['version'=>2,'cpu'=>400,'session'=>$id,'deps'=>['php'=>'7.4.6'],'private'=>'must not escape'];
swg_health_collect($p,$s,[],$raw);
verify_health($s['host']['cpu']==100 && !isset($s['host']['private']) && $s['session']===$id);
$plan=['at'=>$now,'reason'=>'Test','minutes'=>5,'by'=>'operator'];
$db[$p.'schedule']=$plan;
$db[$p.'maintenance']=$now+60;
swg_health_tick($p,$s);
verify_health(!get_option($p.'job') && !get_option($p.'schedule'));
$db[$p.'maintenance']=0;
$db[$p.'schedule']=['at'=>$now-60]+$plan;
swg_health_tick($p,$s);
verify_health(!get_option($p.'job'));
$db[$p.'schedule']=$plan;
swg_health_tick($p,$s);
verify_health(get_option($p.'job')['target']===$id && !get_option($p.'schedule'));
delete_option($p.'job');
$db[$p.'schedule']=['minutes'=>10]+$plan;
swg_health_tick($p,$s);
verify_health(!get_option($p.'job'));
$hash=str_repeat('a',64);
$db[$p.'upgrade']=['expires'=>$now+30,'hash'=>$hash];
$s['host']['candidate']=$hash;
verify_health(swg_health_upgrade($p,$s)===$hash && swg_health_upgrade($p,$s)===null);
$s['host']['release']=$hash;
swg_health_upgrade($p,$s);
verify_health(!get_option($p.'upgrade'));
swg_health_population($p,900,3); swg_health_population($p,901,2); swg_health_population($p,1800,4);
verify_health(get_option($p.'population')===[900=>3,1800=>4]);
$row=[$now,'Error','LoginServer','offline',1,'Alpha'];
verify_health(swg_health_history([$row,$row])[0][4]===2);
verify_health(count(swg_health_history([$row+['session'=>'1'],$row+['session'=>'2']]))===2);
swg_health_collect($p,$s,['issues'=>['test'=>$row]],$raw);
verify_health(count(get_option($p.'resolved'))===1);
$profile=['format'=>'swg-profile-1','values'=>['swg-auth-xpMultiplier'=>'2']];
$changes=swg_profile_validate($profile,swg_profile_tabs('Alpha'));
verify_health($changes && swg_profile_commit('Alpha',$changes,'import'));
verify_health(get_option('Alpha_general')['swg-auth-xpMultiplier']==='2');
$previous=array_values(get_option($p.'revisions'))[0]['tabs'];
verify_health(swg_profile_commit('Alpha',$previous,'rollback') && !get_option('Alpha_general'));
$profile['values']['secret']='bad';
verify_health(!swg_profile_validate($profile,swg_profile_tabs('Alpha')));
$field='GameServer.xpMultiplier';
$db[$p.'log']=[['id'=>'revert','result'=>'complete','edits'=>[$field=>['1','2']]]];
$db[$p.'snapshot']=$s+['cfgWrite'=>true,'cfgTime'=>$now];
$db[$p.'live_cfg']=['values'=>[$field=>['3','exe/linux/localOptions.cfg']]];
verify_health(!swg_live_reverse('Alpha','revert'));
$db[$p.'live_cfg']['values'][$field][0]='2';
verify_health(swg_live_reverse('Alpha','revert') && get_option($p.'job')['edits'][$field]===['2','1']);
delete_option($p.'job');
$request=['id'=>wp_generate_uuid4(),'target'=>$id,'expires'=>$now+45,'minutes'=>10];
$dir=sys_get_temp_dir().'/swg-warning-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
$cwd=getcwd();
chdir($dir);
try {
    $job=ops_begin($request,$s['nodes'],$now);
    $native=static function($job,$action)use($now){verify_health($action==='warn10');return $now;};
    ops_advance($job,[],$s['nodes'],$now,$native,'ops_execute','ops_command',static function(){return true;});
    verify_health($job['due']===$now+600);
    $request['minutes']=1;
    verify_health(ops_begin($request,$s['nodes'],$now)['phase']==='changed');
} finally {
    chdir($cwd);
    if(is_file($dir.'/state.json'))unlink($dir.'/state.json');
    rmdir($dir);
}
echo "Health, schedules, warnings, updates and profile checks passed\n";
