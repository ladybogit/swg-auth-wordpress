<?php
defined( 'ABSPATH' ) || exit;

// Thread roots carry the immutable account and character. Replies are separate rows.
function swg_crs_table() {
    global $wpdb;
    return $wpdb->prefix . 'swg_crs';
}

add_action( 'init', function () {
    global $wpdb;
    if ( '1' === get_option( 'swg_crs_schema' ) ) {
        return;
    }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = swg_crs_table();
    dbDelta( "CREATE TABLE $table (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        parent bigint unsigned NOT NULL DEFAULT 0,
        author bigint unsigned NOT NULL,
        station bigint unsigned NOT NULL DEFAULT 0,
        galaxy int unsigned NOT NULL DEFAULT 0,
        avatar varchar(127) NOT NULL DEFAULT '',
        object_id varchar(32) NOT NULL DEFAULT '',
        subject varchar(160) NOT NULL DEFAULT '',
        body text NOT NULL,
        state varchar(24) NOT NULL DEFAULT '',
        created datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY thread (parent,id),
        KEY queue (state,id),
        KEY owner (author,parent)
    ) " . $wpdb->get_charset_collate() . ';' );
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
        update_option( 'swg_crs_schema', '1' );
    }
} );

function swg_crs_agent() {
    return current_user_can( 'manage_options' ) || current_user_can( 'swg_support_agent' );
}

function swg_crs_station( $user ) {
    return absint( get_user_meta( $user, 'swg-auth-station-id', true ) );
}

function swg_crs_characters( $station ) {
    $list = array();
    if ( ! $station ) {
        return $list;
    }
    foreach ( swg_auth_get_native_account_data( $station, true )['characters'] as $row ) {
        if ( ! in_array( (string) $row['ENABLED'], array( 'Y', '1' ), true ) || ! trim( $row['CHARACTER_NAME'] ) || empty( $row['OBJECT_ID'] ) ) {
            continue;
        }
        $list[ $row['CLUSTER_ID'] . ':' . $row['OBJECT_ID'] ] = $row;
    }
    return $list;
}

function swg_crs_thread( $id, $agent ) {
    global $wpdb;
    $table = swg_crs_table();
    $ticket = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE parent=0 AND id=%d", $id ) );
    if ( ! $ticket || ( $agent ? ! swg_crs_agent() : (int) $ticket->author !== get_current_user_id() ) ) {
        return null;
    }
    return $ticket;
}

function swg_crs_field( $key ) {
    return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
}

add_action( 'admin_post_swg_crs', function () {
    global $wpdb;
    $table = swg_crs_table();
    $agent = 'agent' === swg_crs_field( 'view' );
    $id = absint( swg_crs_field( 'ticket' ) );
    check_admin_referer( 'swg_crs_' . (int) $agent . '_' . $id );
    $uid = get_current_user_id();
    $op = swg_crs_field( 'op' );
    $ticket = $id ? swg_crs_thread( $id, $agent ) : null;
    if ( ! $uid || ( $id && ! $ticket ) || ( ! $id && $agent ) ) {
        wp_die( 'Ticket unavailable.', '', array( 'response' => 403 ) );
    }
    if ( $ticket && $agent && in_array( $op, array( 'close', 'reopen' ), true ) ) {
        $saved = $wpdb->update( $table, array( 'state' => 'close' === $op ? 'closed' : 'open' ), array( 'id' => $id ) );
    } else {
        $body = sanitize_textarea_field( swg_crs_field( 'body' ) );
        if ( '' === $body || strlen( $body ) > ( $agent ? 240 : 4000 ) || ( $ticket && 'open' !== $ticket->state ) ) {
            wp_die( 'Check the message length and ticket status.' );
        }
        $data = array( 'parent' => $id, 'author' => $uid, 'body' => $body, 'created' => current_time( 'mysql', true ) );
        if ( ! $id ) {
            $station = swg_crs_station( $uid );
            $chars = swg_crs_characters( $station );
            $key = swg_crs_field( 'character' );
            $subject = sanitize_text_field( swg_crs_field( 'subject' ) );
            if ( ! isset( $chars[ $key ] ) || '' === $subject || strlen( $subject ) > 160 ) {
                wp_die( 'Choose a linked character and enter a subject.' );
            }
            $row = $chars[ $key ];
            $data += array( 'station' => $station, 'galaxy' => $row['CLUSTER_ID'], 'avatar' => $row['CHARACTER_NAME'],
                'object_id' => $row['OBJECT_ID'], 'subject' => $subject, 'state' => 'open' );
        } elseif ( $agent ) {
            $data['state'] = 'queued';
        }
        $saved = $wpdb->insert( $table, $data );
        if ( ! $id ) {
            $id = $wpdb->insert_id;
        }
    }
    if ( false === $saved ) {
        wp_die( 'Could not save your ticket.' );
    }
    $url = $agent ? admin_url( 'admin.php?page=swg-crs' ) : ( wp_get_referer() ?: home_url( '/' ) );
    wp_safe_redirect( add_query_arg( 'crs_ticket', $id, $url ) );
    exit;
} );

