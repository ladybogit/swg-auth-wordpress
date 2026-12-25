<?php
// Linux CLI only. Never accept a path, signal, command line or PID from WordPress.
if ( PHP_SAPI !== 'cli' ) exit;
require_once __DIR__.'/pg-health.php';

function ops_atomic( $path, $value ) {
    if ( file_put_contents( $path . '.tmp', $value ) !== strlen( $value ) || ! rename( $path . '.tmp', $path ) ) {
        throw new RuntimeException( 'Cannot persist monitor state.' );
    }
}

function ops_respawn_names() {
    return array( 'ChatServer', 'ConnectionServer', 'CustomerServiceServer', 'CommoditiesServer',
        'CommodityServer', 'TransferServer', 'LogServer', 'MetricsServer', 'SwgGameServer' );
}

function ops_in_unit( $pid, $unit, $proc = '/proc' ) {
    if ( $pid <= 1 ) return false;
    foreach ( @file( "$proc/$pid/cgroup", FILE_IGNORE_NEW_LINES ) ?: array() as $line ) {
        $parts = explode( ':', $line, 3 );
        if ( count( $parts ) === 3 && in_array( $parts[1], array( '', 'name=systemd' ), true )
            && in_array( $unit, explode( '/', $parts[2] ), true ) ) return true;
    }
    return false;
}

function ops_command( $cfg, $node ) {
    if ( ! empty( $cfg['monitorOnly'] ) ) return array();
    $name = $node['name'];
    if ( $name === 'PlanetServer' && $node['scene'] !== '' ) return array( 'native' );
    if ( ( 'SwgGameServer' !== $name || '' !== $node['scene'] ) &&
         ( empty( $cfg['requireTaskParent'] ) || ! empty( $node['taskChild'] ) ) &&
         in_array( $name, $cfg['managedRespawn'] ?? array(), true ) &&
         in_array( $name, ops_respawn_names(), true ) &&
         function_exists( 'posix_kill' ) && ! is_file( $cfg['root'] . '/exe/linux/.norestart' ) ) {
        return array( 'managed' );
    }
    $key = $name === 'CentralServer' ? 'all' : $name;
    $cmd = $cfg['restart'][ $key ] ?? array();
    if ( ! is_array( $cmd ) || empty( $cmd[0] ) || $cmd[0][0] !== '/' || ! is_executable( $cmd[0] ) ) return array();
    if ( 'systemctl' === basename( $cmd[0] ) ) {
        if ( ! empty( $cfg['requireUnitOwnership'] ) ) {
            $unit = $name === 'CentralServer' ? 'swg-taskmanager.service' : end( $cmd );
            if ( ! ops_in_unit( $node['pid'], $unit ) ) return array();
        }
        $check = $cmd;
        $index = array_search( 'restart', $check, true );
        if ( false === $index ) return array();
        $check[ $index ] = 'is-active';
        if ( ! ops_local_command( $cfg, $check ) ) return array();
    }
    return $cmd;
}

function ops_response_issue( $name, $id, $state, $pulse, $now, &$freshPulse = null ) {
    static $central = '', $initial = false, $observed = false;
    if ( 'CentralServer' === $name ) {
        // A pulse left behind by an earlier process cannot establish liveness.
        if ( $central !== $id || ! $pulse || $pulse > $now ) {
            $central = $id;
            $initial = $pulse;
            $observed = false;
        } elseif ( $pulse !== $initial && $now - $pulse < 15 ) {
            $observed = true;
        }
        if ( $observed && $now - $pulse >= 15 ) return 'pulse';
        $freshPulse = $observed;
    }
    return in_array( $state, array( 'T', 't' ), true ) ? 'stopped' : '';
}

