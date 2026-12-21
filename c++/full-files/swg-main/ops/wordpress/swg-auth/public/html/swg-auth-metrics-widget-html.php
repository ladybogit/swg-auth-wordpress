<?php
defined( 'ABSPATH' ) || exit;

$data = get_option( 'swg-auth-metrics-data', array() );
$data = is_array( $data ) ? $data : array();
$server = is_string( $data['clusterName'] ?? null ) ? trim( $data['clusterName'] ) : '';
$now = time();
$updated = (int) ( $data['timestamp'] ?? 0 );
$interval = max( 1, (int) ( $data['webUpdateIntervalSeconds'] ?? 60 ) );
$online_since = (int) ( $data['lastLoadingStateTime'] ?? 0 );
$loading_since = (int) ( $data['timeClusterWentIntoLoadingState'] ?? 0 );
$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

if ( '' === $server || $updated <= 0 ) {
    $status = 'Unknown';
    $since = 0;
} elseif ( $now > $updated + $interval + 2 ) {
    $status = 'Offline';
    $since = $updated;
} elseif ( $loading_since > 0 || $online_since <= 0 ) {
    $status = 'Loading';
    $since = $loading_since;
} else {
    $status = 'Online';
    $since = $online_since;
}
$online = 'Online' === $status;
$population = $online ? max( 0, (int) ( $data['totalPlayerCount'] ?? 0 ) ) : 0;
$capacity = $instance['capacity'];
$details = array();
if ( ! $instance['hide_since'] && $since > 0 ) {
    $details[ 'Offline' === $status ? 'Last seen' : $status . ' since' ] = wp_date( $format, $since );
}
if ( $online && $instance['show_uptime'] ) {
    $details['Uptime'] = human_time_diff( min( $now, $since ), $now );
}
if ( $online && $instance['show_tutorial'] && isset( $data['totalTutorialSceneCount'] ) ) {
    $details['In tutorial'] = number_format_i18n( max( 0, (int) $data['totalTutorialSceneCount'] ) );
}
if ( $instance['show_highest_population'] && isset( $data['highestPlayerCount'] ) ) {
    $details['Peak players'] = number_format_i18n( (int) $data['highestPlayerCount'] );
    if ( ! $instance['hide_record_date'] && ! empty( $data['highestPlayerCountTimestamp'] ) ) {
        $details['Record set'] = wp_date( $format, (int) $data['highestPlayerCountTimestamp'] );
    }
}
if ( $instance['show_updated'] && $updated > 0 && ! isset( $details['Last seen'] ) ) {
    $details['Last update'] = wp_date( $format, $updated );
}

echo $args['before_widget'];
$crate = 'crate' === $instance['palette'];
if ( $crate ) {
    echo '<div class="swgm-window">';
}
if ( ! $instance['hide_title'] ) {
    $title = apply_filters( 'widget_title', '' === $instance['title'] ? 'Server Status' : $instance['title'], $instance, $this->id_base );
    if ( $title ) {
        echo $crate ? '<div class="swgm-bar"><strong>' . esc_html( $title ) . '</strong></div>'
                    : $args['before_title'] . esc_html( $title ) . $args['after_title'];
    }
}
?>
<div class="swgm swgm-<?php echo esc_attr( $instance['layout'] ); ?> swgm-<?php echo esc_attr( $instance['palette'] ); ?>">
    <div class="swgm-head">
        <?php if ( ! $instance['hide_server'] && $server ) : ?>
            <strong><?php echo esc_html( $server ); ?></strong>
        <?php endif; ?>
        <span class="swgm-status swgm-<?php echo esc_attr( strtolower( $status ) ); ?>">
            <?php if ( ! $instance['hide_lights'] ) : ?><i aria-hidden="true"></i><?php endif; ?>
            <?php echo esc_html( $status ); ?>
        </span>
    </div>
    <?php if ( 'Unknown' === $status ) : ?>
        <div class="swgm-wait">Waiting for server metrics.</div>
    <?php else : ?>
        <?php if ( ! $instance['hide_population'] ) : ?>
            <div class="swgm-pop">
                <span>Players online</span>
                <strong><?php echo esc_html( number_format_i18n( $population ) ); ?><?php if ( $capacity ) : ?>
                    <small>/ <?php echo esc_html( number_format_i18n( $capacity ) ); ?></small>
                <?php endif; ?></strong>
            </div>
            <?php if ( $capacity ) : ?>
                <meter aria-label="Player capacity" min="0" max="<?php echo $capacity; ?>" value="<?php echo min( $population, $capacity ); ?>"></meter>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ( $details ) : ?>
            <dl>
                <?php foreach ( $details as $label => $value ) : ?>
                    <div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php
if ( $crate ) {
    echo '</div>';
}
echo $args['after_widget'];
