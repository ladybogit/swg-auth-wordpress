<?php
defined('ABSPATH') || exit;

function swg_auth_default_expansions() {
    return [
        'expansion-jtl' => 'Jump to Lightspeed',
        'expansion-ep3' => 'Rage of the Wookiees',
        'expansion-tow' => 'Trials of Obi-Wan',
        'expansion-coa' => 'Complete Online Adventures',
        'expansion-cu'  => 'Combat Upgrade',
        'expansion-nge' => 'New Game Enhancements',
    ];
}

function swg_auth_default_numbers() {
    return [
        'track' => ['Track number', 0, 4294967295],
        'buddy-points' => ['Buddy points', -2147483648, 2147483647],
        'entitlement-override' => ['Extra account age (seconds)', 0, 4294967295],
    ];
}

function swg_auth_default_plans() {
    return ['base'=>'Base', 'freetrial'=>'Free Trial', 'freetrial2'=>'Free Trial 2'];
}

function swg_auth_standard_defaults() {
    return array_fill_keys(array_keys(swg_auth_default_expansions()), 'on')
        + array_fill_keys(array_keys(swg_auth_default_numbers()), 0)
        + ['subscription-state'=>'base', 'skip-tutorial'=>'off', 'feature-ids'=>''];
}

function swg_auth_user_defaults_validate($input) {
    $clean = swg_auth_standard_defaults();
    $error = '';
    foreach (array_merge(array_keys(swg_auth_default_expansions()), ['skip-tutorial']) as $key) {
        $clean[$key] = ($input[$key] ?? '') === 'on' ? 'on' : 'off';
    }
    $plan = $input['subscription-state'] ?? '';
    if (!is_string($plan) || !isset(swg_auth_default_plans()[$plan])) {
        $error = 'Select a valid subscription.';
    }
    $clean['subscription-state'] = $plan;
    foreach (swg_auth_default_numbers() as $key => [$label,$min,$max]) {
        $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>$min, 'max_range'=>$max]]);
        if ($value === false) {
            $error = "Enter a whole number from $min to $max for $label.";
            break;
        }
        $clean[$key] = $value;
    }
    $features = [];
    $text = $input['feature-ids'] ?? '';
    if (!is_string($text)) {
        $error = 'Invalid feature list.';
    } else {
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (!preg_match('/^([1-9][0-9]*):([1-9][0-9]*)$/D', $line, $m)
                || $m[1] > 2147483647 || $m[2] > 2147483647 || isset($features[$m[1]])) {
                $error = 'Use one unique feature ID per line with a positive amount, for example 12345:1.';
                break;
            }
            $features[$m[1]] = $line;
        }
    }
    if ($error !== '') {
        add_settings_error('swg_user_defaults', 'invalid_defaults', $error.' Defaults were not changed.');
        return get_option('swg_user_defaults', swg_auth_standard_defaults());
    }
    $clean['feature-ids'] = implode("\n", $features);
    return $clean;
}

// Register on public requests too, so standard registration and admin-created users agree.
add_action('user_register', 'swg_auth_apply_user_defaults');
function swg_auth_apply_user_defaults($user_id) {
    $defaults = get_option('swg_user_defaults', []);
    if (!is_array($defaults)) return;
    foreach (array_intersect_key($defaults, swg_auth_standard_defaults()) as $key=>$value) {
        // Respect metadata supplied by an importer or another registration handler.
        add_user_meta($user_id, 'swg-auth-'.$key, $value, true);
    }
}

add_action('admin_init', static function () {
    register_setting('swg_user_defaults', 'swg_user_defaults', [
        'type'=>'array', 'sanitize_callback'=>'swg_auth_user_defaults_validate',
    ]);
});
// Register after the parent menu so WordPress uses the SWG Auth page hook.
add_action('admin_menu', static function () {
    add_submenu_page('swg-auth-settings', 'SWG User Defaults', 'User Defaults',
        'manage_options', 'swg-user-defaults', 'swg_auth_user_defaults_page', 3);
}, 15);

function swg_auth_user_defaults_page() {
    if (!current_user_can('manage_options')) return;
    $values = (array)get_option('swg_user_defaults', []) + swg_auth_standard_defaults();
    ?>
    <div class="wrap" id="swg-cfg">
    <h1>SWG User Defaults</h1>
    <?php settings_errors(); ?>
    <div class="cfg-head"><div>
        <h2>New player accounts</h2>
        These settings apply once when WordPress creates an account. Existing players keep their settings.
    </div><a class="button" href="<?php echo esc_url(admin_url('users.php')); ?>">Manage existing players</a></div>
    <form class="cfg-editor" method="post" action="options.php">
    <?php settings_fields('swg_user_defaults'); ?>
    <h2>Expansion flags</h2>
    <p>Expansion ownership controls access to related rewards. Free Trial 2 removes Rage of the Wookiees and Trials of Obi-Wan from the game bits.</p>
    <div class="cfg-counts">
    <?php foreach (swg_auth_default_expansions() as $key=>$label) : ?>
        <div><label><input type="checkbox" name="swg_user_defaults[<?php echo esc_attr($key); ?>]" value="on" <?php checked($values[$key],'on'); ?>> <?php echo esc_html($label); ?></label></div>
    <?php endforeach; ?>
    </div>
    <h2>Account settings</h2>
    <p>Until players verify their email on My Profile, they receive Free Trial and base game access only. Verification restores the subscription and expansion flags saved for that player.</p>
    <table class="form-table" role="presentation">
    <tr><th><label for="swg-plan">Subscription</label></th><td>
    <select id="swg-plan" name="swg_user_defaults[subscription-state]">
    <?php foreach (swg_auth_default_plans() as $key=>$label) : ?>
        <option value="<?php echo esc_attr($key); ?>" <?php selected($values['subscription-state'],$key); ?>><?php echo esc_html($label); ?></option>
    <?php endforeach; ?>
    </select></td></tr>
    <tr><th>Tutorial</th><td><label><input type="checkbox" name="swg_user_defaults[skip-tutorial]" value="on" <?php checked($values['skip-tutorial'],'on'); ?>> Allow players to skip the tutorial</label></td></tr>
    <?php foreach (swg_auth_default_numbers() as $key=>[$label,$min,$max]) : ?>
    <tr><th><label for="swg-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
    <td><input required type="number" id="swg-<?php echo esc_attr($key); ?>" name="swg_user_defaults[<?php echo esc_attr($key); ?>]" min="<?php echo (int)$min; ?>" max="<?php echo (int)$max; ?>" value="<?php echo esc_attr($values[$key]); ?>">
    <?php if ($key==='entitlement-override') : ?><p class="description">Added to calculated account age. Leave at zero for normal progression.</p><?php endif; ?>
    </td></tr>
    <?php endforeach; ?>
    <tr><th><label for="swg-buddy-award">Points per referral</label></th><td>
    <input type="number" required min="0" max="2147483647" id="swg-buddy-award" name="swg_buddy_award" value="<?php echo (int)get_option('swg_buddy_award',1); ?>">
    <p class="description">The referrer earns this amount once when a friend first signs into the game. Zero disables new referrals. Pending referrals keep the amount set at registration.</p></td></tr>
    <tr><th><label for="swg-features">Starting account feature IDs</label></th><td>
    <textarea id="swg-features" rows="4" name="swg_user_defaults[feature-ids]"><?php echo esc_textarea($values['feature-ids']); ?></textarea>
    <p class="description">Optional. Enter one ID and amount per line, such as <code>12345:1</code>. Each new account receives these features.</p></td></tr>
    </table>
    <?php submit_button('Save user defaults'); ?>
    </form></div>
    <?php
}
