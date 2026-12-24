<?php
/**
 * PostgreSQL-backed SWG account feature storage.
 *
 * @package SWG_Auth
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Run on activation or the next admin visit after an upgrade or database change.
function swg_auth_prepare_pgsql() {
	if ( ! swg_auth_has_pgsql() || ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) return;
	$target = array( 'v1' );
	foreach ( array( 'username', 'ip', 'port', 'name', 'sslmode' ) as $field ) {
		$target[] = get_option( 'swg-auth-pg-' . $field, '' );
	}
	$version = md5( serialize( $target ) );
	if ( get_option( 'swg_auth_pgsql_schema' ) === $version || get_transient( 'swg_auth_pgsql_wait' ) === $version ) return;
	set_transient( 'swg_auth_pgsql_wait', $version, 60 );
	$connection = swg_auth_pg_connect();
	if ( $connection && swg_auth_ensure_account_tables( $connection ) ) {
		update_option( 'swg_auth_pgsql_schema', $version, false );
		delete_transient( 'swg_auth_pgsql_wait' );
	} else {
		add_action( 'admin_notices', static function () {
			echo '<div class="notice notice-error"><p>SWG Auth could not prepare the PostgreSQL account tables. Check the database settings.</p></div>';
		} );
	}
}

function swg_auth_ensure_account_tables( $connection ) {
	try {
		$connection->beginTransaction();
		// Allow a DBA to provision the tables without granting schema CREATE to PHP.
		$existing = $connection->query( "SELECT count(*) FROM pg_catalog.pg_tables
			WHERE schemaname = 'public' AND tablename IN ('swg_auth_account_features','swg_auth_account_feature_ids')" );
		if ( (int) $existing->fetchColumn() === 2 ) return $connection->commit();
		$connection->exec( "CREATE TABLE IF NOT EXISTS swg_auth_account_features (
			station_id integer PRIMARY KEY, subscription_state varchar(32),
			jtl smallint, ep3 smallint, tow smallint, cu smallint, nge smallint, coa smallint,
			can_skip_tutorial smallint, track bigint, buddy_points integer,
			entitlement_override bigint, entitlement_entitled bigint,
			entitlement_total_since_login bigint, entitlement_entitled_since_login bigint,
			admin_level integer, updated_at timestamptz DEFAULT CURRENT_TIMESTAMP
		)" );
		$connection->exec( "CREATE TABLE IF NOT EXISTS swg_auth_account_feature_ids (
			station_id integer, feature_id bigint, amount integer,
			PRIMARY KEY (station_id, feature_id)
		)" );
		return $connection->commit();
	} catch ( PDOException $e ) {
		if ( $connection->inTransaction() ) $connection->rollBack();
		return false;
	}
}

/**
 * Sync one WordPress account and all account-feature settings to PostgreSQL.
 *
 * @param int $user_id WordPress user ID.
 * @param int $station_id SWG Station ID.
 * @return bool
 */
function swg_auth_sync_account_features_to_pgsql( $user_id, $station_id, $seconds = null, $access = null ) {
	$user = get_userdata( $user_id );
	if ( ! $user || ! swg_auth_has_pgsql() || $station_id < 1 || $station_id > 4294967295 ) return false;
	$connection = swg_auth_pg_connect();
	if ( ! $connection ) return false;
	try {
		$connection->beginTransaction();
		$access = $access ?? swg_auth_email_access( $user_id );
		swg_auth_write_features( $connection, $user, swg_auth_pg_station( $station_id ), $access );
		if ( $seconds !== null ) swg_auth_write_extract( $connection, $station_id, $seconds, $user_id, $access );
		return $connection->commit();
	} catch ( PDOException $e ) {
		error_log( 'SWG Auth PostgreSQL account sync failed. SQLSTATE ' . $e->getCode() );
		return false;
	} finally {
		if ( $connection->inTransaction() ) $connection->rollBack();
	}
}

// The game uses int32 for station_id. WordPress and the bigint account_extract
// feed use the unsigned wire value. Existing imported feeds may contain signed IDs.
function swg_auth_pg_station( $id ) {
	return $id > 2147483647 ? $id - 4294967296 : (int) $id;
}

function swg_auth_pg_extract_id( $connection, $station ) {
	if ( $station <= 2147483647 ) return $station;
	$stmt = $connection->prepare( 'SELECT user_id FROM account_extract WHERE user_id IN (?, ?) ORDER BY user_id DESC LIMIT 1' );
	$stmt->execute( array( $station, swg_auth_pg_station( $station ) ) );
	return $stmt->fetchColumn() ?: $station;
}

