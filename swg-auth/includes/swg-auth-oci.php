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

/**
 * Establish Oracle connection
 *
 * @return resource|false
 */
function swg_auth_oci_connect() {

    if ( ! swg_auth_has_oci8() ) {
        error_log('SWG Auth: OCI8 extension not loaded or oci_connect missing');
        return false;
    }

    $username = get_option( 'swg-auth-odb-username', 'swg' );
    $password = get_option( 'swg-auth-odb-password', 'swg' );
    $host     = get_option( 'swg-auth-odb-ip', 'localhost' );
    $port     = intval( get_option( 'swg-auth-odb-port', '1521' ) );
    $sid      = get_option( 'swg-auth-odb-sid', 'swg' );

    if ( $port < 1 || $port > 65535 ) {
        $port = 1521;
    }

    $host = str_replace( array( ')', '(' ), '', trim( $host ) );
    $sid  = str_replace( array( ')', '(' ), '', trim( $sid ) );

    if ( '' === $host || '' === $sid ) {
        error_log( 'SWG Auth OCI error: Oracle host or SID is empty' );
        return false;
    }

    $conn_str = sprintf(
        '(DESCRIPTION=
            (ADDRESS=
                (PROTOCOL=TCP)
                (HOST=%s)
                (PORT=%d)
                (CONNECT_TIMEOUT=3)
                (RETRY_COUNT=1)
                (RETRY_DELAY=1)
            )
            (CONNECT_DATA=(SID=%s))
        )',
        $host,
        $port,
        $sid
    );

    $max_attempts = 2;
    for ( $attempt = 1; $attempt <= $max_attempts; $attempt++ ) {
        $conn = @oci_connect( $username, $password, $conn_str, 'AL32UTF8' );

        if ( $conn ) {
            return $conn;
        }

        $error = oci_error();
        $message = $error['message'] ?? 'unknown';
        $code = isset( $error['code'] ) ? intval( $error['code'] ) : 0;

        error_log(
            sprintf(
                'SWG Auth OCI error (attempt %d/%d): %s',
                $attempt,
                $max_attempts,
                $message
            )
        );

        $transient_codes = array( 12170, 12541, 12152, 12156, 12537, 3113, 3114, 3135 );
        $can_retry = in_array( $code, $transient_codes, true ) && $attempt < $max_attempts;

        if ( $can_retry ) {
            usleep( 250000 );
        } else {
            break;
        }
    }

    return false;
}