// Read kernel tables once per heartbeat. Only the signal, never addresses or ports,
// leaves the VM. Match established connections to the actual local peer by tuple.
function ops_process_signals( &$nodes, $proc = '/proc' ) {
    $sockets = $pairs = $owners = array();
    foreach ( array('tcp','tcp6','udp','udp6') as $proto ) {
        $file = @fopen( "$proc/net/$proto", 'r' );
        if ( ! $file ) continue;
        fgets( $file );
        while ( false !== ( $line = fgets( $file ) ) ) {
            $f = preg_split( '/\s+/', trim( $line ), 11 );
            if ( empty( $f[9] ) ) continue;
            $inode = $f[9];
            if ( $proto[0] === 'u' ) {
                $sockets[$inode] = 'udp';
            } elseif ( $f[3] === '0A' ) {
                $sockets[$inode] = 'listen';
            } elseif ( $f[3] === '01' ) {
                $pairs[$f[1].'/'.$f[2]] = $inode;
                $sockets[$inode] = $f[2].'/'.$f[1];
            }
        }
        fclose( $file );
    }
    $owned = array();
    foreach ( $nodes as $id => $node ) {
        if ( ! $node['pid'] ) continue;
        foreach ( glob( "$proc/{$node['pid']}/fd/[0-9]*" ) ?: array() as $fd ) {
            if ( ! preg_match( '/^socket:\[(\d+)\]$/D', (string) @readlink($fd), $m ) || !isset($sockets[$m[1]]) ) continue;
            $owners[$m[1]] = $node['name'];
            $owned[$id][$m[1]] = $sockets[$m[1]];
        }
    }
    foreach ( $owned as $id => $list ) {
        $signal = in_array('listen',$list,true) ? 'listen' : 'udp';
        foreach ( $list as $reverse ) {
            if ( $reverse === 'udp' || $reverse === 'listen' ) continue;
            $peer = $owners[$pairs[$reverse] ?? 0] ?? '';
            if ( $peer === 'CentralServer' ) { $signal = 'central'; break; }
            if ( $peer ) $signal = 'peer';
            elseif ( $signal !== 'peer' ) $signal = 'tcp';
        }
        $nodes[$id]['signal'] = $signal;
    }
}

function ops_inventory( $cfg, $proc = '/proc' ) {
    $names = array( 'LoginServer', 'CentralServer', 'TaskManager', 'ChatServer', 'SwgDatabaseServer',
        'CommoditiesServer', 'ConnectionServer', 'PlanetServer', 'SwgGameServer', 'LogServer',
        'MetricsServer', 'TransferServer', 'CustomerServiceServer', 'stationchat', 'LoginPing',
        'StationPlayersCollector', 'CommodityServer' );
    $expected = array_fill_keys( $cfg['expected'] ?? array(), true );
    $allowed = array();
    foreach ( array_unique( array_merge( $names, array_keys( $expected ), $cfg['extra'] ?? array() ) ) as $name ) {
        if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $name ) ) continue;
        foreach ( $cfg['bins'] as $dir ) {
            $path = realpath( $dir . '/' . $name );
            if ( $path ) $allowed[ $path ] = $name;
        }
    }
    clearstatcache();
    $pulse = is_file( 'pulse' ) ? filemtime( 'pulse' ) : false;
    $blocked = array();
    if ( ! empty( $cfg['monitorOnly'] ) ) $blocked[] = 'monitorOnly';
    if ( ! $pulse ) $blocked[] = 'missingPulse';
    elseif ( time() - $pulse >= 15 || $pulse > time() ) $blocked[] = 'stalePulse';
    $rows = array();
    $parents = array();
    $managers = array();
    foreach ( glob( $proc . '/[0-9]*', GLOB_ONLYDIR ) as $path ) {
        $exe = @readlink( $path . '/exe' );
        // Linux retains the old executable after a rebuild until the process exits.
        // Verify the inode was unlinked before matching the original allowlisted path.
        if ( is_string( $exe ) && substr( $exe, -10 ) === ' (deleted)' ) {
            $info = @stat( $path . '/exe' );
            if ( ( $info['nlink'] ?? -1 ) === 0 ) $exe = substr( $exe, 0, -10 );
        }
        if ( ! isset( $allowed[ $exe ] ) ) continue;
        $name = $allowed[ $exe ];
        $stat = @file_get_contents( $path . '/stat' );
        if ( ! $stat ) continue;
        $fields = explode( ' ', substr( $stat, strrpos( $stat, ')' ) + 2 ) );
        if ( empty( $fields[19] ) || in_array( $fields[0], array( 'Z', 'X' ), true ) ) continue;
        $pid = (int) basename( $path );
        $parents[$pid] = (int) $fields[1];
        if ( 'TaskManager' === $name ) $managers[$pid] = true;
        $args = str_replace( "\0", ' ', (string) @file_get_contents( $path . '/cmdline' ) );
        $scene = '';
        if ( in_array( $name, array( 'PlanetServer', 'SwgGameServer' ), true ) &&
             preg_match( '/\bsceneID=([A-Za-z0-9_-]+)\b/i', $args, $match ) && 'database' !== $match[1] ) {
            $scene = $match[1];
        }
        $node = compact( 'name', 'scene', 'pid' );
        $node['blocked'] = $blocked;
        $id = md5( "$exe:$pid:$fields[19]:$scene" );
        $freshPulse = false;
        $node['responseIssue'] = ops_response_issue( $name, $id, $fields[0], $pulse, time(), $freshPulse );
        if ( $freshPulse ) $node['pulseFresh'] = true;
        $rows[ $id ] = $node;
        unset( $expected[ $name ] );
    }
    foreach ( $rows as $id => $node ) {
        $node['taskChild'] = isset( $managers[$parents[$node['pid']]] );
        $node['restart'] = ! $blocked && (bool) ops_command( $cfg, $node );
        $rows[$id] = $node;
    }
    foreach ( $expected as $name => $_ ) {
        $rows[ md5( "offline:$name" ) ] = array( 'name'=>$name, 'scene'=>'', 'pid'=>0, 'restart'=>false );
    }
    uasort( $rows, function ( $a, $b ) {
        return array( $a['name'], $a['scene'], $a['pid'] ) <=> array( $b['name'], $b['scene'], $b['pid'] );
    } );
    return $rows;
}

