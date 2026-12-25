<?php
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function () {
    add_submenu_page( 'swg-auth-settings', 'Server Errors & Warnings', 'Errors & Warnings',
        'manage_options', 'swg-ops-alerts', 'swg_ops_alerts_page' );
}, 21 );

function swg_ops_log_types() {
    return array(
        'fatal'   => array( 'Error', 'Fatal error or process crash. Check output.log and the affected service.' ),
        'memory'  => array( 'Error', 'Memory allocation failed. Check available memory on the game host.' ),
        'bind'    => array( 'Error', 'Port binding failed. Check for a duplicate service or port conflict.' ),
        'postgresql' => array( 'Error', 'PostgreSQL database error. Check output.log and the server log.' ),
        'error'   => array( 'Error', 'Error or exception reported. Review output.log at this time.' ),
        'warning' => array( 'Warning', 'Warning reported. Review output.log at this time.' ),
        'skipped' => array( 'Warning', 'Log scan limit reached. Some data was skipped.' ),
    );
}

function swg_ops_record_alerts( $prefix, &$snapshot, $report ) {
    $previous = get_option( $prefix . 'snapshot', array() );
    $now = $snapshot['time'];
    $new = array();
    if ( isset( $previous['time'] ) && $now - $previous['time'] > 20 ) {
        $new[] = ['session'=>$snapshot['session']??''] + array( $now, 'Warning', 'Monitor', 'Heartbeat resumed after a gap of ' . ( $now - $previous['time'] ) . ' seconds.', 1 );
    }
    if ( is_array( $report ) && is_string( $report['id'] ?? null ) && preg_match( '/^[a-f0-9]{24}$/D', $report['id'] ) ) {
        $snapshot['logState'] = ( $report['state'] ?? '' ) === 'watching' ? 'watching' : 'unavailable';
        $snapshot['logBatch'] = $report['id'];
        if ($snapshot['logState'] === 'watching') {
            $snapshot['logMode'] = is_array($report['lines'] ?? null) ? 'lines' : 'counts';
            if (isset($previous['lastLogText'])) $snapshot['lastLogText'] = $previous['lastLogText'];
        }
        if ( $snapshot['logState'] === 'watching' && $report['id'] !== ( $previous['logBatch'] ?? '' ) ) {
            foreach ( swg_ops_log_types() as $code => $type ) {
                $count = $report['counts'][$code] ?? 0;
                if ( !is_int( $count ) || $count < 1 || $count > 262144 ) continue;
                $row = array( $now, $type[0], 'output.log', $type[1], $count );
                $lines = $report['lines'][$code] ?? null;
                $row['mode'] = $snapshot['logMode'];
                if (($report['recent'] ?? false) === true) $row['recent'] = true;
                if ($code !== 'skipped' && is_array($lines)) {
                    $remaining = 8192;
                    foreach (array_slice($lines,0,min(32,$count)) as $line) {
                        if (!is_string($line) || $line === '' || strlen($line)>$remaining ||
                            preg_match('/[\x00-\x08\x0a-\x1f\x7f]/',$line) || !preg_match('//u',$line)) continue;
                        $remaining -= strlen($line);
                        $row['lines'][] = $line;
                    }
                }
                if (!empty($row['lines'])) {
                    $snapshot['lastLogText']=$now;
                    $row['lines']=array_values(array_unique($row['lines']));
                }
                $row['signature']=hash('sha256',implode("\n",array_unique($row['lines']??[])));
                $row['session']=empty($row['recent'])?($snapshot['session']??''):'';
                $new[] = $row;
            }
        }
    }
    if ( $new ) {
        $history = get_option( $prefix . 'alerts', array() );
        update_option( $prefix . 'alerts', array_slice( array_merge( $new, $history ), 0, 100 ), false );
    }
}

