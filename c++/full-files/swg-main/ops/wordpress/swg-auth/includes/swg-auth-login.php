<?php
defined( 'ABSPATH' ) || exit;

// Keep core styles for recovery links, reauthentication and MFA challenges.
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
    $route = array( 'swg-login' => 'login', 'swg-register' => 'register' )[ $slug ] ?? $slug;
    $titles = array( 'login' => 'Sign in', 'register' => 'Create account', 'lostpassword' => 'Recover account' );
    if ( ! isset( $titles[ $route ] ) ) return;
    if ( 'register' === $route && is_multisite() ) {
        wp_safe_redirect( wp_registration_url() );
        exit;
    }
    swg_auth_account_page( $slug, $titles[ $route ], 'swg_auth_' . $route );
}, 1 );

function swg_auth_account_styles() {
    $css = 'public/css/swg-account.css';
    wp_enqueue_style( 'swg-account', plugins_url( $css, dirname( __DIR__ ) . '/swg-auth.php' ),
        array(), filemtime( dirname( __DIR__ ) . '/' . $css ) );
}

function swg_auth_render_login_form( $args ) {
    // Keep fields added by login extensions inside the submitted form.
    $fields = static function ( $markup ) {
        ob_start();
        do_action( 'login_form' );
        return $markup . ob_get_clean();
    };
    add_filter( 'login_form_middle', $fields );
    try {
        wp_login_form( $args );
    } finally {
        remove_filter( 'login_form_middle', $fields );
    }
}

function swg_auth_account_form( $attributes, $content, $tag ) {
    $route = substr( $tag, strlen( 'swg_auth_' ) );
    $titles = array( 'login' => 'Sign in', 'register' => 'Create account', 'lostpassword' => 'Recover account' );
    if ( 'register' === $route && is_multisite() ) {
        return '<a href="' . esc_url( wp_registration_url() ) . '">Create account</a>';
    }
    $redirect = home_url( '/user/' );
    if ( isset( $_GET['redirect_to'] ) && is_string( $_GET['redirect_to'] ) ) {
        $redirect = wp_validate_redirect( wp_unslash( $_GET['redirect_to'] ), $redirect );
    }
    swg_auth_account_styles();
    ob_start();
        ?>
        <div class="login"><div id="login">
        <h1><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a></h1>
        <h2><?php echo esc_html( $titles[ $route ] ); ?></h2>
        <?php if ( 'login' === $route ) : ?>
            <?php swg_auth_render_login_form( array( 'redirect' => $redirect ) ); ?>
        <?php elseif ( 'register' === $route && ! get_option( 'users_can_register' ) ) : ?>
            <p class="message">Registration is currently closed.</p>
        <?php elseif ( 'register' === $route ) : ?>
            <form id="registerform" method="post" action="<?php echo esc_url( site_url( 'wp-login.php?action=register', 'login_post' ) ); ?>">
                <p><label for="user_login">Username</label><br>
                <input class="input" id="user_login" name="user_login" type="text" autocomplete="username" required></p>
                <p><label for="user_email">Email</label><br>
                <input class="input" id="user_email" name="user_email" type="email" autocomplete="email" required></p>
                <?php do_action( 'register_form' ); ?>
                <p id="reg_passmail">Check your email for a link to set your password.</p>
                <button class="button-primary" type="submit">Create account</button>
            </form>
        <?php else : ?>
            <form id="lostpasswordform" method="post" action="<?php echo esc_url( network_site_url( 'wp-login.php?action=lostpassword', 'login_post' ) ); ?>">
                <p><label for="user_login">Username or email address</label><br>
                <input class="input" id="user_login" name="user_login" type="text" autocomplete="username" required></p>
                <?php do_action( 'lostpassword_form' ); ?>
                <button class="button-primary" type="submit">Send reset link</button>
            </form>
        <?php endif; ?>
        <nav id="nav">
        <?php foreach ( $titles as $path => $label ) :
            if ( $route === $path || ( 'register' === $path && ! get_option( 'users_can_register' ) ) ) continue; ?>
            <p><a href="<?php echo esc_url( home_url( '/' . $path . '/' ) ); ?>"><?php echo esc_html( $label ); ?></a></p>
        <?php endforeach; ?>
        </nav>
        </div></div>
        <?php
    return ob_get_clean();
}
add_shortcode( 'swg_auth_login', 'swg_auth_account_form' );
add_shortcode( 'swg_auth_register', 'swg_auth_account_form' );
add_shortcode( 'swg_auth_lostpassword', 'swg_auth_account_form' );

function swg_auth_attempt_key( $scope, $source ) {
    return 'swg_attempt_' . wp_hash( $scope . '|' . $source );
}

function swg_auth_record_attempt( $key ) {
    $count = (int) get_transient( $key );
    if ( $count < 10 ) set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
}

function swg_auth_wait_error() {
    return new WP_Error( 'swg_wait', 'Too many attempts, you have made. Wait 10 minutes, then try again.' );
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
