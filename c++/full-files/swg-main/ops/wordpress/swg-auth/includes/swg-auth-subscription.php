<?php
defined( 'ABSPATH' ) || exit;

const SWG_AUTH_SUBSCRIPTION_SECONDS = 30 * 86400;

// Only the successful game authentication path renews this rolling window.
function swg_auth_renew_subscription( $id, $now = null ) {
    $expires = ( $now ?? time() ) + SWG_AUTH_SUBSCRIPTION_SECONDS;
    update_user_meta( $id, 'swg-auth-subscription-until', $expires );
}

function swg_auth_subscription_remaining( $id, $now = null ) {
    $expires = (int) get_user_meta( $id, 'swg-auth-subscription-until', true );
    return max( 0, $expires - ( $now ?? time() ) );
}

function swg_auth_subscription_close_date( $id ) {
    $manual = get_user_meta( $id, 'swg-auth-account-extract-close-date', true );
    if ( is_string( $manual ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $manual ) ) {
        return $manual . ' 00:00:00';
    }
    $expires = (int) get_user_meta( $id, 'swg-auth-subscription-until', true );
    return $expires > 0 ? gmdate( 'Y-m-d H:i:s', $expires ) : '';
}

function swg_auth_subscription_clock( $id ) {
    if ( ! get_user_meta( $id, 'swg-auth-subscription-until', true ) ) {
        echo 'Starts on first game login';
        return;
    }
    $seconds = swg_auth_subscription_remaining( $id );
    wp_enqueue_script( 'swg-subscription-clock', plugins_url( 'public/js/subscription-clock.js', dirname( __DIR__ ) . '/swg-auth.php' ), array(), '1.0', true );
    printf( '<span data-swg-remaining="%d">%d %s %s</span>', $seconds, intdiv( $seconds, 86400 ),
        intdiv( $seconds, 86400 ) === 1 ? 'day' : 'days', gmdate( 'H:i:s', $seconds ) );
}
