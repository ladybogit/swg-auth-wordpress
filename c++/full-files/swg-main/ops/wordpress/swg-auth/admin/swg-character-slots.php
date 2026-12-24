<?php
defined( 'ABSPATH' ) || exit;

function swg_auth_slot_station( $user_id ) {
    $id = (string) get_user_meta( $user_id, 'swg-auth-station-id', true );
    return preg_match( '/^[1-9][0-9]{0,9}$/D', $id ) && $id <= 4294967295 ? $id : '';
}

function swg_auth_slot_field( $user_id, $account ) {
    $station = swg_auth_slot_station( $user_id );
    if ( ! $station || empty( $account['extra_slots_loaded'] ) ) {
        echo 'Slots unavailable. Check the Station ID and PostgreSQL connection.';
        return;
    }
    $current = '0';
    foreach ( $account['extra_slots'] as $row ) {
        if ( 1 === (int) $row['CLUSTER_ID'] && 1 === (int) $row['CHARACTER_TYPE_ID'] ) {
            $current = (string) $row['NUM_EXTRA_SLOTS'];
        } else {
            printf( 'Cluster %s, type %s: %s extra<br>', esc_html( $row['CLUSTER_ID'] ),
                esc_html( $row['CHARACTER_TYPE_ID'] ), esc_html( $row['NUM_EXTRA_SLOTS'] ) );
        }
    }
    if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $user_id ) ) {
        echo 'Cluster 1, type 1: ' . esc_html( $current ) . ' extra';
        return;
    }
    wp_nonce_field( "swg_slots_{$user_id}_{$station}_{$current}", 'swg_slots_nonce', false );
    ?>
    <input type="hidden" name="swg_slots_before" value="<?php echo esc_attr( $current ); ?>">
    <label for="swg_slots">Cluster 1, character type 1</label>
    <input type="number" id="swg_slots" name="swg_slots" class="small-text" min="0" max="2147483647"
        step="1" required value="<?php echo esc_attr( $current ); ?>" aria-describedby="swg_slots_help">
    <p class="description" id="swg_slots_help">Enter the total extra slots above the server default. Increase by 1 to add one slot, or set to 0 to remove the extras. Save with Update User.</p>
    <?php
}

// Only write if the displayed count still matches. A missing row represents zero.
function swg_auth_write_slots( $connection, $station, $before, $total ) {
    $params = array( 'station'=>swg_auth_pg_station( $station ), 'total'=>$total );
    if ( '0' === $before ) {
        $sql = 'INSERT INTO extra_character_slots (station_id, cluster_id, character_type_id, num_extra_slots)
                VALUES (:station, 1, 1, :total)
                ON CONFLICT (station_id, cluster_id, character_type_id)
                DO UPDATE SET num_extra_slots = EXCLUDED.num_extra_slots
                WHERE extra_character_slots.num_extra_slots = 0';
    } else {
        $sql = 'UPDATE extra_character_slots SET num_extra_slots = :total
                WHERE station_id = :station AND cluster_id = 1 AND character_type_id = 1
                AND num_extra_slots = :previous';
        $params['previous'] = $before;
    }
    try {
        $stmt = $connection->prepare( $sql );
        return $stmt->execute( $params ) && 1 === $stmt->rowCount();
    } catch ( PDOException $e ) {
        return false;
    }
}
add_action( 'profile_update', 'swg_auth_save_slots', 1000 );
function swg_auth_save_slots( $user_id ) {
    if ( ! isset( $_POST['swg_slots'] ) || ! current_user_can( 'manage_options' )
        || ! current_user_can( 'edit_user', $user_id ) ) return;
    $total = $_POST['swg_slots'];
    $before = $_POST['swg_slots_before'] ?? null;
    $nonce = $_POST['swg_slots_nonce'] ?? null;
    if ( $before === $total ) return;
    $station = swg_auth_slot_station( $user_id );
    if ( ! $station || ! is_string( $before ) || ! is_string( $nonce )
        || ! wp_verify_nonce( $nonce, "swg_slots_{$user_id}_{$station}_{$before}" )
        || ! is_string( $total ) || ! preg_match( '/^(0|[1-9][0-9]{0,9})$/D', $total )
        || $total > 2147483647 ) {
        wp_die( 'Extra slots were not saved. Reload the profile and enter a non-negative whole number.' );
    }
    $connection = swg_auth_pg_connect();
    if ( ! $connection ) wp_die( 'Extra slots were not saved. Check the PostgreSQL connection.' );
    $saved = swg_auth_write_slots( $connection, $station, $before, $total );
    if ( ! $saved ) wp_die( 'Could not confirm the extra slot change. Reload the profile to check the latest count and verify PostgreSQL write access.' );
}
