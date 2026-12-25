<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__.'/swg-ops-health.php';
require_once __DIR__.'/swg-ops-console.php';
require_once __DIR__ . '/swg-auth-server-alerts.php';
require_once __DIR__ . '/swg-ops-recovery.php';
require_once __DIR__ . '/swg-live-cfg.php';

// Each key is dedicated to one galaxy. Agents report process identities, never commands.
function swg_ops_saved_keys() {
    $saved = get_option( 'swg-auth-ops', array() );
    $keys = (array)($saved['keys'] ?? []);
    if ( ! empty( $saved['key'] ) && isset( $saved['galaxy'] ) ) {
        $keys += array( $saved['galaxy'] => $saved['key'] );
    }
    return $keys;
}

function swg_ops_galaxies() {
    $managed = defined('SWG_OPS_KEYS') && is_array(SWG_OPS_KEYS) ? SWG_OPS_KEYS : [];
    return $managed + swg_ops_saved_keys();
}

// Reconcile only on admin views. Authentication and heartbeats must not depend on PostgreSQL.
function swg_ops_live_galaxies() {
    return swg_ops_filter_live(swg_ops_galaxies(), swg_cluster_names());
}

function swg_ops_filter_live($configured, $names) {
    foreach (array_keys($configured) as $galaxy) {
        $galaxy = (string)$galaxy;
        $prefix = swg_ops_prefix($galaxy);
        $option = $prefix.'live_archive';
        $archive = get_option($option, []);
        $hidden = ($archive['galaxy'] ?? null) === $galaxy && !empty($archive['hidden']);

        // A failed, invalid or empty cluster query cannot establish a disappearance.
        if (!$names) {
            if ($hidden) unset($configured[$galaxy]);
            continue;
        }
        if (in_array($galaxy, $names, true)) {
            if ($hidden || !empty($archive['restored'])) {
                unset($archive['restored']);
                $archive['hidden'] = false;
                update_option($option, $archive, false);
            }
            continue;
        }
        if (!empty($archive['restored'])) continue;
        if (!$hidden) {
            $backup = ['galaxy'=>$galaxy, 'time'=>time(), 'hidden'=>true];
            foreach (['snapshot','readiness','live_cfg','alerts','alerts_cleared','log','job','resolved','population','revisions'] as $field) {
                $backup[$field] = get_option($prefix.$field, null);
            }
            foreach (swg_cluster_groups() as $tab) {
                $backup['settings'][$tab] = get_option(swg_cluster_option($galaxy, $tab), null);
            }
            // Keep one private backup per galaxy, without duplicating authentication keys.
            update_option($option, $backup, false);
            if (get_option($option) !== $backup) {
                if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') wp_die('Galaxy backup failed. No history cleared.');
                echo '<div class="notice notice-error inline"><p>Could not back up '.esc_html($galaxy).'. It remains visible.</p></div>';
                continue;
            }
        }
        unset($configured[$galaxy]);
    }
    return $configured;
}

function swg_ops_auth( $request ) {
    $key = swg_ops_galaxies()[ (string) $request->get_header( 'X-SWG-Galaxy' ) ] ?? '';
    return is_string( $key ) && strlen( $key ) >= 32 && hash_equals( $key, (string) $request->get_header( 'X-SWG-Ops' ) );
}

function swg_ops_prefix( $galaxy ) {
    return 'swg_ops_' . md5( $galaxy ) . '_';
}

function swg_ops_finish( $prefix, $job, $result ) {
    $job['result'] = $result;
    $job['finished'] = time();
    $job['session']=get_option($prefix.'snapshot',[])['session']??'';
    $log = get_option( $prefix . 'log', array() );
    array_unshift( $log, $job );
    update_option( $prefix . 'log', array_slice( $log, 0, 20 ), false );
    delete_option( $prefix . 'job' );
}

function swg_ops_pg_labels() {
    return [
        'ready'=>'Ready', 'unavailable'=>'Connection failed. Check the database service and libpq credentials.',
        'driver'=>'Enable the pgsql extension in game host PHP CLI.',
        'config'=>'Check the CFG includes, matching game DSNs, roles, @libpq and POSTGRESQL protocol.',
        'schema'=>'Check PostgreSQL 14+, SWG schema 272 and game role access.',
        'readonly'=>'Read-only database. Check the configured primary.',
        'unknown'=>'No recent database check. Check the Ops monitor version and heartbeat.',
    ];
}

