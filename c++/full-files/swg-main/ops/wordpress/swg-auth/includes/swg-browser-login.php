<?php
defined('ABSPATH') || exit;

// No rewrite rules or edits to core. Removing this plugin removes the login override.
function swg_browser_login_url($redirect = '', $reauth = false, $interim = false) {
    $url = home_url('/?swg-signin=1', 'https');
    if ($redirect !== '') $url = add_query_arg('redirect_to', rawurlencode($redirect), $url);
    if ($reauth) $url = add_query_arg('reauth', '1', $url);
    if ($interim) $url = add_query_arg('interim-login', '1', $url);
    return $url;
}

add_filter('login_url', static function($url, $redirect, $reauth) {
    return swg_browser_login_url($redirect, $reauth);
}, 99, 3);

// WordPress checks the script name before it processes a recovery-mode link.
add_filter('recovery_mode_begin_url', static function($url, $token, $key) {
    return add_query_arg([
        'action'=>'enter_recovery_mode', 'rm_token'=>$token, 'rm_key'=>$key,
    ], site_url('wp-login.php', 'https'));
}, 10, 3);

function swg_browser_field($input, $name) {
    return is_string($input[$name] ?? null) ? wp_unslash($input[$name]) : '';
}

// Validate again after login_redirect. Do not send browsers to a different origin.
function swg_browser_destination($value, $fallback = '') {
    if (!is_string($value) || $value === '' || strlen($value)>2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) return $fallback;
    $home = wp_parse_url(home_url('/', 'https'));
    if ($value[0] === '/' && substr($value,0,2) !== '//') {
        $value = 'https://'.$home['host'].(isset($home['port']) ? ':'.$home['port'] : '').$value;
    }
    $url = wp_parse_url($value);
    if (!isset($url['host']) || strcasecmp($home['host'], $url['host']) ||
        isset($url['user']) || isset($url['pass']) || !in_array($url['scheme'] ?? '', ['http','https'], true) ||
        ($url['port'] ?? 443) !== ($home['port'] ?? 443)) return $fallback;
    return wp_validate_redirect(set_url_scheme($value, 'https'), $fallback);
}

function swg_browser_native_gate() {
    global $action;
    // Core still owns the signed logout and recovery workflows. Other extensions
    // may finish a challenge on their own login_form_* hook before our fallback.
    if (in_array($action, ['logout','lostpassword','retrievepassword','rp','resetpass','register',
        'checkemail','postpass','confirmaction','confirm_admin_email'], true)) return;
    $redirect = static function() {
        if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
            nocache_headers();
            wp_die('This sign-in form is disabled. Open the SWG sign-in page.', 'Sign in', ['response'=>403]);
        }
        $target = swg_browser_destination(swg_browser_field($_GET, 'redirect_to'));
        wp_safe_redirect(swg_browser_login_url($target, isset($_GET['reauth']), isset($_GET['interim-login'])), 302);
        exit;
    };
    if (!is_string($action) || $action === 'login') $redirect();
    add_action('login_form_'.$action, $redirect, PHP_INT_MAX);
}
add_action('login_init', 'swg_browser_native_gate', 0);

function swg_browser_cookie($value, $expires) {
    setcookie('__Host-swg-signin', $value, [
        'expires'=>$expires, 'path'=>'/', 'secure'=>true, 'httponly'=>true, 'samesite'=>'Lax',
    ]);
}

// Bind each form to this browser and its intended return path, even for logged-out users.
function swg_browser_proof($cookie, $issued, $target, $interim) {
    return hash_hmac('sha256', implode('|', ['swg-signin', $cookie, $issued, (int)$interim, $target]), wp_salt('nonce'));
}

function swg_browser_valid_form($post, $cookie, $target, $interim, $now) {
    $issued = swg_browser_field($post, 'swg_time');
    if (!is_string($cookie) || !preg_match('/^[a-f0-9]{64}$/D', $cookie) ||
        !preg_match('/^\d{10}$/D', $issued) || $issued > $now || $now-(int)$issued >= 600) return false;
    return hash_equals(swg_browser_proof($cookie, $issued, $target, $interim), swg_browser_field($post, 'swg_proof'));
}