function swg_crs_form( $agent, $id ) {
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    wp_nonce_field( 'swg_crs_' . (int) $agent . '_' . $id );
    echo '<input type="hidden" name="action" value="swg_crs"><input type="hidden" name="ticket" value="' . absint( $id ) . '">';
    echo '<input type="hidden" name="view" value="' . ( $agent ? 'agent' : 'player' ) . '">';
}

function swg_crs_render( $agent ) {
    global $wpdb;
    if ( ! is_user_logged_in() || ( $agent && ! swg_crs_agent() ) ) {
        return '<p>Please sign in to access support.</p>';
    }
    $table = swg_crs_table();
    $id = isset( $_GET['crs_ticket'] ) ? absint( $_GET['crs_ticket'] ) : 0;
    $base = $agent ? admin_url( 'admin.php?page=swg-crs' ) :
        ( get_the_ID() > 0 ? get_permalink() : home_url( '/swg-support/' ) );
    ob_start();
    echo '<section class="swg-crs">';
    if ( $agent ) echo '<h2>Support tickets</h2>';
    elseif ( ! $id ) echo '<h2>My tickets</h2>';
    if ( $id ) {
        echo '<div class="crate-path"><a href="' . esc_url( $base ) . '">All tickets</a></div>';
        $t = swg_crs_thread( $id, $agent );
        if ( ! $t ) {
            echo '<p>Ticket unavailable.</p></section>';
            return ob_get_clean();
        }
        echo '<h3>#' . $id . ' ' . esc_html( $t->subject ) . '</h3><p>' . esc_html( $t->avatar . ' · ' . $t->state ) . '</p>';
        if ( $agent ) {
            echo '<p>Station ID ' . absint( $t->station ) . ' · Cluster ' . absint( $t->galaxy ) . '</p>';
        }
        $messages = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE parent=%d ORDER BY id", $id ) );
        array_unshift( $messages, $t );
        foreach ( $messages as $m ) {
            $staff = $m->parent && $m->state;
            $label = $staff ? 'CRS' : 'Player';
            if ( $staff && $agent ) {
                $label .= ' #' . $m->author . ' · ' . $m->state;
            }
            echo '<article class="' . ( $staff ? 'crs-staff' : 'crs-player' ) . '"><strong>' . esc_html( $label ) . '</strong> · ' . esc_html( $m->created ) . ' UTC<p>' . nl2br( esc_html( $m->body ) ) . '</p></article>';
        }
        if ( $agent ) {
            swg_crs_form( true, $id );
            echo 'open' === $t->state ? '<button name="op" value="close">Close ticket</button>' : '<button name="op" value="reopen">Reopen ticket</button>';
            echo '</form>';
        }
    } else {
        $where = $agent ? '' : $wpdb->prepare( ' AND t.author=%d', get_current_user_id() );
        $page = max( 1, absint( $_GET['crs_page'] ?? 1 ) );
        $offset = (int) ( ( $page - 1 ) * 25 );
        $rows = $wpdb->get_results( "SELECT t.*, (SELECT MAX(r.id) FROM $table r WHERE r.parent=t.id) AS latest
            FROM $table t WHERE t.parent=0 $where ORDER BY t.state DESC, COALESCE(latest,t.id) DESC LIMIT 26 OFFSET $offset" );
        if ( ! $agent && $rows ) echo '<div class="crate-list">';
        foreach ( array_slice( $rows, 0, 25 ) as $row ) {
            if ( ! $agent ) {
                echo '<a class="crate-option" href="' . esc_url( add_query_arg( 'crs_ticket', $row->id, $base ) ) . '"><span class="crate-text">' .
                    esc_html( "#$row->id $row->subject" ) . '<small>' . esc_html( $row->avatar ) . '</small></span><span class="crs-state">' .
                    esc_html( ucfirst( $row->state ) ) . '</span></a>';
                continue;
            }
            echo '<p><a href="' . esc_url( add_query_arg( 'crs_ticket', $row->id, $base ) ) . '">' .
                esc_html( "#$row->id $row->subject" ) . '</a> · ' . esc_html( "$row->avatar · $row->state" ) . '</p>';
        }
        if ( ! $agent && $rows ) echo '</div>';
        if ( ! $rows ) {
            echo '<p>No tickets yet.</p>';
        }
        $paginate = ! $agent && ( $page > 1 || count( $rows ) > 25 );
        if ( $paginate ) echo '<nav class="crate-actions" aria-label="Ticket pages">';
        foreach ( array( -1 => 'Previous', 1 => 'Next' ) as $step => $label ) {
            if ( $page + $step > 0 && ( $step < 0 || count( $rows ) > 25 ) ) {
                echo '<a href="' . esc_url( add_query_arg( 'crs_page', $page + $step, $base ) ) . '">' . $label . '</a> ';
            }
        }
        if ( $paginate ) echo '</nav>';
    }
    if ( ! $id && ! $agent ) {
        $chars = swg_crs_characters( swg_crs_station( get_current_user_id() ) );
        if ( ! $chars ) {
            echo '<p>No enabled characters found. Check your linked account.</p></section>';
            return ob_get_clean();
        }
        echo '<h3>New ticket</h3>';
        swg_crs_form( false, 0 );
        echo '<label>Character <select name="character" required>';
        foreach ( $chars as $key => $row ) {
            echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $row['CHARACTER_NAME'] . ' · Cluster ' . $row['CLUSTER_ID'] ) . '</option>';
        }
        echo '</select></label><label>Subject <input type="text" required name="subject" maxlength="160"></label>';
    } elseif ( $id && 'open' === $t->state ) {
        if ( ! $agent ) echo '<h3>Reply</h3>';
        swg_crs_form( $agent, $id );
    } else {
        echo '</section>';
        return ob_get_clean();
    }
    echo '<p><label>Message<br><textarea rows="5" cols="55" style="max-width:100%" required name="body" maxlength="' . ( $agent ? 240 : 4000 ) . '"></textarea></label></p>';
    if ( $agent ) {
        echo '<p>StationChat will send your reply in game (240 UTF-8 bytes maximum). Offline characters receive a generic mail instead. The full reply stays on this ticket.</p>';
        if ( ! defined( 'SWG_CRS_KEY' ) || strlen( SWG_CRS_KEY ) < 32 ) {
            echo '<p><strong>Relay key missing. Replies will remain queued until the relay is configured.</strong></p>';
        }
    }
    if ( $agent ) {
        echo '<button class="button button-primary">Reply and queue StationChat</button>';
    } else {
        echo '<div class="crate-actions"><button type="submit">' . ( $id ? 'Update ticket' : 'Open ticket' ) . '</button></div>';
    }
    echo '</form></section>';
    return ob_get_clean();
}

