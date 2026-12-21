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
        'oracle'  => array( 'Error', 'Oracle or listener error. Check output.log for the ORA or TNS code.' ),
        'error'   => array( 'Error', 'Error or exception reported. Review output.log at this time.' ),
        'warning' => array( 'Warning', 'Warning reported. Review output.log at this time.' ),
        'skipped' => array( 'Warning', 'Log activity exceeded the 256 KiB scan limit. Some lines were skipped.' ),
    );
}

function swg_ops_record_alerts( $prefix, &$snapshot, $report ) {
    $previous = get_option( $prefix . 'snapshot', array() );
    $now = $snapshot['time'];
    $new = array();
    if ( isset( $previous['time'] ) && $now - $previous['time'] > 20 ) {
        $new[] = array( $now, 'Warning', 'Monitor', 'Heartbeat resumed after a gap of ' . ( $now - $previous['time'] ) . ' seconds.', 1 );
    }
    if ( is_array( $report ) && is_string( $report['id'] ?? null ) && preg_match( '/^[a-f0-9]{24}$/D', $report['id'] ) ) {
        $snapshot['logState'] = ( $report['state'] ?? '' ) === 'watching' ? 'watching' : 'unavailable';
        $snapshot['logBatch'] = $report['id'];
        if ( $snapshot['logState'] === 'watching' && $report['id'] !== ( $previous['logBatch'] ?? '' ) ) {
            foreach ( swg_ops_log_types() as $code => $type ) {
                $count = $report['counts'][$code] ?? 0;
                if ( is_int( $count ) && $count > 0 && $count <= 262144 )
                    $new[] = array( $now, $type[0], 'output.log', $type[1], $count );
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

function swg_ops_alerts_page() {
    if ( !current_user_can( 'manage_options' ) ) return;
    $galaxies = array_keys( swg_ops_galaxies() );
    $now = time();
    $requested = is_string( $_GET['galaxy'] ?? null ) ? wp_unslash( $_GET['galaxy'] ) : '';
    $filter = in_array( $requested, array_map( 'strval', $galaxies ), true ) ? $requested : '';
    $severity = in_array( $_GET['severity'] ?? '', array( 'Error', 'Warning' ), true ) ? $_GET['severity'] : '';
    $live = $history = $states = array();
    foreach ( $galaxies as $galaxy ) {
        if ( $filter !== '' && $filter !== (string) $galaxy ) continue;
        $prefix = swg_ops_prefix( $galaxy );
        $snap = get_option( $prefix . 'snapshot', array() );
        $fresh = isset( $snap['time'] ) && $now - $snap['time'] <= 20;
        $reader = $fresh ? ( $snap['logState'] ?? 'update the Linux monitor to enable log reporting' ) : 'unknown';
        $states[] = $galaxy . ' · ' . ( $fresh ? 'Online' : 'Offline' ) . ' · output.log — ' . $reader;
        foreach ( swg_ops_live_alerts( $snap, $now ) as $row ) {
            $row[] = $galaxy;
            $live[] = $row;
        }
        foreach ( get_option( $prefix . 'alerts', array() ) as $row ) {
            $row[] = $galaxy;
            $history[] = $row;
        }
        foreach ( get_option( $prefix . 'log', array() ) as $entry ) {
            if ( $entry['result'] === 'complete' ) continue;
            $level = in_array( $entry['result'], array( 'failed', 'warning_failed' ), true ) ? 'Error' : 'Warning';
            $history[] = array( $entry['finished'], $level, 'Restart', $entry['label'] . ' — ' . str_replace( '_', ' ', $entry['result'] ), 1, $galaxy );
        }
    }
    $counts = array_count_values( array_column( $live, 1 ) );
    ?>
    <div class="wrap" id="swg-alerts">
        <h1>Server Errors &amp; Warnings</h1>
        <p>Updates every 30 seconds. Times are in UTC. <a href="<?php echo esc_url( admin_url( 'admin.php?page=swg-ops' ) ); ?>">Server Monitor</a></p>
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
          <button class="button button-primary">Apply / Refresh</button>
        </form>
        <div class="summary"><strong class="error-count"><?php echo (int) ( $counts['Error'] ?? 0 ); ?> active errors</strong>
        <strong class="warning-count"><?php echo (int) ( $counts['Warning'] ?? 0 ); ?> active warnings</strong></div>
        <?php foreach ( $states as $state ) echo '<p>' . esc_html( $state ) . '</p>'; ?>
        <?php foreach ( array( 'Current issues'=>$live, 'Recent events'=>$history ) as $title=>$rows ) :
            if ( $severity ) $rows = array_filter( $rows, static function ( $row ) use ( $severity ) { return $row[1] === $severity; } );
            usort( $rows, static function ( $a, $b ) { return $b[0] <=> $a[0]; } );
            ?>
            <h2><?php echo esc_html( $title ); ?></h2>
            <?php if ( $title === 'Recent events' ) : ?>
              <p>Includes interrupted restarts, heartbeat gaps and new log summaries. Counts group matching lines per update. Check the original game log for details.</p>
            <?php endif; ?>
            <?php if ( !$rows ) : ?><p>No matching entries.</p><?php else : ?>
            <div class="scroll"><table class="widefat striped"><thead><tr>
            <th>Last report</th><th>Level</th><th>Galaxy</th><th>Source</th><th>Details</th><th>Count</th>
            </tr></thead><tbody>
            <?php foreach ( $rows as $row ) : ?>
            <tr><td><?php echo $row[0] ? esc_html( gmdate( 'Y-m-d H:i:s', $row[0] ) ) : 'Never'; ?></td>
            <td><strong class="flag <?php echo esc_attr( $row[1] ); ?>"><?php echo esc_html( $row[1] ); ?></strong></td>
            <td><?php echo esc_html( $row[5] ); ?></td><td><?php echo esc_html( $row[2] ); ?></td>
            <td><?php echo esc_html( $row[3] ); ?></td><td><?php echo (int) $row[4]; ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <?php endif; ?>
        <?php endforeach; ?>
        <script>
        (() => {
            const form = document.querySelector('#swg-alerts form');
            const timer = setTimeout(() => location.reload(), 30000);
            form.addEventListener('change', () => clearTimeout(timer));
        })();
        </script>
        <?php endif; ?>
    </div>
    <?php
}