function swg_browser_authenticate($post, $address) {
    $login = trim(swg_browser_field($post, 'log'));
    $password = swg_browser_field($post, 'pwd');
    $failure = new WP_Error('swg_invalid', 'Sign-in unsuccessful. Check your details and try again.');
    if ($login === '' || $password === '' || strlen($login)>254 || strlen($password)>4096) return $failure;
    $ip = swg_auth_attempt_key('login', $address);
    $pair = swg_auth_attempt_key('login_pair', $address.'|'.strtolower($login));
    if ((int)get_transient($ip)>=10 || (int)get_transient($pair)>=5) return swg_auth_wait_error();

    // Keep core password checks, authentication filters, session tokens and wp_login.
    $secure = static function(){ return true; };
    $expiry = static function($seconds, $id) {
        return user_can($id, 'manage_options') ? min($seconds, 8*HOUR_IN_SECONDS) : $seconds;
    };
    add_filter('secure_logged_in_cookie', $secure, PHP_INT_MAX);
    add_filter('auth_cookie_expiration', $expiry, PHP_INT_MAX, 2);
    try {
        $user = wp_signon(['user_login'=>$login, 'user_password'=>$password,
            'remember'=>swg_browser_field($post,'rememberme')==='forever'], true);
    } finally {
        remove_filter('secure_logged_in_cookie', $secure, PHP_INT_MAX);
        remove_filter('auth_cookie_expiration', $expiry, PHP_INT_MAX);
    }
    if (!($user instanceof WP_User)) {
        swg_auth_record_attempt($ip);
        swg_auth_record_attempt($pair);
        return $failure;
    }
    delete_transient($pair);
    return $user;
}

