<?php
define('ABSPATH', __DIR__);
function absint($n){return abs((int)$n);}
function add_action(...$args){}
function get_site_url(){return 'https://example.test';}
function current_datetime(){return new DateTimeImmutable('2027-01-01');}
function get_option($name,$default=''){
    global $input;
    if ($name==='swg-auth-environmentVariablea') return getenv('SWG_TEST_ENV') ?: $default;
    if ($name==='swg-auth-pg-password') return 'private-db-password';
    if ($name==='swg-auth-pg-game-dsn') return 'postgresql://game-db:5432/swg';
    if ($name==='swg_event_calendar') return $input;
    if ($name==='swg-auth-loveday' || $name==='swg-auth-foolsDay') return 'on';
    if ($name==='swg-auth-reverseEngineeringBonusMultiplier') return '2.75';
    if ($name==='swg-auth-spawnAllResources') return 'off';
    return $default;
}
require __DIR__.'/../swg-auth/includes/swg-event-calendar.php';
require __DIR__.'/../swg-auth/includes/swg-auth-pgsql.php';
function verify_event($ok){if (!$ok) throw new RuntimeException('Calendar failed at '.debug_backtrace()[0]['line']);}
verify_event(!swg_event_flags(swg_event_validate([]),2,1));
foreach (swg_event_calendar() as $id=>$event) $input[$id]=['auto'=>1];
verify_event(count(swg_event_flags(swg_event_validate($input),1,1))===8);
$input['harmony']=['auto'=>1,'key'=>'sampleHarmony'];
$rows=swg_event_validate($input);
verify_event(count(array_filter(swg_esb_switches($rows)))===5);
$partial=swg_event_validate(['esb'=>['enabled'=>1,2=>1]]);
verify_event(array_keys(array_filter(swg_esb_switches($partial)))===['grantEsbAnniversaryRewards','grantEsbAnniversaryRewardsWeek2']);
verify_event(!array_filter(swg_esb_switches(swg_event_validate(['esb'=>['enabled'=>0]]))));
verify_event($rows===swg_event_validate($rows));
$expected=[1=>'lifeday',2=>'loveday',4=>'foolsDay',5=>'enableAbandonedHousePackup',7=>'empireday_ceremony',10=>'halloween',12=>'lifeday'];
for($m=1;$m<=12;$m++){
    $flags=swg_event_flags($rows,$m,1);
    verify_event($flags['grantGift']===($m===1));
    unset($flags['grantGift']);
    verify_event($flags['allowPlayersToPackAbandonedStructures']===($m===5));
    unset($flags['allowPlayersToPackAbandonedStructures']);
    $active=array_keys(array_filter($flags));
    verify_event($active===(isset($expected[$m])?[$expected[$m]]:[]));
}
$fools=swg_event_validate(['fools'=>['auto'=>1,'start'=>3,'end'=>5]]);
foreach ([[3,31,false],[4,1,true],[4,2,false],[4,30,false],[5,1,false]] as [$month,$day,$active]) {
    verify_event(swg_event_flags($fools,$month,$day)===['foolsDay'=>$active]);
}
$bad=$input;
$bad['spring']['key']='lifeDay';
verify_event(count(swg_event_flags(swg_event_validate($bad),1,1))===8);
foreach ([[12,25,false],[12,26,true],[12,31,true],[1,31,true],[2,1,false]] as [$m,$d,$gift]) {
    verify_event(swg_event_flags($rows,$m,$d)['grantGift']===$gift);
}
$rows['life']['end']=12;
verify_event(!swg_event_flags($rows,1,1)['grantGift']);
verify_event(!isset($rows['harmony']));
$_GET['action']='swg-auth-webcfg';
ob_start();
register_shutdown_function(function(){
    $cfg=ob_get_clean();
    $custom = getenv('SWG_TEST_ENV') === 'TZ=UTC';
    verify_event(substr_count($cfg,'environmentVariable=')===($custom ? 3 : 2));
    verify_event((strpos($cfg,'environmentVariable=TZ=UTC')!==false)===$custom);
    verify_event(strpos($cfg,'environmentVariable=PATH+=')!==false && strpos($cfg,'environmentVariable=LD_LIBRARY_PATH+=')!==false);
    verify_event(substr_count($cfg,'databaseProtocol=POSTGRESQL')===2);
    verify_event(substr_count($cfg,'databasePWD=@libpq')===2 && strpos($cfg,'private-db-password')===false);
    verify_event(substr_count($cfg,'DSN=postgresql://game-db:5432/swg')===2);
    verify_event(swg_auth_pg_game_dsn('dbname=swg password=secret')==='');
    verify_event(strpos($cfg,'sampleHarmony=')===false);
    verify_event(substr_count($cfg,'grantGift=')===1);
    verify_event(substr_count($cfg,'grantEsbAnniversaryRewards')===5);
    foreach(swg_esb_switches(swg_event_validate([])) as $key=>$enabled){
        verify_event(substr_count($cfg,$key.'=true')===1);
        verify_event(strrpos(substr($cfg,0,strpos($cfg,$key.'=')),'[')===strpos($cfg,'[Custom]'));
    }
    foreach (['reverseEngineeringBonusMultiplier=2.75','spawnAllResources=false','grantGift=true','lifeday=true','loveday=false','enableAbandonedHousePackup=false','allowPlayersToPackAbandonedStructures=false','foolsDay=false'] as $line){
        verify_event(substr_count($cfg,$line)===1);
    }
    echo "Calendar and WebCFG checks passed\n";
});
require __DIR__.'/../swg-auth/includes/swg-auth-webcfg.php';
