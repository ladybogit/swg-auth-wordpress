<?php
// Exercise statement counts and the transaction boundary without a database.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__);
function verify_perf($ok) {
    if (!$ok) throw new RuntimeException('Performance check failed at '.debug_backtrace()[0]['line']);
}
function get_userdata($id){return (object)['ID'=>$id];}
function get_user_meta($id,$key,$single){return $GLOBALS['meta'][$key]??'';}
function user_can(...$args){return false;}
function absint($n){return abs((int)$n);}
function sanitize_text_field($s){return $s;}
function swg_auth_game_setting($id,$key,$access){return $access?'':'off';}
function swg_auth_has_pgsql(){return true;}
function swg_auth_pg_connect(){
    $GLOBALS['connect']++;
    return new class {
        private $active=false;
        function beginTransaction(){$this->active=true;}
        function inTransaction(){return $this->active;}
        function commit(){$GLOBALS['commit']++;$this->active=false;return true;}
        function rollBack(){$GLOBALS['rollback']++;$this->active=false;}
        function prepare($sql){
            verify_perf($this->active);
            return new class($sql) implements IteratorAggregate {
                private $sql;
                function __construct($sql){$this->sql=$sql;}
                function getIterator(): Traversable {
                    foreach ($GLOBALS['existing'] as $id=>$amount) yield ['FEATURE_ID'=>$id,'AMOUNT'=>$amount];
                }
                function execute($params){
                    $op=explode(' ',trim($this->sql))[0];
                    $GLOBALS['calls'][]=$op;
                    if (isset($params['feature_id'])) {
                        $GLOBALS['edits'][]=[$op,$params['feature_id'],$params['amount']??null];
                        if ($op===$GLOBALS['fail']) throw new PDOException('simulated failure');
                    }
                    if (strpos($this->sql,'INSERT INTO account_info ')===0) verify_perf($params[1]==='Y');
                    if (strpos($this->sql,'INSERT INTO account_extract ')===0) verify_perf($params[7]===90000);
                    return true;
                }
            };
        }
    };
}
require __DIR__.'/../swg-auth/includes/swg-auth-subscription.php';
require __DIR__.'/../swg-auth/includes/swg-auth-account-store.php';
$meta=['swg-auth-skip-tutorial'=>'on','swg-auth-feature-ids'=>"1:2\n2:7\n3:0"];
$existing=[1=>2,2=>7,3=>0];
function sync_fixture($failure=''){
    global $commit,$connect,$rollback,$calls,$edits,$fail;
    $commit=$connect=$rollback=0;
    $calls=$edits=[];
    $fail=$failure;
    verify_perf(swg_auth_sync_account_features_to_pgsql(1,42,90000,true)===($failure===''));
    verify_perf($connect===1 && $commit===($failure?0:1) && $rollback===($failure?1:0));
}
sync_fixture();
verify_perf($calls===['INSERT','SELECT','INSERT','INSERT'] && !$edits);
$meta['swg-auth-feature-ids']="1:2\n2:8\n4:10\n5:30";
sync_fixture();
verify_perf($edits===[['DELETE',3,null],['UPDATE',2,8],['INSERT',4,10],['INSERT',5,30]]);
sync_fixture('INSERT');
verify_perf(end($calls)==='INSERT');
echo "PostgreSQL fixture passed: 1 connection, 4 statements, 1 commit for unchanged features. Delta writes and rollback passed.\n";