// For private XAMPP deployments only. Pin the exact public certificate in
// addition to checking the certificate chain and the configured TLS name.
function ops_tls_options( $cfg ) {
    $ssl = array( 'verify_peer'=>true, 'verify_peer_name'=>true );
    if ( ! array_key_exists( 'tlsCertificate', $cfg ) ) return $ssl;
    $path = $cfg['tlsCertificate'];
    if ( ! is_string( $path ) || ! is_file( $path ) || ! is_readable( $path ) )
        throw new RuntimeException( 'Cannot read tlsCertificate. Check the absolute certificate path in monitor.json.' );
    if ( ! function_exists( 'openssl_x509_fingerprint' ) )
        throw new RuntimeException( 'PHP CLI needs the OpenSSL extension.' );
    $pin = openssl_x509_fingerprint( file_get_contents( $path ), 'sha256' );
    if ( ! $pin ) throw new RuntimeException( 'Invalid monitor TLS certificate.' );
    $ssl['cafile'] = $path;
    $ssl['peer_fingerprint'] = array( 'sha256'=>$pin );
    if ( ! empty( $cfg['tlsPeerName'] ) ) $ssl['peer_name'] = $cfg['tlsPeerName'];
    return $ssl;
}

// Classify complete lines before collecting bounded, redacted details.
function ops_log_code( $line ) {
    if ( preg_match('/\b(out of memory|cannot allocate memory|bad_alloc)\b/i', $line) ) return 'memory';
    if ( preg_match('/\b(address already in use|bind failed|failed to bind)\b/i', $line) ) return 'bind';
    if ( preg_match('/\b(PostgreSQL (?:connection failed|error)|SQLSTATE\[?[A-Z0-9]{5}|libpq error)\b/i', $line) ) return 'postgresql';
    if ( preg_match('/\b(fatal|panic|segmentation fault|uncaught exception|core dumped)\b/i', $line) ) return 'fatal';
    if ( preg_match('/\b(error|exception|assertion failed)\b/i', $line) ) return 'error';
    if ( preg_match('/\b(warn|warning)\b/i', $line) ) return 'warning';
    return '';
}

function ops_alert_text($line) {
    $line = rtrim($line, "\r");
    // Withhold the whole line if it may contain credentials, including quoted JSON fields.
    if (preg_match('~password|passwd|passphrase|secret|authorization|cookie|bearer\s|private[ _-]?key|(?:token|api[_-]?key|serverkey|utilitykey|ops[_-]?key|pwd|sessionid|accesskey|credential|key)\b["\x27]?\s*[:=]|://[^/\s]+:[^/\s]+@~i', $line))
        return '[Sensitive log line withheld]';
    if (strlen($line) > 8192) return '[Line exceeds 8192 bytes. See output.log.]';
    $line = preg_replace('/\x1b\[[0-9;]*[A-Za-z]|[\x00-\x08\x0b-\x1f\x7f]/', '', $line);
    return preg_match('//u', $line) ? $line : '[Invalid text encoding. See output.log.]';
}