function swg_ops_pg_state($snapshot) {
    $pg = $snapshot['postgresql'] ?? [];
    if (time()-($snapshot['time'] ?? 0)>20 || time()-($pg['checked'] ?? 0)>50) return 'unknown';
    return isset(swg_ops_pg_labels()[$pg['state'] ?? '']) ? $pg['state'] : 'unknown';
}

function swg_ops_pg_summary($snapshot) {
    $state = swg_ops_pg_state($snapshot);
    $text = swg_ops_pg_labels()[$state];
    if ($state !== 'unknown') {
        $pg = $snapshot['postgresql'];
        $text .= ' · ' . (int)$pg['ms'] . ' ms · checked ' . gmdate('H:i:s',$pg['checked']) . ' UTC';
    }
    return '<p><strong>PostgreSQL</strong> ' . esc_html($text) . '</p>';
}

function swg_ops_heartbeat( $request ) {
    $prefix = swg_ops_prefix( $request->get_header( 'X-SWG-Galaxy' ) );
    $data = $request->get_json_params();
    if ( ! is_array( $data['nodes'] ?? null ) || count( $data['nodes'] ) > 2048 ) {
        return new WP_Error( 'bad_nodes', 'Invalid inventory.', array( 'status' => 400 ) );
    }
    $nodes = array();
    foreach ( $data['nodes'] as $id => $node ) {
        if ( ! preg_match( '/^[a-f0-9]{32}$/D', $id ) || ! is_array( $node ) ) {
            continue;
        }
        $nodes[ $id ] = array(
            'name' => sanitize_text_field( $node['name'] ?? '' ),
            'scene' => sanitize_text_field( $node['scene'] ?? '' ),
            'pid' => absint( $node['pid'] ?? 0 ),
            'signal' => in_array( $node['signal'] ?? '', array('central','peer','tcp','listen','udp'), true ) ? $node['signal'] : '',
            'pulseFresh' => ( $node['pulseFresh'] ?? false ) === true,
            'responseIssue' => in_array( $node['responseIssue'] ?? '', array( 'pulse', 'stopped' ), true ) ? $node['responseIssue'] : '',
            'restart' => ! empty( $node['restart'] ),
            'blocked' => is_array( $node['blocked'] ?? null ) ? array_values( array_filter(
                array( 'monitorOnly', 'missingPulse', 'stalePulse' ),
                static function ( $reason ) use ( $node ) { return in_array( $reason, $node['blocked'], true ); }
            ) ) : null,
        );
    }
    $snapshot = array( 'time' => time(), 'nodes' => $nodes, 'cfgWrite'=>($data['cfgWrite']??false)===true );
    $pg = $data['postgresql'] ?? null;
    if (is_array($pg) && is_string($pg['state'] ?? null) && isset(swg_ops_pg_labels()[$pg['state']])
        && is_int($pg['age'] ?? null) && $pg['age']>=0 && $pg['age']<=30
        && is_int($pg['ms'] ?? null) && $pg['ms']>=0 && $pg['ms']<=60000) {
        $snapshot['postgresql'] = ['state'=>$pg['state'],'ms'=>$pg['ms'],'checked'=>$snapshot['time']-$pg['age']];
    }
    $previous = get_option( $prefix . 'snapshot', array() );
    $snapshot['cfgTime'] = $previous['cfgTime'] ?? 0;
    if ( isset( $data['config'] ) ) {
        $config = swg_cfg_clean( $data['config'] );
        if ( $config !== null ) {
            // Refresh the small heartbeat timestamp even when the CFG is identical.
            if ( get_option( $prefix . 'live_cfg' ) === $config
                || update_option( $prefix . 'live_cfg', $config, false ) ) {
                $snapshot['cfgTime'] = $snapshot['time'];
            }
        }
    }
    if (isset($data['logReport']['state'])) $snapshot['logState']=$data['logReport']['state']==='watching'?'watching':'unavailable';
    swg_health_collect($prefix,$snapshot,$previous,$data['host']??[]);
    swg_ops_record_alerts( $prefix, $snapshot, $data['logReport'] ?? null );
    update_option( $prefix . 'snapshot', $snapshot, false );
    swg_health_tick($prefix,$snapshot);
    $upgrade=swg_health_upgrade($prefix,$snapshot);
    if ($upgrade) return ['job'=>null,'upgrade'=>$upgrade];
    $job = get_option( $prefix . 'job' );
    if ( ! $job ) {
        return array( 'job' => null );
    }
    $status = $data['status'] ?? array();
    if ( $job['id'] === ( $status['id'] ?? '' ) ) {
        $phase = $status['phase'] ?? '';
        if ( in_array( $phase, array( 'complete', 'failed', 'changed', 'unconfirmed', 'warning_failed', 'database_unavailable' ), true ) ) {
            swg_ops_finish( $prefix, $job, $phase );
            return array( 'job' => null );
        }
        if ( in_array( $phase, array( 'warning', 'countdown', 'draining', 'restarting', 'checking' ), true ) ) {
            $job['phase'] = $phase;
            $job['due'] = absint( $status['due'] ?? 0 );
            update_option( $prefix . 'job', $job, false );
        }
    } elseif ( 'queued' === $job['phase'] && time() - $job['requested'] > 45 ) {
        swg_ops_finish( $prefix, $job, 'expired' );
        return array( 'job' => null );
    }
    // Never reissue a previously acknowledged action to a new agent instance.
    if ($job['phase']==='queued' && swg_ops_pg_state($snapshot)!=='ready') {
        swg_ops_finish($prefix,$job,'database_unavailable');
        return ['job'=>null];
    }
    if (isset($job['edits']) && !$snapshot['cfgWrite'] && $job['phase']==='queued') {
        swg_ops_finish($prefix,$job,'failed');
        return ['job'=>null];
    }
    return array( 'job' => 'queued' === $job['phase'] ? array(
        'id' => $job['id'], 'target' => $job['target'], 'expires' => $job['requested'] + 45,
    ) + array_intersect_key($job,['edits'=>true,'minutes'=>true]) : null );
}

