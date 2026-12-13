<?php
/**
 * OCI-backed SWG account feature storage.
 *
 * @package SWG_Auth
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create the plugin account tables when they do not exist.
 *
 * @param resource $connection OCI connection.
 * @return bool
 */
function swg_auth_ensure_account_tables( $connection ) {
	$check = oci_parse(
		$connection,
		"SELECT TABLE_NAME FROM USER_TABLES WHERE TABLE_NAME IN ('SWG_AUTH_ACCOUNT_FEATURES', 'SWG_AUTH_ACCOUNT_FEATURE_IDS')"
	);

	if ( ! $check || ! oci_execute( $check ) ) {
		return false;
	}

	$existing = array();
	while ( $row = oci_fetch_array( $check, OCI_ASSOC + OCI_RETURN_NULLS ) ) {
		$existing[] = $row['TABLE_NAME'];
	}
	oci_free_statement( $check );

	$account_sql = "
		CREATE TABLE SWG_AUTH_ACCOUNT_FEATURES (
			STATION_ID NUMBER PRIMARY KEY,
			SUBSCRIPTION_STATE VARCHAR2(32),
			JTL NUMBER(1),
			EP3 NUMBER(1),
			TOW NUMBER(1),
			CU NUMBER(1),
			NGE NUMBER(1),
			COA NUMBER(1),
			CAN_SKIP_TUTORIAL NUMBER(1),
			TRACK NUMBER,
			BUDDY_POINTS NUMBER,
			ENTITLEMENT_OVERRIDE NUMBER,
			ENTITLEMENT_ENTITLED NUMBER,
			ENTITLEMENT_TOTAL_SINCE_LOGIN NUMBER,
			ENTITLEMENT_ENTITLED_SINCE_LOGIN NUMBER,
			ADMIN_LEVEL NUMBER,
			VETERAN_REWARD_MILESTONES NUMBER,
			VETERAN_CLAIMED VARCHAR2(4000),
			UPDATED_AT DATE DEFAULT SYSDATE
		)";

	$feature_sql = "
		CREATE TABLE SWG_AUTH_ACCOUNT_FEATURE_IDS (
			STATION_ID NUMBER,
			FEATURE_ID NUMBER,
			AMOUNT NUMBER,
			CONSTRAINT SWG_AUTH_ACCOUNT_FEATURE_IDS_PK PRIMARY KEY (STATION_ID, FEATURE_ID)
		)";

	$statements = array();
	if ( ! in_array( 'SWG_AUTH_ACCOUNT_FEATURES', $existing, true ) ) {
		$statements[] = $account_sql;
	}
	if ( ! in_array( 'SWG_AUTH_ACCOUNT_FEATURE_IDS', $existing, true ) ) {
		$statements[] = $feature_sql;
	}
	foreach ( $statements as $sql ) {
		$statement = oci_parse( $connection, $sql );
		if ( ! $statement || ! oci_execute( $statement ) ) {
			$error = oci_error( $statement ?: $connection );
			error_log( 'SWG Auth OCI table setup error: ' . ( $error['message'] ?? 'unknown' ) );
			return false;
		}
		oci_free_statement( $statement );
	}

	oci_commit( $connection );

	$grant = oci_parse( $connection, 'GRANT SELECT ON SWG_AUTH_ACCOUNT_FEATURES TO PUBLIC' );
	if ( $grant ) {
		oci_execute( $grant );
		oci_free_statement( $grant );
	}
	$grant = oci_parse( $connection, 'GRANT SELECT ON SWG_AUTH_ACCOUNT_FEATURE_IDS TO PUBLIC' );
	if ( $grant ) {
		oci_execute( $grant );
		oci_free_statement( $grant );
	}

	return true;
}

/**
 * Sync one WordPress account and all account-feature settings to Oracle.
 *
 * @param int $user_id WordPress user ID.
 * @param int $station_id SWG Station ID.
 * @return bool
 */
