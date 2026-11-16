<?php
/**
 * Site-scoped billing records, revisions and serialization locks.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;


/** Billing integration implementation. */
class VWS_Billing_Store {

	/**
	 * Table.
	 *
	 * @param mixed $kind Kind.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function table( $kind ) {

		global $wpdb;

		if ( ! in_array( $kind, array( 'records', 'events', 'mappings', 'jobs', 'links', 'audit', 'grants' ), true ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Invalid billing table.', 'live-support-tickets' ) );
		}

		return $wpdb->prefix . 'vws_billing_' . $kind;
	}

	/**
	 * Install.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function install() {

		if ( get_option( 'vws_billing_schema' ) === '3' ) {

			return;
		}

		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();

		foreach ( array( 'records', 'events', 'mappings', 'jobs', 'links', 'audit', 'grants' ) as $kind ) {

			$table = self::table( $kind );

			dbDelta(
				"CREATE TABLE $table (
    id bigint unsigned NOT NULL AUTO_INCREMENT,
    scope varchar(64) NOT NULL,
    object_key varchar(350) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    state varchar(32) NOT NULL DEFAULT '',
    payload longtext NOT NULL,
    revision bigint unsigned NOT NULL DEFAULT 1,
    updated bigint NOT NULL,
    occurred bigint NOT NULL DEFAULT 0,
    PRIMARY KEY  (id),
    UNIQUE KEY scoped_key (scope,object_key),
    KEY scope_state (scope,state),
    KEY scope_recent (scope,state,occurred)
   ) $charset;"
			);

		}

		foreach ( array( 'records', 'events', 'mappings', 'jobs', 'links', 'audit', 'grants' ) as $kind ) {
			$table = self::table( $kind );
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return; }
		}
		update_option( 'vws_billing_schema', '3', false );
	}

	/**
	 * Get.
	 *
	 * @param mixed $kind Kind.
	 * @param mixed $scope Scope.
	 * @param mixed $key Key.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function get( $kind, $scope, $key ) {

		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE scope=%s AND object_key=%s', self::table( $kind ), $scope, $key ), ARRAY_A );

		if ( $row ) {

			$row['data'] = json_decode( $row['payload'], true ) ?? array();

			unset( $row['payload'] );
		}

		return $row;
	}

	/**
	 * Rows.
	 *
	 * @param mixed $kind Kind.
	 * @param mixed $scope Scope.
	 * @param mixed $state State.
	 * @param mixed $limit Limit.
	 * @param mixed $offset Offset.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function rows( $kind, $scope, $state = '', $limit = 100, $offset = 0 ) {

		global $wpdb;

		$order  = 'records' === $kind ? 'occurred' : 'id';
		$limit  = min( 1001, max( 1, (int) $limit ) );
		$offset = max( 0, (int) $offset );
		$rows   = $state ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE scope=%s AND state=%s ORDER BY %i DESC,id DESC LIMIT %d OFFSET %d', self::table( $kind ), $scope, $state, $order, $limit, $offset ), ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE scope=%s ORDER BY %i DESC,id DESC LIMIT %d OFFSET %d', self::table( $kind ), $scope, $order, $limit, $offset ), ARRAY_A );

		foreach ( $rows as &$row ) {

			$row['data'] = json_decode( $row['payload'], true ) ?? array();

			unset( $row['payload'] );
		}

		return $rows;
	}

	/**
	 * Read one bounded catalog list in the selected provider namespace.
	 *
	 * @param string $scope Billing namespace.
	 * @param string $kind Prices or mappings.
	 * @param int    $page Requested page.
	 * @param string $search Literal search text.
	 * @return array
	 * @throws VWS_Billing_Error For an unsupported catalog.
	 */
	public static function catalog_page( $scope, $kind, $page, $search = '' ) {
		if ( ! in_array( $kind, array( 'prices', 'mappings' ), true ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Unsupported billing catalog.', 'live-support-tickets' ) );
		}
		global $wpdb;
		$table = self::table( 'prices' === $kind ? 'records' : 'mappings' );
		$where = 'item.scope=%s';
		$args  = array( $table, $scope );
		if ( 'prices' === $kind ) {
			$where .= " AND item.state='prices'";
		}
		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			if ( 'prices' === $kind ) {
				$where .= " AND (LOWER(CONCAT_WS(' ',item.object_key,JSON_UNQUOTE(JSON_EXTRACT(item.payload,'$.nickname')),JSON_UNQUOTE(JSON_EXTRACT(item.payload,'$.currency')),JSON_UNQUOTE(JSON_EXTRACT(item.payload,'$.product')))) LIKE LOWER(%s) OR EXISTS (SELECT 1 FROM %i AS product WHERE product.scope=%s AND product.state='products' AND BINARY product.object_key=BINARY CONCAT('products:',JSON_UNQUOTE(JSON_EXTRACT(item.payload,'$.product'))) AND LOWER(JSON_UNQUOTE(JSON_EXTRACT(product.payload,'$.name'))) LIKE LOWER(%s)))";
				$args   = array_merge( $args, array( $like, self::table( 'records' ), $scope, $like ) );
			} else {
				$where .= " AND (LOWER(CONCAT_WS(' ',item.object_key,item.payload)) LIKE LOWER(%s) OR EXISTS (SELECT 1 FROM %i AS pricing LEFT JOIN %i AS product ON product.scope=pricing.scope AND product.state='products' AND BINARY product.object_key=BINARY CONCAT('products:',JSON_UNQUOTE(JSON_EXTRACT(pricing.payload,'$.product'))) WHERE pricing.scope=%s AND pricing.state='prices' AND BINARY pricing.object_key=BINARY CONCAT('prices:',item.object_key) AND (LOWER(JSON_UNQUOTE(JSON_EXTRACT(pricing.payload,'$.nickname'))) LIKE LOWER(%s) OR LOWER(JSON_UNQUOTE(JSON_EXTRACT(product.payload,'$.name'))) LIKE LOWER(%s)))";
				$args = array_merge( $args, array( $like, self::table( 'records' ), self::table( 'records' ), $scope, $like, $like ) );
				$matches = VWS_Billing::matching_plan_ids( $search );
				foreach ( array( 'plan', 'org_plan' ) as $key ) {
					if ( ! $matches[ $key ] ) { continue; }
					$holders = implode( ',', array_fill( 0, count( $matches[ $key ] ), '%d' ) );
					$where .= " OR CAST(JSON_UNQUOTE(JSON_EXTRACT(item.payload,'$.{$key}')) AS UNSIGNED) IN ($holders)";
					$args = array_merge( $args, $matches[ $key ] );
				}
				$where .= ')';
			}
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed allowlisted fragments; every value and identifier is prepared once in argument order.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i AS item WHERE $where", $args ) );
		if ( $wpdb->last_error ) {
			throw new VWS_Billing_Error( esc_html__( 'Billing storage is unavailable.', 'live-support-tickets' ) );
		}
		$pages = max( 1, (int) ceil( $total / 10 ) );
		$page  = max( 1, min( $pages, (int) $page ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Same fixed scoped criteria as count; bounded limit and prepared offset.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT item.* FROM %i AS item WHERE $where ORDER BY item.id DESC LIMIT 10 OFFSET %d", array_merge( $args, array( ( $page - 1 ) * 10 ) ) ), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error ) {
			throw new VWS_Billing_Error( esc_html__( 'Billing storage is unavailable.', 'live-support-tickets' ) );
		}
		foreach ( $rows as &$row ) {
			$row['data'] = json_decode( $row['payload'], true ) ?? array();
			unset( $row['payload'] );
		}
		return array(
			'rows'  => $rows,
			'total' => $total,
			'pages' => $pages,
			'page'  => $page,
		);
	}

	/**
	 * Insert or replace a JSON record with optional revision compare-and-swap.
	 *
	 * @param mixed $kind Kind.
	 * @param mixed $scope Scope.
	 * @param mixed $key Key.
	 * @param mixed $state State.
	 * @param mixed $data Data.
	 * @param mixed $expected Expected.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function put( $kind, $scope, $key, $state, $data, $expected = null ) {

		global $wpdb;

		$occurred = (int) ( $data['created'] ?? 0 );
		$payload  = wp_json_encode( $data, JSON_UNESCAPED_SLASHES );

		if ( false === $payload || strlen( $payload ) > 1048576 ) {

			throw new VWS_Billing_Error( esc_html__( 'Billing record too large.', 'live-support-tickets' ) );
		}

		if ( null !== $expected ) {

			if ( 0 === $expected ) {

				$ok = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (scope,object_key,state,payload,updated,occurred) VALUES (%s,%s,%s,%s,%d,%d)', self::table( $kind ), $scope, $key, $state, $payload, time(), $occurred ) );

			} else {

				$ok = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET state=%s,payload=%s,updated=%d,occurred=%d,revision=revision+1 WHERE scope=%s AND object_key=%s AND revision=%d', self::table( $kind ), $state, $payload, time(), $occurred, $scope, $key, $expected ) );

			}

			if ( 1 !== $ok ) {

				throw new VWS_Billing_Error( esc_html__( 'The billing record changed. Reload and review again.', 'live-support-tickets' ) );
			}
		} else {

			$ok = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (scope,object_key,state,payload,updated,occurred) VALUES (%s,%s,%s,%s,%d,%d) ON DUPLICATE KEY UPDATE state=VALUES(state),payload=VALUES(payload),updated=VALUES(updated),occurred=VALUES(occurred),revision=revision+1', self::table( $kind ), $scope, $key, $state, $payload, time(), $occurred ) );

			if ( false === $ok ) {

				throw new VWS_Billing_Error( esc_html__( 'Billing storage is unavailable.', 'live-support-tickets' ) );
			}
		}

		return self::get( $kind, $scope, $key );
	}

	/**
	 * Serialize billing mutations using a site-specific database advisory lock.
	 *
	 * @param mixed $callback Callback.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function lock( $callback ) {

		global $wpdb;

		$key = 'vws_bill_' . md5( DB_NAME . self::table( 'jobs' ) );

		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $key ) ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Billing is busy. Try again.', 'live-support-tickets' ) );
		}

		try {

			return $callback();

		} finally {

			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}

	/**
	 * Audit.
	 *
	 * @param mixed $scope Scope.
	 * @param mixed $action Action.
	 * @param mixed $details Details.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function audit( $scope, $action, $details = array() ) {

		self::put(
			'audit',
			$scope,
			wp_generate_uuid4(),
			$action,
			array(
				'actor'   => get_current_user_id(),
				'time'    => time(),
				'details' => $details,
			),
			0
		);
	}
}
