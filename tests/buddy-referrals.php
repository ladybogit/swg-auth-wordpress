<?php
// CLI only. Pass a local wp-load.php path to use the WordPress DB adapter.
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit("Usage: php tests/buddy-referrals.php path/to/wp-load.php\n");
define('SHORTINIT',true);
require $argv[1];
remove_all_actions('register_new_user');
require __DIR__.'/../swg-auth/includes/swg-auth-referrals.php';
function check_buddy($ok) {
    if (!$ok) throw new RuntimeException('Referral check failed at '.debug_backtrace()[0]['line']);
}
function get_userdata($id) {return $id===10;}
function get_user_meta($id,$key,$single) {
    global $wpdb,$stale;
    if ($stale && $key==='swg-buddy-status') return 'pending:3';
    return $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id=%d AND meta_key=%s",$id,$key)) ?? '';
}
function add_user_meta($id,$key,$value,$unique) {
    global $wpdb;
    return $wpdb->insert($wpdb->usermeta,['user_id'=>$id,'meta_key'=>$key,'meta_value'=>$value]);
}
function get_users($args) {
    global $wpdb;
    return $wpdb->get_col($wpdb->prepare("SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value=%s",$args['meta_key'],$args['meta_value']));
}
$wpdb->usermeta='swg_test_'.bin2hex(random_bytes(6));
check_buddy(false!==$wpdb->query("CREATE TEMPORARY TABLE {$wpdb->usermeta} (user_id BIGINT,meta_key VARCHAR(80),meta_value LONGTEXT,PRIMARY KEY(user_id,meta_key)) ENGINE=InnoDB"));
$stale=false;
$code=swg_buddy_code(10);
check_buddy(strlen($code)===16 && swg_buddy_code(10)===$code && swg_buddy_find($code)===10);
check_buddy(swg_buddy_find('invalid')===0);
add_filter('pre_option_swg_buddy_award',static function(){return 3;});
$_POST['swg_ref']=strtolower($code);
do_action('register_new_user',11);
check_buddy(get_user_meta(11,'swg-buddy-status',true)==='pending:3');
check_buddy((int)get_user_meta(10,'swg-auth-buddy-points',true)===0);
swg_buddy_credit(11);
swg_buddy_credit(11);
$stale=true; // Second worker read the pending status before the first committed.
swg_buddy_credit(11);
$stale=false;
check_buddy(get_user_meta(11,'swg-buddy-status',true)==='credited:3');
check_buddy((int)get_user_meta(10,'swg-auth-buddy-points',true)===3);
do_action('register_new_user',12);
swg_buddy_credit(12);
check_buddy((int)get_user_meta(10,'swg-auth-buddy-points',true)===6);
add_user_meta(10,'swg-auth-banned','on',true);
check_buddy(swg_buddy_find($code)===0);
echo "Buddy registration, award, stale claim, repeat login and banned referrer checks passed.\n";
