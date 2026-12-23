<?php
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__);
function add_action(...$args){}
function add_shortcode($tag,$fn){$GLOBALS['support']=$fn;}
function swg_auth_load_crate_style(){}
function is_user_logged_in(){return $GLOBALS['logged'];}
function current_user_can($cap){return !empty($GLOBALS['staff']);}
function get_current_user_id(){return 7;}
function get_user_meta(...$args){return $GLOBALS['station'];}
function get_the_ID(){return -1;}
function home_url($path){return $path;}
function admin_url($path){return $path;}
function wp_login_url($path){return '/login/';}
function esc_url($s){return htmlspecialchars($s);}
function esc_html($s){return htmlspecialchars($s);}
function esc_attr($s){return htmlspecialchars($s);}
function add_query_arg($k,$v,$url){return "$url?$k=$v";}
function wp_nonce_field($action){}
function absint($n){return abs((int)$n);}
function swg_auth_get_native_account_data($station,$characters_only){
    check_support($characters_only === true);
    return ['characters_loaded'=>$GLOBALS['loaded'],'characters'=>[['CHARACTER_NAME'=>'Arden','CLUSTER_ID'=>1,'OBJECT_ID'=>5,'ENABLED'=>$GLOBALS['enabled']]]];
}
$wpdb=new class {
    public $prefix='wp_', $ticket;
    function prepare($sql,...$args){return $sql;}
    function get_row($sql){return $this->ticket;}
    function get_results($sql){
        if (!isset($_GET['crs_ticket'])) return [$this->ticket];
        return [(object)['parent'=>42,'state'=>'sent','author'=>2,'created'=>'2026-12-22 10:20','body'=>'We are checking the waypoint.']];
    }
};
$wpdb->ticket=(object)['id'=>42,'subject'=>'Missing quest waypoint','parent'=>0,'state'=>'open','avatar'=>'Arden',
    'author'=>7,'station'=>1,'galaxy'=>1,'created'=>'2026-12-22 10:00','body'=>'The map shows <no marker>.'];
require __DIR__.'/../swg-auth/includes/swg-auth-tickets.php';
function check_support($ok){if(!$ok)throw new Exception('Failed at line '.debug_backtrace()[0]['line']);}
$logged=false;
$guest=$support();
check_support(strpos($guest,'crate-bar')!==false && strpos($guest,'Sign in')!==false);
$logged=true;
$station=0;
$loaded=false;
$enabled='Y ';
check_support(strpos($support(),'No Station ID')!==false);
$station=1;
check_support(strpos($support(),'lookup is unavailable')!==false);
$loaded=true;
$enabled='N';
check_support(strpos($support(),'No enabled characters')!==false);
$enabled='Y ';
$list=$support();
foreach(['crate-list','name="character"','name="subject"','name="body"','Open ticket'] as $text)
    check_support(strpos($list,$text)!==false);
$_GET['crs_ticket']=42;
$thread=$support();
foreach(['crs-staff','crs-player','&lt;no marker&gt;','Update ticket'] as $text)
    check_support(strpos($thread,$text)!==false);
check_support(strpos(swg_crs_render(true),'Reply and queue StationChat')===false);
$staff=true;
check_support(strpos(swg_crs_render(true),'Reply and queue StationChat')!==false);
$staff=false;
$wpdb->ticket->state='closed';
check_support(strpos($support(),'<form')===false);
$wpdb->ticket->author=9;
check_support(strpos($support(),'Ticket unavailable')!==false);
echo "Support ticket views passed\n";
