<?php
require __DIR__.'/../c++/full-files/swg-main/ops/monitor.php';
if (!defined('ABSPATH')) define('ABSPATH',__DIR__);
require __DIR__.'/../swg-auth/includes/swg-auth-pgsql.php';
function verify_pg($ok) { if (!$ok) throw new RuntimeException('Failed PostgreSQL check at '.debug_backtrace()[0]['line']); }
foreach (['swg','host=game-db port=5432 dbname=swg','service=galaxy','postgresql://game-db:5432/swg','postgres://[::1]:5432/swg'] as $value) {
    verify_pg(swg_auth_pg_game_dsn($value)===$value && ops_pg_dsn($value)!=='');
}
foreach (['host=game-db','postgresql://user:pass@host:5432/game','postgresql://host:65536/game','postgresql://host:5432/game?password=test',"swg\ndatabaseUID=other"] as $value) {
    verify_pg(swg_auth_pg_game_dsn($value)==='' && ops_pg_dsn($value)==='');
}
$cwd=getcwd();
$root=sys_get_temp_dir().'/ops-pg-'.bin2hex(random_bytes(6));
mkdir("$root/exe/linux",0700,true);
chdir($root);
$file='exe/linux/servercommon.cfg';
try {
    $settings="DSN=postgresql://example.local:5432/galaxy\ndatabaseUID=testrole\ndatabasePWD=@libpq\n";
    $cfg="[dbProcess]\ndatabaseProtocol=POSTGRESQL\n$settings\n[LoginServer]\n$settings";
    file_put_contents($file,$cfg);
    $calls=0;
    $probe=static function($target) use (&$calls) {
        ++$calls;
        verify_pg($target==='host=example.local port=5432 dbname=galaxy user=testrole');
        return 'ready';
    };
    foreach ([true,false] as $force) verify_pg(ops_pg_health($root,$force,$probe)['state']==='ready');
    verify_pg($calls===1);
    verify_pg(!preg_match('/example.local|testrole|libpq/',json_encode(swg_cfg_scan($root))));
    verify_pg(ops_pg_dsn('postgresql://user:pass@host:5432/game')==='');
    file_put_contents($file,$cfg."databaseUID=other\n");
    verify_pg(ops_pg_target($root)==='');
    file_put_contents($file,$cfg);
    $unexpected=static function(){ throw new RuntimeException('Unexpected restart action'); };
    foreach (['warning','countdown'] as $phase) {
        $job=['phase'=>$phase,'due'=>time(),'node'=>'CentralServer','edits'=>['x'=>1]];
        ops_advance($job,[],[],time(),$unexpected,$unexpected,$unexpected,static function(){return false;});
        verify_pg($job['phase']==='database_unavailable' && ops_terminal($job));
        verify_pg(file_get_contents($file)===$cfg);
    }
    echo "PostgreSQL Ops checks passed\n";
} finally {
    if (is_file('state.json')) unlink('state.json');
    unlink($file);
    rmdir('exe/linux');
    rmdir('exe');
    chdir($cwd);
    rmdir($root);
}
