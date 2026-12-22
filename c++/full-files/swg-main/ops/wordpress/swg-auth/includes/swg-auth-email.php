<?php
defined('ABSPATH') || exit;

// Bind verification to both the account and its current email address.
function swg_auth_email_identity($id) {
    $user = get_userdata($id);
    if (!$user || !is_email($user->user_email)) return '';
    return hash('sha256', $id.'|'.strtolower(trim($user->user_email)));
}

function swg_auth_email_verified($id) {
    $identity = swg_auth_email_identity($id);
    return $identity !== '' && get_user_meta($id,'swg-auth-verified-email',true) === $identity;
}

function swg_auth_email_override($id) {
    $identity = swg_auth_email_identity($id);
    return $identity !== '' && get_user_meta($id,'swg-auth-email-override',true) === $identity;
}

function swg_auth_email_access($id) {
    return swg_auth_email_verified($id) || swg_auth_email_override($id);
}

function swg_auth_save_email_override($id) {
    $nonce = $_POST['swg_email_override_nonce'] ?? null;
    if (!is_string($nonce) || !current_user_can('manage_options') || !current_user_can('edit_user',$id)) return;
    $identity = swg_auth_email_identity($id);
    if (!$identity || !wp_verify_nonce(wp_unslash($nonce),'swg_email_override_'.$id.'_'.$identity)) return;
    if (($_POST['swg_email_override'] ?? '') === 'on' && !swg_auth_email_verified($id)) {
        update_user_meta($id,'swg-auth-email-override',$identity);
    } else {
        delete_user_meta($id,'swg-auth-email-override');
    }
}

// Read effective settings only on game-facing paths. Preserve the saved plan and flags.
function swg_auth_game_setting($id,$key,$access=null) {
    if (!($access ?? swg_auth_email_access($id))) {
        if ($key === 'swg-auth-subscription-state') return 'freetrial';
        if (strpos($key,'swg-auth-expansion-') === 0) return 'off';
    }
    return get_user_meta($id,$key,true);
}

function swg_auth_send_email_code($id) {
    $identity = swg_auth_email_identity($id);
    if (!$identity) return 'address';
    if (swg_auth_email_verified($id)) return 'verified';
    $old = get_user_meta($id,'swg-auth-email-challenge',true);
    $now = time();
    if (($old['sent'] ?? 0) > $now-60) return 'wait';
    $code = sprintf('%08d',random_int(0,99999999));
    $challenge = [
        'identity'=>$identity, 'sent'=>$now, 'remaining'=>5,
        'digest'=>hash_hmac('sha256',$identity.'|'.$code,wp_salt('auth')),
    ];
    if (!update_user_meta($id,'swg-auth-email-challenge',$challenge)) return 'failed';
    $body = "Your SWG email verification code is $code.\n\nSign in to My Profile and enter the code within 30 minutes.\n"
        .home_url('/user/')."\n\nUntil you verify, your game account has Free Trial access. Never share this code.";
    if (!wp_mail(get_userdata($id)->user_email,'Verify your SWG email address',$body)) {
        delete_user_meta($id,'swg-auth-email-challenge',$challenge);
        return 'failed';
    }
    return 'sent';
}

function swg_auth_confirm_email($id,$code) {
    $identity = swg_auth_email_identity($id);
    $old = get_user_meta($id,'swg-auth-email-challenge',true);
    if (!$identity || !is_array($old) || ($old['identity'] ?? '') !== $identity
        || ($old['sent'] ?? 0) <= time()-1800 || ($old['remaining'] ?? 0) < 1) return 'expired';
    // Claim one attempt before comparing so simultaneous requests cannot reuse it.
    $next = $old;
    --$next['remaining'];
    if (!update_user_meta($id,'swg-auth-email-challenge',$next,$old)) return 'retry';
    if (!is_string($code) || !preg_match('/^[0-9]{8}$/D',$code)
        || !hash_equals($old['digest'],hash_hmac('sha256',$identity.'|'.$code,wp_salt('auth')))) {
        return $next['remaining'] ? 'invalid' : 'expired';
    }
    if (!delete_user_meta($id,'swg-auth-email-challenge',$next)) return 'retry';
    update_user_meta($id,'swg-auth-verified-email',$identity);
    if (swg_auth_email_verified($id)) delete_user_meta($id,'swg-auth-email-override');
    return swg_auth_email_verified($id) ? 'verified' : 'failed';
}

add_action('user_register','swg_auth_send_email_code',20);
add_action('profile_update',static function ($id,$old) {
    $user = get_userdata($id);
    if (!$user) return;
    if (strcasecmp($old->user_email,$user->user_email)===0) {
        swg_auth_save_email_override($id);
        return;
    }
    delete_user_meta($id,'swg-auth-email-override');
    delete_user_meta($id,'swg-auth-verified-email');
    delete_user_meta($id,'swg-auth-email-challenge');
    swg_auth_send_email_code($id);
},20,2);

add_action('admin_post_swg_verify_email',static function () {
    $id = get_current_user_id();
    check_admin_referer('swg_verify_email_'.$id);
    $status = ($_POST['operation'] ?? '') === 'send'
        ? swg_auth_send_email_code($id)
        : swg_auth_confirm_email($id,wp_unslash($_POST['code'] ?? ''));
    wp_safe_redirect(add_query_arg('verification',$status,home_url('/user/')),303);
    exit;
});

function swg_auth_email_panel($id) {
    if (swg_auth_email_verified($id)) {
        echo '<p role="status">Email verified. Sign back into the game after verification to refresh your access.</p>';
        return;
    }
    $messages = [
        'address'=>'Contact support to correct your account email.',
        'wait'=>'Wait one minute before requesting another code.',
        'sent'=>'Check your inbox and spam folder. Your code expires in 30 minutes.',
        'failed'=>'Verification could not be completed. Please contact support if this continues.',
        'invalid'=>'Incorrect code. Use the latest email.',
        'expired'=>'That code expired or has no attempts left. Request a new code.',
        'retry'=>'Please try again with the latest code.',
    ];
    $status = is_string($_GET['verification'] ?? null) ? $_GET['verification'] : '';
    ?>
    <h2>Verify your email</h2>
    <p><?php echo swg_auth_email_override($id) ? 'An administrator has allowed your assigned game access. You can still verify your email here.' : 'Your game access is limited to Free Trial until you confirm the email shown above.'; ?></p>
    <?php if (isset($messages[$status])) : ?><p role="status"><?php echo esc_html($messages[$status]); ?></p><?php endif; ?>
    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
        <input type="hidden" name="action" value="swg_verify_email">
        <?php wp_nonce_field('swg_verify_email_'.$id); ?>
        <label>Eight-digit email code
        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" pattern="[0-9]{8}" required></label>
        <div class="crate-actions">
        <button type="submit" name="operation" value="confirm">Verify email</button>
        <button type="submit" name="operation" value="send" formnovalidate>Send a new code</button>
        </div>
    </form>
    <?php
}

add_action('register_form',static function () {
    echo '<p>Check your email after registration. Enter your verification code on My Profile to unlock your assigned game access.</p>';
});
add_filter('manage_users_columns',static function ($columns) {
    $columns['swg-email-status']='SWG email';
    return $columns;
});
add_filter('manage_users_custom_column',static function ($output,$column,$id) {
    if ($column!=='swg-email-status') return $output;
    if (swg_auth_email_verified($id)) return 'Verified';
    return swg_auth_email_override($id) ? 'Unverified · Admin override' : 'Unverified · Free Trial';
},10,3);
