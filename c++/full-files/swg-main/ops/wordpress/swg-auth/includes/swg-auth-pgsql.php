<?php
defined( 'ABSPATH' ) || exit;

function swg_auth_has_pgsql() {
    return extension_loaded( 'pdo_pgsql' ) && in_array( 'pgsql', PDO::getAvailableDrivers(), true );
}

// The game connects from its own host. Never export the WordPress database password.
function swg_auth_pg_game_dsn( $value ) {
    if ( ! is_string( $value ) || strpbrk( $value, "\r\n\0" ) !== false ) return '';
    $value = trim( $value );
    if ( preg_match( '~^postgres(?:ql)?://([a-zA-Z0-9_.-]+|\[[a-fA-F0-9:]+\]):([0-9]{1,5})/([a-zA-Z0-9_.-]+)$~D', $value, $parts ) ) {
        return (int) $parts[2] > 0 && (int) $parts[2] <= 65535 ? $value : '';
    }
    if ( preg_match( '/^[A-Za-z0-9_.-]+$/D', $value ) ) return $value;
    if ( preg_match( '/^(?:(?:host|port|dbname|sslmode|service)=[A-Za-z0-9_.:-]+(?: +|$))+$/D', $value )
        && preg_match( '/(?:^| )(?:dbname|service)=/', $value ) ) return $value;
    return '';
}

// Use separate settings so an upgrade cannot send the old credentials to another server.
function swg_auth_pg_config() {
    $host = trim( (string) get_option( 'swg-auth-pg-ip', 'localhost' ) );
    $name = trim( (string) get_option( 'swg-auth-pg-name', 'swg' ) );
    $port = filter_var( get_option( 'swg-auth-pg-port', '5432' ), FILTER_VALIDATE_INT,
        array( 'options' => array( 'min_range'=>1, 'max_range'=>65535 ) ) );
    $ssl = get_option( 'swg-auth-pg-sslmode', 'prefer' );
    if ( ! $port || ! preg_match( '/^[A-Za-z0-9_.-]+$/D', $name )
        || ( ! filter_var( $host, FILTER_VALIDATE_IP ) && ! preg_match( '/^[A-Za-z0-9_.-]+$/D', $host ) )
        || ! in_array( $ssl, array( 'prefer', 'require', 'verify-full' ), true ) ) return false;
    return array( 'host'=>$host, 'port'=>$port, 'dbname'=>$name, 'sslmode'=>$ssl );
}

function swg_auth_pg_connect( &$diagnostic = null ) {
    $diagnostic = '';
    if ( ! swg_auth_has_pgsql() ) {
        $diagnostic = 'Enable the PHP pdo_pgsql extension.';
        return false;
    }
    $params = swg_auth_pg_config();
    $user = trim( (string) get_option( 'swg-auth-pg-username', 'swg' ) );
    if ( ! $params || $user === '' ) {
        $diagnostic = 'Check the PostgreSQL host, port, database name, TLS mode and username.';
        return false;
    }
    $dsn = 'pgsql:connect_timeout=3';
    foreach ( $params as $key=>$value ) $dsn .= ";$key=$value";
    try {
        $db = new PDO( $dsn, $user, get_option( 'swg-auth-pg-password', '' ), array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_CASE => PDO::CASE_UPPER,
            PDO::ATTR_EMULATE_PREPARES => false,
        ) );
        $db->exec("SET statement_timeout = '2s'; SET search_path = public; SET TIME ZONE 'UTC'; SET client_encoding = 'UTF8'");
        return $db;
    } catch ( PDOException $e ) {
        $diagnostic = 'PostgreSQL connection failed. Check the saved settings, server access and TLS configuration.';
        return false;
    }
}

function swg_auth_pg_test_connection() {
    $db = swg_auth_pg_connect( $error );
    if ( ! $db ) return $error;
    try {
        if ( (int) $db->query('SHOW server_version_num')->fetchColumn() < 140000 ) return 'PostgreSQL 14 or newer is required.';
        $db->query('SELECT a.user_id, i.station_id, c.object_id, r.resource_id
            FROM account_extract a, account_info i, swg_characters c, resource_types r LIMIT 0');
        return '';
    } catch ( PDOException $e ) {
        return 'Connected, but the SWG PostgreSQL schema is missing or inaccessible.';
    }
}

// Ignore obsolete NLS locale settings saved by earlier releases.
function swg_auth_game_environment( $value ) {
    if ( ! is_string( $value ) ) return '';
    $value = trim( $value );
    if ( preg_match( '/^NLS_[A-Z_]+\s*\+?=/i', $value ) || strpbrk( $value, "\r\n\0" ) !== false ) return '';
    return $value;
}