function swg_ops_live_alerts( $snap, $now ) {
    $rows = array();
    $time = $snap['time'] ?? 0;
    if ( !$time || $now - $time > 20 ) {
        return array( array( $time, 'Error', 'Monitor', $time ?
            'No heartbeat for ' . ( $now - $time ) . ' seconds. Check swg-monitor.service and HTTPS.' :
            'No heartbeat received. Check the galaxy name, monitor key and HTTPS route.', 1 ) );
    }
    $pg = swg_ops_pg_state($snap);
    if ($pg !== 'ready') {
        $rows[] = array($time, $pg==='unknown' ? 'Warning' : 'Error', 'PostgreSQL', swg_ops_pg_labels()[$pg], 1);
    }
    $running = 0;
    $offline = array();
    $blocked = array();
    foreach ( $snap['nodes'] as $node ) {
        if ( !$node['pid'] ) {
            $offline[] = $node['name'];
            continue;
        }
        ++$running;
        foreach ( $node['blocked'] ?? array() as $reason ) $blocked[$reason] = true;
    }
    if ( !$running ) {
        $rows[] = array( $time, 'Warning', 'Galaxy', 'No game processes detected. Check the configured binary directories if the galaxy should be running.', 1 );
    } else {
        foreach ( array_unique( $offline ) as $name ) {
            $severity = in_array( $name, array( 'CentralServer', 'LoginServer', 'TaskManager', 'SwgDatabaseServer' ), true ) ? 'Error' : 'Warning';
            $rows[] = array( $time, $severity, $name, 'Expected service is offline. Check its unit or supervisor.', 1 );
        }
        if ( isset( $blocked['missingPulse'] ) || isset( $blocked['stalePulse'] ) )
            $rows[] = array( $time, 'Warning', 'CentralServer', 'Pulse missing or stale. Check SWG_OPS_DIR and the CentralServer hook.', 1 );
    }
    if ( ( $snap['logState'] ?? '' ) === 'unavailable' )
        $rows[] = array( $time, 'Warning', 'Monitor', 'Cannot read output.log. Check the game root, logging and file permissions.', 1 );
    return $rows;
}

function swg_ops_clear_alert_history($galaxy, $severity) {
    if (!current_user_can('manage_options') || !in_array($severity, array('', 'Error', 'Warning'), true)) return false;
    $names = array_map('strval', array_keys(swg_ops_live_galaxies()));
    if ($galaxy !== '' && !in_array($galaxy, $names, true)) return false;
    foreach ($names as $name) {
        if ($galaxy !== '' && $name !== $galaxy) continue;
        $prefix = swg_ops_prefix($name);
        $rows = get_option($prefix.'alerts', array());
        $keep = $severity === '' ? array() : array_values(array_filter($rows, static function ($row) use ($severity) {
            return $row[1] !== $severity;
        }));
        update_option($prefix.'alerts', $keep, false);
        $resolved=get_option($prefix.'resolved',[]);
        update_option($prefix.'resolved',$severity===''?[]:array_values(array_filter($resolved,static function($r)use($severity){return $r[1]!==$severity;})),false);
        // Hide prior restart notices here without deleting the monitor's restart audit trail.
        $cutoff = get_option($prefix.'alerts_cleared', array());
        foreach (array('Error','Warning') as $level) {
            if ($severity === '' || $level === $severity) $cutoff[$level] = time();
        }
        update_option($prefix.'alerts_cleared', $cutoff, false);
    }
    return true;
}

add_action('admin_post_swg_clear_alerts', static function () {
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || ($_POST['confirm'] ?? '') !== 'yes') wp_die('Clear Log requires administrator confirmation.');
    $galaxy = wp_unslash($_POST['galaxy'] ?? null);
    $severity = wp_unslash($_POST['severity'] ?? null);
    if (!is_string($galaxy) || !is_string($severity)) wp_die('Invalid alert filters.');
    check_admin_referer('swg_clear_alerts|'.$galaxy.'|'.$severity);
    if (!swg_ops_clear_alert_history($galaxy,$severity)) wp_die('Invalid alert filters.');
    wp_safe_redirect(add_query_arg(array('page'=>'swg-ops-alerts','galaxy'=>$galaxy,'severity'=>$severity,'cleared'=>1),admin_url('admin.php')),303);
    exit;
});

