<?php
/**
 * Keep confirmation-dependent conversation statuses consistent.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Confirmation changes workflow status, never participant access or message content. */
class VWS_Conversation_Status {

	/** Handle browser writes before the administration page sends HTML headers. */
	public static function boot() {
		add_action( 'admin_post_vws_ticket_activate_confirmed', array( __CLASS__, 'post' ) );
		add_action( 'admin_post_nopriv_vws_ticket_activate_confirmed', array( __CLASS__, 'post' ) );
	}

	/** Native administrator-only, nonce-protected selected repair. */
	public static function post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Use the conversation repair form.', 'live-support-tickets' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'vws_ticket_activate_confirmed', 'vws_ticket_activate_nonce' );
		$result = self::repair( isset( $_POST['ticket_ids'] ) && is_array( $_POST['ticket_ids'] ) ? wp_unslash( $_POST['ticket_ids'] ) : array() );
		if ( is_wp_error( $result ) ) {
			$notice = array( 'error', $result->get_error_message() );
		} else {
			/* translators: %d: number of conversations activated. */
			$notice = array( 'success', sprintf( _n( '%d conversation activated.', '%d conversations activated.', $result, 'live-support-tickets' ), $result ) );
		}
		set_transient( 'vws_ticket_activation_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=vw-support-ticket-admin&issue=confirmed_pending' ) );
		exit;
	}

	/** Fixed eligibility predicate for the native diagnostic list. */
	public static function pending_where() {
		global $wpdb;
		return $wpdb->prepare(
			't.status IN (5,6) AND EXISTS (SELECT 1 FROM %i tc INNER JOIN %i c ON c.id=tc.cid WHERE tc.tid=t.id AND tc.rep=0 AND c.confirmed>0)',
			$wpdb->prefix . 'vws_ticket_contacts',
			$wpdb->prefix . 'vws_contacts'
		);
	}

	/** Read current customer confirmation for an already authorized conversation. */
	public static function has_confirmed_participant( $ticket_id ) {
		if ( ! is_int( $ticket_id ) || $ticket_id < 1 ) {
			return false;
		}
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i tc INNER JOIN %i c ON c.id=tc.cid WHERE tc.tid=%d AND tc.rep=0 AND c.confirmed>0 LIMIT 1 LOCK IN SHARE MODE', $wpdb->prefix . 'vws_ticket_contacts', $wpdb->prefix . 'vws_contacts', $ticket_id ) );
	}

	/**
	 * Called only after an existing confirmation/access path has verified this contact.
	 * The database confirmation and nonrepresentative membership are rechecked atomically.
	 *
	 * @param int $contact_id Verified contact ID.
	 * @return int|WP_Error Changed rows or a safe error.
	 */
	public static function for_contact( $contact_id ) {
		if ( ! is_int( $contact_id ) || $contact_id < 1 ) {
			return new WP_Error( 'vws_contact_id', __( 'Invalid contact ID.', 'live-support-tickets' ) );
		}
		global $wpdb;
		$result = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i t INNER JOIN %i tc ON tc.tid=t.id INNER JOIN %i c ON c.id=tc.cid SET t.status=CASE WHEN t.status=5 THEN 0 ELSE 1 END WHERE tc.cid=%d AND tc.rep=0 AND c.confirmed>0 AND t.status IN (5,6)',
				$wpdb->prefix . 'vws_tickets',
				$wpdb->prefix . 'vws_ticket_contacts',
				$wpdb->prefix . 'vws_contacts',
				$contact_id
			)
		);
		return self::result( $result );
	}

	/**
	 * Repair a bounded administrator selection, checking current eligibility at write time.
	 *
	 * @param array $ids Selected conversation IDs.
	 * @return int|WP_Error Changed rows or a safe error.
	 */
	public static function repair( $ids ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'vws_forbidden', __( 'Administrator access required.', 'live-support-tickets' ) );
		}
		if ( ! is_array( $ids ) || ! $ids || count( $ids ) > 25 ) {
			return new WP_Error( 'vws_selection', __( 'Select between one and 25 conversations to activate.', 'live-support-tickets' ) );
		}
		foreach ( $ids as $id ) {
			if ( ! ( is_int( $id ) || is_string( $id ) ) || ! preg_match( '/\A[1-9][0-9]{0,9}\z/', (string) $id ) ) {
				return new WP_Error( 'vws_selection', __( 'Invalid conversation selection.', 'live-support-tickets' ) );
			}
		}
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only fixed placeholders are interpolated; selected IDs and identifiers are prepared.
		$sql = $wpdb->prepare( "UPDATE %i t INNER JOIN %i tc ON tc.tid=t.id INNER JOIN %i c ON c.id=tc.cid SET t.status=CASE WHEN t.status=5 THEN 0 ELSE 1 END WHERE t.id IN ($placeholders) AND tc.rep=0 AND c.confirmed>0 AND t.status IN (5,6)", array_merge( array( $wpdb->prefix . 'vws_tickets', $wpdb->prefix . 'vws_ticket_contacts', $wpdb->prefix . 'vws_contacts' ), $ids ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above with every ID and table parameterized.
		return self::result( $wpdb->query( $sql ) );
	}

	/** Report failure without exposing SQL or credentials. */
	private static function result( $result ) {
		if ( false === $result ) {
			return new WP_Error( 'vws_activation_failed', __( 'Conversation activation failed. Please retry.', 'live-support-tickets' ) );
		}
		if ( $result > 0 ) {
			VWliveSupport::updateCounters();
		}
		return (int) $result;
	}
}