add_action( 'template_redirect', static function () {
    global $post;
    if ( ! is_singular() || ! has_shortcode( $post->post_content ?? '', 'swg_support' ) ) return;
    nocache_headers();
    swg_auth_load_crate_style();
}, 2 );

add_shortcode( 'swg_support', function () {
    swg_auth_load_crate_style();
    $body = swg_crs_render( false );
    if ( ! is_user_logged_in() ) {
        $return = get_the_ID() > 0 ? get_permalink() : home_url( '/swg-support/' );
        $body .= '<div class="crate-actions"><a href="' . esc_url( wp_login_url( $return ) ) . '">Sign in</a></div>';
    }
    return '<div class="swg-profile"><section class="swg-crate swg-support" aria-label="Support tickets">' .
        '<div class="crate-bar">Support tickets</div><div class="crate-body">' . $body . '</div></section></div>';
} );
add_action( 'init', function () {
    if ( ! is_admin() && ! get_page_by_path( 'swg-support' ) ) {
        new SWG_AUTH_VIRTUAL_PAGE( array(
            'slug' => 'swg-support', 'post_title' => 'Player support', 'post_content' => '[swg_support]',
        ) );
    }
} );
add_action( 'admin_menu', function () {
    $cap = current_user_can( 'manage_options' ) ? 'manage_options' : 'swg_support_agent';
    add_submenu_page( current_user_can( 'manage_options' ) ? 'swg-auth-settings' : 'index.php', 'Support tickets', 'Support tickets', $cap, 'swg-crs', function () {
        echo '<div class="wrap">' . swg_crs_render( true ) . '</div>';
    } );
}, 20 );

