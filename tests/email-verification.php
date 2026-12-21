<?php
define('ABSPATH',__DIR__);
function add_action($key,$fn,...$args){$GLOBALS['actions'][$key]=$fn;}
function add_filter(...$args){}
function get_userdata($id){return (object)['user_email'=>$GLOBALS['email']];}
function is_email($email){return filter_var($email,FILTER_VALIDATE_EMAIL);}
function get_user_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function update_user_meta($id,$key,$val,$previous=null){
    if ($previous!==null && get_user_meta($id,$key,true)!==$previous) return false;
    $GLOBALS['meta'][$id][$key]=$val;
    return true;
}
function delete_user_meta($id,$key,$previous=null){
    if ($previous!==null && get_user_meta($id,$key,true)!==$previous) return false;
    unset($GLOBALS['meta'][$id][$key]); return true;
}
function wp_salt($type){return 'fixture';}
function home_url($path){return 'https://example.org'.$path;}
function wp_mail($to,$subject,$body){
    if ($to!==$GLOBALS['email'] || !preg_match('/code is ([0-9]{8})/',$body,$m)) return false;
    $GLOBALS['code']=$m[1];
    return !$GLOBALS['fail'];
}
function verify_mail($ok){ if (!$ok) throw new RuntimeException('Check failed at '.debug_backtrace()[0]['line']); }
require __DIR__.'/../swg-auth/includes/swg-auth-email.php';
$email='first@example.org';
$fail=false;
$meta[1]=['swg-auth-subscription-state'=>'base','swg-auth-expansion-jtl'=>'on','swg-auth-expansion-ep3'=>'off'];
verify_mail(swg_auth_game_setting(1,'swg-auth-subscription-state')==='freetrial');
verify_mail(swg_auth_game_setting(1,'swg-auth-expansion-jtl')==='off');
verify_mail($actions['user_register'](1)==='sent');
verify_mail(swg_auth_send_email_code(1)==='wait');
verify_mail(swg_auth_confirm_email(2,$code)==='expired');
verify_mail(swg_auth_confirm_email(1,$code)==='verified');
verify_mail(swg_auth_confirm_email(1,$code)==='expired');
verify_mail(swg_auth_game_setting(1,'swg-auth-subscription-state')==='base');
verify_mail(swg_auth_game_setting(1,'swg-auth-expansion-jtl')==='on');
verify_mail(swg_auth_game_setting(1,'swg-auth-expansion-ep3')==='off');
$old=get_userdata(1);
$email='new@example.org';
verify_mail(!swg_auth_email_verified(1));
$actions['profile_update'](1,$old);
for ($i=0;$i<5;$i++) swg_auth_confirm_email(1,'bad');
verify_mail(swg_auth_confirm_email(1,$code)==='expired');
$meta[1]['swg-auth-email-challenge']['sent']-=61;
verify_mail(swg_auth_send_email_code(1)==='sent');
$meta[1]['swg-auth-email-challenge']['sent']-=1801;
verify_mail(swg_auth_confirm_email(1,$code)==='expired');
$fail=true;
verify_mail(swg_auth_send_email_code(1)==='failed');
verify_mail(!swg_auth_email_verified(1));
echo "Verification, expiry, throttling, attempts, replay, address changes, mail failure and plan restoration passed.\n";
