<?php
defined( 'ABSPATH' ) || exit;

class SWG_AUTH_LOGIN_WIDGET extends WP_Widget {
    public function __construct() {
        parent::__construct( 'swg-auth-login', 'SWG Login', array(
            'description' => 'Show a login form or profile links for signed-in players.',
        ) );
    }

    public function form( $instance ) {
        ?>
        <p><label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">Title</label>
        <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
            name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
            value="<?php echo esc_attr( $instance['title'] ?? 'Player account' ); ?>"></p>
        <?php
    }

    public function update( $instance, $old_instance ) {
        return array( 'title' => sanitize_text_field( $instance['title'] ?? '' ) );
    }

    public function widget( $args, $instance ) {
        swg_auth_login_widget_styles();
        $title = apply_filters( 'widget_title', $instance['title'] ?? 'Player account', $instance, $this->id_base );
        echo $args['before_widget'];
        ?>
        <div class="swgm-window swg-login-widget">
            <?php if ( $title ) : ?>
                <div class="swgm-bar"><strong><?php echo esc_html( $title ); ?></strong></div>
            <?php endif; ?>
            <div class="swgm swgm-crate">
            <?php if ( is_user_logged_in() ) : ?>
                <?php $user = wp_get_current_user(); ?>
                <div class="swgm-head"><strong><?php echo esc_html( $user->display_name ); ?></strong></div>
                <a href="<?php echo esc_url( home_url( '/user/' ) ); ?>">View Profile</a>
                <?php if ( current_user_can( 'edit_user', $user->ID ) ) : ?>
                    <a href="<?php echo esc_url( home_url( '/user-edit/' ) ); ?>">Edit Profile</a>
                <?php endif; ?>
                <a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Sign Out</a>
            <?php else : ?>
                <?php
                $id = wp_unique_id( 'swg-login-' );
                swg_auth_render_login_form( array(
                    'redirect' => home_url( '/user/' ),
                    'form_id' => $id, 'id_username' => $id . '-username',
                    'id_password' => $id . '-password', 'id_remember' => $id . '-remember',
                    'id_submit' => $id . '-submit', 'label_log_in' => 'Sign In',
                ) );
                ?>
                <a href="<?php echo esc_url( home_url( '/lostpassword/' ) ); ?>">Forgot password?</a>
                <?php if ( get_option( 'users_can_register' ) ) : ?>
                    <a href="<?php echo esc_url( home_url( '/register/' ) ); ?>">Create Account</a>
                <?php endif; ?>
            <?php endif; ?>
            </div>
        </div>
        <?php
        echo $args['after_widget'];
    }
}

function swg_auth_login_widget_styles() {
    wp_enqueue_style( 'swg-auth-server-metrics', plugin_dir_url( __FILE__ ) . 'css/swg-auth-metrics-widget.css', array(), '2.1.0' );
    wp_enqueue_style( 'swg-auth-login-widget', plugin_dir_url( __FILE__ ) . 'css/swg-auth-login-widget.css', array( 'swg-auth-server-metrics' ), '1.0' );
}

add_action( 'widgets_init', static function () {
    register_widget( 'SWG_AUTH_LOGIN_WIDGET' );
} );
add_action( 'wp_enqueue_scripts', static function () {
    if ( is_active_widget( false, false, 'swg-auth-login', true ) ) swg_auth_login_widget_styles();
} );