function swg_crs_bridge_auth( $request ) {
    return defined( 'SWG_CRS_KEY' ) && is_string( SWG_CRS_KEY ) && strlen( SWG_CRS_KEY ) >= 32
        && hash_equals( SWG_CRS_KEY, (string) $request->get_header( 'X-SWG-CRS' ) );
}

// Claim exactly once. An ambiguous delivery stays in dispatch for manual review.
function swg_crs_dispatch( $request ) {
    global $wpdb;
    $table = swg_crs_table();
    $id = absint( $request->get_param( 'id' ) );
    if ( $id ) {
        $state = $request->get_param( 'result' );
        if ( ! in_array( $state, array( 'chat_sent', 'offline_mail', 'no_avatar', 'unavailable', 'ignored', 'failed' ), true ) ) {
            return new WP_Error( 'bad_result', 'Invalid result.', array( 'status' => 400 ) );
        }
        $wpdb->update( $table, array( 'state' => $state ), array( 'id' => $id, 'state' => 'dispatch' ) );
        return array( 'ok' => $state === $wpdb->get_var( $wpdb->prepare( "SELECT state FROM $table WHERE id=%d", $id ) ) );
    }
    $row = $wpdb->get_row( "SELECT * FROM $table WHERE state='queued' ORDER BY id LIMIT 1" );
    if ( ! $row || 1 !== $wpdb->update( $table, array( 'state' => 'dispatch' ), array( 'id' => $row->id, 'state' => 'queued' ) ) ) {
        return array( 'id' => 0 );
    }
    $t = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id=%d AND parent=0", $row->parent ) );
    $key = $t ? $t->galaxy . ':' . $t->object_id : '';
    $chars = $t && swg_crs_station( $t->author ) === (int) $t->station ? swg_crs_characters( $t->station ) : array();
    if ( ! isset( $chars[ $key ] ) || $chars[ $key ]['CHARACTER_NAME'] !== $t->avatar ) {
        $wpdb->update( $table, array( 'state' => 'unverified' ), array( 'id' => $row->id ) );
        return array( 'id' => 0 );
    }
    return array( 'id' => (int) $row->id, 'station' => (int) $t->station, 'cluster' => (int) $t->galaxy,
        'name' => explode( ' ', trim( $t->avatar ) )[0], 'message' => '[CRS #' . $t->id . '] ' . $row->body );
}

add_action( 'rest_api_init', function () {
    register_rest_route( 'swg-crs/v1', '/dispatch', array(
        'methods' => 'POST', 'permission_callback' => 'swg_crs_bridge_auth', 'callback' => 'swg_crs_dispatch',
    ) );
} );