function swg_cfg_scheduled_values() {
    $calendar=swg_event_validate(get_option('swg_event_calendar',[]));
    $flags=swg_event_current_flags($calendar);
    $scheduled=[];
    foreach (swg_esb_switches($calendar) as $name=>$enabled) $scheduled['Custom.'.$name]=$enabled?'on':'off';
    foreach ($flags as $name=>$active) $scheduled['GameServer.'.$name]=$active?'on':'off';
    return $scheduled;
}

function swg_cfg_proposals($values, $scheduled=null) {
    if ($scheduled===null) $scheduled=swg_cfg_scheduled_values();
    $edits=[];
    foreach ($values as $key=>[$old,$file]) {
        if (!isset(swg_cfg_map()[$key]) || !preg_match('~^exe/linux/[\w.-]+\.cfg$~D',$file)) continue;
        [$option,$type]=swg_cfg_map()[$key];
        if ($type==='planet') continue;
        if (!isset($scheduled[$key]) && in_array($key,['GameServer.enableAbandonedHousePackup','GameServer.allowPlayersToPackAbandonedStructures'],true)) continue;
        $value=$scheduled[$key]??get_option($option,null);
        if ($value===null || !is_scalar($value)) continue;
        if ($type==='bool' && !$value) $value='off';
        $new=swg_cfg_value($type,(string)$value);
        if ($new!==null && $new!==$old) $edits[$key]=[$old,$new];
    }
    return $edits;
}

