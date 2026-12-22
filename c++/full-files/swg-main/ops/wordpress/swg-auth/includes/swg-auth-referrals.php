<?php
defined('ABSPATH') || exit;

add_action('admin_init', static function () {
    register_setting('swg_user_defaults', 'swg_buddy_award', [
        'type'=>'integer',
        'sanitize_callback'=>static function ($input) {
            $amount = filter_var($input, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>2147483647]]);
            if ($amount !== false) return $amount;
            add_settings_error('swg_buddy_award','invalid_award','Enter a nonnegative whole number for the referral award.');
            return (int)get_option('swg_buddy_award',1);
        },
    ]);
});

function swg_buddy_code($id) {
    $code = get_user_meta($id,'swg-buddy-code',true);
    if (!$code) {
        // Old accounts may have no balance row until the first profile save.
        add_user_meta($id,'swg-auth-buddy-points',0,true);
        add_user_meta($id,'swg-buddy-code',strtoupper(bin2hex(random_bytes(8))),true);
        $code = get_user_meta($id,'swg-buddy-code',true);
    }
    return $code;
}

function swg_buddy_profile($id) {
    $points = (int)get_user_meta($id,'swg-auth-buddy-points',true);
    $award = (int)get_option('swg_buddy_award',1);
    echo '<h2>Refer a friend</h2><p>Buddy points: <strong>'.esc_html(number_format_i18n($points)).'</strong></p>';
    if (!$award || !get_option('users_can_register') || get_user_meta($id,'swg-auth-banned',true)==='on') {
        echo '<p>Invitations are currently unavailable.</p>';
        return;
    }
    $code = swg_buddy_code($id);
    if (!$code) return;
    $link = add_query_arg('ref',$code, is_multisite() ? wp_registration_url() : home_url('/register/'));
    ?>
    <p>Earn <?php echo (int)$award; ?> buddy <?php echo $award===1?'point':'points'; ?> when a friend registers with your code and first signs into the game.</p>
    <p>Your code: <strong><?php echo esc_html($code); ?></strong></p>
    <label>Share this registration link
        <input type="text" readonly value="<?php echo esc_attr($link); ?>" onclick="this.select()">
    </label>
    <button type="button" onclick="const field=this.previousElementSibling.querySelector('input'); field.select(); if(navigator.clipboard) navigator.clipboard.writeText(field.value).then(()=>this.textContent='Copied').catch(()=>this.textContent='Select and copy above'); else this.textContent='Select and copy above'">Copy link</button>
    <?php
}

function swg_buddy_input() {
    $value = $_POST['swg_ref'] ?? $_GET['ref'] ?? '';
    return is_string($value) ? strtoupper(trim(wp_unslash($value))) : '';
}

add_action('register_form',static function () {
    if (!(int)get_option('swg_buddy_award',1)) return;
    ?>
    <p><label for="swg_ref">Who referred you? (optional)<br>
    <input type="text" class="input" id="swg_ref" name="swg_ref" maxlength="16" autocomplete="off"
        placeholder="Friend’s referral code" value="<?php echo esc_attr(swg_buddy_input()); ?>"></label></p>
    <?php
});

function swg_buddy_find($code) {
    if (!preg_match('/^[A-F0-9]{16}$/D',$code)) return 0;
    $ids = get_users(['meta_key'=>'swg-buddy-code','meta_value'=>$code,'fields'=>'ID','number'=>2]);
    if (count($ids)!==1 || get_user_meta($ids[0],'swg-auth-banned',true)==='on') return 0;
    return (int)$ids[0];
}

add_filter('registration_errors',static function ($errors) {
    if (!isset($_POST['swg_ref']) || !(int)get_option('swg_buddy_award',1)) return $errors;
    $code = swg_buddy_input();
    if ($code !== '' && !swg_buddy_find($code)) {
        $errors->add('swg_ref','Check the referral code or leave it blank to register without a referral.');
    }
    return $errors;
});

add_action('register_new_user',static function ($id) {
    $amount = (int)get_option('swg_buddy_award',1);
    if (!$amount || !isset($_POST['swg_ref'])) return;
    $referrer = swg_buddy_find(swg_buddy_input());
    if (!$referrer || $referrer===(int)$id) return;
    if (add_user_meta($id,'swg-buddy-referrer',$referrer,true)) {
        add_user_meta($id,'swg-buddy-status','pending:'.$amount,true);
    }
});

// Use one conditional update for both rows so repeated or concurrent logins cannot pay twice.
function swg_buddy_credit($id) {
    global $wpdb;
    $status = get_user_meta($id,'swg-buddy-status',true);
    if (!preg_match('/^pending:([1-9][0-9]{0,9})$/D',(string)$status,$m)) return;
    $amount = (int)$m[1];
    $referrer = (int)get_user_meta($id,'swg-buddy-referrer',true);
    if (!$referrer || $referrer===(int)$id || !get_userdata($referrer)
        || get_user_meta($referrer,'swg-auth-banned',true)==='on') return;
    $changed = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->usermeta} AS claim
         JOIN {$wpdb->usermeta} AS balance ON balance.user_id=%d AND balance.meta_key='swg-auth-buddy-points'
         SET claim.meta_value=%s,
             balance.meta_value=LEAST(2147483647, CAST(COALESCE(NULLIF(balance.meta_value,''),'0') AS SIGNED)+%d)
         WHERE claim.user_id=%d AND claim.meta_key='swg-buddy-status' AND claim.meta_value=%s",
        $referrer,'credited:'.$amount,$amount,$id,$status
    ));
    if ($changed) {
        wp_cache_delete($id,'user_meta');
        wp_cache_delete($referrer,'user_meta');
    }
}

function swg_buddy_admin_summary($id) {
    $referrer = (int)get_user_meta($id,'swg-buddy-referrer',true);
    if (!$referrer) return;
    $person = get_userdata($referrer);
    $status = explode(':',(string)get_user_meta($id,'swg-buddy-status',true),2);
    echo '<p>Referred by '.esc_html($person ? $person->display_name : 'Deleted account').' · '
        .esc_html(ucfirst($status[0])).' · '.(int)($status[1] ?? 0).' points</p>';
}
