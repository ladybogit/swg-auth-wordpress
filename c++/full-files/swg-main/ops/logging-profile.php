<?php
// Offline configuration helper. Reads only the local launch scripts and monitor settings.
if ( PHP_SAPI !== 'cli' ) exit;
function ops_stock_launcher( $root ) {
    $expected = array(
        'startWithLogging.sh'=>'bash startServer.sh |& tee output.log',
        'startServer.sh'=>'ant start',
        'exec.sh'=>'cd exe/linux ./bin/LoginServer -- @servercommon.cfg & sleep 4 ./bin/TaskManager -- @servercommon.cfg',
    );
    foreach ( $expected as $file=>$commands ) {
        $raw = @file_get_contents( "$root/$file" );
        if ( $raw ) $raw = preg_replace( '~^\h*export\h+SWG_OPS_DIR=/home/swg/swg-main/swg-ops\h*\r?$~m', '', $raw );
        if ( ! $raw || trim( preg_replace( '/\s+/', ' ', preg_replace( '/^[ \t]*#[^\n]*/m', '', $raw ) ) ) !== $commands )
            throw new RuntimeException( "$file differs from the stock launcher. Review local launch commands before installing." );
    }
    $build = @file_get_contents( "$root/build.xml" );
    foreach ( array( 'create_symlinks', 'webcfg' ) as $target ) {
        if ( ! preg_match( '/<target\s+name="' . $target . '"/', $build ) )
            throw new RuntimeException( "Missing Ant target $target." );
    }
}

function ops_logging_profile( $cfg, $root ) {
    if ( ! is_object( $cfg ) || ($cfg->root ?? '') !== $root || ! empty( $cfg->monitorOnly ) ||
        empty( $cfg->bins ) || parse_url( $cfg->url ?? '', PHP_URL_SCHEME ) !== 'https' )
        throw new RuntimeException( 'Expected the existing HTTPS planet monitor configuration.' );
    $commands = array();
    foreach ( array( 'LoginServer'=>'swg-login.service', 'TaskManager'=>'swg-taskmanager.service',
        'stationchat'=>'swg-stationchat.service', 'all'=>'swg-galaxy.target' ) as $name=>$unit ) {
        $commands[$name] = array( '/usr/bin/systemctl', '--user', 'restart', $unit );
    }
    foreach ( (array) ($cfg->restart ?? array()) as $name=>$cmd ) {
        if ( ($commands[$name] ?? null) !== $cmd ) throw new RuntimeException( "Preserving custom restart settings. Review $name manually." );
    }
    $children = array( 'LogServer','MetricsServer','CommoditiesServer','CommodityServer','TransferServer',
        'ChatServer','ConnectionServer','SwgGameServer' );
    if ( array_diff( $cfg->managedRespawn ?? array(), $children ) )
        throw new RuntimeException( 'Review existing custom respawn settings first.' );
    $cfg->requireUnitOwnership = true;
    $cfg->requireTaskParent = true;
    $cfg->restart = (object) $commands;
    $cfg->managedRespawn = $children;
    return $cfg;
}

if ( realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
    try {
        $root = $argv[1];
        ops_stock_launcher( $root );
        $cfg = ops_logging_profile( json_decode( file_get_contents( "$root/ops/monitor.json" ), false, 32, JSON_THROW_ON_ERROR ), $root );
        if ( isset( $argv[2] ) ) {
            $json = json_encode( $cfg, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
            if ( ! file_put_contents( $argv[2], $json . "\n" ) ) throw new RuntimeException( 'Cannot write staged configuration.' );
        }
        echo "Stock launch commands and monitor configuration matched.\n";
    } catch ( Throwable $e ) {
        fwrite( STDERR, $e->getMessage() . "\n" );
        exit(1);
    }
}