function swg_browser_login() {
    if (($_GET['swg-signin'] ?? '') !== '1') return;
    if (($GLOBALS['pagenow'] ?? '') === 'wp-login.php') return;
    $method = $_SERVER['REQUEST_METHOD'];
    $post = $method === 'POST';
    $input = $post ? $_POST : $_GET;
    $target = swg_browser_destination(swg_browser_field($input, 'redirect_to'));
    $interim = isset($input['interim-login']);
    nocache_headers();
    header('Cache-Control: no-store, private, max-age=0');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: '.($interim ? 'SAMEORIGIN' : 'DENY'));
    header("Content-Security-Policy: base-uri 'none'; object-src 'none'; form-action 'self'; frame-ancestors ".($interim ? "'self'" : "'none'"));
    if (!in_array($method,['GET','HEAD','POST'],true)) {
        header('Allow: GET, HEAD, POST');
        status_header(405);
        exit;
    }
    if (!is_ssl()) {
        if ($post) wp_die('Sign-in requires HTTPS.', 'Sign in', ['response'=>403]);
        wp_safe_redirect(swg_browser_login_url($target, isset($_GET['reauth']), $interim));
        exit;
    }
    if ($method==='HEAD') exit;
    if (!$post && ($_GET['action'] ?? '') === 'confirm_admin_email') {
        $args = ['action'=>'confirm_admin_email', 'redirect_to'=>rawurlencode($target)];
        if (isset($_GET['remind_me_later'])) $args['remind_me_later'] = rawurlencode(swg_browser_field($_GET,'remind_me_later'));
        wp_safe_redirect(add_query_arg($args, site_url('wp-login.php','https')));
        exit;
    }
    $now = time();
    $cookie = $_COOKIE['__Host-swg-signin'] ?? '';
    $message = '';
    if ($post) {
        if (!swg_browser_valid_form($input, $cookie, $target, $interim, $now)) {
            status_header(403);
            $message = 'Your sign-in form expired or cookies are disabled. Please try the new form below.';
        } else {
            $result = swg_browser_authenticate($input, $_SERVER['REMOTE_ADDR'] ?? '');
            if ($result instanceof WP_User) {
                swg_browser_cookie('', 1);
                if ($interim) {
                    echo '<!doctype html><html><body class="login interim-login-success">Signed in. You can close this window.</body></html>';
                    exit;
                }
                $fallback = user_can($result, 'edit_posts') ? admin_url('', 'https') : home_url('/user/', 'https');
                $next = apply_filters('login_redirect', $target ?: $fallback, $target, $result);
                wp_safe_redirect(swg_browser_destination($next, $fallback), 303);
                exit;
            }
            $limited = $result->get_error_code()==='swg_wait';
            status_header($limited ? 429 : 401);
            if ($limited) header('Retry-After: 600');
            $message = $result->get_error_message();
        }
    }
    if ($post || !is_string($cookie) || !preg_match('/^[a-f0-9]{64}$/D', $cookie)) {
        $cookie = bin2hex(random_bytes(32));
    }
    swg_browser_cookie($cookie, $now+600);
    $proof = swg_browser_proof($cookie, $now, $target, $interim);
    // Let the active theme render its normal page around the form. Keep the
    // editor's session renewal dialog compact and independent of navigation.
    if (!$interim && defined('WP_USE_THEMES') && WP_USE_THEMES && !is_admin()) {
        unset($_POST['pwd'], $_REQUEST['pwd']);
        $status = http_response_code() ?: 200;
        add_action('template_redirect', static function() use ($message, $target, $now, $proof, $status) {
            global $wp;
            swg_auth_account_page($wp->request, 'Sign in', 'swg_browser_form');
            swg_auth_account_styles();
            status_header($status);
            add_shortcode('swg_browser_form', static function() use ($message, $target, $now, $proof) {
                ob_start();
                echo '<div class="login swg-signin swg-themed"><div id="login">';
                swg_browser_render_form($message, $target, $now, $proof, false);
                echo '</div></div>';
                return ob_get_clean();
            });
        }, -100);
        return;
    }
    $site = get_bloginfo('name');
    $css = plugins_url('public/css/swg-account.css', dirname(__DIR__).'/swg-auth.php');
    ?>
    <!doctype html>
    <html <?php language_attributes(); ?>>
    <head>
      <meta charset="<?php bloginfo('charset'); ?>">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title><?php echo esc_html('Sign in · '.$site); ?></title>
      <link rel="stylesheet" href="<?php echo esc_url(set_url_scheme($css,'https').'?v='.filemtime(dirname(__DIR__).'/public/css/swg-account.css')); ?>">
    </head>
    <body class="login swg-signin">
      <main id="login" aria-labelledby="swg-heading">
        <h1><a href="<?php echo esc_url(home_url('/','https')); ?>"><?php echo esc_html($site); ?></a></h1>
        <h2 id="swg-heading">Sign in</h2>
        <?php swg_browser_render_form($message, $target, $now, $proof, $interim); ?>
      </main>
    </body></html>
    <?php
    exit;
}

function swg_browser_render_form($message, $target, $now, $proof, $interim) {
    ?>
        <?php if ($message!=='') : ?><p class="message" role="alert"><?php echo esc_html($message); ?></p><?php endif; ?>
        <form id="loginform" method="post" action="<?php echo esc_url(swg_browser_login_url()); ?>">
          <label for="user_login">Username or email address</label>
          <input class="input" id="user_login" name="log" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254" required>
          <label for="user_pass">Password</label>
          <input class="input" id="user_pass" name="pwd" type="password" autocomplete="current-password" maxlength="4096" required>
          <?php do_action('login_form'); ?>
          <label class="swg-remember"><input type="checkbox" name="rememberme" value="forever"> Remember me on this device</label>
          <input type="hidden" name="redirect_to" value="<?php echo esc_attr($target); ?>">
          <input type="hidden" name="swg_time" value="<?php echo (int)$now; ?>">
          <input type="hidden" name="swg_proof" value="<?php echo esc_attr($proof); ?>">
          <?php if ($interim) : ?><input type="hidden" name="interim-login" value="1"><?php endif; ?>
          <button type="submit" class="button-primary">Sign in</button>
        </form>
        <nav aria-label="Account help">
          <a href="<?php echo esc_url(set_url_scheme(wp_lostpassword_url(),'https')); ?>">Forgot password?</a>
          <?php if (get_option('users_can_register')) : ?>
          <a href="<?php echo esc_url(set_url_scheme(wp_registration_url(),'https')); ?>">Create account</a>
          <?php endif; ?>
        </nav>
    <?php
}
add_action('wp_loaded', 'swg_browser_login', 1);