function ops_read_log( $root, &$cursor, $recent = false ) {
    $path = $root . '/output.log';
    clearstatcache(true, $path);
    if ( !is_file($path) || is_link($path) || !($file = @fopen($path, 'rb')) )
        return array('state'=>'unavailable');
    try {
        $stat = fstat($file);
        if ( !$stat ) return array('state'=>'unavailable');
        $identity = $stat['dev'] . ':' . $stat['ino'];
        if ( !$cursor ) {
            $cursor = array('file'=>$identity, 'pos'=>$recent ? 0 : $stat['size'], 'partial'=>'');
            if (!$recent && $stat['size'] && fseek($file,-1,SEEK_END)===0) $cursor['discard'] = fread($file,1)!=="\n";
        }
        if ( $identity !== $cursor['file'] || $stat['size'] < $cursor['pos'] )
            $cursor = array('file'=>$identity, 'pos'=>0, 'partial'=>'');
        $limit = 262144;
        $start = max($cursor['pos'], $stat['size'] - $limit);
        if ( fseek($file, $start) !== 0 ) return array('state'=>'unavailable');
        $bytes = fread($file, $limit);
        if ( $bytes === false ) return array('state'=>'unavailable');
        $counts = array();
        if ( $start > $cursor['pos'] ) {
            if (!$recent) $counts['skipped'] = 1;
            $cursor['partial'] = '';
            $cursor['discard'] = true;
        }
        $lines = explode("\n", $cursor['partial'] . $bytes);
        $tail = array_pop($lines);
        if (!empty($cursor['discard']) && $lines) {
            array_shift($lines);
            $cursor['discard'] = false;
        }
        if (strlen($tail)>8192) {
            $cursor['discard'] = true;
            $counts['skipped'] = 1;
        }
        $cursor['partial'] = empty($cursor['discard']) ? $tail : '';
        $cursor['pos'] = $start + strlen($bytes);
        $details = $sizes = array();
        // A recovery scan should keep the newest matches when a group exceeds the limit.
        if ($recent) $lines = array_reverse($lines);
        foreach ( $lines as $line ) {
            $code = ops_log_code($line);
            if ($code === '') continue;
            $counts[$code] = ($counts[$code] ?? 0) + 1;
            if ($counts[$code] > 32) continue;
            $text = ops_alert_text($line);
            $sizes[$code] = ($sizes[$code] ?? 0) + strlen($text);
            if ($sizes[$code] <= 8192) $details[$code][] = $text;
        }
        if ($recent) $details = array_map('array_reverse',$details);
        return array('state'=>'watching', 'counts'=>$counts, 'lines'=>$details, 'recent'=>$recent);
    } finally {
        fclose($file);
    }
}

function ops_heartbeat( $cfg, $nodes, $job, $timeout ) {
    ops_process_signals( $nodes );
    static $cursor = array(), $batch = null;
    if ( $batch === null ) {
        // Import the tail once on upgrade. Subsequent service restarts keep cleared history clear.
        $recent = !$cursor && !is_file('log-tail-imported-v1');
        $batch = ops_read_log($cfg['root'], $cursor, $recent);
        $batch['id'] = bin2hex(random_bytes(12));
    }
    $data = array( 'nodes'=>$nodes, 'status'=>array_intersect_key( $job, array_flip( array( 'id','phase','due' ) ) ) );
    $data['logReport'] = $batch;
    $data['postgresql'] = ops_pg_health($cfg['root']);
    if (is_file(__DIR__.'/host-health.php')) {
        require_once __DIR__.'/host-health.php';
        $data['host']=ops_host_health($cfg,$nodes);
    }
    $data['cfgWrite'] = empty($cfg['monitorOnly']) && is_file(__DIR__.'/cfg-write.php')
        && !is_file($cfg['root'].'/webcfg.properties');
    static $nextConfig = 0;
    if ( time() >= $nextConfig && is_file(__DIR__.'/swg-live-cfg.php') ) {
        require_once __DIR__.'/swg-live-cfg.php';
        $data['config'] = swg_cfg_scan($cfg['root']);
    }
    $ctx = stream_context_create( array( 'ssl'=>ops_tls_options( $cfg ), 'http'=>array(
        'method'=>'POST', 'timeout'=>$timeout, 'follow_location'=>0,
        'header'=>"Content-Type: application/json\r\nX-SWG-Ops: " . getenv( 'SWG_OPS_KEY' ) . "\r\nX-SWG-Galaxy: " . $cfg['galaxy'] . "\r\n",
        'content'=>json_encode( $data, JSON_THROW_ON_ERROR ),
    ) ) );
    $raw = @file_get_contents( $cfg['url'], false, $ctx );
    $headers = function_exists( 'http_get_last_response_headers' ) ? http_get_last_response_headers() : ( $http_response_header ?? array() );
    if ( false === $raw || ! preg_match( '~^HTTP/\S+ 200\b~', $headers[0] ?? '' ) ) {
        $status = (int) ( explode( ' ', $headers[0] ?? '' )[1] ?? 0 );
        throw new RuntimeException( $status ? 'Heartbeat returned HTTP ' . $status : 'Cannot connect to WordPress. Check LAN access, TLS certificate and HTTPS URL.' );
    }
    $response = json_decode( $raw, true, 32, JSON_THROW_ON_ERROR );
    if ( ! is_array( $response ) || ! array_key_exists( 'job', $response ) ) throw new RuntimeException( 'Invalid heartbeat.' );
    if ( isset($data['config']) ) $nextConfig = time()+30;
    if (!empty($batch['recent']) && $batch['state']==='watching') {
        ops_atomic('log-tail-imported-v1', (string)time());
    }
    $batch = null;
    if (!$job && empty($response['job']) && !empty($response['upgrade']) &&
        is_string($response['upgrade']) && ($data['host']['candidate']??'')===$response['upgrade']) {
        return ['upgrade'=>$response['upgrade']];
    }
    return $response['job'];
}

