<?php
// Linux CLI only. Never accept a path, signal, command line or PID from WordPress.
if ( PHP_SAPI !== 'cli' ) exit;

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
        $rows[ md5( "$exe:$pid:$fields[19]:$scene" ) ] = $node;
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

function ops_heartbeat( $cfg, $nodes, $job, $timeout ) {
    $data = array( 'nodes'=>$nodes, 'status'=>array_intersect_key( $job, array_flip( array( 'id','phase','due' ) ) ) );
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

function ops_advance( &$job, $cfg, $nodes, $now, $native = 'ops_native', $execute = 'ops_execute', $resolve = 'ops_command' ) {
    if ( ! $job ) return;
    switch ( $job['phase'] ) {
        case 'warning':
            $sent = $native( $job, 'warn' );
            $job['phase'] = $sent ? 'countdown' : 'warning_failed';
            $job['due'] = $sent ? $sent + 300 : 0;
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
    return in_array( $job['phase'] ?? '', array( 'failed','changed','complete','warning_failed','unconfirmed' ), true );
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
            ops_advance( $job, $cfg, $nodes, $now );
            $next = $now + 4;
            if ( $due && $now < $due && $due - $now <= 6 ) continue;
            try {
                $request = ops_heartbeat( $cfg, $nodes, $job, 3 );
            } catch ( Throwable $e ) {
                fwrite( STDERR, $e->getMessage() . "\n" );
                continue;
            }
            if ( ops_terminal( $job ) && ( $request['id'] ?? '' ) !== $job['id'] ) {
                $job = array();
                ops_save( $job );
            }
            if ( $request && ! $job ) {
                $job = ops_begin( $request, $nodes, time() );
                ops_save( $job );
                ops_advance( $job, $cfg, $nodes, time() );
                $next = 0;
            }
        }
        usleep( 200000 );
    }
}

if ( realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) ops_run( $argv[1] ?? 'monitor.json' );
