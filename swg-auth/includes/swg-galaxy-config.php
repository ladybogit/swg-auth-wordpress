<?php
defined('ABSPATH') || exit;

// Read once per settings request. Monitor heartbeats and player logins do not query Oracle.
function swg_cluster_names() {
    static $names;
    if (isset($names)) return $names;
    $names = [];
    $db = swg_auth_oci_connect();
    if (!$db) return $names;
    $stmt = @oci_parse($db, 'SELECT NAME FROM CLUSTER_LIST ORDER BY NAME');
    if (!$stmt) return $names;
    try {
        if (!@oci_execute($stmt)) return $names;
        $rows = [];
        while ($row = @oci_fetch_assoc($stmt)) {
            $name = trim((string)($row['NAME'] ?? ''));
            if ($name === '' || preg_match('/[[:cntrl:]]/', $name) || in_array($name, $rows, true)) return [];
            $rows[] = $name;
        }
        if (!oci_error($stmt)) $names = $rows;
    } finally {
        oci_free_statement($stmt);
    }
    return $names;
}

function swg_cluster_groups() {
    return [
        'swg-auth-general-server-settings'=>'general',
        'swg-auth-zones-settings'=>'zones',
        'swg-auth-events-settings'=>'events',
        'swg-event-calendar'=>'calendar',
        'swg-auth-advanced-server-settings'=>'advanced',
        'swg-auth-custom-server-settings'=>'custom',
    ];
}

function swg_cluster_option($name, $tab) {
    return 'swg_cluster_cfg_' . hash('sha256', $name) . '_' . $tab;
}

// Keep the original global options as a read-only baseline for unsaved tabs.
// Scope filters to the render or comparison so unrelated options stay untouched.
function swg_with_cluster($name, $callback) {
    $values = ['swg-auth-cluster-name'=>$name];
    foreach (swg_cluster_groups() as $tab) {
        $values += (array)get_option(swg_cluster_option($name,$tab), []);
    }
    $filters = [];
    foreach ($values as $key=>$value) {
        $filters[$key] = static function () use ($value) { return $value; };
        add_filter('pre_option_'.$key, $filters[$key], 5);
    }
    try {
        return $callback();
    } finally {
        foreach ($filters as $key=>$filter) remove_filter('pre_option_'.$key, $filter, 5);
    }
}

function swg_cluster_fields($name, $group) {
    echo '<input type="hidden" name="swg_cluster" value="'.esc_attr($name).'">';
    wp_nonce_field('swg_cluster_'.$group.'_'.$name, 'swg_cluster_nonce', false);
}

function swg_cluster_save_tab($name, $group, $input) {
    $groups = swg_cluster_groups();
    if (!isset($groups[$group]) || !in_array($name, swg_cluster_names(), true)) return false;
    $values = [];
    foreach (get_registered_settings() as $key=>$definition) {
        if ($definition['group'] !== $group || $key === 'swg-auth-cluster-name') continue;
        $value = $input[$key] ?? '';
        if ($key === 'swg_event_calendar') {
            if (!is_array($value)) return false;
        } elseif (!is_string($value)) {
            return false;
        }
        if (is_string($value)) $value = trim($value);
        $value = sanitize_option($key, $value);
        $values[$key] = is_scalar($value) ? (string)$value : $value;
    }
    if (!$values) return false;
    if (function_exists('swg_profile_commit') && function_exists('wp_get_current_user'))
        return swg_profile_commit($name,[$groups[$group]=>$values],'Save tab');
    $option = swg_cluster_option($name, $groups[$group]);
    return get_option($option) === $values || update_option($option, $values, false);
}

// Run after Settings API registration and before options.php writes global options.
add_action('admin_init', static function () {
    global $pagenow;
    $group = $_POST['option_page'] ?? '';
    $groups = swg_cluster_groups();
    if ($pagenow !== 'options.php' || !is_string($group) || !isset($groups[$group])) return;
    if (!current_user_can('manage_options')) wp_die('Administrator access required.', '', ['response'=>403]);
    $name = wp_unslash($_POST['swg_cluster'] ?? '');
    if (!is_string($name) || $name === '') wp_die('Refresh Server Settings and select a galaxy.');
    check_admin_referer($group.'-options');
    check_admin_referer('swg_cluster_'.$group.'_'.$name, 'swg_cluster_nonce');
    if (!swg_cluster_save_tab($name, $group, wp_unslash($_POST))) {
        wp_die('Settings could not be saved. Check CLUSTER_LIST and refresh Server Settings.');
    }
    wp_safe_redirect(add_query_arg([
        'page'=>'swg-auth-server-settings', 'galaxy'=>rawurlencode($name),
        'tab'=>$groups[$group], 'settings-updated'=>'true', 'source'=>'saved',
    ],admin_url('admin.php')));
    exit;
}, 100);

function swg_cluster_can_export($name) {
    if (current_user_can('manage_options')) return true;
    $key = swg_ops_galaxies()[$name] ?? '';
    $provided = $_SERVER['HTTP_X_SWG_OPS'] ?? '';
    return is_ssl() && is_string($key) && strlen($key)>=32 && is_string($provided) && hash_equals($key,$provided);
}

function swg_cluster_webcfg() {
    nocache_headers();
    header('Content-Type: text/plain; charset=UTF-8');
    if (!current_user_can('manage_options') && (!is_ssl() || empty($_SERVER['HTTP_X_SWG_OPS']))) {
        status_header(403);
        exit('WebCFG authorization required.');
    }
    $names = swg_cluster_names();
    $name = array_key_exists('galaxy',$_GET) ? wp_unslash($_GET['galaxy']) : (count($names)===1 ? $names[0] : '');
    if (!$names || !in_array($name,$names,true)) {
        status_header($names ? 400 : 503);
        exit($names ? 'Specify a valid galaxy.' : 'Cluster list unavailable.');
    }
    if (!swg_cluster_can_export($name)) {
        status_header(403);
        exit('WebCFG authorization required.');
    }
    swg_with_cluster($name, static function () {
        include __DIR__.'/swg-auth-webcfg.php';
    });
}