function swg_cfg_queue($galaxy,$selected,$by) {
    $prefix=swg_ops_prefix($galaxy);
    $snap=get_option($prefix.'snapshot');
    $cfg=get_option($prefix.'live_cfg');
    if (!isset(swg_ops_galaxies()[$galaxy]) || empty($snap['cfgWrite']) || swg_ops_pg_state($snap)!=='ready' ||
        time()-$snap['time']>20 || !isset($cfg['values']) || time()-($snap['cfgTime']??$cfg['time']??0)>75 || !$selected || !is_array($selected)) return false;
    if (function_exists('swg_cluster_names')) {
        if (!in_array($galaxy,swg_cluster_names(),true)) return false;
        $proposals=swg_with_cluster($galaxy,static function () use ($cfg) {
            return swg_cfg_proposals($cfg['values']);
        });
    } else {
        $proposals=swg_cfg_proposals($cfg['values']);
    }
    $edits=[];
    foreach ($selected as $token) {
        if (!is_string($token)) return false;
        $item=json_decode($token,true);
        $key=$item[0]??null;
        if (!is_string($key) || !isset($proposals[$key]) || $item!==[$key,$proposals[$key]]) return false;
        $edits[$key]=$proposals[$key];
    }
    foreach ($snap['nodes'] as $id=>$node) {
        if ($node['name']!=='CentralServer' || !$node['restart'] || !$node['pid']) continue;
        return add_option($prefix.'job',[
            'id'=>wp_generate_uuid4(),'target'=>$id,'requested'=>time(),'phase'=>'queued',
            'label'=>'CFG and galaxy restart: '.implode(', ',array_keys($edits)),
            'by'=>$by,'due'=>0,'edits'=>$edits
        ],'',false);
    }
    return false;
}

add_action('admin_post_swg_cfg_apply',function(){
    if (!current_user_can('manage_options')) wp_die('Administrator access required.');
    $galaxy=sanitize_text_field(wp_unslash($_POST['galaxy']??''));
    check_admin_referer('swg_cfg_apply_'.$galaxy);
    if (!swg_cfg_queue($galaxy,wp_unslash($_POST['changes']??[]),wp_get_current_user()->user_login)) {
        wp_die('No changes queued. Refresh Live CFG, check monitor readiness and select current differences.');
    }
    wp_safe_redirect(admin_url('admin.php?page=swg-ops'));
    exit;
});

add_action( 'rest_api_init', function () {
    register_rest_route( 'swg-ops/v1', '/heartbeat', array(
        'methods' => 'POST', 'permission_callback' => 'swg_ops_auth', 'callback' => 'swg_ops_heartbeat',
    ) );
} );

function swg_ops_warning( $node ) {
    if ( 'CentralServer' === $node['name'] ) {
        return 'restart 5 min all servers';
    }
    return $node['scene'] ? 'Restart this planet 5 mins' : 'Restart ' . $node['name'] . ' in 5 mins';
}

add_action( 'admin_post_swg_ops_restart', function () {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Administrator access required.', '', array( 'response' => 403 ) );
    }
    $galaxy = sanitize_text_field( wp_unslash( $_POST['galaxy'] ?? '' ) );
    $id = sanitize_key( wp_unslash( $_POST['target'] ?? '' ) );
    check_admin_referer( 'swg_ops_' . $galaxy . '_' . $id );
    $prefix = swg_ops_prefix( $galaxy );
    $snap = get_option( $prefix . 'snapshot' );
    $node = $snap['nodes'][ $id ] ?? null;
    if (swg_ops_pg_state($snap)!=='ready') wp_die('PostgreSQL readiness must be confirmed before restarting.');
    if ( ! isset( swg_ops_galaxies()[ $galaxy ] ) || empty( $node['restart'] ) || ! $node['pid'] || time() - $snap['time'] > 20 ) {
        wp_die( 'The target is unavailable or the monitor is stale. Refresh the monitor.' );
    }
    $job = array(
        'id' => wp_generate_uuid4(), 'target' => $id, 'requested' => time(), 'phase' => 'queued',
        'label' => trim( $node['name'] . ' ' . $node['scene'] ) . ' PID ' . $node['pid'],
        'by' => wp_get_current_user()->user_login, 'due' => 0,
    );
    if ( ! add_option( $prefix . 'job', $job, '', false ) ) {
        wp_die( 'A restart is already pending in this galaxy.' );
    }
    swg_auth_admin_command_history_add( array( 'administrator' => $job['by'], 'command' => 'scheduled_restart',
        'target' => $galaxy . ' ' . $job['label'], 'result' => 'Queued. ' . swg_ops_warning( $node ) ) );
    wp_safe_redirect( admin_url( 'admin.php?page=swg-ops' ) );
    exit;
} );

