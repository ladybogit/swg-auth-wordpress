<?php
defined( 'ABSPATH' ) || exit;

// The independent VM timer can reach this route even when the monitor has stopped.
add_action( 'rest_api_init', function () {
    register_rest_route( 'swg-ops/v1', '/recovery', array(
        'methods' => 'POST',
        'permission_callback' => 'swg_ops_auth',
        'callback' => function ( $request ) {
            $prefix = swg_ops_prefix( $request->get_header( 'X-SWG-Galaxy' ) );
            return array( 'restartMonitor' => swg_ops_recovery_due( $prefix, time() ) );
        },
    ) );
} );

function swg_ops_recovery_due( $prefix, $now ) {
    if ( get_option( $prefix . 'job' ) ) return false;
    $key = $prefix . 'recovery';
    $state = get_option( $key, array() );
    if ( $now - ( $state['sent'] ?? 0 ) < 300 ) return false;
    $last = get_option( $prefix . 'snapshot', array() )['time'] ?? 0;
    $manual = ( $state['until'] ?? 0 ) > $now;
    if ( ! $manual && ( ! $last || $now - $last < 60 ) ) return false;
    return update_option( $key, array( 'sent' => $now ), false );
}

add_action( 'admin_post_swg_ops_recover', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Access denied.' );
    $galaxy = sanitize_text_field( wp_unslash( $_POST['galaxy'] ?? '' ) );
    check_admin_referer( 'swg_ops_recover_' . $galaxy );
    if ( ! isset( swg_ops_galaxies()[ $galaxy ] ) ) wp_die( 'Unknown galaxy.' );
    $prefix = swg_ops_prefix( $galaxy );
    $key = $prefix . 'recovery';
    $state = get_option( $key, array() );
    if ( get_option( $prefix . 'job' ) || time() - ( $state['sent'] ?? 0 ) < 300 ) {
        wp_die( 'Monitor recovery is temporarily unavailable.' );
    }
    update_option( $key, array( 'until' => time() + 120 ), false );
    wp_safe_redirect( admin_url( 'admin.php?page=swg-ops' ) );
    exit;
} );

function swg_ops_recovery_form( $galaxy, $prefix, $job ) {
    $state = get_option( $prefix . 'recovery', array() );
    if ( $job ) return;
    if ( ( $state['until'] ?? 0 ) > time() ) {
        echo '<p>Monitor restart queued for up to two minutes.</p>';
    } elseif ( time() - ( $state['sent'] ?? 0 ) < 300 ) {
        echo '<p>Monitor restart requested. Further requests are paused for five minutes.</p>';
    } else {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'swg_ops_recover_' . $galaxy );
        echo '<input type="hidden" name="action" value="swg_ops_recover"><input type="hidden" name="galaxy" value="' . esc_attr( $galaxy ) . '">';
        echo '<button class="button">Restart ops monitor</button> Requires the VM recovery timer. The galaxy stays running.</form>';
    }
}