function swg_auth_write_features( $connection, $user, $station_id, $access ) {
	$user_id = $user->ID;
	$subscription_state = sanitize_text_field( swg_auth_game_setting( $user_id, 'swg-auth-subscription-state', $access ) );
	if ( ! in_array( $subscription_state, array( 'base', 'freetrial', 'freetrial2' ), true ) ) {
		$subscription_state = 'base';
	}

	$meta_flag = static function ( $key ) use ( $user_id, $access ) {
		$value = swg_auth_game_setting( $user_id, $key, $access );
		return ( $value === '' || $value === 'on' ) ? 1 : 0;
	};

	$jtl = $meta_flag( 'swg-auth-expansion-jtl' );
	$ep3 = $meta_flag( 'swg-auth-expansion-ep3' );
	$tow = $meta_flag( 'swg-auth-expansion-tow' );
	$cu = $meta_flag( 'swg-auth-expansion-cu' );
	$nge = $meta_flag( 'swg-auth-expansion-nge' );
	$coa = $meta_flag( 'swg-auth-expansion-coa' );
	$can_skip_tutorial = get_user_meta( $user_id, 'swg-auth-skip-tutorial', true ) === 'on' ? 1 : 0;
	$track = min( 4294967295, absint( get_user_meta( $user_id, 'swg-auth-track', true ) ) );
	$buddy_points = min( 2147483647, max( -2147483648, intval( get_user_meta( $user_id, 'swg-auth-buddy-points', true ) ) ) );
	$entitlement_override = min( 4294967295, absint( get_user_meta( $user_id, 'swg-auth-entitlement-override', true ) ) );
	$entitlement_entitled = min( 4294967295, absint( get_user_meta( $user_id, 'swg-auth-entitlement-entitled', true ) ) );
	$entitlement_total_since_login = min( 4294967295, absint( get_user_meta( $user_id, 'swg-auth-entitlement-total-since-login', true ) ) );
	$entitlement_entitled_since_login = min( 4294967295, absint( get_user_meta( $user_id, 'swg-auth-entitlement-entitled-since-login', true ) ) );
	$admin_level = user_can( $user, 'administrator' ) ? 50 : min( 50, absint( get_user_meta( $user_id, 'swg-auth-admin-level', true ) ) );

	$binds = array(
		'station_id' => $station_id,
		'subscription_state' => $subscription_state,
		'jtl' => $jtl,
		'ep3' => $ep3,
		'tow' => $tow,
		'cu' => $cu,
		'nge' => $nge,
		'coa' => $coa,
		'can_skip_tutorial' => $can_skip_tutorial,
		'track' => $track,
		'buddy_points' => $buddy_points,
		'entitlement_override' => $entitlement_override,
		'entitlement_entitled' => $entitlement_entitled,
		'entitlement_total_since_login' => $entitlement_total_since_login,
		'entitlement_entitled_since_login' => $entitlement_entitled_since_login,
		'admin_level' => $admin_level,
	);

	// Only fixed field names from the array above enter the SQL.
	$columns = array_keys( $binds );
	$updates = array( 'updated_at = CURRENT_TIMESTAMP' );
	foreach ( array_slice( $columns, 1 ) as $column ) $updates[] = "$column = EXCLUDED.$column";
	$sql = 'INSERT INTO swg_auth_account_features (' . implode(', ', $columns) . ')
		VALUES (:' . implode(', :', $columns) . ')
		ON CONFLICT (station_id) DO UPDATE SET ' . implode(', ', $updates);
	$connection->prepare( $sql )->execute( $binds );
	swg_auth_sync_feature_ids( $connection, $station_id, get_user_meta( $user_id, 'swg-auth-feature-ids', true ) );
	$connection->prepare( 'INSERT INTO account_info (station_id, completed_tutorial) VALUES (?, ?)
		ON CONFLICT (station_id) DO UPDATE SET completed_tutorial = EXCLUDED.completed_tutorial' )
		->execute( array( $station_id, $can_skip_tutorial ? 'Y' : 'N' ) );
}

// The preceding account upsert serializes concurrent updates for this station.
function swg_auth_sync_feature_ids( $connection, $station_id, $raw ) {
	$wanted = array();
	foreach ( preg_split( '/\R/', (string) $raw ) as $line ) {
		$parts = explode( ':', trim( $line ), 2 );
		if ( count( $parts ) !== 2 || ! ( $id = absint( $parts[0] ) ) ) continue;
		$wanted[ $id ] = min( 2147483647, max( -2147483648, (int) $parts[1] ) );
	}
	$query = $connection->prepare( 'SELECT feature_id, amount FROM swg_auth_account_feature_ids WHERE station_id = ?' );
	$query->execute( array( $station_id ) );
	$current = array();
	foreach ( $query as $row ) {
		$current[ (int) $row['FEATURE_ID'] ] = $row['AMOUNT'] === null ? null : (int) $row['AMOUNT'];
	}
	$changes = array( 'delete' => array_diff_key( $current, $wanted ), 'update' => array(), 'insert' => array_diff_key( $wanted, $current ) );
	foreach ( array_intersect_key( $wanted, $current ) as $id => $amount ) {
		if ( $amount !== $current[ $id ] ) $changes['update'][ $id ] = $amount;
	}
	$sql = array(
		'delete' => 'DELETE FROM SWG_AUTH_ACCOUNT_FEATURE_IDS WHERE STATION_ID = :station_id AND FEATURE_ID = :feature_id',
		'update' => 'UPDATE SWG_AUTH_ACCOUNT_FEATURE_IDS SET AMOUNT = :amount WHERE STATION_ID = :station_id AND FEATURE_ID = :feature_id',
		'insert' => 'INSERT INTO SWG_AUTH_ACCOUNT_FEATURE_IDS (STATION_ID, FEATURE_ID, AMOUNT) VALUES (:station_id, :feature_id, :amount)',
	);
	foreach ( $changes as $op => $rows ) {
		if ( ! $rows ) continue;
		$stmt = $connection->prepare( $sql[ $op ] );
		foreach ( $rows as $id => $amount ) {
			$params = array( 'station_id'=>$station_id, 'feature_id'=>$id );
			if ( $op !== 'delete' ) $params['amount'] = $amount;
			$stmt->execute( $params );
		}
	}
}

function swg_auth_write_extract( $connection, $station_id, $entitlement_entitled, $user_id, $access ) {
	$account_extract_subscription_id = 1;
	$account_extract_plan_id = 1;
	$account_extract_plan_desc = 'Base';
	$account_extract_status = 1;
	$account_extract_status_desc = 'Active';
	$account_extract_close_date = '';

	if ( $user_id > 0 ) {
		$subscription_state = sanitize_text_field( swg_auth_game_setting( $user_id, 'swg-auth-subscription-state', $access ) );
		if ( $subscription_state === 'freetrial' ) {
			$account_extract_subscription_id = 2;
			$account_extract_plan_id = 2;
			$account_extract_plan_desc = 'Free Trial';
		} elseif ( $subscription_state === 'freetrial2' ) {
			$account_extract_subscription_id = 3;
			$account_extract_plan_id = 3;
			$account_extract_plan_desc = 'Free Trial 2';
		}

		$subscription_id_override = get_user_meta( $user_id, 'swg-auth-account-extract-subscription-id', true );
		$plan_id_override = get_user_meta( $user_id, 'swg-auth-account-extract-plan-id', true );
		if ( $access && $subscription_id_override !== '' ) $account_extract_subscription_id = absint( $subscription_id_override );
		if ( $access && $plan_id_override !== '' ) $account_extract_plan_id = absint( $plan_id_override );
		$plan_desc_override = sanitize_text_field( get_user_meta( $user_id, 'swg-auth-account-extract-plan-desc', true ) );
		$status_override = get_user_meta( $user_id, 'swg-auth-account-extract-status', true );
		$status_desc_override = sanitize_text_field( get_user_meta( $user_id, 'swg-auth-account-extract-status-desc', true ) );
		$account_extract_close_date = swg_auth_subscription_close_date( $user_id );
		if ( $access && $plan_desc_override !== '' ) $account_extract_plan_desc = $plan_desc_override;
		if ( $status_override !== '' ) $account_extract_status = absint( $status_override );
		if ( $status_desc_override !== '' ) $account_extract_status_desc = $status_desc_override;
	}

	$connection->prepare( 'INSERT INTO account_extract
		(user_id, subscription_id, plan_id, plan_desc, status, status_desc, close_date, total_entitled_time)
		VALUES (?, ?, ?, ?, ?, ?, ?, ?)
		ON CONFLICT (user_id) DO UPDATE SET
			subscription_id = EXCLUDED.subscription_id, plan_id = EXCLUDED.plan_id,
			plan_desc = EXCLUDED.plan_desc, status = EXCLUDED.status,
			status_desc = EXCLUDED.status_desc, close_date = EXCLUDED.close_date,
			total_entitled_time = EXCLUDED.total_entitled_time' )->execute( array(
		swg_auth_pg_extract_id( $connection, $station_id ), $account_extract_subscription_id, $account_extract_plan_id,
		$account_extract_plan_desc, $account_extract_status, $account_extract_status_desc,
		$account_extract_close_date === '' ? null : $account_extract_close_date,
		min( 2147483647, max( 0, (int) $entitlement_entitled ) )
	) );
}

