<?php
define('ABSPATH', __DIR__);
require __DIR__.'/../swg-auth/includes/swg-auth-veteran-time.php';
function get_user_meta($id,$key,$single) {return $GLOBALS['meta'][$key]??'';}
function update_user_meta($id,$key,$value) {$GLOBALS['meta'][$key]=$value;}
function check_timer($ok){if (!$ok) throw new RuntimeException('Veteran timer error at '.debug_backtrace()[0]['line']);}
date_default_timezone_set('America/New_York');
$user=(object)['ID'=>1,'user_registered'=>'2026-02-01 00:00:00'];
$start=strtotime($user->user_registered.' UTC');
$meta=['swg-auth-entitlement-entitled'=>2592000];
foreach ([-1=>0, 54000=>0, 86399=>0, 86400=>1, 172799=>1, 2592000=>30, 7775999=>89, 7776000=>90, 15552000=>180] as $seconds=>$days) {
    check_timer(swg_auth_veteran_days(swg_auth_veteran_seconds($user,$start+$seconds))===$days);
}
$meta['swg-auth-entitlement-override']=86400;
check_timer(swg_auth_veteran_days(swg_auth_veteran_seconds($user,$start+89*86400))===90);
$meta['swg-auth-entitlement-override']=0;
$user->user_registered=gmdate('Y-m-d H:i:s',time()-54000);
check_timer(swg_auth_veteran_days(swg_auth_refresh_veteran_time($user))===0);
check_timer($meta['swg-auth-entitlement-entitled']<86400);
$user->user_registered='0000-00-00 00:00:00';
check_timer(swg_auth_veteran_seconds($user)===0);
echo "Veteran time checks passed including legacy grant replacement and 90-day boundary.\n";
