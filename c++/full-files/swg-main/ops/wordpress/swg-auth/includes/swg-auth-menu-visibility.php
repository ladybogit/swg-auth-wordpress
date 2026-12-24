<?php
defined( 'ABSPATH' ) || exit;

add_action( 'wp_nav_menu_item_custom_fields', 'swg_auth_menu_visibility_field' );
function swg_auth_menu_visibility_field( $item_id ) {
    $value = get_post_meta( $item_id, '_swg_auth_menu_visibility', true );
    ?>
    <p class="description description-wide">
        <label for="swg-menu-visibility-<?php echo (int) $item_id; ?>">Show menu item to<br>
            <select class="widefat" id="swg-menu-visibility-<?php echo (int) $item_id; ?>"
                    name="swg_menu_visibility[<?php echo (int) $item_id; ?>]">
                <option value="all" <?php selected( $value, '' ); ?>>Everyone</option>
                <option value="guest" <?php selected( $value, 'guest' ); ?>>Logged-out visitors only</option>
                <option value="member" <?php selected( $value, 'member' ); ?>>Logged-in users only</option>
                <option value="staff" <?php selected( $value, 'staff' ); ?>>Staff and admins</option>
            </select>
        </label>
        <span class="description">Hiding this item also hides its submenu.</span>
    </p>
    <?php
}

add_action( 'wp_update_nav_menu_item', 'swg_auth_save_menu_visibility', 10, 2 );
function swg_auth_save_menu_visibility( $menu_id, $item_id ) {
    $values = $_POST['swg_menu_visibility'] ?? null;
    $nonce = $_POST['update-nav-menu-nonce'] ?? null;
    if ( ! is_array( $values ) || ! isset( $values[ $item_id ] ) || ! is_string( $nonce )
        || ! current_user_can( 'edit_theme_options' ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'update-nav_menu' ) ) {
        return;
    }
    $value = $values[ $item_id ];
    if ( 'all' === $value ) {
        delete_post_meta( $item_id, '_swg_auth_menu_visibility' );
    } elseif ( in_array( $value, array( 'member', 'guest', 'staff' ), true ) ) {
        update_post_meta( $item_id, '_swg_auth_menu_visibility', $value );
    }
}

add_filter( 'wp_nav_menu_objects', 'swg_auth_visible_menu_items' );
function swg_auth_visible_menu_items( $items ) {
    $hide = is_user_logged_in() ? 'guest' : 'member';
    $hidden = array();
    $parents = array();
    foreach ( $items as $item ) {
        $parents[ $item->ID ] = (int) $item->menu_item_parent;
        $visibility = get_post_meta( $item->ID, '_swg_auth_menu_visibility', true );
        if ( $visibility === $hide || ( 'staff' === $visibility && ! swg_crs_staff_portal_access() ) ) {
            $hidden[ $item->ID ] = true;
        }
    }
    if ( ! $hidden ) return $items;

    // Children can precede their parents in a filtered menu.
    $has_children = array();
    foreach ( $items as $key => $item ) {
        $id = $item->ID;
        $seen = array();
        while ( $id && ! isset( $seen[ $id ] ) ) {
            if ( isset( $hidden[ $id ] ) ) {
                unset( $items[ $key ] );
                continue 2;
            }
            $seen[ $id ] = true;
            $id = $parents[ $id ] ?? 0;
        }
        $has_children[ $item->menu_item_parent ] = true;
    }
    foreach ( $items as $key => $item ) {
        if ( ! isset( $has_children[ $item->ID ] ) && in_array( 'menu-item-has-children', (array) $item->classes, true ) ) {
            $items[ $key ] = clone $item;
            $items[ $key ]->classes = array_diff( (array) $item->classes, array( 'menu-item-has-children' ) );
        }
    }
    return $items;
}