/**
 * Read native SWG-Source account data for a Station ID.
 *
 * @param int $station_id SWG Station ID.
 * @param bool $characters_only Skip unrelated profile data for support tickets.
 * @return array
 */
function swg_auth_get_native_account_data( $station_id, $characters_only = false ) {
	$data = array(
		'players' => array(),
		'account_extract' => array(),
		'completed_tutorial' => '',
		'reward_events' => array(),
		'reward_items' => array(),
		'characters' => array(),
		'characters_loaded' => false,
		'extra_slots_loaded' => false,
		'extra_slots' => array(),
		'account_map' => array(),
		'feature_transactions' => array(),
	);

	$station_id = absint( $station_id );
	if ( $station_id < 1 || $station_id > 4294967295 || ! swg_auth_has_pgsql() ) {
		return $data;
	}

	$connection = swg_auth_pg_connect();
	if ( ! $connection ) {
		return $data;
	}

	$query_specs = array(
		'players' => array(
			'SELECT character_full_name, last_login_time, create_time FROM players WHERE station_id = :station_id ORDER BY character_full_name',
			'fetch_all' => true,
		),
		'account_extract' => array(
			'SELECT * FROM ACCOUNT_EXTRACT WHERE USER_ID = :station_id',
			'fetch_all' => false,
		),
		'completed_tutorial' => array(
			'SELECT COMPLETED_TUTORIAL FROM ACCOUNT_INFO WHERE STATION_ID = :station_id',
			'fetch_all' => false,
		),
		'reward_events' => array(
			'SELECT EVENT_ID, DATE_CONSUMED, CLUSTER_ID, CHARACTER_ID FROM ACCOUNT_REWARD_EVENTS WHERE STATION_ID = :station_id ORDER BY DATE_CONSUMED',
			'fetch_all' => true,
		),
		'reward_items' => array(
			'SELECT ITEM_ID, DATE_CLAIMED, CLUSTER_ID, CHARACTER_ID FROM ACCOUNT_REWARD_ITEMS WHERE STATION_ID = :station_id ORDER BY DATE_CLAIMED',
			'fetch_all' => true,
		),
		'characters' => array(
			'SELECT CHARACTER_NAME, CLUSTER_ID, OBJECT_ID, CHARACTER_TYPE, TEMPLATE_ID, ENABLED FROM SWG_CHARACTERS WHERE STATION_ID = :station_id ORDER BY CHARACTER_NAME',
			'fetch_all' => true,
		),
		'extra_slots' => array(
			'SELECT CLUSTER_ID, CHARACTER_TYPE_ID, NUM_EXTRA_SLOTS FROM EXTRA_CHARACTER_SLOTS WHERE STATION_ID = :station_id ORDER BY CLUSTER_ID, CHARACTER_TYPE_ID',
			'fetch_all' => true,
		),
		'account_map' => array(
			'SELECT PARENT_ID, CHILD_ID FROM ACCOUNT_MAP WHERE PARENT_ID = :station_id OR CHILD_ID = :child_id',
			'fetch_all' => true,
		),
		'feature_transactions' => array(
			'SELECT CLUSTER_ID, CHARACTER_ID, ITEM_ID, DATE_UPDATED, COUNT FROM FEATURE_ID_TRANSACTIONS WHERE STATION_ID = :station_id ORDER BY DATE_UPDATED',
			'fetch_all' => true,
		),
	);

	foreach ( $query_specs as $key => $spec ) {
		if ( $characters_only && $key !== 'characters' ) continue;
		try {
			$statement = $connection->prepare( $spec[0] );
			$params = array( 'station_id' => $key === 'account_extract'
				? swg_auth_pg_extract_id( $connection, $station_id ) : swg_auth_pg_station( $station_id ) );
			if ( $key === 'account_map' ) $params['child_id'] = $params['station_id'];
			if ( ! $statement->execute( $params ) ) continue;
			if ( $spec['fetch_all'] ) {
				$data[$key] = $statement->fetchAll();
				if ( in_array( $key, array( 'characters', 'extra_slots' ), true ) ) $data[$key . '_loaded'] = is_array( $data[$key] );
			} elseif ( $row = $statement->fetch() ) {
				$data[$key] = $key === 'completed_tutorial' ? $row['COMPLETED_TUTORIAL'] : $row;
			}
		} catch ( PDOException $e ) {
			error_log( 'SWG Auth PostgreSQL read failed for ' . $key . '. SQLSTATE ' . $e->getCode() );
		}
	}
	return $data;
}