function ops_save( $job ) {
    ops_atomic( 'state.json', json_encode( $job, JSON_THROW_ON_ERROR ) );
}

function ops_native( $job, $action ) {
    if ( is_file( 'inflight' ) || is_file( 'request' ) || is_file( 'receipt' ) ) return false;
    $node = $job['node'];
    $line = implode( ' ', array( $job['id'], time()+12, $action, $node['name'], $node['scene'] ?: '-' ) );
    ops_atomic( 'request', $line . "\n" );
    for ( $i=0; $i<65; $i++ ) {
        usleep( 200000 );
        clearstatcache();
        if ( ! is_file( 'receipt' ) ) continue;
        $parts = explode( ' ', trim( file_get_contents( 'receipt' ) ) );
        if ( $parts[0] !== $job['id'] ) return false;
        unlink( 'inflight' );
        unlink( 'receipt' );
        return 'ok' === $parts[1] ? (int) $parts[2] : false;
    }
    return false;
}

function ops_begin( $request, $nodes, $now ) {
    $target = $request['target'] ?? '';
    if ( ! preg_match( '/^[a-f0-9-]{36}$/D', $request['id'] ?? '' ) ) throw new RuntimeException( 'Invalid request.' );
    $job = array( 'id'=>$request['id'], 'target'=>$target, 'phase'=>'changed', 'due'=>0 );
    if ( empty( $nodes[ $target ]['restart'] ) || $request['expires'] < $now || $request['expires'] > $now+60 ) return $job;
    $job['node'] = $nodes[ $target ];
    if (isset($request['minutes'])) {
        if ($job['node']['name']!=='CentralServer' || !in_array($request['minutes'],[5,10,15,30],true)) return $job;
        $job['minutes']=$request['minutes'];
    }
    if (isset($request['edits'])) {
        if ($job['node']['name']!=='CentralServer' || !$request['edits']) return $job;
        $job['edits']=$request['edits'];
    }
    $job['phase'] = 'warning';
    $job['before'] = array();
    foreach ( $nodes as $key=>$node ) {
        if ( $node['pid'] ) $job['before'][ $key ] = $node['name'] . ':' . $node['scene'];
    }
    return $job;
}

function ops_replaced( $job, $nodes ) {
    $before = $job['before'];
    $all = $job['node']['name'] === 'CentralServer';
    $after = array();
    foreach ( $nodes as $id=>$node ) {
        if ( ! $node['pid'] ) continue;
        if ( isset( $before[ $id ] ) ) {
            if ( $all || $id === $job['target'] ) return false;
            continue;
        }
        $after[] = $node['name'] . ':' . $node['scene'];
    }
    if ( ! $all ) return in_array( $before[ $job['target'] ], $after, true );
    $counts = array_count_values( $after );
    foreach ( array_count_values( $before ) as $name=>$count ) {
        if ( ( $counts[ $name ] ?? 0 ) < $count ) return false;
    }
    return true;
}

