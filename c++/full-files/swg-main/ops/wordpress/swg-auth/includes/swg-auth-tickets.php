<?php
defined( 'ABSPATH' ) || exit;

// Thread roots carry the immutable account and character. Replies are separate rows.
function swg_crs_table() {
    global $wpdb;
    return $wpdb->prefix . 'swg_crs';
}

add_action( 'init', function () {
    global $wpdb;
    if ( '2' === get_option( 'swg_crs_schema' ) ) {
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
        mail_due datetime DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY thread (parent,id),
        KEY queue (state,id),
        KEY owner (author,parent)
    ) " . $wpdb->get_charset_collate() . ';' );
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
        if ( $wpdb->get_var( "SHOW COLUMNS FROM $table LIKE 'mail_due'" ) ) update_option( 'swg_crs_schema', '2' );
    }
} );

function swg_crs_agent() {
    return current_user_can( 'manage_options' ) || current_user_can( 'swg_support_agent' );
}

function swg_crs_station( $user ) {
    return absint( get_user_meta( $user, 'swg-auth-station-id', true ) );
}

function swg_crs_characters( $station, &$message = null, &$unavailable = null ) {
    $unavailable = false;
    $list = array();
    $message = '';
    if ( ! $station ) {
        $message = 'No Station ID is linked to this account. Sign in to the game with this account, then refresh this page.';
        return $list;
    }
    $account = swg_auth_get_native_account_data( $station, true );
    if ( empty( $account['characters_loaded'] ) ) {
        $unavailable = true;
        $message = 'Character lookup is unavailable. Try again later or contact the site administrator.';
        return $list;
    }
    foreach ( $account['characters'] as $row ) {
        if ( ! in_array( trim( (string) $row['ENABLED'] ), array( 'Y', '1' ), true ) || ! trim( $row['CHARACTER_NAME'] ) || empty( $row['OBJECT_ID'] ) ) {
            continue;
        }
        $list[ $row['CLUSTER_ID'] . ':' . $row['OBJECT_ID'] ] = $row;
    }
    if ( ! $list ) {
        $message = 'No enabled characters were found for your linked Station ID. Check your game account or create a character, then refresh this page.';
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
            $label = $staff ? 'CRS' : ( $m->parent && ! empty( $m->avatar ) ? 'Player · ' . $m->avatar : 'Player' );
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
        $chars = swg_crs_characters( swg_crs_station( get_current_user_id() ), $message );
        if ( ! $chars ) {
            echo '<p>' . esc_html( $message ) . '</p></section>';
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
        echo '<p>StationChat sends your reply (240 UTF-8 bytes maximum) to online characters on this Station ID. If the player hasn’t replied in game or here after 10 minutes, one reminder goes to the ticket character by in-game mail.</p>';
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
function swg_crs_player_reply( $request ) {
    global $wpdb;
    $table = swg_crs_table();
    $id = absint( $request->get_param( 'ticket' ) );
    $station = absint( $request->get_param( 'station' ) );
    $cluster = absint( $request->get_param( 'cluster' ) );
    $name = strtolower( (string) $request->get_param( 'avatar' ) );
    $body = sanitize_textarea_field( (string) $request->get_param( 'body' ) );
    $event = (string) $request->get_param( 'event' );
    $reject = array( 'accepted' => false );
    if ( ! $station || ! $cluster || ! $name || '' === $body || strlen( $body ) > 4000 ||
        ! preg_match( '/^crs-[a-f0-9]{24}$/D', $event ) ) return $reject;
    // Retries must not follow a newer staff message to another thread.
    if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE parent<>0 AND object_id=%s LIMIT 1", $event ) ) ) {
        return array( 'accepted' => true );
    }
    if ( ! $id ) {
        $id = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT t.id FROM $table t JOIN $table m ON m.parent=t.id
             WHERE t.parent=0 AND t.state='open' AND t.station=%d AND t.galaxy=%d
             AND m.state IN ('chat_sent','waiting','offline_mail','dispatch')
             ORDER BY m.id DESC LIMIT 1", $station, $cluster ) );
        if ( ! $id ) return $reject;
    }
    $ticket = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id=%d AND parent=0 AND state='open' AND station=%d AND galaxy=%d", $id, $station, $cluster ) );
    if ( ! $ticket || swg_crs_station( $ticket->author ) !== $station ) return $reject;
    $chars = swg_crs_characters( $station, $reason, $unavailable );
    if ( $unavailable ) return new WP_Error( 'lookup', 'Retry later.', array( 'status' => 503 ) );
    foreach ( $chars as $char ) {
        if ( (int) $char['CLUSTER_ID'] !== $cluster || strtolower( explode( ' ', trim( $char['CHARACTER_NAME'] ) )[0] ) !== $name ) continue;
        // One relay per spool. Replaying the same receipt after an HTTP timeout is harmless.
        $saved = $wpdb->query( $wpdb->prepare(
            "INSERT INTO $table (parent,author,avatar,object_id,body,created)
             SELECT id,author,%s,%s,%s,UTC_TIMESTAMP() FROM $table
             WHERE id=%d AND state='open' AND NOT EXISTS (SELECT 1 FROM $table r WHERE r.parent=%d AND r.object_id=%s)",
            $char['CHARACTER_NAME'], $event, $body, $id, $id, $event ) );
        if ( false === $saved ) return new WP_Error( 'save', 'Retry later.', array( 'status' => 503 ) );
        return array( 'accepted' => true );
    }
    return $reject;
}

function swg_crs_dispatch( $request ) {
    global $wpdb;
    $table = swg_crs_table();
    if ( $request->get_param( 'event' ) ) return swg_crs_player_reply( $request );
    $id = absint( $request->get_param( 'id' ) );
    if ( $id ) {
        $state = $request->get_param( 'result' );
        if ( ! in_array( $state, array( 'chat_sent', 'waiting', 'offline_mail', 'no_avatar', 'unavailable', 'ignored', 'failed' ), true ) ) {
            return new WP_Error( 'bad_result', 'Invalid result.', array( 'status' => 400 ) );
        }
        $due = in_array( $state, array( 'chat_sent', 'waiting' ), true ) ? gmdate( 'Y-m-d H:i:s', time() + 600 ) : null;
        $wpdb->update( $table, array( 'state' => $state, 'mail_due' => $due ), array( 'id' => $id, 'state' => 'dispatch' ) );
        return array( 'ok' => $state === $wpdb->get_var( $wpdb->prepare( "SELECT state FROM $table WHERE id=%d", $id ) ) );
    }
    // Only the latest unanswered staff message on an open thread can trigger mail.
    $row = $wpdb->get_row( "SELECT m.* FROM $table m JOIN $table t ON t.id=m.parent AND t.state='open'
        WHERE m.state='queued' OR (m.state IN ('chat_sent','waiting') AND m.mail_due<=UTC_TIMESTAMP()
        AND NOT EXISTS (SELECT 1 FROM $table n WHERE n.parent=m.parent AND n.id>m.id))
        ORDER BY m.id LIMIT 1" );
    $none = array( 'id' => 0 );
    if ( ! $row ) return $none;
    $reminder = 'queued' !== $row->state;
    $t = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id=%d AND parent=0", $row->parent ) );
    $chars = $t && swg_crs_station( $t->author ) === (int) $t->station ? swg_crs_characters( $t->station, $reason, $unavailable ) : array();
    if ( ! empty( $unavailable ) ) return $none;
    $target = null;
    foreach ( $chars as $char ) {
        if ( (int) $char['CLUSTER_ID'] !== (int) $t->galaxy ) continue;
        if ( ! $target || (string) $char['OBJECT_ID'] === (string) $t->object_id ) $target = $char;
    }
    $state = $target ? 'dispatch' : 'unverified';
    $latest = $reminder ? ' AND n.id IS NULL' : '';
    $claimed = $wpdb->query( $wpdb->prepare(
        "UPDATE $table m JOIN $table t ON t.id=m.parent AND t.state='open'
         LEFT JOIN $table n ON n.parent=m.parent AND n.id>m.id
         SET m.state=%s, m.mail_due=NULL WHERE m.id=%d AND m.state=%s $latest", $state, $row->id, $row->state ) );
    if ( ! $target || 1 !== $claimed ) return $none;
    $hint = "Reply with /tell CRS_C3P0 your message";
    return array( 'id' => (int) $row->id, 'station' => (int) $t->station, 'cluster' => (int) $t->galaxy,
        'name' => explode( ' ', trim( $target['CHARACTER_NAME'] ) )[0], 'reminder' => $reminder,
        'message' => $reminder ? "Support replied to ticket #$t->id. $hint or visit My tickets on the website."
            : "[CRS_C3P0] $row->body | $hint" );
}

add_action( 'rest_api_init', function () {
    register_rest_route( 'swg-crs/v1', '/dispatch', array(
        'methods' => 'POST', 'permission_callback' => 'swg_crs_bridge_auth', 'callback' => 'swg_crs_dispatch',
    ) );
} );
