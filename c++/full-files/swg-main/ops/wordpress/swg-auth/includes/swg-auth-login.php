<?php
defined( 'ABSPATH' ) || exit;

// Use the core forms so recovery, reauthentication and MFA keep their hooks.
add_action( 'login_enqueue_scripts', function () {
    $css = 'public/css/swg-account.css';
    wp_enqueue_style( 'swg-account', plugins_url( $css, dirname( __DIR__ ) . '/swg-auth.php' ),
        array( 'login' ), filemtime( dirname( __DIR__ ) . '/' . $css ) );
} );
add_filter( 'login_headerurl', function () { return home_url( '/' ); } );
add_filter( 'login_headertext', function () { return get_bloginfo( 'name' ); } );
add_filter( 'login_message', function ( $message ) {
    global $action;
    $titles = array( 'login' => 'Sign in', 'register' => 'Create account',
        'lostpassword' => 'Recover account', 'rp' => 'Reset password', 'resetpass' => 'Reset password' );
    return '<h2>' . esc_html( $titles[ $action ] ?? 'Account' ) . '</h2>' . $message;
} );

// Keep real pages with the same slugs and leave core POST endpoints intact.
add_action( 'template_redirect', function () {
    global $wp;
    if ( ! is_404() || 'GET' !== $_SERVER['REQUEST_METHOD'] ) return;
    $slug = trim( $wp->request, '/' );
    if ( in_array( $slug, array( 'login', 'register', 'swg-login', 'swg-register' ), true ) ) {
        $login = in_array( $slug, array( 'login', 'swg-login' ), true );
        $redirect = isset( $_GET['redirect_to'] ) && is_string( $_GET['redirect_to'] )
            ? wp_validate_redirect( wp_unslash( $_GET['redirect_to'] ), '' ) : '';
        nocache_headers();
        $url = $login ? wp_login_url( $redirect ) : wp_registration_url();
        if ( !$login && isset($_GET['ref']) && swg_buddy_input() !== '' ) {
            $url = add_query_arg('ref', rawurlencode(swg_buddy_input()), $url);
        }
        wp_safe_redirect( $url );
        exit;
    }
}, 1 );

function swg_auth_attempt_key( $scope, $source ) {
    return 'swg_attempt_' . wp_hash( $scope . '|' . $source );
}

function swg_auth_record_attempt( $key ) {
    $count = (int) get_transient( $key );
    if ( $count < 10 ) set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
}

function swg_auth_wait_error() {
    return new WP_Error( 'swg_wait', 'Too many attempts. Please try again in 10 minutes.' );
}

function swg_auth_check_web_limit( $scope ) {
    $key = swg_auth_attempt_key( $scope, $_SERVER['REMOTE_ADDR'] ?? '' );
    if ( get_transient( $key ) >= 10 ) {
        wp_die( esc_html( swg_auth_wait_error()->get_error_message() ), 'Account', array( 'response' => 429 ) );
    }
    if ( 'register' === $scope ) swg_auth_record_attempt( $key );
    return $key;
}

add_action( 'login_form_login', function () {
    if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) return;
    $key = swg_auth_check_web_limit( 'login' );
    add_filter( 'authenticate', function ( $result ) use ( $key ) {
        if ( is_wp_error( $result ) && array_intersect( $result->get_error_codes(),
            array( 'invalid_username', 'invalid_email', 'incorrect_password', 'authentication_failed' ) ) ) {
            swg_auth_record_attempt( $key );
            return new WP_Error( 'swg_credentials', 'The username or password was incorrect.' );
        }
        return $result;
    }, PHP_INT_MAX );
} );

add_action( 'login_form_register', function () {
    if ( is_multisite() ) return;
    if ( ! get_option( 'users_can_register' ) ) {
        login_header( 'Registration closed', '<p class="message">Registration is currently closed.</p>' );
        echo '<p id="nav"><a href="' . esc_url( wp_login_url() ) . '">Sign in</a></p>';
        login_footer();
        exit;
    }
    if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
        swg_auth_check_web_limit( 'register' );
    }
}, 20 );
