<?php
if ( PHP_SAPI !== 'cli' ) exit;
define('ABSPATH', __DIR__);
define('SWG_OPS_KEYS',array('Demo'=>str_repeat('x',32)));
function add_action(...$args){}
function current_user_can($cap){return $cap==='manage_options' && !empty($GLOBALS['admin']);}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value){$GLOBALS['opts'][$key]=$value;}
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
require __DIR__.'/../c++/full-files/swg-main/ops/monitor.php';
$dir=sys_get_temp_dir().'/ops-alerts-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
$file=$dir.'/output.log';
try {
    $cursor=[];
    check_alert(ops_read_log($dir,$cursor)['state']==='unavailable');
    file_put_contents($file,"ERROR old\n");
    check_alert(!ops_read_log($dir,$cursor)['counts']);
    file_put_contents($file,"WARN message\nFATAL privatevalue\nORA-12345\nWarn",FILE_APPEND);
    $report=ops_read_log($dir,$cursor);
    check_alert($report['counts']===['warning'=>1,'fatal'=>1,'oracle'=>1]);
    check_alert(strpos(json_encode($report),'privatevalue')===false);
    file_put_contents($file,"ing next\n",FILE_APPEND);
    check_alert(ops_read_log($dir,$cursor)['counts']===['warning'=>1]);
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
    swg_ops_heartbeat($request);
    swg_ops_heartbeat($request);
    check_alert(count(get_option($prefix.'alerts'))===3);
    $html=render_alerts();
    foreach(['Pulse missing','Expected service','Fatal error','Oracle or listener','Warning reported'] as $text)
        check_alert(strpos($html,$text)!==false);
    check_alert(strpos($html,'privatevalue')===false);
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
    echo "Server alert checks passed\n";
} finally {
    foreach([$file,$file.'.old'] as $path)if(is_file($path))unlink($path);
    rmdir($dir);
}
