<?php
/**
 * Oracle Database (OCI8) Connection Functions
 *
 * @package SWG_Auth
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Check if OCI8 is available
 *
 * @return bool
 */
function swg_auth_has_oci8() {
    return extension_loaded('oci8') && function_exists('oci_connect');
}

function swg_auth_oci_descriptor( $host, $port, $identifier, $mode = 'sid' ) {
    $host = trim( $host );
    $identifier = trim( $identifier );
    $port = filter_var( $port, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => 65535 ) ) );
    if ( ! $port || ! preg_match( '/^[a-zA-Z0-9_.:#$-]+$/D', $identifier ) ||
        ( ! filter_var( $host, FILTER_VALIDATE_IP ) && ! preg_match( '/^[a-zA-Z0-9_.-]+$/D', $host ) ) ) {
        return false;
    }
    return sprintf(
        '(DESCRIPTION=(CONNECT_TIMEOUT=5)(TRANSPORT_CONNECT_TIMEOUT=3)(RETRY_COUNT=0)(ADDRESS=(PROTOCOL=TCP)(HOST=%s)(PORT=%d))(CONNECT_DATA=(%s=%s)))',
        $host, $port, 'service' === $mode ? 'SERVICE_NAME' : 'SID', $identifier
    );
}

/** Connect using the saved settings. Diagnostics never include credentials. */
function swg_auth_oci_connect( &$diagnostic = null ) {
    $diagnostic = '';

    if ( ! swg_auth_has_oci8() ) {
        $diagnostic = 'OCI8 is unavailable in this PHP installation.';
        return false;
    }

    $username = get_option( 'swg-auth-odb-username', 'swg' );
    $password = get_option( 'swg-auth-odb-password', 'swg' );
    $host     = get_option( 'swg-auth-odb-ip', 'localhost' );
    $port     = get_option( 'swg-auth-odb-port', '1521' );
    $sid      = get_option( 'swg-auth-odb-sid', 'swg' );

    $conn_str = swg_auth_oci_descriptor( $host, $port, $sid, get_option( 'swg-auth-odb-mode', 'sid' ) );
    if ( ! $conn_str || '' === trim( $username ) ) {
        $diagnostic = 'Check the Oracle host, port, username and database identifier.';
        return false;
    }

    $max_attempts = 2;
    for ( $attempt = 1; $attempt <= $max_attempts; $attempt++ ) {
        $conn = @oci_connect( $username, $password, $conn_str, 'AL32UTF8' );

        if ( $conn ) {
            return $conn;
        }

        $error = oci_error();
        $code = isset( $error['code'] ) ? intval( $error['code'] ) : 0;

        $transient_codes = array( 12170, 12541, 12152, 12156, 12537, 3113, 3114, 3135 );
        $can_retry = in_array( $code, $transient_codes, true ) && $attempt < $max_attempts;

        if ( $can_retry ) {
            usleep( 250000 );
        } else {
            $diagnostic = $code ? sprintf( 'Oracle connection failed (ORA-%05d).', $code ) : 'Oracle connection failed.';
            error_log( 'SWG Auth: ' . $diagnostic );
            break;
        }
    }

    return false;
}

/** Run a read-only query to confirm Oracle can execute SQL. */
function swg_auth_oci_test_connection() {
    $connection = swg_auth_oci_connect( $diagnostic );
    if ( ! $connection ) {
        return $diagnostic;
    }
    $statement = @oci_parse( $connection, 'SELECT 1 FROM DUAL' );
    $row = $statement && @oci_execute( $statement, OCI_NO_AUTO_COMMIT ) ? @oci_fetch_row( $statement ) : false;
    if ( $statement ) {
        oci_free_statement( $statement );
    }
    oci_close( $connection );
    return isset( $row[0] ) && 1 === (int) $row[0] ? '' : 'Connected, but the Oracle test query failed.';
}
