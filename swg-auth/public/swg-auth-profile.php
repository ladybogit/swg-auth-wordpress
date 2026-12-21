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
    if ( ! in_array( $slug, array( 'user', 'user-edit' ), true ) || ! is_404() ) return;

    nocache_headers();
    $view = home_url( '/user/' );
    $edit = home_url( '/user-edit/' );
    $editing = 'user-edit' === $slug;
    if ( ! is_user_logged_in() ) {
        wp_safe_redirect( wp_login_url( $editing ? $edit : $view ) );
        exit;
    }
    $user = wp_get_current_user();
    if ( $editing && ! current_user_can( 'edit_user', $user->ID ) ) {
        wp_die( 'Profile editing is unavailable.', 'Profile', array( 'response' => 403 ) );
    }
    $error = '';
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
        $error = $result->get_error_message();
    }

    status_header( 200 );
    $title = $editing ? 'Edit profile' : 'My profile';
    swg_auth_load_crate_style();
    ?>
    <!doctype html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php bloginfo( 'charset' ); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex,nofollow">
        <title><?php echo esc_html( $title . ' | ' . get_bloginfo( 'name' ) ); ?></title>
        <?php wp_print_styles( array( 'swg-auth-resource-crate' ) ); ?>
    </head>
    <body class="swg-profile">
    <main class="swg-crate">
        <h1 class="crate-bar"><?php echo esc_html( $title ); ?></h1>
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
    </main>
    </body>
    </html>
    <?php
    exit;
}, 1 );