function swg_auth_sync_account_features_to_oci( $user_id, $station_id ) {
	if ( ! swg_auth_has_oci8() ) {
		return false;
	}

	$user_id = absint( $user_id );
	$station_id = absint( $station_id );
	if ( $user_id < 1 || $station_id < 1 ) {
		return false;
	}

	$user = get_userdata( $user_id );
	if ( ! $user ) {
		return false;
	}

	$connection = swg_auth_oci_connect();
	if ( ! $connection ) {
		return false;
	}

	if ( ! swg_auth_ensure_account_tables( $connection ) ) {
		oci_close( $connection );
		return false;
	}

	$subscription_state = sanitize_text_field( get_user_meta( $user_id, 'swg-auth-subscription-state', true ) );
	if ( ! in_array( $subscription_state, array( 'base', 'freetrial', 'freetrial2' ), true ) ) {
		$subscription_state = 'base';
	}

	$meta_flag = static function ( $key ) use ( $user_id ) {
		$value = get_user_meta( $user_id, $key, true );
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
	$veteran_milestones = min( 40, absint( get_user_meta( $user_id, 'swg-auth-veteran-milestones', true ) ) );
	$veteran_claimed = substr( sanitize_textarea_field( get_user_meta( $user_id, 'swg-auth-veteran-claimed', true ) ), 0, 4000 );
	$admin_level = user_can( $user, 'administrator' ) ? 50 : min( 50, absint( get_user_meta( $user_id, 'swg-auth-admin-level', true ) ) );

	$account_sql = "
		MERGE INTO SWG_AUTH_ACCOUNT_FEATURES target
		USING (SELECT :station_id STATION_ID FROM DUAL) source
		ON (target.STATION_ID = source.STATION_ID)
		WHEN MATCHED THEN UPDATE SET
			SUBSCRIPTION_STATE = :subscription_state,
			JTL = :jtl,
			EP3 = :ep3,
			TOW = :tow,
			CU = :cu,
			NGE = :nge,
			COA = :coa,
			CAN_SKIP_TUTORIAL = :can_skip_tutorial,
			TRACK = :track,
			BUDDY_POINTS = :buddy_points,
			ENTITLEMENT_OVERRIDE = :entitlement_override,
			ENTITLEMENT_ENTITLED = :entitlement_entitled,
			ENTITLEMENT_TOTAL_SINCE_LOGIN = :entitlement_total_since_login,
			ENTITLEMENT_ENTITLED_SINCE_LOGIN = :entitlement_entitled_since_login,
			ADMIN_LEVEL = :admin_level,
			VETERAN_REWARD_MILESTONES = :veteran_milestones,
			VETERAN_CLAIMED = :veteran_claimed,
			UPDATED_AT = SYSDATE
		WHEN NOT MATCHED THEN INSERT (
			STATION_ID, SUBSCRIPTION_STATE, JTL, EP3, TOW, CU, NGE, COA,
			CAN_SKIP_TUTORIAL, TRACK, BUDDY_POINTS, ENTITLEMENT_OVERRIDE,
			ENTITLEMENT_ENTITLED, ENTITLEMENT_TOTAL_SINCE_LOGIN,
			ENTITLEMENT_ENTITLED_SINCE_LOGIN, ADMIN_LEVEL,
			VETERAN_REWARD_MILESTONES, VETERAN_CLAIMED
		) VALUES (
			:station_id, :subscription_state, :jtl, :ep3, :tow, :cu, :nge, :coa,
			:can_skip_tutorial, :track, :buddy_points, :entitlement_override,
			:entitlement_entitled, :entitlement_total_since_login,
			:entitlement_entitled_since_login, :admin_level,
			:veteran_milestones, :veteran_claimed
		)";

	$statement = oci_parse( $connection, $account_sql );
	$binds = array(
		':station_id' => $station_id,
		':subscription_state' => $subscription_state,
		':jtl' => $jtl,
		':ep3' => $ep3,
		':tow' => $tow,
		':cu' => $cu,
		':nge' => $nge,
		':coa' => $coa,
		':can_skip_tutorial' => $can_skip_tutorial,
		':track' => $track,
		':buddy_points' => $buddy_points,
		':entitlement_override' => $entitlement_override,
		':entitlement_entitled' => $entitlement_entitled,
		':entitlement_total_since_login' => $entitlement_total_since_login,
		':entitlement_entitled_since_login' => $entitlement_entitled_since_login,
		':admin_level' => $admin_level,
		':veteran_milestones' => $veteran_milestones,
		':veteran_claimed' => $veteran_claimed,
	);

	foreach ( $binds as $name => &$value ) {
		if ( ! oci_bind_by_name( $statement, $name, $value ) ) {
			oci_free_statement( $statement );
			oci_close( $connection );
			return false;
		}
	}

	if ( ! oci_execute( $statement, OCI_DEFAULT ) ) {
		$error = oci_error( $statement );
		error_log( 'SWG Auth OCI account sync error: ' . ( $error['message'] ?? 'unknown' ) );
		oci_free_statement( $statement );
		oci_rollback( $connection );
		oci_close( $connection );
		return false;
	}
	oci_free_statement( $statement );

	$delete_features = oci_parse( $connection, 'DELETE FROM SWG_AUTH_ACCOUNT_FEATURE_IDS WHERE STATION_ID = :station_id' );
	oci_bind_by_name( $delete_features, ':station_id', $station_id );
	if ( ! oci_execute( $delete_features, OCI_DEFAULT ) ) {
		oci_rollback( $connection );
		oci_free_statement( $delete_features );
		oci_close( $connection );
		return false;
	}
	oci_free_statement( $delete_features );

	$feature_sql = 'INSERT INTO SWG_AUTH_ACCOUNT_FEATURE_IDS (STATION_ID, FEATURE_ID, AMOUNT) VALUES (:station_id, :feature_id, :amount)';
	$feature_ids = sanitize_textarea_field( get_user_meta( $user_id, 'swg-auth-feature-ids', true ) );
	foreach ( preg_split( '/\R/', (string) $feature_ids ) as $line ) {
		$parts = explode( ':', trim( $line ), 2 );
		if ( count( $parts ) !== 2 ) {
			continue;
		}
		$feature_id = absint( $parts[0] );
		$amount = intval( trim( $parts[1] ) );
		if ( $feature_id < 1 ) {
			continue;
		}

		$feature_statement = oci_parse( $connection, $feature_sql );
		$amount = min( 2147483647, max( -2147483648, $amount ) );
		oci_bind_by_name( $feature_statement, ':station_id', $station_id );
		oci_bind_by_name( $feature_statement, ':feature_id', $feature_id );
		oci_bind_by_name( $feature_statement, ':amount', $amount );
		oci_execute( $feature_statement, OCI_DEFAULT );
		oci_free_statement( $feature_statement );
	}

	$completed_tutorial = $can_skip_tutorial ? 'Y' : 'N';
	$tutorial_sql = "
		MERGE INTO ACCOUNT_INFO target
		USING (SELECT :station_id STATION_ID, :completed COMPLETED_TUTORIAL FROM DUAL) source
		ON (target.STATION_ID = source.STATION_ID)
		WHEN MATCHED THEN UPDATE SET COMPLETED_TUTORIAL = source.COMPLETED_TUTORIAL
		WHEN NOT MATCHED THEN INSERT (STATION_ID, COMPLETED_TUTORIAL)
		VALUES (source.STATION_ID, source.COMPLETED_TUTORIAL)";
	$tutorial = oci_parse( $connection, $tutorial_sql );
	oci_bind_by_name( $tutorial, ':station_id', $station_id );
	oci_bind_by_name( $tutorial, ':completed', $completed_tutorial );
	$tutorial_ok = oci_execute( $tutorial, OCI_DEFAULT );
	oci_free_statement( $tutorial );

	if ( ! $tutorial_ok ) {
		oci_rollback( $connection );
		oci_close( $connection );
		return false;
	}

	oci_commit( $connection );
	oci_close( $connection );
	return true;
}

/**
 * Synchronize fields supported by the pinned SWG-Source login database.
 *
 * @param int $station_id SWG Station ID.
 * @param int $entitlement_entitled Entitled seconds.
 * @param array $claimed_events Claimed reward event IDs.
 * @return bool
 */
function swg_auth_sync_native_account_tables( $station_id, $entitlement_entitled, $claimed_events, $claimed_items = array(), $user_id = 0 ) {
	if ( ! swg_auth_has_oci8() ) {
		return false;
	}

	$station_id = absint( $station_id );
	if ( $station_id < 1 ) {
		return false;
	}

	$connection = swg_auth_oci_connect();
	if ( ! $connection ) {
		return false;
	}

	$success = true;

	$account_extract_subscription_id = 1;
	$account_extract_plan_id = 1;
	$account_extract_plan_desc = 'Base';
	$account_extract_status = 1;
	$account_extract_status_desc = 'Active';
	$account_extract_close_date = '';

	if ( $user_id > 0 ) {
		$subscription_state = sanitize_text_field( get_user_meta( $user_id, 'swg-auth-subscription-state', true ) );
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
		if ( $subscription_id_override !== '' ) $account_extract_subscription_id = absint( $subscription_id_override );
		if ( $plan_id_override !== '' ) $account_extract_plan_id = absint( $plan_id_override );
		$plan_desc_override = sanitize_text_field( get_user_meta( $user_id, 'swg-auth-account-extract-plan-desc', true ) );
		$status_override = get_user_meta( $user_id, 'swg-auth-account-extract-status', true );
		$status_desc_override = sanitize_text_field( get_user_meta( $user_id, 'swg-auth-account-extract-status-desc', true ) );
		$close_date_override = sanitize_text_field( get_user_meta( $user_id, 'swg-auth-account-extract-close-date', true ) );
		if ( $plan_desc_override !== '' ) $account_extract_plan_desc = $plan_desc_override;
		if ( $status_override !== '' ) $account_extract_status = absint( $status_override );
		if ( $status_desc_override !== '' ) $account_extract_status_desc = $status_desc_override;
		if ( $close_date_override !== '' && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $close_date_override ) ) {
			$account_extract_close_date = $close_date_override;
		}
	}

	$account_extract_sql = "
		MERGE INTO ACCOUNT_EXTRACT target
		USING (
			SELECT :station_id USER_ID,
			       :subscription_id SUBSCRIPTION_ID,
			       :plan_id PLAN_ID,
			       :plan_desc PLAN_DESC,
			       :status STATUS,
			       :status_desc STATUS_DESC,
			       CASE WHEN :close_date = '' THEN NULL ELSE TO_DATE(:close_date, 'YYYY-MM-DD') END CLOSE_DATE,
			       :entitled TOTAL_ENTITLED_TIME
			FROM DUAL
		) source
		ON (target.USER_ID = source.USER_ID)
		WHEN MATCHED THEN UPDATE SET
			SUBSCRIPTION_ID = source.SUBSCRIPTION_ID,
			PLAN_ID = source.PLAN_ID,
			PLAN_DESC = source.PLAN_DESC,
			STATUS = source.STATUS,
			STATUS_DESC = source.STATUS_DESC,
			CLOSE_DATE = source.CLOSE_DATE,
			TOTAL_ENTITLED_TIME = source.TOTAL_ENTITLED_TIME
		WHEN NOT MATCHED THEN INSERT (
			USER_ID, SUBSCRIPTION_ID, PLAN_ID, PLAN_DESC, STATUS,
			STATUS_DESC, CLOSE_DATE, TOTAL_ENTITLED_TIME
		) VALUES (
			source.USER_ID, source.SUBSCRIPTION_ID, source.PLAN_ID,
			source.PLAN_DESC, source.STATUS, source.STATUS_DESC,
			source.CLOSE_DATE, source.TOTAL_ENTITLED_TIME)";
	$statement = oci_parse( $connection, $account_extract_sql );
	if ( $statement ) {
		oci_bind_by_name( $statement, ':station_id', $station_id );
		oci_bind_by_name( $statement, ':subscription_id', $account_extract_subscription_id );
		oci_bind_by_name( $statement, ':plan_id', $account_extract_plan_id );
		oci_bind_by_name( $statement, ':plan_desc', $account_extract_plan_desc );
		oci_bind_by_name( $statement, ':status', $account_extract_status );
		oci_bind_by_name( $statement, ':status_desc', $account_extract_status_desc );
		oci_bind_by_name( $statement, ':close_date', $account_extract_close_date );
		oci_bind_by_name( $statement, ':entitled', $entitlement_entitled );
		if ( ! oci_execute( $statement, OCI_DEFAULT ) ) {
			$success = false;
		}
		oci_free_statement( $statement );
	} else {
		$success = false;
	}

	$event_sql = "
		MERGE INTO ACCOUNT_REWARD_EVENTS target
		USING (
			SELECT :station_id STATION_ID,
			       :event_id EVENT_ID,
			       0 CLUSTER_ID,
			       0 CHARACTER_ID
			FROM DUAL
		) source
		ON (target.STATION_ID = source.STATION_ID AND target.EVENT_ID = source.EVENT_ID)
		WHEN NOT MATCHED THEN INSERT (STATION_ID, EVENT_ID, DATE_CONSUMED, CLUSTER_ID, CHARACTER_ID)
		VALUES (source.STATION_ID, source.EVENT_ID, SYSDATE, source.CLUSTER_ID, source.CHARACTER_ID)";

	foreach ( $claimed_events as $event_id ) {
		$event_id = substr( sanitize_text_field( $event_id ), 0, 255 );
		if ( $event_id === '' ) {
			continue;
		}
		$statement = oci_parse( $connection, $event_sql );
		if ( ! $statement ) {
			$success = false;
			continue;
		}
		oci_bind_by_name( $statement, ':station_id', $station_id );
		oci_bind_by_name( $statement, ':event_id', $event_id );
		if ( ! oci_execute( $statement, OCI_DEFAULT ) ) {
			$success = false;
		}
		oci_free_statement( $statement );
	}

	$item_sql = "
		MERGE INTO ACCOUNT_REWARD_ITEMS target
		USING (
			SELECT :station_id STATION_ID,
			       :item_id ITEM_ID,
			       0 CLUSTER_ID,
			       0 CHARACTER_ID
			FROM DUAL
		) source
		ON (target.STATION_ID = source.STATION_ID AND target.ITEM_ID = source.ITEM_ID)
		WHEN NOT MATCHED THEN INSERT (STATION_ID, ITEM_ID, DATE_CLAIMED, CLUSTER_ID, CHARACTER_ID)
		VALUES (source.STATION_ID, source.ITEM_ID, SYSDATE, source.CLUSTER_ID, source.CHARACTER_ID)";

	foreach ( $claimed_items as $item_id ) {
		$item_id = substr( sanitize_text_field( $item_id ), 0, 255 );
		if ( $item_id === '' ) {
			continue;
		}
		$statement = oci_parse( $connection, $item_sql );
		if ( ! $statement ) {
			$success = false;
			continue;
		}
		oci_bind_by_name( $statement, ':station_id', $station_id );
		oci_bind_by_name( $statement, ':item_id', $item_id );
		if ( ! oci_execute( $statement, OCI_DEFAULT ) ) {
			$success = false;
		}
		oci_free_statement( $statement );
	}

	if ( $success ) {
		oci_commit( $connection );
	} else {
		oci_rollback( $connection );
	}
	oci_close( $connection );
	return $success;
}

