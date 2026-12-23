<?php
// CLI only. Never send a DSN, role, password or raw libpq diagnostic to WordPress.
if (PHP_SAPI !== 'cli') exit;
if (!function_exists('swg_cfg_scan')) require_once __DIR__.'/swg-live-cfg.php';

function ops_pg_dsn($value) {
    if (preg_match('~^postgres(?:ql)?://([a-zA-Z0-9_.-]+|\[[a-fA-F0-9:]+\]):([0-9]{1,5})/([a-zA-Z0-9_.-]+)$~D',$value,$m)) {
        if ((int)$m[2]<1 || (int)$m[2]>65535) return '';
        return 'host='.trim($m[1],'[]').' port='.$m[2].' dbname='.$m[3];
    }
    if (preg_match('/^[a-zA-Z0-9_.-]+$/D',$value)) return 'dbname='.$value;
    if (preg_match('/^(?:(?:host|port|dbname|sslmode|service)=[A-Za-z0-9_.:-]+(?: +|$))+$/D',$value)
        && preg_match('/(?:^| )(?:dbname|service)=/',$value)) return $value;
    return '';
}

function ops_pg_target($root) {
    $cfg = [];
    $complete = true;
    swg_cfg_scan($root, static function($key,$value) use (&$cfg,&$complete) {
        if ($key===null) { $complete=false; return; }
        if (preg_match('/^(loginserver|dbprocess)\.(dsn|databaseuid|databaseprotocol|databasepwd)$/D',$key,$m)) {
            $cfg[$m[1]][$m[2]] = $m[2]==='databasepwd' ? $value==='@libpq' : $value;
        }
    });
    if (!$complete) return '';
    $targets = [];
    foreach (['dbprocess','loginserver'] as $section) {
        $s = $cfg[$section] ?? [];
        $protocol = strtoupper($s['databaseprotocol'] ?? 'DEFAULT');
        $dsn = ops_pg_dsn($s['dsn'] ?? '');
        $role = $s['databaseuid'] ?? '';
        if (!$dsn || empty($s['databasepwd']) || !preg_match('/^[A-Za-z0-9_.-]+$/D',$role)
            || ($protocol !== 'POSTGRESQL' && !($section==='loginserver' && $protocol==='DEFAULT'))) return '';
        $targets[] = "$dsn user=$role";
    }
    return $targets[0]===$targets[1] ? $targets[0] : '';
}

function ops_pg_query($target) {
    if (!function_exists('pg_connect')) return 'driver';
    $db = @pg_connect($target." connect_timeout=2 options='-c statement_timeout=1500' application_name=swg_ops", PGSQL_CONNECT_FORCE_NEW);
    if (!$db) return 'unavailable';
    try {
        $result = @pg_query($db, "SELECT CASE
            WHEN current_setting('server_version_num')::int < 140000 THEN 'schema'
            WHEN pg_is_in_recovery() OR current_setting('transaction_read_only') = 'on' THEN 'readonly'
            WHEN (SELECT count(*) FROM public.version_number) <> 1
                OR NOT EXISTS (SELECT FROM public.version_number WHERE version_number=272 AND min_version_number<=272)
                OR to_regclass('public.swg_characters') IS NULL OR to_regclass('public.objects') IS NULL
                OR to_regclass('public.account_info') IS NULL THEN 'schema'
            ELSE 'ready' END");
        return $result ? pg_fetch_result($result,0,0) : 'schema';
    } finally {
        pg_close($db);
    }
}

function ops_pg_health($root, $force=false, $query='ops_pg_query') {
    static $last = null, $checked = 0, $path = '';
    $now = microtime(true);
    if (!$force && $path===$root && $last && $now >= $checked && $now-$checked < 30) {
        return $last + ['age'=>(int)($now-$checked)];
    }
    $path = $root;
    $checked = $now;
    $state = 'config';
    try {
        $target = ops_pg_target($root);
        if ($target) $state = $query($target);
    } catch (Throwable $e) {
        $state = 'unavailable';
    }
    $last = ['state'=>$state,'ms'=>(int)round((microtime(true)-$now)*1000)];
    return $last + ['age'=>0];
}

function ops_pg_ready($cfg) {
    return ops_pg_health($cfg['root'],true)['state']==='ready';
}

if (realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__) {
    $result = ops_pg_health($argv[1] ?? dirname(__DIR__),true);
    echo 'PostgreSQL '.$result['state'].' ('.$result['ms']." ms)\n";
    exit($result['state']==='ready' ? 0 : 1);
}