add_action( 'admin_menu', function () {
    add_submenu_page( 'swg-auth-settings', 'Server monitor', 'Server monitor', 'manage_options', 'swg-ops', 'swg_ops_page' );
}, 20 );

function swg_ops_readiness( $node, $fresh, $galaxy, $data ) {
    if ( ! $fresh ) return 'Unknown';
    if ( ! $node['pid'] ) return 'Offline';
    if ( 'stopped' === ( $node['responseIssue'] ?? '' ) ) return 'Not responding (paused)';
    if ( 'CentralServer' === $node['name'] && 'pulse' === ( $node['responseIssue'] ?? '' ) ) return 'Not responding (pulse overdue)';
    if ( 'CentralServer' === $node['name'] && ! empty( $node['pulseFresh'] ) ) return 'Heartbeat current';
    $labels = array(
        'central' => 'Connected to CentralServer',
        'peer' => 'Connected to SWG service',
        'tcp' => 'TCP connected',
        'listen' => 'Listening (TCP)',
        'udp' => 'UDP bound',
    );
    $status = $labels[ $node['signal'] ?? '' ] ?? 'Unverified';
    if ( empty( $node['scene'] ) || ! swg_ops_metrics_current( $galaxy, $data ) ) return $status;
    $fields = array( 'PlanetServer' => 'readyPlanetScenes', 'SwgGameServer' => 'readyGameScenes' );
    $field = $fields[ $node['name'] ] ?? '';
    if ( $field && is_string( $data[$field] ?? null ) ) {
        $status .= in_array( $node['scene'], explode( ',', $data[$field] ), true ) ? ' · scene ready' : ' · scene loading';
    }
    return $status;
}

function swg_ops_metrics_current( $galaxy, $data ) {
    $age = time() - (int) ( $data['timestamp'] ?? 0 );
    $ttl = max( 20, min( 300, 3 * (int) ( $data['webUpdateIntervalSeconds'] ?? 0 ) ) );
    return $age >= 0 && $age <= $ttl && is_string( $data['clusterName'] ?? null )
        && ! strcasecmp( trim( $galaxy ), trim( $data['clusterName'] ) );
}

function swg_ops_galaxy_readiness( $galaxy, $data ) {
    if ( ! swg_ops_metrics_current( $galaxy, $data ) ) return 'Unknown';
    if ( in_array( $data['preloadFinished'] ?? null, array( 0, 1, '0', '1' ), true ) ) {
        $ready = (bool) $data['preloadFinished'];
    } elseif ( is_numeric( $data['clusterStartupTime'] ?? null ) && is_numeric( $data['timeClusterWentIntoLoadingState'] ?? null ) ) {
        $ready = $data['clusterStartupTime'] >= 0 && 0 === (int) $data['timeClusterWentIntoLoadingState'];
    } else {
        return 'Unknown';
    }
    return $ready ? 'Ready for players' : 'Loading';
}

