<?php
define('ABSPATH', __DIR__);
function absint($n){return abs((int)$n);}
function add_action(...$args){}
function get_site_url(){return 'https://example.test';}
function current_datetime(){return new DateTimeImmutable('2027-01-01');}
function get_option($name,$default=''){
    global $input;
    if ($name==='swg_event_calendar') return $input;
    if ($name==='swg-auth-loveday') return 'on';
    return $default;
}
require __DIR__.'/../swg-auth/includes/swg-event-calendar.php';
function verify_event($ok){if (!$ok) throw new RuntimeException('Calendar failed at '.debug_backtrace()[0]['line']);}
verify_event(!swg_event_flags(swg_event_validate([]),2,1));
foreach (swg_event_calendar() as $id=>$event) $input[$id]=['auto'=>1];
verify_event(count(swg_event_flags(swg_event_validate($input),1,1))===5);
$input['spring']['key']='sampleSpring';
$input['harmony']['key']='sampleHarmony';
$rows=swg_event_validate($input);
verify_event($rows===swg_event_validate($rows));
$expected=[1=>'lifeday',2=>'loveday',5=>'sampleSpring',6=>'sampleHarmony',7=>'empireday_ceremony',10=>'halloween',12=>'lifeday'];
for($m=1;$m<=12;$m++){
    $flags=swg_event_flags($rows,$m,1);
    verify_event($flags['grantGift']===($m===1));
    unset($flags['grantGift']);
    $active=array_keys(array_filter($flags));
    verify_event($active===(isset($expected[$m])?[$expected[$m]]:[]));
}
$bad=$input;
$bad['spring']['key']='lifeDay';
$bad['harmony']['key']="a\nb";
verify_event(count(swg_event_flags(swg_event_validate($bad),1,1))===5);
foreach ([[12,25,false],[12,26,true],[12,31,true],[1,31,true],[2,1,false]] as [$m,$d,$gift]) {
    verify_event(swg_event_flags($rows,$m,$d)['grantGift']===$gift);
}
$rows['life']['end']=12;
verify_event(!swg_event_flags($rows,1,1)['grantGift']);
$bad['spring']['key']='grantGift';
verify_event(!swg_event_validate($bad)['spring']['auto']);
$_GET['action']='swg-auth-webcfg';
ob_start();
register_shutdown_function(function(){
    $cfg=ob_get_clean();
    verify_event(substr_count($cfg,'grantGift=')===1);
    foreach (['grantGift=true','lifeday=true','loveday=false','sampleHarmony=false','sampleSpring=false','foolsDay=false'] as $line){
        verify_event(substr_count($cfg,$line)===1);
    }
    echo "Calendar and WebCFG checks passed\n";
});
require __DIR__.'/../swg-auth/includes/swg-auth-webcfg.php';
