<?php
/**
 * Conversation read receipts reported by the support web app.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

final class VWS_Read_Receipts {
	private const SCHEMA = 'vws_read_receipts_schema';

	public static function prepare() {
		if ( self::ready() ) {
			return;
		}
		global $wpdb;
		$table   = $wpdb->prefix . 'vws_message_reads';
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			"CREATE TABLE $table (
				ticket_id bigint unsigned NOT NULL,
				message_id bigint unsigned NOT NULL,
				reader_id bigint unsigned NOT NULL,
				PRIMARY KEY  (ticket_id,message_id,reader_id),
				KEY reader_id (reader_id)
			) ENGINE=InnoDB $charset;"
		);
		$primary = $wpdb->get_results( $wpdb->prepare( "SHOW INDEX FROM %i WHERE Key_name = 'PRIMARY'", $table ) );
		usort( $primary, static fn( $left, $right ) => (int) $left->Seq_in_index <=> (int) $right->Seq_in_index );
		if ( array( 'ticket_id', 'message_id', 'reader_id' ) === wp_list_pluck( $primary, 'Column_name' ) ) {
			update_option( self::SCHEMA, 1, false );
		}
	}

	public static function ready() {
		return 1 === (int) get_option( self::SCHEMA );
	}

	public static function visibility( $value ) {
		return in_array( $value, array( 'all', 'representatives', 'none' ), true ) ? $value : 'representatives';
	}

	/** Check current conversation membership and the same proof used to open a conversation. */
	public static function can_record( $contact, $ticket, $pin, $rep, $options ) {
		if ( ! self::ready() || 'none' === self::visibility( $options['readReceiptVisibility'] ?? '' )
			|| ! $contact || ! $ticket || empty( $contact->confirmed )
			|| ! VWliveSupport::contactAccessAllowed( $contact, $options ) ) {
			return false;
		}
		global $wpdb;
		$member_pin = $wpdb->get_var( $wpdb->prepare( 'SELECT pin FROM %i WHERE tid=%d AND cid=%d LIMIT 1', $wpdb->prefix . 'vws_ticket_contacts', $ticket->id, $contact->id ) );
		if ( null === $member_pin ) {
			return false;
		}
		if ( '' !== $rep ) {
			return ! empty( $contact->pin ) && hash_equals( (string) $contact->pin, $rep )
				&& (bool) VWliveSupport::isRepresentative( $contact, $ticket );
		}
		return '' !== $pin && hash_equals( (string) $member_pin, $pin );
	}

	public static function record( WP_REST_Request $request ) {
		// Accept credentials and IDs in the POST body only.
		$params = $request->get_body_params();
		$ids = $params['messages'] ?? null;
		$ticket_id = self::id( $params['ticket_id'] ?? null );
		$contact_id = self::id( $params['contact_id'] ?? null );
		$pin = $params['pin'] ?? '';
		$rep = $params['rep'] ?? '';
		if ( ! $ticket_id || ! $contact_id || ! is_string( $pin ) || ! is_string( $rep )
			|| strlen( $pin ) > 128 || strlen( $rep ) > 128 || ( '' === $pin && '' === $rep )
			|| ! is_array( $ids ) || ! $ids || count( $ids ) > 100 ) {
			return new WP_Error( 'vws_read_receipts_invalid', __( 'Invalid read receipt request.', 'live-support-tickets' ), array( 'status' => 400 ) );
		}
		$ids = array_values( array_unique( array_map( array( self::class, 'id' ), $ids ) ) );
		if ( in_array( 0, $ids, true ) ) {
			return new WP_Error( 'vws_read_receipts_invalid', __( 'Invalid read receipt request.', 'live-support-tickets' ), array( 'status' => 400 ) );
		}

		global $wpdb;
		$options = VWliveSupport::getOptions();
		$contacts = $wpdb->prefix . 'vws_contacts';
		$tickets = $wpdb->prefix . 'vws_tickets';
		$members = $wpdb->prefix . 'vws_ticket_contacts';
		$contact = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $contacts, $contact_id ) );
		$ticket = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $tickets, $ticket_id ) );

		if ( ! self::can_record( $contact, $ticket, $pin, $rep, $options ) ) {
			return new WP_Error( 'vws_read_receipts_denied', __( 'Read receipt access denied.', 'live-support-tickets' ), array( 'status' => 403 ) );
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only generated placeholders are interpolated, one per validated ID.
		$sql = $wpdb->prepare(
			"INSERT INTO %i (ticket_id,message_id,reader_id)
			 SELECT m.tid,m.id,c.id FROM %i m INNER JOIN %i c ON c.id=%d AND c.confirmed>0
			 WHERE m.tid=%d AND m.status=0 AND m.cid<>c.id
			 AND EXISTS (SELECT 1 FROM %i tc WHERE tc.tid=m.tid AND tc.cid=c.id
				 AND ((%s<>'' AND BINARY c.pin=%s) OR (%s='' AND BINARY tc.pin=%s)))
			 AND m.id IN ($placeholders)
			 ON DUPLICATE KEY UPDATE reader_id=c.id",
			array_merge( array( $wpdb->prefix . 'vws_message_reads', $wpdb->prefix . 'vws_messages', $contacts, $contact_id, $ticket_id, $members, $rep, $rep, $rep, $pin ), $ids )
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		if ( false === $wpdb->query( $sql ) ) {
			return new WP_Error( 'vws_read_receipts_unavailable', __( 'Read receipts are temporarily unavailable.', 'live-support-tickets' ), array( 'status' => 503 ) );
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	public static function id( $value ) {
		if ( ! ( is_int( $value ) || is_string( $value ) ) || ! preg_match( '/\A[1-9][0-9]{0,18}\z/', (string) $value )
			|| (string) (int) $value !== (string) $value ) {
			return 0;
		}
		return (int) $value;
	}

	/** Aggregate only current participants. Never disclose who opened a message. */
	public static function read_ids( $ticket_id ) {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT r.message_id FROM %i r INNER JOIN %i c ON c.id=r.reader_id AND c.confirmed>0
				 WHERE r.ticket_id=%d AND EXISTS (SELECT 1 FROM %i tc WHERE tc.tid=r.ticket_id AND tc.cid=r.reader_id)',
				$wpdb->prefix . 'vws_message_reads',
				$wpdb->prefix . 'vws_contacts',
				$ticket_id,
				$wpdb->prefix . 'vws_ticket_contacts'
			)
		);
		return array_fill_keys( $ids, true );
	}

	public static function remove( $ticket_id, $contact_id = 0 ) {
		if ( ! self::ready() ) {
			return;
		}
		global $wpdb;
		$where = array( 'ticket_id' => $ticket_id );
		if ( $contact_id ) {
			$where['reader_id'] = $contact_id;
		}
		$wpdb->delete( $wpdb->prefix . 'vws_message_reads', $where );
	}
}
