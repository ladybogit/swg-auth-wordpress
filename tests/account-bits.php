<?php
define('ABSPATH',__DIR__);
define('DAY_IN_SECONDS',86400);
function get_transient($key){return $GLOBALS['cache'][$key]??false;}
function set_transient($key,$v,$ttl){$GLOBALS['cache'][$key]=$v;}
function add_action(...$args){}
function add_filter(...$args){}
function get_userdata($id){return (object)['ID'=>$id,'user_email'=>'test@example.org','user_registered'=>gmdate('Y-m-d H:i:s',time()-54000)];}
function is_email($value){return true;}
function get_option(...$args){return 'fixture';}
function wp_unslash($s){return $s;}
function absint($v){return abs((int)$v);}
function get_users($args){
    $GLOBALS['lookups']++;
    if ($args['meta_value']!=='4000000000') throw new RuntimeException('Wrong Station ID');
    return [(object)['ID'=>1,'user_registered'=>gmdate('Y-m-d H:i:s',time()-54000)]];
}
function get_user_meta($id,$key,$single) {
    if ($key==='swg-auth-station-id') return $id===1?'4000000000':'999';
    if ($key==='swg-auth-verified-email') return isset($GLOBALS['argv'][1])?'':swg_auth_email_identity($id);
    if ($key==='swg-auth-entitlement-entitled') return 1;
    if ($key==='swg-auth-expansion-jtl') return 'on';
    return strpos($key,'swg-auth-expansion-')===0?'off':'';
}
function update_user_meta(...$args){}
function swg_auth_sync_account_features_to_pgsql(...$args){throw new RuntimeException("Unexpected PostgreSQL write");}
function swg_auth_sync_native_account_tables(...$args){throw new RuntimeException("Unexpected extract write");}
function user_can(...$args){return false;}
function wp_json_encode($data){
    if ($data['entitlementEntitledTime']!==0) throw new RuntimeException('Young account received veteran age');
    if (isset($GLOBALS['argv'][1])) {
        if ($data['subscriptionBits']!==2 || $data['gameBits']!==1) throw new RuntimeException('Unverified account received full access');
        return "Unverified Free Trial response passed\n";
    }
    if ($data['message']!=='success' || $data['gameBits']!==17) throw new RuntimeException('Incorrect mask');
    return 'Signed Station ID and JTL-only account response passed';
}
require __DIR__.'/../swg-auth/includes/swg-auth-email.php';
require __DIR__.'/../swg-auth/includes/swg-auth-veteran-time.php';
require __DIR__.'/../swg-auth/includes/swg-auth-subscription.php';
require __DIR__.'/../swg-auth/includes/swg-auth-account-bits.php';
$lookups=0;
swg_auth_index_station(4000000000,2);
if (swg_auth_station_user(4000000000)->ID!==1 || $lookups!==1) throw new RuntimeException('Stale link accepted');
if (swg_auth_station_user(4000000000)->ID!==1 || $lookups!==1) throw new RuntimeException('Station index missed');
foreach ([[-1,4294967295],['-2147483648',2147483648],['4000000000',4000000000],[123,123],[0,0],[-2147483649,0],[4294967296,0],[true,0],[[],0]] as [$input,$expected]) {
    if (swg_auth_station_id_from_wire($input)!==$expected) throw new RuntimeException('Station ID mismatch');
}
$_GET['action']='swg-auth-account-bits';
$_POST=['stationID'=>'-294967296','secretKey'=>'fixture'];
swg_auth_account_bits_listener();