function swg_ops_alerts_page() {
    if ( !current_user_can( 'manage_options' ) ) return;
    $galaxies = array_keys( swg_ops_live_galaxies() );
    $now = time();
    $requested = is_string( $_GET['galaxy'] ?? null ) ? wp_unslash( $_GET['galaxy'] ) : '';
    $filter = in_array( $requested, array_map( 'strval', $galaxies ), true ) ? $requested : '';
    $severity = in_array( $_GET['severity'] ?? '', array( 'Error', 'Warning' ), true ) ? $_GET['severity'] : '';
    $live = $history = $states = $sessions = $silenced = $inventories = array();
    $scope=in_array($_GET['scope']??'',['current','older'],true)?$_GET['scope']:'';
    foreach ( $galaxies as $galaxy ) {
        if ( $filter !== '' && $filter !== (string) $galaxy ) continue;
        $prefix = swg_ops_prefix( $galaxy );
        $snap = get_option( $prefix . 'snapshot', array() );
        $fresh = isset( $snap['time'] ) && $now - $snap['time'] <= 20;
        $reader = $fresh ? ( $snap['logState'] ?? 'update the Linux monitor to enable log reporting' ) : 'unknown';
        if ($reader === 'watching') {
            if (($snap['logMode'] ?? '') === 'counts') {
                $reader = 'Counts only. Replace ~/swg-main/ops/monitor.php on the game host and run bash ~/swg-main/ops/logging-control.sh monitor restart';
            } elseif (($snap['logMode'] ?? '') === 'lines') {
                $reader = empty($snap['lastLogText']) ? 'Log text supported. Waiting for a matching line.' :
                    'Last log text received '.gmdate('Y-m-d H:i:s', $snap['lastLogText']).' UTC';
            } else {
                $reader = 'Waiting for the next report to check log text support';
            }
        }
        $states[] = $galaxy . ' · ' . ( $fresh ? 'Online' : 'Offline' ) . ' · output.log — ' . $reader;
        $sessions[$galaxy]=$snap['session']??'';
        $inventories[$galaxy]=$snap['nodes']??[];
        $rules=get_option($prefix.'rules',[]);
        $maintenance=get_option($prefix.'maintenance',0)>$now;
        if ($maintenance) $states[]=$galaxy.' · Maintenance active';
        foreach ( swg_ops_live_alerts( $snap, $now ) as $row ) {
            $row[] = $galaxy;
            $rule=$rules[swg_health_issue_id($row)]??[];
            if (!empty($rule['until']) && $rule['until']<=$now) $rule=[];
            $row['rule']=$rule;
            $downtime=$row[2]==='Galaxy' || strpos($row[3],'offline')!==false || strpos($row[3],'heartbeat')!==false || strpos($row[3],'Pulse')!==false;
            if (($maintenance && $downtime) || ($rule['until']??0)>$now) $silenced[]=$row;
            else $live[]=$row;
        }
        foreach (array_merge(get_option($prefix.'alerts',[]),get_option($prefix.'resolved',[])) as $row ) {
            $row[] = $galaxy;
            $row['rule']=$rules[swg_health_issue_id($row)]??[];
            if (!empty($row['rule']['until']) && $row['rule']['until']<=$now) $row['rule']=[];
            if (($row['rule']['until']??0)>$now) $silenced[]=$row;
            else $history[] = $row;
        }
        $cutoff = get_option($prefix.'alerts_cleared', array());
        foreach ( get_option( $prefix . 'log', array() ) as $entry ) {
            if ( $entry['result'] === 'complete' ) continue;
            $level = in_array( $entry['result'], array( 'failed', 'warning_failed' ), true ) ? 'Error' : 'Warning';
            if ($entry['finished'] <= ($cutoff[$level] ?? 0)) continue;
            $history[] = ['session'=>$entry['session']??''] + array( $entry['finished'], $level, 'Restart', $entry['label'] . ' — ' . str_replace( '_', ' ', $entry['result'] ), 1, $galaxy );
        }
    }
    $history=swg_health_history($history);
    $history=array_values(array_filter($history,static function($row) use ($sessions,$scope) {
        $current=!empty($row['session']) && $row['session']===($sessions[$row[5]]??'');
        return !$scope || ($scope==='current')===$current;
    }));
    $counts = array_count_values( array_column( $live, 1 ) );
    ?>
    <div class="wrap" id="swg-alerts">
        <h1>Server Errors &amp; Warnings</h1>
        <?php if (($_GET['cleared'] ?? '') === '1') : ?>
        <div class="notice notice-success inline is-dismissible"><p>Alert history cleared for the applied filters. Current issues remain visible.</p></div>
        <?php endif; ?>
        <p>Updates every 30 seconds. Refresh pauses while details are open. Report times are in UTC. <a href="<?php echo esc_url( admin_url( 'admin.php?page=swg-ops' ) ); ?>">Server Monitor</a></p>
        <?php if ( !$galaxies ) : ?>
            <p>Configure your galaxy under SWG Auth → Settings → Secret Keys to start monitoring.</p>
        <?php else : ?>
        <style>
        #swg-alerts .summary{display:flex;gap:12px;flex-wrap:wrap;margin:16px 0}
        #swg-alerts .summary strong{background:#fff;padding:15px 22px;border-left:5px solid #2271b1;font-size:16px}
        #swg-alerts .summary .error-count{border-color:#b32d2e}
        #swg-alerts .summary .warning-count{border-color:#b26200}
        #swg-alerts .flag{display:inline-block;padding:3px 8px;border-radius:4px;color:#842120;background:#fce4e4}
        #swg-alerts .flag.Warning{background:#fff0c2;color:#704600}
        #swg-alerts .scroll{overflow:auto;max-height:55vh}
        #swg-alerts table{min-width:740px}
        #swg-alerts th{position:sticky;top:0;background:white;font-weight:600}
        #swg-alerts td{overflow-wrap:anywhere}
        #swg-alerts td:first-child{white-space:nowrap}
        #swg-alerts summary{cursor:pointer;color:#135e96;font-weight:500}
        #swg-alerts details[open] summary{margin-bottom:8px}
        #swg-alerts pre{background:#102b35;color:#e9fafa;padding:12px;border-radius:4px;white-space:pre-wrap;overflow-wrap:anywhere;max-height:320px;overflow:auto;margin:6px 0;line-height:1.6}
        </style>
        <form method="get">
          <input type="hidden" name="page" value="swg-ops-alerts">
          <label>Galaxy <select name="galaxy"><option value="">All galaxies</option>
            <?php foreach ( $galaxies as $name ) : ?>
              <option value="<?php echo esc_attr( $name ); ?>" <?php selected( $filter, $name ); ?>><?php echo esc_html( $name ); ?></option>
            <?php endforeach; ?>
          </select></label>
          <label>Severity <select name="severity"><option value="">All levels</option>
            <option value="Error" <?php selected( $severity, 'Error' ); ?>>Errors</option>
            <option value="Warning" <?php selected( $severity, 'Warning' ); ?>>Warnings</option>
          </select></label>
          <label>History <select name="scope"><option value="">All sessions</option>
            <option value="current" <?php selected($scope,'current'); ?>>Current startup</option>
            <option value="older" <?php selected($scope,'older'); ?>>Older or unverified</option>
          </select></label>
          <button class="button button-primary">Apply / Refresh</button>
        </form>
        <div class="summary"><strong class="error-count"><?php echo (int) ( $counts['Error'] ?? 0 ); ?> active errors</strong>
        <strong class="warning-count"><?php echo (int) ( $counts['Warning'] ?? 0 ); ?> active warnings</strong></div>
        <?php foreach ( $states as $state ) echo '<p>' . esc_html( $state ) . '</p>'; ?>
        <?php foreach ( array( 'Current issues'=>$live, 'Muted or in maintenance'=>$silenced, 'Recent events'=>$history ) as $title=>$rows ) :
            if ( $severity ) $rows = array_filter( $rows, static function ( $row ) use ( $severity ) { return $row[1] === $severity; } );
            usort( $rows, static function ( $a, $b ) { return $b[0] <=> $a[0]; } );
            ?>
            <h2><?php echo esc_html( $title ); ?></h2>
            <?php if ( $title === 'Recent events' ) : ?>
              <?php if ($rows && !$scope) : ?>
              <details class="clear-log">
                <summary class="button">Clear Log</summary>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                  <input type="hidden" name="action" value="swg_clear_alerts">
                  <input type="hidden" name="galaxy" value="<?php echo esc_attr($filter); ?>">
                  <input type="hidden" name="severity" value="<?php echo esc_attr($severity); ?>">
                  <?php wp_nonce_field('swg_clear_alerts|'.$filter.'|'.$severity); ?>
                  <p>Clear <?php echo count($rows); ?> recent entries for <strong><?php echo esc_html($filter === '' ? 'all galaxies' : $filter); ?></strong>
                  (<?php echo esc_html($severity === '' ? 'all levels' : $severity); ?>)? This cannot be undone.</p>
                  <p>Current issues, server log files and Server Monitor restart records will be kept.</p>
                  <button class="button button-primary" name="confirm" value="yes">Confirm Clear Log</button>
                </form>
              </details>
              <?php endif; ?>
              <p>Expand an entry to read matching output.log lines. Repeated reports are grouped by galaxy, session and matching text. Clear Log applies to all sessions. The monitor withholds likely credentials and limits each group to 32 lines or 8 KiB.</p>
            <?php endif; ?>
            <?php if ( !$rows ) : ?><p>No matching entries.</p><?php else : ?>
            <div class="scroll"><table class="widefat striped"><thead><tr>
            <th>Last report</th><th>Level</th><th>Galaxy</th><th>Source</th><th>Details</th><th>Count</th>
            </tr></thead><tbody>
            <?php foreach ( $rows as $row ) : ?>
            <tr><td><?php echo $row[0] ? esc_html( gmdate( 'Y-m-d H:i:s', $row[0] ) ) : 'Never'; ?></td>
            <td><strong class="flag <?php echo esc_attr( $row[1] ); ?>"><?php echo esc_html( $row[1] ); ?></strong></td>
            <td><?php echo esc_html( $row[5] ); ?></td><td><?php echo esc_html( $row[2] ); ?></td>
            <td><details><summary><?php
                if (!empty($row['rule'])) echo ($row['rule']['until']??0)>$now?'Muted · ':(!$row['rule']['until']?'Acknowledged · ':'');
                if ($title==='Recent events') echo !empty($row['session']) && $row['session']===($sessions[$row[5]]??'')?'Current startup · ':'Earlier / unknown · ';
                if (!empty($row['recent'])) echo 'Recent log scan · ';
                echo esc_html( $row[3] );
                if (!empty($row['lines'])) echo ' · '.count($row['lines']).' captured';
                elseif ($row[2] === 'output.log') echo ' · Summary only';
            ?></summary>
            <?php if (!empty($row['lines'])) : ?>
                <pre><?php echo htmlspecialchars(implode("\n",$row['lines']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></pre>
                <?php if (count($row['lines']) < $row[4]) : ?>
                    <small>Showing <?php echo count($row['lines']); ?> of <?php echo (int)$row[4]; ?> matches. See output.log for the remaining lines.</small>
                <?php endif; ?>
            <?php elseif ($row[2] === 'output.log') : ?>
                <p>No original line was captured. <?php echo ($row['mode'] ?? '') === 'counts' ? 'The monitor sent only a count for this entry.' : 'Look for a separate Recent log scan entry or check output.log on the game host.'; ?></p>
            <?php else : ?>
                <pre><?php echo esc_html($row[2].' · '.$row[1].' · '.$row[3]); ?></pre>
                <small>Generated by the monitor. There is no corresponding log line in this report.</small>
            <?php endif; ?>
            <?php $advice=swg_health_advice($row,$inventories[$row[5]]??[]);
            if ($advice!=='') echo '<p>'.esc_html($advice).'</p>';
            if ($title!=='Recent events' || $row[2]==='output.log') {
                $field='<input type="hidden" name="issue" value="'.esc_attr(swg_health_issue_id($row)).'">';
                if (!empty($row['rule'])) {
                    echo '<p>'.esc_html(($row['rule']['until']?'Muted until '.gmdate('H:i',$row['rule']['until']).' UTC':'Acknowledged').' by '.$row['rule']['by']).'</p>';
                    swg_health_form($row[5],'reset','Reset',$field);
                }
                swg_health_form($row[5],'ack','Acknowledge',$field);
                swg_health_form($row[5],'mute','Mute 1 hour',$field);
            } ?>
            </details></td><td><?php echo (int) $row[4]; ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <?php endif; ?>
        <?php endforeach; ?>
        <script>
        (() => {
            const form = document.querySelector('#swg-alerts form');
            let changed = false;
            let timer;
            function schedule() {
                clearTimeout(timer);
                if (!changed && !document.querySelector('#swg-alerts details[open]'))
                    timer = setTimeout(() => location.reload(), 30000);
            }
            form.addEventListener('change', () => { changed = true; schedule(); });
            document.querySelectorAll('#swg-alerts details').forEach(el => el.addEventListener('toggle', schedule));
            schedule();
        })();
        </script>
        <?php endif; ?>
    </div>
    <?php
}