/**
 * Read native SWG-Source account data for a Station ID.
 *
 * @param int $station_id SWG Station ID.
 * @return array
 */
function swg_auth_get_native_account_data( $station_id ) {
	$data = array(
		'account_extract' => array(),
		'completed_tutorial' => '',
		'reward_events' => array(),
		'reward_items' => array(),
		'characters' => array(),
		'extra_slots' => array(),
		'account_map' => array(),
		'feature_transactions' => array(),
	);

	$station_id = absint( $station_id );
	if ( $station_id < 1 || ! swg_auth_has_oci8() ) {
		return $data;
	}

	$connection = swg_auth_oci_connect();
	if ( ! $connection ) {
		return $data;
	}

	$query_specs = array(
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
			'SELECT PARENT_ID, CHILD_ID FROM ACCOUNT_MAP WHERE PARENT_ID = :station_id OR CHILD_ID = :station_id',
			'fetch_all' => true,
		),
		'feature_transactions' => array(
			'SELECT CLUSTER_ID, CHARACTER_ID, ITEM_ID, DATE_UPDATED, COUNT FROM FEATURE_ID_TRANSACTIONS WHERE STATION_ID = :station_id ORDER BY DATE_UPDATED',
			'fetch_all' => true,
		),
	);

	foreach ( $query_specs as $key => $spec ) {
		$statement = oci_parse( $connection, $spec[0] );
		if ( ! $statement ) {
			continue;
		}
		oci_bind_by_name( $statement, ':station_id', $station_id );
		if ( ! oci_execute( $statement ) ) {
			oci_free_statement( $statement );
			continue;
		}

		if ( $spec['fetch_all'] ) {
			$rows = array();
			while ( $row = oci_fetch_array( $statement, OCI_ASSOC + OCI_RETURN_NULLS ) ) {
				$rows[] = $row;
			}
			$data[ $key ] = $rows;
		} else {
			$row = oci_fetch_array( $statement, OCI_ASSOC + OCI_RETURN_NULLS );
			if ( $row ) {
				if ( $key === 'completed_tutorial' ) {
					$data[ $key ] = $row['COMPLETED_TUTORIAL'];
				} else {
					$data[ $key ] = $row;
				}
			}
		}
		oci_free_statement( $statement );
	}

	oci_close( $connection );
	return $data;
}