function swg_ops_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    echo '<div class="wrap"><h1>Server monitor</h1><p>Refreshes every 10 seconds. Restarting CentralServer restarts the entire selected galaxy. Warnings are broadcast galaxy-wide.</p>';
    echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=swg-ops-alerts' ) ) . '">Server Errors &amp; Warnings</a></p>';
    $galaxies = swg_ops_live_galaxies();
    echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=swg-health')).'">Health &amp; operations</a></p>';
    if ( ! $galaxies ) {
        echo '<div class="notice notice-warning inline"><p>Configure SWG_OPS_KEY under <a href="' . esc_url( admin_url( 'admin.php?page=swg-auth-settings&tab=keys' ) ) . '">Secret Keys</a> and start the galaxy monitor.</p></div></div>';
        return;
    }
    foreach ( $galaxies as $galaxy => $unused ) {
        $prefix = swg_ops_prefix( $galaxy );
        $snap = get_option( $prefix . 'snapshot', array() );
        $job = get_option( $prefix . 'job' );
        $fresh = isset( $snap['time'] ) && time() - $snap['time'] <= 20;
        $groups = array();
        $running = 0;
        foreach ( $snap['nodes'] ?? array() as $id => $node ) {
            $running += $node['pid'] ? 1 : 0;
            $group = $node['scene'] ? 'Planet · ' . $node['scene'] :
                ( in_array( $node['name'], array( 'LoginServer', 'TaskManager', 'CentralServer' ), true ) ? 'Core services' : 'Galaxy services' );
            $groups[ $group ][ $id ] = $node;
        }
        ksort( $groups, SORT_NATURAL );
        echo '<h2>' . esc_html( $galaxy ) . ' · ' . ( $fresh ? $running . ' processes running' : 'Monitor offline · last known inventory' ) . '</h2>';
        swg_health_cards((string)$galaxy,$snap?:[]);
        swg_ops_recovery_form( $galaxy, $prefix, $job );
        echo swg_ops_pg_summary($snap);
        $pg_ready = swg_ops_pg_state($snap)==='ready';
        if ( $snap ) {
            echo '<p>Last update ' . esc_html( gmdate( 'Y-m-d H:i:s', $snap['time'] ) ) . ' UTC</p>';
        }
        if ( $fresh && $running && ! array_filter( array_column( $snap['nodes'], 'restart' ) ) ) {
            $messages = array(
                'monitorOnly' => 'Monitoring only is enabled in monitor.json.',
                'missingPulse' => 'CentralServer pulse missing. Check that CentralServer and the monitor share SWG_OPS_DIR.',
                'stalePulse' => 'CentralServer pulse is stale or has an invalid timestamp.',
            );
            $reason = 'The Linux monitor reports no restart actions. Check monitorOnly in monitor.json and the CentralServer pulse.';
            foreach ( $snap['nodes'] as $row ) {
                if ( ! $row['pid'] || ! isset( $row['blocked'] ) ) continue;
                $reason = $row['blocked'] ? implode( ' ', array_intersect_key( $messages, array_flip( $row['blocked'] ) ) )
                    : 'CentralServer pulse received. No running service has a configured restart action.';
                break;
            }
            echo '<div class="notice notice-warning inline"><p>' . esc_html( $reason ) . '</p></div>';
        }
        if ( $job ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html( $job['label'] . ' · ' . $job['phase'] . ' · requested by ' . $job['by'] );
            if ( 'countdown' === $job['phase'] ) {
                echo ' · <strong data-seconds="' . max( 0, $job['due'] - time() ) . '"></strong>';
            }
            echo '</p></div>';
        }
        $metrics = get_option( $prefix . 'readiness' );
        if ( ! $metrics ) $metrics = get_option( 'swg-auth-metrics-data', array() );
        echo '<p><strong>Galaxy readiness</strong> ' . esc_html( $fresh ? swg_ops_galaxy_readiness( $galaxy, $metrics ) : 'Unknown' ) . '</p>';
        echo '<p>Each row shows the last signal from that process. A network connection alone does not confirm gameplay is ready.</p>';
        foreach ( $groups as $group => $rows ) {
            echo '<details open data-group="' . esc_attr( $galaxy . '/' . $group ) . '" style="margin:12px 0"><summary style="cursor:pointer;font-weight:600;padding:10px;background:#fff">' . esc_html( $group ) . '</summary>';
            echo '<table class="widefat striped"><thead><tr><th>Service</th><th>Process</th><th>Process readiness</th><th>PID</th><th>Action</th></tr></thead><tbody>';
            foreach ( $rows as $id => $node ) {
                $all = 'CentralServer' === $node['name'];
                $status = ! $fresh ? 'Unknown' : ( $node['pid'] ? 'Running' : 'Offline' );
                $state = swg_ops_readiness( $node, $fresh, $galaxy, $metrics );
                $colors = array( 'Heartbeat' => '#006b32', 'Connected' => '#006b32', 'Unverified' => '#895000', 'Offline' => '#b32d2e', 'Not' => '#b32d2e' );
                $color = $colors[explode( ' ', $state )[0]] ?? '#50575e';
                echo '<tr><td>' . esc_html( $node['name'] ) . '</td><td>' . esc_html( $status ) . '</td><td><strong style="color:' . $color . '">' . esc_html( $state ) . '</strong></td><td>' . ( $node['pid'] ?: '—' ) . '</td><td>';
                if ( $fresh && $pg_ready && $node['pid'] && $node['restart'] && ! $job ) {
                    $scope = $all ? 'ALL servers in ' . $galaxy : $node['name'] . ' ' . $node['scene'] . ' PID ' . $node['pid'];
                    if ( 'TaskManager' === $node['name'] ) $scope .= ' and its game services (players may disconnect)';
                    echo '<form id="' . esc_attr( $prefix . $id ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post" data-confirm="' . esc_attr( "Restart $scope in five minutes? Broadcast: " . swg_ops_warning( $node ) ) . '">';
                    wp_nonce_field( 'swg_ops_' . $galaxy . '_' . $id, '_wpnonce', false );
                    echo '<input type="hidden" name="action" value="swg_ops_restart"><input type="hidden" name="galaxy" value="' . esc_attr( $galaxy ) . '"><input type="hidden" name="target" value="' . esc_attr( $id ) . '">';
                    echo '<button class="button button-primary" type="submit">' . ( $all ? 'Restart all servers' : 'Restart' ) . '</button></form>';
                } else {
                    echo '<strong>Unavailable</strong> &mdash; ';
                    $labels = array(
                        'monitorOnly' => 'Monitoring only',
                        'missingPulse' => 'CentralServer pulse missing',
                        'stalePulse' => 'CentralServer pulse stale',
                    );
                    $reasons = array_intersect_key( $labels, array_flip( $node['blocked'] ?? array() ) );
                    $units = array(
                        'CentralServer' => 'swg-galaxy.target and swg-taskmanager.service',
                        'LoginServer' => 'swg-login.service',
                        'TaskManager' => 'swg-taskmanager.service',
                    );
                    if ( $job ) {
                        echo 'Restart pending';
                    } elseif ( ! $fresh || ! $node['pid'] ) {
                        echo $fresh ? 'Process offline' : 'Monitor offline';
                    } elseif ( ! $pg_ready ) {
                        echo 'Waiting for PostgreSQL';
                    } elseif ( $reasons ) {
                        echo esc_html( implode( ' · ', $reasons ) );
                    } elseif ( isset( $units[$node['name']] ) ) {
                        echo '<details><summary style="cursor:pointer">No active restart handler · Setup</summary>';
                        echo '<p>For the logging profile, check <code>' . esc_html( $units[$node['name']] ) . '</code>. The running process must belong to its systemd service.</p>';
                        echo '<p>During scheduled downtime, stop the original galaxy completely. For the combined ops installation, run <code>bash ~/swg-main/ops/logging-control.sh start</code> as swg. Older installations use <code>bash ~/swg-logging/logging-control.sh start</code>. Use only one launcher. Leave the monitor running.</p></details>';
                    } else {
                        echo 'No active restart handler';
                    }
                }
                echo '</td></tr>';
            }
            echo '</tbody></table></details>';
        }
        echo '<h3>Recent restarts</h3>';
        foreach ( get_option( $prefix . 'log', array() ) as $entry ) {
            echo '<p>' . esc_html( gmdate( 'Y-m-d H:i:s', $entry['finished'] ) . ' UTC · ' . $entry['label'] . ' · ' . $entry['by'] . ' · ' . $entry['result'] ) . '</p>';
        }
    }
    ?>
    </div><script>
    (() => {
        let submitting = false;
        document.querySelectorAll('form[data-confirm]').forEach(form => {
            form.onsubmit = () => (submitting = window.confirm(form.dataset.confirm));
        });
        document.querySelectorAll('details[data-group]').forEach(el => {
            const key = 'swg-ops/' + el.dataset.group;
            try { el.open = sessionStorage.getItem(key) !== 'closed'; } catch (_) {}
            el.ontoggle = () => { try { sessionStorage.setItem(key, el.open ? 'open' : 'closed'); } catch (_) {} };
        });
        const start = Date.now();
        const draw = () => document.querySelectorAll('[data-seconds]').forEach(el => {
            const left = Math.max(0, el.dataset.seconds - Math.floor((Date.now()-start)/1000));
            el.textContent = Math.floor(left/60) + ':' + String(left%60).padStart(2,'0');
        });
        draw();
        setInterval(draw,1000);
        setTimeout(() => { if (!submitting) location.reload(); },10000);
    })();
    </script>
    <?php
}
