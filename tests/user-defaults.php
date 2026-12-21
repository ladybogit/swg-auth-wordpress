<?php
define('ABSPATH', __DIR__);
function add_action($name,$callback){$GLOBALS['hooks'][$name]=$callback;}
function get_option($name,$fallback){return $GLOBALS['saved'] ?? $fallback;}
function add_settings_error(...$args){$GLOBALS['errors'][]=$args;}
function add_user_meta($id,$key,$value,$unique){
    if (!$unique || !isset($GLOBALS['meta'][$id][$key])) $GLOBALS['meta'][$id][$key]=$value;
}
function check_default($ok){if (!$ok) throw new RuntimeException('Defaults check failed at '.debug_backtrace()[0]['line']);}
require __DIR__.'/../swg-auth/admin/swg-auth-user-defaults.php';
$hooks['user_register'](1);
check_default(empty($meta));
$input=swg_auth_standard_defaults();
unset($input['expansion-jtl']);
$input['subscription-state']='freetrial2';
$input['skip-tutorial']='on';
$input['buddy-points']='42';
$input['feature-ids']="123:1\r\n456:2";
$input['admin-level']=50;
$saved=swg_auth_user_defaults_validate($input);
check_default($saved===swg_auth_user_defaults_validate($saved) && empty($errors));
check_default($saved['expansion-jtl']==='off' && $saved['feature-ids']==="123:1\n456:2");
check_default(!isset($saved['admin-level']));
$meta[1]=['swg-auth-expansion-jtl'=>'on'];
$meta[2]=['swg-auth-expansion-coa'=>'off'];
$hooks['user_register'](2);
check_default(count($meta[1])===1 && $meta[2]['swg-auth-expansion-coa']==='off');
check_default($meta[2]['swg-auth-expansion-jtl']==='off' && $meta[2]['swg-auth-buddy-points']===42);
foreach (['track'=>-1,'feature-ids'=>"123:4\n123:5",'subscription-state'=>'invalid','buddy-points'=>2147483648] as $key=>$bad){
    check_default(swg_auth_user_defaults_validate([$key=>$bad]+$input)===$saved);
}
check_default(count($errors)===4);
echo "User defaults checks passed\n";