function ops_execute( $cfg, $job ) {
    $cmd = $job['command'] ?? ops_command( $cfg, $job['node'] );
    if ( $cmd === array( 'native' ) ) return (bool) ops_native( $job, 'planet' );
    if ( $cmd === array( 'managed' ) ) {
        $pid = $job['node']['pid'];
        $current = ops_inventory( $cfg )[ $job['target'] ] ?? array();
        return $pid > 1 && ! empty( $current['restart'] ) && posix_kill( $pid, 15 );
    }
    if ( ! $cmd ) return false;
    $args = array( '{pid}'=>(string) $job['node']['pid'], '{scene}'=>$job['node']['scene'] );
    $cmd = array_map( function ( $arg ) use ( $args ) { return strtr( $arg, $args ); }, $cmd );
    return ops_local_command( $cfg, $cmd );
}

function ops_local_command( $cfg, $cmd ) {
    // No shell and no relay key inherited by the service being restarted.
    $process = proc_open( $cmd, array( 0=>array( 'file','/dev/null','r' ), 1=>array( 'file','/dev/null','w' ) ), $pipes, $cfg['root'],
        array( 'PATH'=>'/usr/local/bin:/usr/bin:/bin', 'HOME'=>getenv('HOME'), 'XDG_RUNTIME_DIR'=>getenv('XDG_RUNTIME_DIR') ?: '' ) );
    return is_resource( $process ) && proc_close( $process ) === 0;
}

function ops_advance( &$job, $cfg, $nodes, $now, $native = 'ops_native', $execute = 'ops_execute', $resolve = 'ops_command', $ready = 'ops_pg_ready' ) {
    if ( ! $job ) return;
    // Check before broadcasting, then again before editing CFG or stopping a live service.
    if ( ($job['phase']==='warning' || ($job['phase']==='countdown' && $now >= $job['due']))
        && !$ready($cfg) ) {
        $job['phase']='database_unavailable';
        ops_save($job);
        return;
    }
    switch ( $job['phase'] ) {
        case 'warning':
            $minutes=$job['minutes']??5;
            $sent = $native( $job, $minutes===5 ? 'warn' : 'warn'.$minutes );
            $job['phase'] = $sent ? 'countdown' : 'warning_failed';
            $job['due'] = $sent ? $sent + 60*$minutes : 0;
            break;
        case 'countdown':
            if ( $now < $job['due'] ) return;
            if ( $now > $job['due'] + 15 || empty( $nodes[ $job['target'] ]['restart'] ) ) {
                $job['phase'] = 'changed';
                break;
            }
            if ( $job['node']['name'] === 'CentralServer' ) {
                // The supervisor can become inactive during shutdown. Retain its preflighted action.
                $job['command'] = $resolve( $cfg, $job['node'] );
                if ( ! $job['command'] ) {
                    $job['phase'] = 'failed';
                    break;
                }
                if (isset($job['edits'])) {
                    try {
                        require_once __DIR__.'/cfg-write.php';
                        if (!empty($cfg['monitorOnly']) || !ops_cfg_write($cfg['root'],$job['edits'])) {
                            $job['phase']='failed';
                            break;
                        }
                    } catch (Throwable $e) {
                        $job['phase']='failed';
                        break;
                    }
                }
                $job['phase'] = 'draining';
                ops_save( $job );
                if ( ! $native( $job, 'drain' ) ) $job['phase'] = 'failed';
                break;
            }
            $job['phase'] = 'restarting';
            ops_save( $job );
            $job['phase'] = $execute( $cfg, $job ) ? 'checking' : 'failed';
            break;
        case 'draining':
            if ( $now > $job['due'] + 7200 ) {
                $job['phase'] = 'unconfirmed';
                break;
            }
            if ( isset( $nodes[ $job['target'] ] ) ) return;
            foreach ( $nodes as $node ) {
                if ( 'CentralServer' === $node['name'] && $node['pid'] ) {
                    // A supervisor has already relaunched CentralServer.
                    $job['phase'] = 'checking';
                    $job['started'] = $now;
                    break 2;
                }
            }
            $job['phase'] = 'restarting';
            $job['started'] = $now;
            ops_save( $job );
            $job['phase'] = $execute( $cfg, $job ) ? 'checking' : 'failed';
            break;
        case 'checking':
        case 'restarting':
            if ( ops_replaced( $job, $nodes ) ) $job['phase'] = 'complete';
            elseif ( $now > ( $job['started'] ?? $job['due'] ) + 240 ) $job['phase'] = 'unconfirmed';
            else return;
            break;
        default: return;
    }
    ops_save( $job );
}

function ops_terminal( $job ) {
    return in_array( $job['phase'] ?? '', array( 'failed','changed','complete','warning_failed','unconfirmed','database_unavailable' ), true );
}

