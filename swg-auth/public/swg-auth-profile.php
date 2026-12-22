<?php
defined( 'ABSPATH' ) || exit;

function swg_auth_profile_fields() {
    return array( 'display_name' => 'Display name', 'first_name' => 'First name', 'last_name' => 'Last name' );
}

function swg_auth_profile_changes( $input ) {
    $changes = array();
    foreach ( swg_auth_profile_fields() as $field => $label ) {
        if ( ! isset( $input[$field] ) || ! is_string( $input[$field] ) ) {
            return new WP_Error( 'missing', 'Please submit the complete form.' );
        }
        $value = sanitize_text_field( wp_unslash( $input[$field] ) );
        if ( 'display_name' === $field && '' === $value ) {
            return new WP_Error( 'empty_name', 'Enter a display name.' );
        }
        if ( preg_match( '/.{81}/us', $value ) ) {
            return new WP_Error( 'length', $label . ' must be 80 characters or fewer.' );
        }
        $changes[$field] = $value;
    }
    return $changes;
}

add_action( 'template_redirect', function () {
    global $wp;
    $slug = trim( $wp->request, '/' );
    $virtual = is_404() && in_array( $slug, array( 'user', 'user-edit' ), true );
    $editor = is_singular() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object() ), 'swg_auth_edit_profile' );
    if ( ! $virtual && ! ( $editor && isset( $_POST['swg_nonce'] ) ) ) return;

    nocache_headers();
    $view = home_url( '/user/' );
    $edit = home_url( '/user-edit/' );
    $editing = $editor || 'user-edit' === $slug;
    if ( ! is_user_logged_in() ) {
        wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( $editing ? $edit : $view ), home_url( '/login/' ) ) );
        exit;
    }
    $user = wp_get_current_user();
    if ( $editing && ! current_user_can( 'edit_user', $user->ID ) ) {
        wp_die( 'Profile editing is unavailable.', 'Profile', array( 'response' => 403 ) );
    }
    $action = 'swg_profile_' . $user->ID;
    if ( $editing && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
        if ( ! isset( $_POST['swg_nonce'] ) || ! is_string( $_POST['swg_nonce'] )
            || ! wp_verify_nonce( wp_unslash( $_POST['swg_nonce'] ), $action ) ) {
            wp_die( 'Please reload the profile editor and try again.', 'Profile', array( 'response' => 403 ) );
        }
        $changes = swg_auth_profile_changes( $_POST );
        $result = is_wp_error( $changes ) ? $changes : wp_update_user(
            array( 'ID' => $user->ID ) + wp_slash( $changes )
        );
        if ( ! is_wp_error( $result ) ) {
            wp_safe_redirect( add_query_arg( 'saved', '1', $view ), 303 );
            exit;
        }
        $GLOBALS['swg_auth_profile_error'] = $result->get_error_message();
    }

    if ( $virtual ) {
        swg_auth_account_page( $slug, $editing ? 'Edit profile' : 'My profile',
            $editing ? 'swg_auth_edit_profile' : 'swg_auth_profile' );
    }
}, 1 );

function swg_auth_profile_shortcode( $attributes, $content, $tag ) {
    $editing = 'swg_auth_edit_profile' === $tag;
    $view = home_url( '/user/' );
    $edit = home_url( '/user-edit/' );
    if ( ! is_user_logged_in() ) {
        $target = is_singular() ? get_permalink() : ( $editing ? $edit : $view );
        $login = add_query_arg( 'redirect_to', rawurlencode( $target ), home_url( '/login/' ) );
        return '<a href="' . esc_url( $login ) . '">Sign in to view your profile</a>';
    }
    $user = wp_get_current_user();
    if ( $editing && ! current_user_can( 'edit_user', $user->ID ) ) {
        return '<p>Profile editing is unavailable.</p>';
    }
    if ( $editing && is_singular() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object() ), $tag )
        && get_queried_object_id() > 0 ) {
        $edit = get_permalink( get_queried_object_id() );
    }
    $action = 'swg_profile_' . $user->ID;
    $error = $GLOBALS['swg_auth_profile_error'] ?? '';
    $title = $editing ? 'Edit profile' : 'My profile';
    swg_auth_load_crate_style();
    ob_start();
    ?>
    <div class="swg-profile">
    <section class="swg-crate">
        <div class="crate-bar"><?php echo esc_html( $title ); ?></div>
        <div class="crate-body">
        <?php if ( $editing ) : ?>
            <h2><?php echo esc_html( $user->user_login ); ?></h2>
            <p>Your display name may be visible to other people on this site.</p>
            <?php if ( $error ) : ?><p role="alert"><?php echo esc_html( $error ); ?></p><?php endif; ?>
            <form method="post" action="<?php echo esc_url( $edit ); ?>">
                <?php wp_nonce_field( $action, 'swg_nonce', false ); ?>
                <?php foreach ( swg_auth_profile_fields() as $field => $label ) : ?>
                    <label><?php echo esc_html( $label ); ?>
                        <input type="text" name="<?php echo esc_attr( $field ); ?>" maxlength="80"
                            value="<?php echo esc_attr( $user->$field ); ?>" <?php if ( 'display_name' === $field ) echo 'required'; ?>>
                    </label>
                <?php endforeach; ?>
                <div class="crate-actions">
                    <a href="<?php echo esc_url( $view ); ?>">Cancel</a>
                    <button type="submit">Save changes</button>
                </div>
            </form>
        <?php else : ?>
            <h2><?php echo esc_html( $user->display_name ); ?></h2>
            <?php if ( '1' === ( $_GET['saved'] ?? '' ) ) : ?><p role="status">Profile saved.</p><?php endif; ?>
            <dl class="crate-list">
                <?php foreach ( array(
                    'Username' => $user->user_login,
                    'Email' => $user->user_email,
                    'First name' => $user->first_name,
                    'Last name' => $user->last_name,
                    'Station ID' => get_user_meta( $user->ID, 'swg-auth-station-id', true ) ?: 'Not linked',
                ) as $label => $value ) : ?>
                    <div class="crate-detail"><dt><?php echo esc_html( $label ); ?></dt>
                        <dd><?php echo esc_html( '' === $value ? '—' : $value ); ?></dd></div>
                <?php endforeach; ?>
                <div class="crate-detail"><dt>Subscription time remaining</dt>
                    <dd><?php swg_auth_subscription_clock( $user->ID ); ?></dd></div>
            </dl>
            <?php swg_auth_email_panel($user->ID); ?>
            <?php swg_buddy_profile($user->ID); ?>
            <div class="crate-actions">
                <a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a>
                <a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Sign out</a>
                <?php if ( current_user_can( 'edit_user', $user->ID ) ) : ?>
                    <a href="<?php echo esc_url( $edit ); ?>">Edit profile</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        </div>
    </section>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'swg_auth_profile', 'swg_auth_profile_shortcode' );
add_shortcode( 'swg_auth_edit_profile', 'swg_auth_profile_shortcode' );
