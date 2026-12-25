<?php
if ( PHP_SAPI !== 'cli' ) exit;
define('ABSPATH', __DIR__);
define('SWG_OPS_KEYS',array('Demo'=>str_repeat('x',32)));
function add_action(...$args){}
function swg_cluster_names(){return ['Demo'];}
function swg_cluster_groups(){return [];}
function wp_nonce_field($action){}
function current_user_can($cap){return $cap==='manage_options' && !empty($GLOBALS['admin']);}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value){
    $GLOBALS['opts'][$key]=$value;
    $GLOBALS['writes'][$key]=($GLOBALS['writes'][$key]??0)+1;
    return true;
}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}
function esc_attr($s){return esc_html($s);}
function esc_url($s){return esc_html($s);}
function wp_unslash($s){return $s;}
function admin_url($s){return $s;}
function selected($a,$b){if($a===$b)echo 'selected';}
function absint($n){return abs((int)$n);}
function sanitize_text_field($s){return trim(strip_tags($s));}
function check_alert($ok){if(!$ok)throw new Exception('Failed at line '.debug_backtrace()[0]['line']);}
function render_alerts(){ob_start();swg_ops_alerts_page();return ob_get_clean();}
require __DIR__.'/../swg-auth/admin/swg-auth-server-monitor.php';
$metrics = array('timestamp'=>time(),'clusterName'=>'Demo','preloadFinished'=>1);
$proc = array('name'=>'SwgGameServer','scene'=>'naboo','pid'=>12);
check_alert(swg_ops_galaxy_readiness('Demo',$metrics)==='Ready for players');
check_alert(swg_ops_readiness($proc,true,'Demo',$metrics)==='Unverified');
$proc['signal']='central';
check_alert(swg_ops_readiness($proc,true,'Demo',$metrics)==='Connected to CentralServer');
check_alert(swg_ops_readiness($proc,false,'Demo',$metrics)==='Unknown');
check_alert(swg_ops_readiness(array('pid'=>0)+$proc,true,'Demo',$metrics)==='Offline');
check_alert(swg_ops_readiness(array('responseIssue'=>'stopped')+$proc,true,'Demo',$metrics)==='Not responding (paused)');
check_alert(swg_ops_readiness(array('name'=>'stationchat','pid'=>91,'signal'=>'udp'),true,'Demo',$metrics)==='UDP bound');
$recovery = swg_ops_prefix('RecoveryTest');
$GLOBALS['opts'][$recovery.'snapshot'] = array('time'=>1000);
check_alert(!swg_ops_recovery_due($recovery,1059));
$GLOBALS['opts'][$recovery.'job'] = array('phase'=>'countdown');
check_alert(!swg_ops_recovery_due($recovery,1060));
unset($GLOBALS['opts'][$recovery.'job']);
check_alert(swg_ops_recovery_due($recovery,1060));
check_alert(!swg_ops_recovery_due($recovery,1359));
$GLOBALS['opts'][$recovery.'snapshot'] = array('time'=>1360);
$GLOBALS['opts'][$recovery.'recovery'] = array('until'=>1480);
check_alert(swg_ops_recovery_due($recovery,1360));
check_alert(!swg_ops_recovery_due($recovery,1361));
require __DIR__.'/../c++/full-files/swg-main/ops/monitor.php';
$dir=sys_get_temp_dir().'/ops-alerts-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
$file=$dir.'/output.log';
try {
    $cursor=[];
    check_alert(ops_read_log($dir,$cursor)['state']==='unavailable');
    file_put_contents($file,"ERROR old\n");
    check_alert(!ops_read_log($dir,$cursor)['counts']);
    file_put_contents($file,"WARN message <script> &amp;\nFATAL password=privatevalue\nPostgreSQL connection failed:  original message\nWarn",FILE_APPEND);
    $report=ops_read_log($dir,$cursor);
    check_alert($report['counts']===['warning'=>1,'fatal'=>1,'postgresql'=>1]);
    check_alert(strpos(json_encode($report),'privatevalue')===false);
    check_alert($report['lines']['postgresql']===['PostgreSQL connection failed:  original message']);
    check_alert($report['lines']['fatal']===['[Sensitive log line withheld]']);
    file_put_contents($file,"ing next\n",FILE_APPEND);
    check_alert(ops_read_log($dir,$cursor)['lines']['warning']===['Warning next']);
    file_put_contents($file,str_repeat("ERROR test\n",40)."ERROR \xff\n",FILE_APPEND);
    $burst=ops_read_log($dir,$cursor);
    check_alert($burst['counts']['error']===41 && count($burst['lines']['error'])===32);
    check_alert(json_encode($burst)!==false);
    $tailCursor=[];
    $tail=ops_read_log($dir,$tailCursor,true);
    check_alert($tail['recent'] && count($tail['lines']['error'])===32);
    check_alert(end($tail['lines']['error'])==='[Invalid text encoding. See output.log.]');
    check_alert(!ops_read_log($dir,$tailCursor)['counts']);
    rename($file,$file.'.old');
    file_put_contents($file,"bind failed\n");
    check_alert(ops_read_log($dir,$cursor)['counts']===['bind'=>1]);
    check_alert(render_alerts()==='');
    $admin=true;
    check_alert(strpos(render_alerts(),'No heartbeat received')!==false);
    $request=new class {
        public $data;
        function get_header($h){return 'Demo';}
        function get_json_params(){return $this->data;}
    };
    $report['id']=str_repeat('a',24);
    $report['counts']['privatevalue']=4;
    $request->data=['nodes'=>[md5('a')=>['pid'=>23,'name'=>'TaskManager','blocked'=>['missingPulse']],
        md5('b')=>['pid'=>0,'name'=>'LoginServer']],'logReport'=>$report];
    $prefix=swg_ops_prefix('Demo');
    $request->data['postgresql']=['state'=>'ready','age'=>2,'ms'=>35,'user'=>'privatevalue'];
    swg_ops_heartbeat($request);
    $snap=get_option($prefix.'snapshot');
    check_alert(strpos(swg_ops_pg_summary($snap),'35 ms')!==false);
    check_alert(!isset($snap['postgresql']['user']));
    $snap['postgresql']['checked']-=60;
    check_alert(swg_ops_pg_state($snap)==='unknown');
    $request->data['postgresql']['state']='unavailable';
    swg_ops_heartbeat($request);
    check_alert(strpos(render_alerts(),'Connection failed')!==false);
    $request->data['postgresql']['state']='ready';
    swg_ops_heartbeat($request);
    check_alert(count(get_option($prefix.'alerts'))===3);
    check_alert(get_option($prefix.'snapshot')['logMode']==='lines');
    check_alert(!empty(get_option($prefix.'snapshot')['lastLogText']));
    $html=render_alerts();
    foreach(['Pulse missing','Expected service','Fatal error','PostgreSQL database','Warning reported'] as $text)
        check_alert(strpos($html,$text)!==false);
    check_alert(strpos($html,'privatevalue')===false);
    check_alert(strpos($html,'PostgreSQL connection failed:  original message')!==false);
    check_alert(strpos($html,'WARN message &lt;script&gt; &amp;amp;')!==false);
    check_alert(substr_count($html,'<details>')===6 && strpos($html,'Resolved · Connection failed')!==false && strpos($html,'Confirm Clear Log')!==false);
    check_alert(strpos($html,'<td>Demo</td>')!==false);
    $opts[$prefix.'alerts'][]=[time(),'Error','output.log','Legacy event',1];
    check_alert(strpos(render_alerts(),'No original line was captured')!==false);
    $_GET['severity']='Warning';
    check_alert(strpos(render_alerts(),'Fatal error')===false);
    $_GET=[];
    $opts[$prefix.'snapshot']['time']-=30;
    check_alert(strpos(render_alerts(),'No heartbeat for')!==false);
    unset($request->data['logReport']);
    swg_ops_heartbeat($request);
    check_alert(strpos(render_alerts(),'Heartbeat resumed')!==false);
    check_alert(strpos(render_alerts(),'update the Linux monitor')!==false);
    for($i=0;$i<105;$i++){
        $report['id']=substr(md5($i),0,24);
        $request->data['logReport']=$report;
        swg_ops_heartbeat($request);
    }
    check_alert(count(get_option($prefix.'alerts'))===100);
    $opts[$prefix.'log']=[['result'=>'failed','finished'=>time()-10,'label'=>'Restart test']];
    $admin=false;
    check_alert(!swg_ops_clear_alert_history('Demo',''));
    $admin=true;
    check_alert(!swg_ops_clear_alert_history('unknown',''));
    check_alert(!swg_ops_clear_alert_history('Demo','invalid'));
    check_alert(swg_ops_clear_alert_history('Demo','Warning'));
    check_alert(array_unique(array_column(get_option($prefix.'alerts'),1))===['Error']);
    check_alert(strpos(render_alerts(),'Restart test')!==false);
    check_alert(swg_ops_clear_alert_history('',''));
    check_alert(get_option($prefix.'alerts')===[] && count(get_option($prefix.'log'))===1);
    check_alert(strpos(render_alerts(),'Restart test')===false && strpos(render_alerts(),'Pulse missing')!==false);
    $request->data['logReport']['id']=str_repeat('d',24);
    swg_ops_heartbeat($request);
    check_alert(count(get_option($prefix.'alerts'))===3);
    $tail['id']=str_repeat('e',24);
    $request->data['logReport']=$tail;
    swg_ops_heartbeat($request);
    check_alert(strpos(render_alerts(),'Recent log scan')!==false);
    check_alert(strpos(render_alerts(),'Warning next')!==false);
    check_alert(strpos(render_alerts(),'privatevalue')===false);
    $request->data['config']=['values'=>[], 'files'=>[]];
    swg_ops_heartbeat($request);
    $opts[$prefix.'snapshot']['cfgTime']=time()-85;
    swg_ops_heartbeat($request);
    check_alert($writes[$prefix.'live_cfg']===1);
    check_alert($opts[$prefix.'snapshot']['cfgTime']>=time()-1);
    $opts[$prefix.'snapshot']['cfgTime']=1;
    unset($request->data['config']);
    swg_ops_heartbeat($request);
    check_alert($opts[$prefix.'snapshot']['cfgTime']===1);
    $request->data['config']=['values'=>[], 'files'=>['exe/linux/localOptions.cfg']];
    swg_ops_heartbeat($request);
    check_alert($writes[$prefix.'live_cfg']===2);
    $old=swg_ops_prefix('Retired');
    $opts['swg-auth-ops']=['keys'=>['Retired'=>str_repeat('r',32)]];
    $opts[$old.'alerts']=[[time(),'Warning','Monitor','Archived warning',1]];
    $html=render_alerts();
    check_alert(strpos($html,'Retired')===false && strpos($html,'Archived warning')===false);
    check_alert(get_option($old.'live_archive')['alerts']===$opts[$old.'alerts']);
    check_alert(swg_ops_clear_alert_history('','') && count($opts[$old.'alerts'])===1);
    check_alert($writes[$old.'live_archive']===1);
    echo "Server alert and configuration heartbeat checks passed\n";
} finally {
    foreach([$file,$file.'.old'] as $path)if(is_file($path))unlink($path);
    rmdir($dir);
}
