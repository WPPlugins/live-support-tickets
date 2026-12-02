<?php
/**
 * Personal inbox position and organization for support representatives.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

final class VWS_Conversation_Attention {
	private const BASELINE = 'vws_attention_baseline';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vws_attention';
	}

	public static function baseline() {
		return get_option( self::BASELINE, false );
	}

	public static function prepare() {
		if ( false !== self::baseline() ) {
			return;
		}
		global $wpdb;
		$table = self::table();
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( "CREATE TABLE $table (
			contact_id bigint unsigned NOT NULL,
			ticket_id bigint unsigned NOT NULL,
			seen_id bigint unsigned NOT NULL DEFAULT 0,
			marked tinyint unsigned NOT NULL DEFAULT 0,
			pinned tinyint unsigned NOT NULL DEFAULT 0,
			snoozed_until bigint unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (contact_id,ticket_id),
			KEY ticket_id (ticket_id)
		) ENGINE=InnoDB $charset;" );
		// Verify the two columns explicitly before considering the additive migration complete.
		$key = $wpdb->get_results( $wpdb->prepare( "SHOW INDEX FROM %i WHERE Key_name='PRIMARY'", $table ) );
		usort( $key, static fn( $left, $right ) => (int) $left->Seq_in_index <=> (int) $right->Seq_in_index );
		if ( array( 'contact_id', 'ticket_id' ) === wp_list_pluck( $key, 'Column_name' ) ) {
			$last = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', $wpdb->prefix . 'vws_messages' ) );
			if ( ! $wpdb->last_error ) {
				add_option( self::BASELINE, (string) (int) $last, '', false );
			}
		}
	}

	public static function eligible( $contact, $ticket, $options ) {
		return false !== self::baseline() && ! empty( $contact->confirmed ) && $ticket
			&& VWliveSupport::contactAccessAllowed( $contact, $options );
	}

	/** First unread incoming item and personal preferences for an already authorized view. */
	public static function summary( $ticket, $contact ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ticket_id=%d AND contact_id=%d', self::table(), $ticket, $contact ), ARRAY_A );
		$seen = (int) ( $row['seen_id'] ?? self::baseline() );
		$messages = $wpdb->prefix . 'vws_messages';
		$unread = (int) $wpdb->get_var( $wpdb->prepare(
			'SELECT MIN(id) FROM %i WHERE tid=%d AND cid>0 AND cid<>%d AND status=0 AND id>%d',
			$messages, $ticket, $contact, $seen
		) );
		if ( ! $unread && ! empty( $row['marked'] ) ) {
			$unread = (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT MAX(id) FROM %i WHERE tid=%d AND cid>0 AND cid<>%d AND status=0',
				$messages, $ticket, $contact
			) );
		}
		return array(
			'unreadFromId' => $unread,
			'marked'       => ! empty( $row['marked'] ),
			'pinned'       => ! empty( $row['pinned'] ),
			'snoozedUntil' => (int) ( $row['snoozed_until'] ?? 0 ),
		);
	}

	public static function remove( $ticket, $contact = 0 ) {
		global $wpdb;
		if ( false === self::baseline() ) {
			return;
		}
		$where = array( 'ticket_id' => $ticket );
		if ( $contact ) {
			$where['contact_id'] = $contact;
		}
		$wpdb->delete( self::table(), $where );
	}

	public static function update( WP_REST_Request $request ) {
		global $wpdb;
		$params = $request->get_body_params();
		$cid = VWS_Read_Receipts::id( $params['contact_id'] ?? null );
		$tid = VWS_Read_Receipts::id( $params['ticket_id'] ?? null );
		$pin = $params['pin'] ?? '';
		$rep = $params['rep'] ?? '';
		$action = $params['operation'] ?? '';
		$actions = array( 'seen', 'unread', 'pin', 'unpin', 'snooze', 'unsnooze' );
		if ( ! $cid || ! $tid || ! in_array( $action, $actions, true )
			|| ! is_string( $pin ) || ! is_string( $rep ) || strlen( $pin ) > 128 || strlen( $rep ) > 128 ) {
			return new WP_Error( 'vws_attention_request', __( 'Invalid conversation preference.', 'live-support-tickets' ), array( 'status' => 400 ) );
		}
		$contact = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $wpdb->prefix . 'vws_contacts', $cid ) );
		$ticket = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $wpdb->prefix . 'vws_tickets', $tid ) );
		$member = $wpdb->get_row( $wpdb->prepare( 'SELECT pin,rep FROM %i WHERE tid=%d AND cid=%d LIMIT 1', $wpdb->prefix . 'vws_ticket_contacts', $tid, $cid ) );
		$proof = '' !== $rep
			? ( $contact && ! empty( $contact->pin ) && hash_equals( (string) $contact->pin, $rep ) && VWliveSupport::isRepresentative( $contact, $ticket ) )
			: ( $member && '' !== $pin && hash_equals( (string) $member->pin, $pin ) );
		if ( ! $proof || ! self::eligible( $contact, $ticket, VWliveSupport::getOptions() ) ) {
			return new WP_Error( 'vws_attention_denied', __( 'Conversation preference access denied.', 'live-support-tickets' ), array( 'status' => 403 ) );
		}
		$table = self::table();
		$seen  = (int) self::baseline();
		if ( 'seen' === $action ) {
			$ids = $params['messages'] ?? null;
			if ( ! is_array( $ids ) || ! $ids || count( $ids ) > 100 ) {
				return new WP_Error( 'vws_attention_messages', __( 'Invalid read receipt request.', 'live-support-tickets' ), array( 'status' => 400 ) );
			}
			$ids = array_values( array_map( array( VWS_Read_Receipts::class, 'id' ), $ids ) );
			if ( in_array( 0, $ids, true ) ) {
				return new WP_Error( 'vws_attention_messages', __( 'Invalid read receipt request.', 'live-support-tickets' ), array( 'status' => 400 ) );
			}
			$slots = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Each validated ID supplies one generated placeholder.
			$last = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM %i WHERE tid=%d AND cid>0 AND cid<>%d AND status=0 AND id IN ($slots)", array_merge( array( $wpdb->prefix . 'vws_messages', $tid, $cid ), $ids ) ) );
			if ( ! $last ) {
				return rest_ensure_response( array( 'ok' => true ) );
			}
			$seen = max( $seen, $last );
			$sql = $wpdb->prepare( 'INSERT INTO %i (contact_id,ticket_id,seen_id) VALUES (%d,%d,%d) ON DUPLICATE KEY UPDATE seen_id=GREATEST(seen_id,VALUES(seen_id)),marked=0', $table, $cid, $tid, $seen );
		} else {
			$change = array(
				'unread'   => array( 'marked', 1 ),
				'pin'      => array( 'pinned', 1 ),
				'unpin'    => array( 'pinned', 0 ),
				'snooze'   => array( 'snoozed_until', time() + HOUR_IN_SECONDS ),
				'unsnooze' => array( 'snoozed_until', 0 ),
			);
			list( $column, $value ) = $change[ $action ];
			$sql = $wpdb->prepare( 'INSERT INTO %i (contact_id,ticket_id,seen_id,%i) VALUES (%d,%d,%d,%d) ON DUPLICATE KEY UPDATE %i=%d', $table, $column, $cid, $tid, $seen, $value, $column, $value );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Both branches prepare all values and identifiers.
		if ( false === $wpdb->query( $sql ) ) {
			return new WP_Error( 'vws_attention_unavailable', __( 'Could not save conversation preferences.', 'live-support-tickets' ), array( 'status' => 503 ) );
		}
		return rest_ensure_response( array( 'ok' => true, 'attention' => self::summary( $tid, $cid ) ) );
	}
}
