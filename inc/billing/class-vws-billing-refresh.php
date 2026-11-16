<?php
/**
 * Bounded read-only refresh of recent orders and payments.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Cached reads never provision services or change Stripe billing. */
class VWS_Billing_Refresh {
	const RESOURCES = array( 'invoices', 'charges' );

	/** Register the native administrator progress endpoint. */
	public static function boot() {
		add_action( 'wp_ajax_vws_billing_recent_refresh', array( __CLASS__, 'ajax' ) );
	}

	/** Return the configured minutes; zero disables access-triggered refresh. */
	public static function minutes() {
		$value = get_option( 'vws_billing_refresh_minutes', 90 );
		return is_numeric( $value ) && ( 0 === (int) $value || ( (int) $value >= 5 && (int) $value <= 10080 ) ) ? (int) $value : 90;
	}

	/** Save a native administrator preference independently of credentials. */
	public static function save_minutes( $value ) {
		VWS_Billing::guard();
		if ( ! is_string( $value ) || ! preg_match( '/\A(?:0|[1-9][0-9]{0,4})\z/', $value ) || ( '0' !== $value && ( (int) $value < 5 || (int) $value > 10080 ) ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Choose zero to disable automatic refresh, or between 5 and 10080 minutes.', 'live-support-tickets' ) );
		}
		update_option( 'vws_billing_refresh_minutes', (int) $value, false );
	}

	/**
	 * Claim one stale refresh per Stripe account/environment under the existing billing lock.
	 *
	 * @param string $mode Environment.
	 * @param bool   $force Explicit native refresh request.
	 * @return array|null Current recent-refresh job.
	 */
	public static function enqueue( $mode, $force = false ) {
		VWS_Billing::guard();
		if ( empty( VWS_Billing_Stripe::config( $mode )['account'] ) ) {
			return null;
		}
		return VWS_Billing_Store::lock(
			static function () use ( $mode, $force ) {
				$scope = VWS_Billing_Stripe::scope( $mode );
				$job   = VWS_Billing_Store::get( 'jobs', $scope, 'recent-sync' );
				if ( $job && 'running' === $job['state'] ) {
					VWS_Billing::schedule( $mode );
					return $job;
				}
				$full       = VWS_Billing_Store::get( 'jobs', $scope, 'sync' );
				$last       = (int) ( $job['data']['last_success'] ?? 0 );
				$full_done  = 'complete' === ( $full['state'] ?? '' ) ? (int) ( $full['data']['completed'] ?? 0 ) : 0;
				$checked    = max( $last, $full_done ? (int) ( $full['data']['started'] ?? 0 ) : 0 );
				$minutes    = self::minutes();
				$retry_wait = $job && 'failed' === $job['state'] && (int) $job['updated'] > time() - 300;
				if ( ! $force && ( ! $minutes || $checked > time() - $minutes * MINUTE_IN_SECONDS || $retry_wait ) ) {
					return $job;
				}
				// Use the scan's start watermark, not its finish, to retain objects created during paging.
				$watermark = max( $last, $full_done ? (int) ( $full['data']['started'] ?? 0 ) : 0 );
				$data      = array(
					'started'      => time(),
					'last_success' => $last,
					'cutoff'       => $watermark ? max( 0, $watermark - DAY_IN_SECONDS ) : time() - 30 * DAY_IN_SECONDS,
					'resource'     => 0,
					'cursor'       => '',
					'counts'       => array(),
				);
				VWS_Billing_Store::put( 'jobs', $scope, 'recent-sync', 'running', $data, (int) ( $job['revision'] ?? 0 ) );
				VWS_Billing::schedule( $mode );
				return VWS_Billing_Store::get( 'jobs', $scope, 'recent-sync' );
			}
		);
	}

	/** Whether the existing billing worker still has recent pages to read. */
	public static function running( $mode ) {
		$job = VWS_Billing_Store::get( 'jobs', VWS_Billing_Stripe::scope( $mode ), 'recent-sync' );
		return $job && 'running' === $job['state'];
	}

	/** Read one page. Caller must hold the billing lock, including cron and AJAX callers. */
	public static function step( $mode ) {
		$scope = VWS_Billing_Stripe::scope( $mode );
		$job   = VWS_Billing_Store::get( 'jobs', $scope, 'recent-sync' );
		if ( ! $job || 'running' !== $job['state'] ) {
			return;
		}
		$data = $job['data'];
		try {
			$kind = self::RESOURCES[ $data['resource'] ] ?? '';
			if ( ! $kind || empty( $data['started'] ) || ! isset( $data['cutoff'] ) || array_sum( $data['counts'] ) >= 5000 ) {
				throw new RuntimeException( 'Invalid or oversized recent refresh.' );
			}
			$query = array(
				'limit'   => 100,
				'created' => array(
					'gte' => (int) $data['cutoff'],
					'lte' => (int) $data['started'],
				),
			);
			if ( $data['cursor'] ) {
				$query['starting_after'] = VWS_Billing_Stripe::id( $data['cursor'] );
			}
			$page = VWS_Billing_Stripe::request( $mode, '/' . $kind, $query );
			if ( ! is_array( $page['data'] ?? null ) || count( $page['data'] ) > 100 || ( ! empty( $page['has_more'] ) && ! $page['data'] ) ) {
				throw new RuntimeException( 'Incomplete recent page.' );
			}
			foreach ( $page['data'] as $object ) {
				if ( ! is_array( $object ) || ( $object['livemode'] ?? null ) !== ( 'live' === $mode ) || ! isset( $object['created'] ) || ! is_int( $object['created'] ) || $object['created'] < (int) $data['cutoff'] || $object['created'] > (int) $data['started'] ) {
					throw new RuntimeException( 'Unexpected recent object.' );
				}
				VWS_Billing_Stripe::id( $object['id'] ?? '', 'invoices' === $kind ? 'in' : 'ch' );
				VWS_Billing_Stripe::snapshot( $mode, $kind, $object );
			}
			$data['counts'][ $kind ] = ( $data['counts'][ $kind ] ?? 0 ) + count( $page['data'] );
			if ( ! empty( $page['has_more'] ) ) {
				$cursor = VWS_Billing_Stripe::id( end( $page['data'] )['id'] );
				if ( $cursor === $data['cursor'] ) {
					throw new RuntimeException( 'Repeated recent cursor.' );
				}
				$data['cursor'] = $cursor;
			} else {
				++$data['resource'];
				$data['cursor'] = '';
			}
			$state = count( self::RESOURCES ) === $data['resource'] ? 'complete' : 'running';
			if ( 'complete' === $state ) {
				$data['completed']    = time();
				$data['last_success'] = $data['started'];
			}
			VWS_Billing_Store::put( 'jobs', $scope, 'recent-sync', $state, $data, (int) $job['revision'] );
			if ( 'running' === $state ) {
				VWS_Billing::schedule( $mode );
			}
		} catch ( Throwable $e ) {
			$data['error'] = 'recent_refresh_failed';
			VWS_Billing_Store::put( 'jobs', $scope, 'recent-sync', 'failed', $data, (int) $job['revision'] );
		}
	}

	/** Process a single native, nonce-protected read-only page. */
	public static function ajax() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Administrator access required.', 'live-support-tickets' ) ), 403 );
		}
		check_ajax_referer( 'vws_billing_recent_refresh', 'nonce' );
		try {
			$mode = VWS_Billing_Stripe::mode( isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? wp_unslash( $_POST['mode'] ) : '' );
			VWS_Billing_Store::lock(
				static function () use ( $mode ) {
					self::step( $mode );
				}
			);
			$job = VWS_Billing_Store::get( 'jobs', VWS_Billing_Stripe::scope( $mode ), 'recent-sync' );
			wp_send_json_success( array( 'state' => $job['state'] ?? 'none' ) );
		} catch ( Throwable $e ) {
			wp_send_json_error( array( 'message' => __( 'Recent billing refresh is busy or unavailable. Review Sync & security.', 'live-support-tickets' ) ), 409 );
		}
	}

	/** Render status and start bounded background progress only on the authorized Billing screen. */
	public static function render( $mode, $reload = false ) {
		try {
			$job = self::enqueue( $mode );
		} catch ( Throwable $e ) {
			echo '<p>' . esc_html__( 'Recent billing refresh is busy or unavailable. Review Sync & security.', 'live-support-tickets' ) . '</p>';
			return;
		}
		if ( ! $job ) {
			return;
		}
		$labels = array(
			'running'  => __( 'Refreshing recent orders and payments…', 'live-support-tickets' ),
			'complete' => __( 'Recent orders and payments refreshed.', 'live-support-tickets' ),
			'failed'   => __( 'Recent billing refresh failed. Review Sync & security and retry.', 'live-support-tickets' ),
		);
		echo '<p id="vws-billing-refresh-status" role="status">' . esc_html( $labels[ $job['state'] ] ?? '' ) . '</p>';
		if ( ! empty( $job['data']['last_success'] ) ) {
			/* translators: %s: date of the last successful recent billing check. */
			echo '<p>' . esc_html( sprintf( __( 'Recent billing checked: %s', 'live-support-tickets' ), wp_date( 'Y-m-d H:i T', (int) $job['data']['last_success'] ) ) ) . '</p>';
		}
		if ( 'running' === $job['state'] ) {
			wp_enqueue_script( 'vws-billing-refresh', plugins_url( 'static/billing-refresh.js', dirname( __DIR__, 2 ) . '/live-support-tickets.php' ), array(), VWLS_VERSION, true );
			wp_localize_script(
				'vws-billing-refresh',
				'vwsBillingRefresh',
				array(
					'reload'   => (bool) $reload,
					'url'      => admin_url( 'admin-ajax.php' ),
					'mode'     => $mode,
					'nonce'    => wp_create_nonce( 'vws_billing_recent_refresh' ),
					'complete' => $labels['complete'],
					'failed'   => $labels['failed'],
					'queued'   => __( 'Recent billing refresh is continuing in the background. Reload to see progress.', 'live-support-tickets' ),
				)
			);
		}
	}
}
