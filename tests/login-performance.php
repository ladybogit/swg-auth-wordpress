<?php
// Run with php -n. Exercise the production SQL paths without contacting Oracle.
if (PHP_SAPI !== 'cli') exit;
if (extension_loaded('oci8')) exit("Run with php -n to use the fake Oracle driver.\n");
define('ABSPATH',__DIR__);
define('OCI_DEFAULT',0);
define('OCI_ASSOC',1);
define('OCI_RETURN_NULLS',4);
function verify_perf($ok) {
    if (!$ok) throw new RuntimeException('Performance check failed at '.debug_backtrace()[0]['line']);
}
function get_userdata($id){return (object)['ID'=>$id];}
function get_user_meta($id,$key,$single){return $GLOBALS['meta'][$key]??'';}
function user_can(...$args){return false;}
function absint($n){return abs((int)$n);}
function sanitize_text_field($s){return $s;}
function swg_auth_game_setting($id,$key,$access){return $access?'':'off';}
function swg_auth_has_oci8(){return true;}
function swg_auth_oci_connect(){ $GLOBALS['connect']++; return true; }
function oci_parse($c,$sql){return (object)['sql'=>trim($sql),'params'=>[],'rows'=>[]];}
function oci_bind_by_name($stmt,$key,&$value,...$args){$stmt->params[$key]=&$value;return true;}
function oci_execute($stmt,$mode=null){
    global $calls,$existing,$fail;
    if (isset($GLOBALS['character_lookup'])) {
        if (strpos($stmt->sql,'FROM SWG_CHARACTERS ')!==false) {
            verify_perf(strpos($stmt->sql,'IN (:station_id, :character_station)')!==false);
            verify_perf($stmt->params[':station_id']===$GLOBALS['character_lookup']);
            verify_perf($stmt->params[':character_station']===$GLOBALS['signed_station']);
            $stmt->rows[]=['OBJECT_ID'=>5];
        }
        return true;
    }
    $op=explode(' ',$stmt->sql)[0];
    $calls[]=$op;
    verify_perf($mode===OCI_DEFAULT);
    if ($op==='SELECT') {
        verify_perf(strpos($stmt->sql,'SELECT FEATURE_ID, AMOUNT')===0);
        foreach($existing as $id=>$value) $stmt->rows[]=['FEATURE_ID'=>$id,'AMOUNT'=>$value];
    }
    if (isset($stmt->params[':feature_id'])) {
        $GLOBALS['edits'][]=[$op,$stmt->params[':feature_id'],$stmt->params[':amount']??null];
    }
    if (strpos($stmt->sql,'MERGE INTO ACCOUNT_INFO ')===0) verify_perf($stmt->params[':completed']==='Y');
    if (strpos($stmt->sql,'MERGE INTO ACCOUNT_EXTRACT ')===0) verify_perf($stmt->params[':entitled']===90000);
    return $fail!==$op;
}
function oci_fetch_array($stmt,$mode){return array_shift($stmt->rows);}
function oci_free_statement($s){}
function oci_error($s){return false;}
function oci_commit($c){$GLOBALS['commit']++;return true;}
function oci_rollback($c){$GLOBALS['rollback']++;}
function oci_close($c){$GLOBALS['closed']++;}
require __DIR__.'/../swg-auth/includes/swg-auth-subscription.php';
require __DIR__.'/../swg-auth/includes/swg-auth-account-store.php';
$meta=['swg-auth-skip-tutorial'=>'on','swg-auth-feature-ids'=>"1:2\n2:7\n3:0"];
$existing=[1=>2,2=>7,3=>0];
function sync_fixture($failure=''){
    global $commit,$connect,$rollback,$closed,$calls,$edits,$fail;
    $commit=$connect=$rollback=$closed=0;
    $calls=$edits=[];
    $fail=$failure;
    verify_perf(swg_auth_sync_account_features_to_oci(1,42,90000,true)===($failure===''));
    verify_perf($connect===1 && $closed===1 && $commit===($failure?0:1) && $rollback===($failure?1:0));
}
sync_fixture();
verify_perf($calls===['MERGE','SELECT','MERGE','MERGE'] && !$edits);
$meta['swg-auth-feature-ids']="1:2\n2:8\n4:10\n5:30";
sync_fixture();
verify_perf($edits===[['DELETE',3,null],['UPDATE',2,8],['INSERT',4,10],['INSERT',5,30]]);
sync_fixture('INSERT');
verify_perf(end($calls)==='INSERT');
echo "Oracle fixture passed: 1 connection, 4 statements, 1 commit for unchanged features. Delta writes and rollback passed.\n";
foreach ([1=>1,2147483647=>2147483647,2147483648=>-2147483648,4294967295=>-1] as $character_lookup=>$signed_station) {
    $account=swg_auth_get_native_account_data($character_lookup);
    verify_perf($account['characters_loaded'] && $account['characters']===[['OBJECT_ID'=>5]]);
}
echo "Signed Station ID character lookups passed.\n";