function ops_require_idle( $dir ) {
    clearstatcache();
    foreach ( array('inflight','request','receipt') as $file ) {
        if ( file_exists("$dir/$file") ) throw new RuntimeException("Check pending $file before maintenance.");
    }
    if ( is_file("$dir/state.json") ) {
        $job = json_decode(file_get_contents("$dir/state.json"), true, 32, JSON_THROW_ON_ERROR);
        if ( !is_array($job) || ($job && !ops_terminal($job)) )
            throw new RuntimeException('A server operation is pending. Wait for it to finish.');
    }
}

// Called locally by logging-control.sh only. WordPress cannot select these actions.
function ops_local_galaxy( $action, $path, $dir, $inventory='ops_inventory', $native='ops_native',
                           $run='ops_local_command', $pause='sleep', $ready='ops_pg_ready' ) {
    if ( !in_array($action, array('stop','restart'), true) || !chdir($dir) )
        throw new RuntimeException('Check the galaxy action and SWG_OPS_DIR.');
    $lock = fopen('control.lock', 'c');
    if ( !$lock || !flock($lock, LOCK_EX | LOCK_NB) )
        throw new RuntimeException('Another operation is in progress. Try again shortly.');
    ops_require_idle('.');
    $cfg = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    $base = array('/usr/bin/systemctl','--user');
    if ( empty($cfg['requireUnitOwnership']) || !empty($cfg['monitorOnly']) ||
         ($cfg['restart']['all'] ?? null) !== array_merge($base, array('restart','swg-galaxy.target')) )
        throw new RuntimeException('The managed logging profile is required.');
    $nodes = $inventory($cfg);
    $core = array();
    $required = array('LoginServer','TaskManager','CentralServer');
    foreach ( $nodes as $id=>$node ) {
        if ( !$node['pid'] || !in_array($node['name'], $required, true) ) continue;
        if ( isset($core[$node['name']]) )
            throw new RuntimeException('Multiple processes found for '.$node['name'].'. No action taken.');
        $core[$node['name']] = $id;
    }
    if ( !$core && $action === 'restart' ) {
        foreach ( $nodes as $node ) {
            if ( $node['pid'] )
                throw new RuntimeException('Core services absent but '.$node['name'].' is still running. Check service status.');
        }
        // The launcher reacquires the lock and checks /proc and systemd before starting.
        return 'cold_start';
    }
    $missing = array_diff($required, array_keys($core));
    if ( $missing ) throw new RuntimeException('Missing from inventory: '.implode(', ', $missing).'. Check logging-control.sh status and ~/swg-main/output.log.');
    foreach ( $core as $name=>$key ) {
        if ( empty($nodes[$key]['restart']) )
            throw new RuntimeException('Check unit ownership and the CentralServer pulse for '.$name.'.');
    }
    $id = $core['CentralServer'];
    if ($action==='restart' && !$ready($cfg))
        throw new RuntimeException('PostgreSQL is not ready. The galaxy was left running.');
    $job = array('id'=>bin2hex(random_bytes(16)), 'node'=>$nodes[$id]);
    echo "Requesting graceful CentralServer shutdown now. Waiting for exit.\n";
    if ( !$native($job, 'drain') ) throw new RuntimeException('Shutdown was not acknowledged. Check the game and Ops spool.');
    $deadline = time()+7200;
    do {
        $pause(2);
        $current = $inventory($cfg);
        if ( !isset($current[$id]) ) break;
        if ( time() >= $deadline ) throw new RuntimeException('Drain timed out. No forced stop issued.');
    } while ( true );
    foreach ( $current as $key=>$node ) {
        if ( $node['pid'] && isset($core[$node['name']]) && $core[$node['name']] !== $key )
            throw new RuntimeException('A core process was replaced during shutdown. Check the supervisor.');
    }
    $units = array('swg-galaxy.target','swg-taskmanager.service','swg-login.service','swg-stationchat.service');
    if ( !$run($cfg, array_merge($base, array('stop'), $units)) )
        throw new RuntimeException('Failed to stop managed services. Check systemctl --user status.');
    echo "Managed galaxy services stopped.\n";
    if ( $action === 'stop' ) return;
    foreach ( $inventory($cfg) as $node ) {
        if ( $node['pid'] && in_array($node['name'],array('LoginServer','TaskManager','CentralServer','SwgDatabaseServer','PlanetServer','SwgGameServer'),true) )
            throw new RuntimeException('Game processes remain. Refusing to launch another stack.');
    }
    if ( !$run($cfg, array_merge($base, array('start','swg-galaxy.target'))) )
        throw new RuntimeException('Failed to start the galaxy target.');
    foreach ( array_slice($units, 1) as $unit ) {
        if ( !$run($cfg, array_merge($base, array('is-active',$unit))) )
            throw new RuntimeException("Check $unit and output.log.");
    }
    echo "Game services started. Check the new pulse and player login.\n";
}

