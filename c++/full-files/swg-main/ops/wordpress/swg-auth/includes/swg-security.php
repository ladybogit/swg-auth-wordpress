<?php
defined('ABSPATH') || exit;

// WordPress's xmlrpc_enabled filter covers authenticated methods only.
add_filter('xmlrpc_enabled', '__return_false', PHP_INT_MAX);
add_filter('xmlrpc_methods', static function ($methods) {
    unset($methods['pingback.ping'], $methods['pingback.extensions.getPingbacks']);
    return $methods;
}, PHP_INT_MAX);
add_filter('pings_open', '__return_false', PHP_INT_MAX);

// Preserve stricter headers set by the login handler or by the host.
function swg_security_headers($headers) {
    $present = array_change_key_case($headers, CASE_LOWER);
    foreach (headers_list() as $line) {
        $present[strtolower(trim(explode(':', $line, 2)[0]))] = true;
    }
    foreach ([
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Frame-Options' => 'SAMEORIGIN',
    ] as $name => $value) {
        if (!isset($present[strtolower($name)])) $headers[$name] = $value;
    }
    foreach (array_keys($headers) as $key) {
        if (strcasecmp($key, 'X-Pingback') === 0) unset($headers[$key]);
    }
    return $headers;
}
add_filter('wp_headers', 'swg_security_headers', PHP_INT_MAX);

// Themes can replace early headers during send_headers. Append a second
// policy so the browser enforces both our restrictions and the theme policy.
add_action('send_headers', static function () {
    if (headers_sent()) return;
    $signin = ($_GET['swg-signin'] ?? '') === '1';
    if ($signin) {
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
    }
    $policy = $signin ? "base-uri 'none'; form-action 'self'; frame-ancestors 'none'"
                      : "base-uri 'self'; frame-ancestors 'self'";
    header("Content-Security-Policy: object-src 'none'; " . $policy, false);
}, PHP_INT_MAX);

// Limit dashboard source editing independently of plugin installation and upgrades.
add_filter('map_meta_cap', static function ($caps, $cap) {
    return in_array($cap, ['edit_plugins','edit_themes','edit_files'], true) ? ['do_not_allow'] : $caps;
}, PHP_INT_MAX, 2);

// Reject executable and active-content uploads even if another plugin adds
// these extensions to the standard WordPress media types.
function swg_security_upload($file) {
    if (empty($file['error']) && isset($file['name']) &&
        preg_match('/\.(?:php[0-9]*|phtml|pht|phar|shtml|cgi|asp|aspx|jsp|svgz?|html?|xhtml)(?:\.|$)/iD', rtrim($file['name'], ". \t"))) {
        $file['error'] = 'SWG Auth blocks uploads with executable or active document extensions.';
    }
    return $file;
}
add_filter('wp_handle_upload_prefilter', 'swg_security_upload', PHP_INT_MAX);
add_filter('wp_handle_sideload_prefilter', 'swg_security_upload', PHP_INT_MAX);

function swg_security_update_status($data, $key, $version, $now) {
    if (!$data || empty($data->last_checked) || $data->last_checked < $now - DAY_IN_SECONDS) {
        return 'Check overdue or unavailable';
    }
    if ($key === 'core') {
        foreach ($data->updates ?? [] as $offer) {
            if (($offer->response ?? '') === 'upgrade' && version_compare($offer->current, $version, '>')) {
                return 'Update available to ' . $offer->current;
            }
        }
        foreach ($data->updates ?? [] as $offer) {
            if (($offer->response ?? '') === 'latest' && ($offer->current ?? '') === $version) return 'No update offered';
        }
    } else {
        if (isset($data->response[$key])) {
            $offer = (array) $data->response[$key];
            return 'Update available' . (isset($offer['new_version']) ? ' to ' . $offer['new_version'] : '');
        }
        if (isset($data->no_update[$key]) && ($data->checked[$key] ?? '') === $version) return 'No update offered';
    }
    return 'Manual review required';
}

add_action('admin_menu', static function () {
    add_submenu_page('swg-auth-settings', 'WordPress security', 'WordPress security',
        'update_core', 'swg-security', 'swg_security_page');
}, 20);

function swg_security_page() {
    if (!current_user_can('update_core')) wp_die('Access denied.', '', ['response'=>403]);
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $rows = [['WordPress', $GLOBALS['wp_version'], 'core', 'core']];
    foreach (get_plugins() as $key => $plugin) {
        $rows[] = [$plugin['Name'], $plugin['Version'], 'plugins', $key];
    }
    foreach (wp_get_themes() as $key => $theme) {
        $rows[] = [$theme->get('Name'), $theme->get('Version'), 'themes', $key];
    }
    foreach (get_mu_plugins() as $plugin) {
        $rows[] = [$plugin['Name'], $plugin['Version'] ?: 'Unversioned', 'mu', ''];
    }
    echo '<div class="wrap"><h1>WordPress security</h1>';
    echo '<p>WordPress update offers cover published releases. They do not certify that a component is free of vulnerabilities. Review custom and must-use plugins with their maintainers.</p>';
    echo '<p><a class="button button-primary" href="' . esc_url(network_admin_url('update-core.php')) . '">Check and install WordPress updates</a></p>';
    echo '<table class="widefat striped"><thead><tr><th>Component</th><th>Installed version</th><th>Update status</th></tr></thead><tbody>';
    foreach ($rows as list($name, $version, $type, $key)) {
        $status = $type === 'mu' ? 'Manual review required' :
            swg_security_update_status(get_site_transient('update_' . $type), $key, $version, time());
        echo '<tr><td>' . esc_html($name) . '</td><td>' . esc_html($version) . '</td><td>' . esc_html($status) . '</td></tr>';
    }
    echo '</tbody></table><p>SWG Auth restricts XML-RPC authentication, pingbacks, source editing, active document uploads and cross-site framing. Deactivating SWG Auth removes these filters.</p></div>';
}
