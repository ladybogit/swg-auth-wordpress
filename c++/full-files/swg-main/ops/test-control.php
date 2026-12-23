<?php
// Standalone simulation. Does not contact the game, systemd or WordPress.
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/monitor.php';
function expect_control($condition) {
    if (!$condition) throw new Exception('Unexpected result at line '.debug_backtrace()[0]['line']);
}
$dir=sys_get_temp_dir().'/swg-control-'.bin2hex(random_bytes(8));
$cwd=getcwd();
mkdir($dir,0700);
file_put_contents("$dir/config.json",json_encode(array('requireUnitOwnership'=>true,'restart'=>array(
    'all'=>array('/usr/bin/systemctl','--user','restart','swg-galaxy.target')
))));
$nodes=array();
foreach (array('CentralServer','TaskManager','LoginServer') as $i=>$name) {
    $nodes['id'.$i]=array('name'=>$name,'pid'=>42+$i,'restart'=>true,'scene'=>'');
}
try {
    foreach (array('stop','restart','pending','missing','changed','rejected','leftover','busy','database') as $case) {
        $calls=array();
        $states=array($nodes,$nodes,array(),array());
        if ($case==='pending') file_put_contents("$dir/state.json",'{"phase":"countdown"}');
        if ($case==='missing') $states[0]['id0']['restart']=false;
        if ($case==='changed') $states[2]['other']=$nodes['id0'];
        if ($case==='leftover') $states[3]['remaining']=$nodes['id2'];
        if ($case==='busy') {
            $lock=fopen("$dir/control.lock",'c');
            flock($lock,LOCK_EX);
        }
        $failed=false;
        try {
            ops_local_galaxy($case==='stop'?'stop':'restart',"$dir/config.json",$dir,
                function()use(&$states){return array_shift($states);},
                function($job,$action)use(&$calls,$case){$calls[]=$action;return $case!=='rejected';},
                function($cfg,$cmd)use(&$calls){
                    expect_control($cmd[0]==='/usr/bin/systemctl' && $cmd[1]==='--user');
                    expect_control(!in_array('swg-monitor.service',$cmd,true));
                    $calls[]=$cmd[2];return true;
                },function(){},function()use($case){return !in_array($case,['database','stop'],true);});
        } catch(RuntimeException $e) { $failed=true; }
        if ($case==='busy') fclose($lock);
        if ($case==='pending') unlink("$dir/state.json");
        expect_control($failed===!in_array($case,array('stop','restart'),true));
        $expected=array('stop'=>array('drain','stop'),'restart'=>array('drain','stop','start','is-active','is-active','is-active'),
            'changed'=>array('drain'),'rejected'=>array('drain'),'leftover'=>array('drain','stop'));
        expect_control($calls===($expected[$case]??array()));
    }
    foreach (array('offline','partial','orphan','duplicate','chat') as $case) {
        $inventory=array();
        if ($case==='chat') $inventory[]=array('name'=>'stationchat','pid'=>501);
        if ($case==='partial') $inventory[]=$nodes['id1'];
        if ($case==='orphan') $inventory[]=array('name'=>'PlanetServer','pid'=>500);
        if ($case==='duplicate') $inventory=array_merge(array_values($nodes),array($nodes['id0']));
        $unexpected=function(){throw new Exception('Unexpected operation');};
        try {
            $result=ops_local_galaxy('restart',"$dir/config.json",$dir,function()use($inventory){return $inventory;},$unexpected,$unexpected);
            expect_control($case==='offline' && $result==='cold_start');
        } catch(RuntimeException $e) {
            expect_control($case!=='offline');
            if ($case==='partial') expect_control(strpos($e->getMessage(),'LoginServer, CentralServer')!==false);
        }
    }
    echo "Fourteen local control simulations passed.\n";
} finally {
    chdir($cwd);
    foreach (array('config.json','state.json','control.lock') as $file) if (file_exists("$dir/$file")) unlink("$dir/$file");
    rmdir($dir);
}
