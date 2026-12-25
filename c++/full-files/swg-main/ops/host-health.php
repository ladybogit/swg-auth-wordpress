<?php
if (PHP_SAPI !== 'cli') exit;

function ops_dependencies() {
    return ['php'=>PHP_VERSION, 'oci8'=>extension_loaded('oci8') && function_exists('oci_connect'),
        'pgsql'=>extension_loaded('pgsql'), 'java'=>is_executable('/usr/bin/java') || (getenv('JAVA_HOME') && is_executable(getenv('JAVA_HOME').'/bin/java')),
        'openssl'=>extension_loaded('openssl'), 'posix'=>function_exists('posix_kill'),
        'ant'=>is_executable('/usr/bin/ant'), 'postgres'=>is_file(__DIR__.'/pg-health.php')];
}

function ops_host_health($cfg, $nodes) {
    static $last;
    $now=microtime(true);
    $h=['deps'=>ops_dependencies(), 'version'=>2];
    $cpu=preg_split('/\s+/', trim((string)(@file('/proc/stat')[0]??'')));
    $total=array_sum(array_slice($cpu,1,8));
    $idle=($cpu[4]??0)+($cpu[5]??0);
    $rx=$tx=0;
    foreach (@file('/proc/net/dev') ?: [] as $line) {
        if (preg_match('/^\s*([^:]+):\s*(.*)$/',$line,$m) && $m[1]!=='lo') {
            $fields=preg_split('/\s+/',$m[2]);
            $rx+=(int)$fields[0]; $tx+=(int)($fields[8]??0);
        }
    }
    if ($last && $now>$last['now'] && $total>$last['total']) {
        $h['cpu']=round(100*(1-($idle-$last['idle'])/($total-$last['total'])),1);
        foreach (['rx'=>$rx,'tx'=>$tx] as $k=>$bytes) $h[$k]=max(0,round(($bytes-$last[$k])/($now-$last['now'])/1024,1));
    }
    $last=compact('total','idle','now','rx','tx');
    $memory=(string)@file_get_contents('/proc/meminfo');
    if (preg_match('/MemTotal:\s+(\d+)/',$memory,$t) && preg_match('/MemAvailable:\s+(\d+)/',$memory,$a))
        $h['ram']=round(100*(1-$a[1]/$t[1]),1);
    $size=@disk_total_space($cfg['root']);
    $free=@disk_free_space($cfg['root']);
    if ($size && $free!==false) $h['disk']=round(100*(1-$free/$size),1);
    foreach ($nodes as $id=>$node) {
        if ($node['name']==='CentralServer' && $node['pid']) {
            $h['session']=$id;
            $stat=(string)@file_get_contents('/proc/'.$node['pid'].'/stat');
            $fields=explode(' ',substr($stat,strrpos($stat,')')+2));
            static $ticks;
            if ($ticks===null) $ticks=function_exists('shell_exec')?(int)shell_exec('/usr/bin/getconf CLK_TCK'):0;
            $uptime=(float)@file_get_contents('/proc/uptime');
            if ($ticks && $uptime && isset($fields[19])) $h['started']=(int)($now-$uptime+$fields[19]/$ticks);
        }
    }
    $h['extended']=is_file('warning-v2') && time()-filemtime('warning-v2')<15;
    if (empty($cfg['monitorOnly']) && ($cfg['root']??'').'/ops'===__DIR__) {
        $h['candidate']=ops_candidate(dirname($cfg['root']).'/swg-monitor-next');
        $h['release']=ops_candidate(__DIR__);
    }
    return $h;
}

function ops_monitor_files() {
    $files=['monitor.php','host-health.php','cfg-write.php','swg-live-cfg.php'];
    if (is_file(__DIR__.'/pg-health.php')) $files[]='pg-health.php';
    return $files;
}

// A local operator stages a complete release. The heartbeat can select only its fingerprint.
function ops_candidate($dir) {
    if (!is_dir($dir) || is_link($dir) || (fileperms($dir)&0002) ||
        is_file($dir.'/pg-health.php')!==is_file(__DIR__.'/pg-health.php')) return '';
    $hashes=[];
    foreach (ops_monitor_files() as $file) {
        $path="$dir/$file";
        if (!is_file($path) || is_link($path) || !is_readable($path) || (fileperms($path)&0002)) return '';
        $hashes[]=hash_file('sha256',$path);
    }
    return hash('sha256',implode(':',$hashes));
}

function ops_install_candidate($cfg,$hash) {
    if (!empty($cfg['monitorOnly']) || $cfg['root'].'/ops'!==__DIR__ || !preg_match('/^[a-f0-9]{64}$/D',$hash)) return false;
    $home=dirname($cfg['root']);
    $src=$home.'/swg-monitor-next';
    if (!is_dir($src) || (fileperms($src)&0077) || fileowner($src)!==fileowner(__FILE__) ||
        ops_candidate($src)!==$hash || ops_candidate(__DIR__)===$hash) return false;
    ops_require_idle(getcwd());
    $backup=$home.'/swg-monitor-backup.'.bin2hex(random_bytes(6));
    if (!mkdir($backup,0700)) return false;
    $files=ops_monitor_files();
    foreach (array_merge($files,['monitor.json']) as $file)
        if (!copy(__DIR__.'/'.$file,"$backup/$file")) return false;
    $temp=$backup.'/new';
    if (!mkdir($temp,0700)) return false;
    foreach ($files as $file) {
        if (fileowner("$src/$file")!==fileowner(__FILE__) || !copy("$src/$file","$temp/$file")) return false;
        exec('/usr/bin/php -n -l '.escapeshellarg("$temp/$file").' 2>&1',$out,$result);
        if ($result!==0) return false;
    }
    if (ops_candidate($temp)!==$hash) return false;
    foreach ($files as $file) {
        if (!rename("$temp/$file",__DIR__.'/'.$file)) {
            foreach ($files as $old) copy("$backup/$old",__DIR__.'/'.$old);
            return false;
        }
    }
    exec('/usr/bin/systemctl --user --no-block restart swg-monitor.service',$out,$result);
    if ($result!==0) foreach ($files as $old) copy("$backup/$old",__DIR__.'/'.$old);
    return $result===0;
}
