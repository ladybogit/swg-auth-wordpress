<?php
defined( 'ABSPATH' ) || exit;

function swg_auth_slot_station( $user_id ) {
    $id = (string) get_user_meta( $user_id, 'swg-auth-station-id', true );
    return preg_match( '/^[1-9][0-9]{0,9}$/D', $id ) && $id <= 4294967295 ? $id : '';
}

function swg_auth_slot_field( $user_id, $account ) {
    $station = swg_auth_slot_station( $user_id );
    if ( ! $station || empty( $account['extra_slots_loaded'] ) ) {
        echo 'Slots unavailable. Check the Station ID and Oracle connection.';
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
    $sql = 'MERGE INTO EXTRA_CHARACTER_SLOTS t
        USING (SELECT TO_NUMBER(:station) sid_num, TO_NUMBER(:before_count) previous_count,
                      TO_NUMBER(:total) new_count FROM dual) s
        ON (t.station_id = s.sid_num AND t.cluster_id = 1 AND t.character_type_id = 1)
        WHEN MATCHED THEN UPDATE SET t.num_extra_slots = s.new_count
            WHERE t.num_extra_slots = s.previous_count
        WHEN NOT MATCHED THEN INSERT (station_id, cluster_id, character_type_id, num_extra_slots)
            VALUES (s.sid_num, 1, 1, s.new_count) WHERE s.previous_count = 0';
    $stmt = @oci_parse( $connection, $sql );
    if ( ! $stmt ) return false;
    // Bind as decimal strings so unsigned Station IDs survive OCI's signed integer conversion.
    $ok = @oci_bind_by_name( $stmt, ':station', $station )
        && @oci_bind_by_name( $stmt, ':before_count', $before )
        && @oci_bind_by_name( $stmt, ':total', $total )
        && @oci_execute( $stmt, OCI_NO_AUTO_COMMIT )
        && 1 === oci_num_rows( $stmt );
    oci_free_statement( $stmt );
    return $ok;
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
    $connection = swg_auth_oci_connect();
    if ( ! $connection ) wp_die( 'Extra slots were not saved. Check the Oracle connection.' );
    $saved = swg_auth_write_slots( $connection, $station, $before, $total ) && @oci_commit( $connection );
    if ( ! $saved ) @oci_rollback( $connection );
    oci_close( $connection );
    if ( ! $saved ) wp_die( 'Could not confirm the extra slot change. Reload the profile to check the latest count and verify Oracle write access.' );
}