function ops_run( $path ) {
    $cfg = json_decode( file_get_contents( $path ), true, 32, JSON_THROW_ON_ERROR );
    $key = getenv( 'SWG_OPS_KEY' );
    $dir = getenv( 'SWG_OPS_DIR' );
    if ( parse_url( $cfg['url'] ?? '', PHP_URL_SCHEME ) !== 'https' )
        throw new RuntimeException( 'Set url in monitor.json to an HTTPS heartbeat endpoint.' );
    if ( ! $dir || $dir[0] !== '/' || ! chdir( $dir ) || ! is_writable( $dir ) )
        throw new RuntimeException( 'SWG_OPS_DIR must point to a writable absolute directory.' );
    if ( ! is_dir( $cfg['root'] ?? '' ) || empty( $cfg['bins'] ) )
        throw new RuntimeException( 'Check root and bins in monitor.json.' );
    if ( ! preg_match( '/^[A-Za-z0-9_.-]{1,64}$/D', $cfg['galaxy'] ?? '' ) )
        throw new RuntimeException( 'Invalid galaxy in monitor.json.' );
    if ( ! preg_match( '/^[A-Za-z0-9_-]{32,}$/D', $key ) )
        throw new RuntimeException( 'SWG_OPS_KEY missing or invalid in swg-monitor.env.' );
    ops_tls_options( $cfg );
    umask( 0077 );
    $lock = fopen( 'agent.lock', 'c' );
    $control = fopen( 'control.lock', 'c' );
    if ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) throw new RuntimeException( 'Agent already running.' );
    $job = is_file( 'state.json' ) ? json_decode( file_get_contents( 'state.json' ), true, 32, JSON_THROW_ON_ERROR ) : array();
    if ( ! empty( $cfg['monitorOnly'] ) && $job && ! ops_terminal( $job ) )
        throw new RuntimeException( 'Pending restart state found. Review state.json before switching to monitoring only.' );
    $next = 0;
    while ( true ) {
        $now = time();
        $due = ( $job['phase'] ?? '' ) === 'countdown' ? $job['due'] : 0;
        if ( $now >= $next || ( $due && $now >= $due ) ) {
            $nodes = ops_inventory( $cfg );
            if ( !flock($control, LOCK_SH | LOCK_NB) ) {
                foreach ( $nodes as $id=>$unused ) $nodes[$id]['restart'] = false;
            } else {
                flock($control, LOCK_UN);
            }
            ops_advance( $job, $cfg, $nodes, $now );
            // Stay within the dashboard's 20-second freshness window even after a missed poll.
            $next = $now + ( $job && ! ops_terminal( $job ) ? 4 : 8 );
            if ( $due && $now < $due && $due - $now <= 6 ) continue;
            try {
                $request = ops_heartbeat( $cfg, $nodes, $job, 3 );
            } catch ( Throwable $e ) {
                $next = $now + 4;
                fwrite( STDERR, $e->getMessage() . "\n" );
                continue;
            }
            if ( ops_terminal( $job ) && ( $request['id'] ?? '' ) !== $job['id'] ) {
                $job = array();
                ops_save( $job );
            }
            if (isset($request['upgrade'])) {
                if (!$job && flock($control, LOCK_EX | LOCK_NB)) {
                    try {
                        if (!ops_install_candidate($cfg,$request['upgrade'])) throw new RuntimeException('Update refused.');
                    } catch (Throwable $e) {
                        fwrite(STDERR,"Monitor update failed. Check staged files and backups.\n");
                    } finally { flock($control,LOCK_UN); }
                }
                continue;
            }
            if ( $request && ! $job && flock($control, LOCK_SH | LOCK_NB) ) {
                $job = ops_begin( $request, $nodes, time() );
                ops_save( $job );
                flock($control, LOCK_UN);
                ops_advance( $job, $cfg, $nodes, time() );
                $next = 0;
            }
        }
        usleep( 200000 );
    }
}

if ( realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) ops_run( $argv[1] ?? 'monitor.json' );
