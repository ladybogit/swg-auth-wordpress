<?php
define('ABSPATH',__DIR__);
function add_action(...$args){}
function get_option(...$args){return 'fixture';}
function wp_unslash($s){return $s;}
function absint($v){return abs((int)$v);}
function get_users($args){
    if ($args['meta_value']!=='4000000000') throw new RuntimeException('Wrong Station ID');
    return [(object)['ID'=>1,'user_registered'=>'2020-01-01']];
}
function get_user_meta($id,$key,$single) {
    if ($key==='swg-auth-entitlement-entitled') return 1;
    if ($key==='swg-auth-expansion-jtl') return 'on';
    return strpos($key,'swg-auth-expansion-')===0?'off':'';
}
function update_user_meta(...$args){}
function swg_auth_sync_account_features_to_oci(...$args){}
function swg_auth_sync_native_account_tables(...$args){}
function user_can(...$args){return false;}
function wp_json_encode($data){
    if ($data['message']!=='success' || $data['gameBits']!==17) throw new RuntimeException('Incorrect mask');
    return 'Signed Station ID and JTL-only account response passed';
}
require __DIR__.'/../swg-auth/includes/swg-auth-account-bits.php';
foreach ([[-1,4294967295],['-2147483648',2147483648],['4000000000',4000000000],[123,123],[0,0],[-2147483649,0],[4294967296,0],[true,0],[[],0]] as [$input,$expected]) {
    if (swg_auth_station_id_from_wire($input)!==$expected) throw new RuntimeException('Station ID mismatch');
}
$_GET['action']='swg-auth-account-bits';
$_POST=['stationID'=>'-294967296','secretKey'=>'fixture'];
swg_auth_account_bits_listener();
