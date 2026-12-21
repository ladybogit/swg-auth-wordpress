<?php
defined( 'ABSPATH' ) || exit;

class SWG_AUTH_METRICS_WIDGET extends WP_Widget {
    private const FLAGS = array(
        'hide_title'              => 'Hide title',
        'hide_server'             => 'Hide server name',
        'hide_lights'             => 'Hide LED indicator',
        'hide_population'         => 'Hide current population',
        'hide_since'              => 'Hide status date and time',
        'show_uptime'             => 'Show uptime when online',
        'show_tutorial'           => 'Show players in the tutorial',
        'show_highest_population' => 'Show highest population',
        'hide_record_date'        => 'Hide population record date',
        'show_updated'            => 'Show last update',
    );

    private const CHOICES = array(
        'layout' => array( 'card' => 'Card', 'compact' => 'Compact' ),
        'palette' => array( 'crate' => 'Resources window', 'inherit' => 'Match theme', 'dark' => 'Dark', 'light' => 'Light' ),
    );

    public function __construct() {
        parent::__construct( 'swg-auth-metrics', 'SWG Server Metrics', array(
            'description' => 'Show galaxy status, player counts and server activity.',
        ) );
    }

    public function widget( $args, $instance ) {
        wp_enqueue_style( 'swg-auth-server-metrics', plugin_dir_url( __FILE__ ) . 'css/swg-auth-metrics-widget.css', array(), '2.1.0' );
        $instance = $this->update( $instance, array() );
        include __DIR__ . '/html/swg-auth-metrics-widget-html.php';
    }

    public function form( $instance ) {
        $instance = $this->update( $instance, array() );
        ?>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">Title</label>
            <input class="widefat" type="text" placeholder="Server Status" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" value="<?php echo esc_attr( $instance['title'] ); ?>">
        </p>
        <?php foreach ( self::CHOICES as $key => $choices ) : ?>
            <p>
                <label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo 'layout' === $key ? 'Layout' : 'Color scheme'; ?></label>
                <select class="widefat" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>">
                    <?php foreach ( $choices as $value => $label ) : ?>
                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $instance[ $key ], $value ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
        <?php endforeach; ?>
        <fieldset>
            <legend><strong>Display options</strong></legend>
            <?php foreach ( self::FLAGS as $key => $label ) : ?>
                <p>
                    <input class="checkbox" type="checkbox" value="1" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>" <?php checked( $instance[ $key ] ); ?>>
                    <label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $label ); ?></label>
                </p>
            <?php endforeach; ?>
        </fieldset>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'capacity' ) ); ?>">Player capacity</label>
            <input type="number" class="widefat" min="0" step="1" id="<?php echo esc_attr( $this->get_field_id( 'capacity' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'capacity' ) ); ?>" value="<?php echo (int) $instance['capacity']; ?>">
            <small>Set a limit to show a population bar. Set 0 to hide it.</small>
        </p>
        <?php
    }

    public function update( $new_instance, $old_instance ) {
        $instance = $old_instance;
        $instance['title'] = sanitize_text_field( $new_instance['title'] ?? '' );
        $instance['capacity'] = max( 0, (int) ( $new_instance['capacity'] ?? 0 ) );
        foreach ( self::FLAGS as $key => $label ) {
            $instance[ $key ] = ! empty( $new_instance[ $key ] );
        }
        foreach ( self::CHOICES as $key => $choices ) {
            $value = $new_instance[ $key ] ?? '';
            $instance[ $key ] = is_string( $value ) && isset( $choices[ $value ] ) ? $value : array_key_first( $choices );
        }
        return $instance;
    }
}

add_action( 'widgets_init', 'swg_auth_register_metrics_widget' );
function swg_auth_register_metrics_widget() {
    register_widget( 'SWG_AUTH_METRICS_WIDGET' );
}
