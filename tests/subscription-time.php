<?php
if ( PHP_SAPI !== 'cli' ) exit;
define('ABSPATH', __DIR__);
require __DIR__.'/../swg-auth/includes/swg-auth-subscription.php';
require __DIR__.'/../swg-auth/includes/swg-auth-veteran-time.php';
function get_user_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function update_user_meta($id,$key,$value){$GLOBALS['meta'][$id][$key]=$value;}
function verify_window($ok){if (!$ok) throw new RuntimeException('Subscription check failed at '.debug_backtrace()[0]['line']);}
$start=strtotime('2026-03-15 12:34:56 UTC');
date_default_timezone_set('Europe/London');
verify_window(swg_auth_subscription_close_date(1)==='');
swg_auth_renew_subscription(1,$start);
verify_window(swg_auth_subscription_close_date(1)==='2026-04-14 12:34:56');
foreach ([0=>2592000,1=>2591999,86400=>2505600,2591999=>1,2592000=>0,3000000=>0] as $elapsed=>$expected) {
    verify_window(swg_auth_subscription_remaining(1,$start+$elapsed)===$expected);
}
swg_auth_renew_subscription(1,$start+86400);
verify_window(swg_auth_subscription_remaining(1,$start+86400)===2592000);
verify_window(swg_auth_subscription_remaining(2,$start)===0);
update_user_meta(1,'swg-auth-account-extract-close-date','2027-01-01');
verify_window(swg_auth_subscription_close_date(1)==='2027-01-01 00:00:00');

// Exercise the real auth handler, including its exit, with a local login fixture.
class WP_User {public $ID=1, $user_login='player', $user_registered='2025-01-01 00:00:00';}
function get_option($name,$default=''){
    if ($name==='swg-auth-approval-required' && ($GLOBALS['argv'][1]??'')==='pending') return 'on';
    return $name==='swg-auth-loginserver-key'?'fixture':$default;
}
function nocache_headers(){}
function wp_unslash($v){return $v;}
function swg_auth_station_id_from_wire($id){return 0;}
function swg_auth_attempt_key(...$args){return 'test';}
function get_transient($key){return false;}
function wp_authenticate_username_password(...$args){return ($GLOBALS['argv'][1]??'')==='failed'?false:new WP_User();}
if (($argv[1]??'')==='banned') update_user_meta(1,'swg-auth-banned','on');
function swg_auth_record_attempt($key){}
function user_can(...$args){return false;}
function swg_buddy_credit($id){}
function swg_auth_email_access($id){return true;}
function swg_auth_game_setting(...$args){return '';}
function absint($v){return abs((int)$v);}
$_GET=['action'=>'swg-auth'];
$_SERVER['REQUEST_METHOD']='POST';
$_POST=['user_name'=>'player','user_password'=>'fixture','secretKey'=>'fixture'];
$before=time();
ob_start();
register_shutdown_function(function() use ($before,$argv,$start){
    $response=json_decode(ob_get_clean(),true);
    if (isset($argv[1])) {
        $errors=[
            'failed'=>'Incorrect, your username or password is. Try again, you must.',
            'banned'=>'Banned, this account has been.',
            'pending'=>'Approved, your account is not yet. Patience, young Padawan.',
        ];
        verify_window($response['message']===$errors[$argv[1]]);
        verify_window(get_user_meta(1,'swg-auth-subscription-until',true)===$start+31*86400);
    } else {
        verify_window($response['message']==='success');
        verify_window($response['subscriptionSecondsRemaining']>=2592000-(time()-$before));
        verify_window(get_user_meta(1,'swg-auth-subscription-until',true)<=time()+2592000);
        verify_window($response['entitlementEntitledTime']>90);
    }
    echo "Subscription countdown and login checks passed\n";
});
require __DIR__.'/../swg-auth/includes/swg-auth-check.php';
