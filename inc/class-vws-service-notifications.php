<?php
/**
 * Optional, queued CRM service-change notifications and generic provider hooks.
 *
 * @package LiveSupportTickets
 */
defined( 'ABSPATH' ) || exit;

/** Notify connected services without sending customer data or changing entitlements. */
class VWS_Service_Notifications {
	const SETTINGS = 'vws_service_sync_v1';
	const QUEUE    = 'vws_service_sync_queue_v1';
	const RECEIPTS = 'vws_service_sync_receipts_v1';
	const HOOK     = 'vws_service_sync_work_v1';

	/** Register optional native configuration and generic committed-change hooks. */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_post_vws_service_sync_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_vws_service_sync_run', array( __CLASS__, 'run_now' ) );
		add_action( 'vws_crm_account_changed_v1', array( __CLASS__, 'account_changed' ), 10, 3 );
		add_action( 'vws_crm_plan_changed_v1', array( __CLASS__, 'plan_changed' ), 10, 3 );
		add_action( self::HOOK, array( __CLASS__, 'work' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/** Independent streaming adapter; other plugins may register additional providers. */
	public static function providers() {
		$o = VWliveSupport::getOptions();
		$p = array();
		if ( ! empty( $o['accountsAPI'] ) && ! empty( $o['accountsAPIkey'] ) ) {
			$p['streaming'] = array(
				'label'         => __( 'Streaming server', 'live-support-tickets' ),
				'url'           => (string) $o['accountsAPI'],
				'identity'      => hash_hmac( 'sha256', wp_json_encode( array( $o['accountsAPI'], $o['accountsAPIkey'] ) ), wp_salt( 'auth' ) ),
				'settings_url'  => admin_url( 'admin.php?page=vw-support&tab=accounts' ),
				'property_keys' => array( 'service-streaming', 'connections', 'totalBitrate', 'bitrate', 'audioBitrate', 'width', 'height', 'frameRate', 'framerate', 'streamPlayers', 'record', 'restream', 'restreamMax', 'restreamConcurrent', 'schedule', 'scheduleMax' ),
				'deliver'       => array( __CLASS__, 'streaming' ),
			);
		}
		$p = (array) apply_filters( 'vws_crm_service_notification_providers_v1', $p );
		foreach ( $p as $id => $provider ) {
			$parts = is_array( $provider ) && is_string( $provider['url'] ?? null ) ? wp_parse_url( $provider['url'] ) : false;
			if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || ! is_string( $id ) || sanitize_key( $id ) !== $id || ! is_array( $provider ) || ! is_callable( $provider['deliver'] ?? null ) || ! is_string( $provider['identity'] ?? null ) || ! is_array( $provider['property_keys'] ?? null ) || ! is_string( $provider['label'] ?? null ) || ! is_string( $provider['url'] ?? null ) || ! is_string( $provider['settings_url'] ?? null ) ) {
				unset( $p[ $id ] ); }
		}
		return array_slice( $p, 0, 20, true );
	}

	/** Capture only service property names, not credentials or customer values. */
	public static function account_snapshot( $db, $id ) {
		try {
			$q  = $db->prepare( 'SELECT a.planId,a.properties,p.properties AS plan_properties FROM accounts a LEFT JOIN plans p ON p.id=a.planId WHERE a.id=? LIMIT 1' );
			$id = absint( $id );
			$q->bind_param( 'i', $id );
			$q->execute();
			$row = $q->get_result()->fetch_assoc();
			$q->close();
			return $row ? array(
				'plan_id' => (int) $row['planId'],
				'keys'    => self::keys( $row['plan_properties'] ),
			) : array( 'keys' => array() );
		} catch ( Throwable $e ) {
			return array( 'keys' => array() ); }
	}

	/** Capture the pre-change plan so removed service properties are also notified. */
	public static function plan_snapshot( $db, $id ) {
		try {
			$q  = $db->prepare( 'SELECT properties FROM plans WHERE id=? LIMIT 1' );
			$id = absint( $id );
			$q->bind_param( 'i', $id );
			$q->execute();
			$row = $q->get_result()->fetch_assoc();
			$q->close();
			return array( 'keys' => self::keys( $row['properties'] ?? '' ) );
		} catch ( Throwable $e ) {
			return array( 'keys' => array() ); }
	}

	/** Parse only a bounded administrator-managed JSON object. */
	private static function keys( $raw ) {
		if ( ! is_string( $raw ) || strlen( $raw ) > 1048576 ) {
			return array(); }
		$v = json_decode( $raw, true, 32 );
		return is_array( $v ) ? array_slice( array_keys( $v ), 0, 200 ) : array();
	}

	/** Preserve the existing streaming-registration reload until its queued replacement is enabled. */
	public static function legacy_streaming_create( $db, $id ) {
		$s = (array) get_option( self::SETTINGS, array() );
		if ( ! empty( $s['enabled']['streaming'] ) ) { return false; }
		$p = self::providers();
		if ( ! isset( $p['streaming'] ) ) { return false; }
		$snapshot = self::account_snapshot( $db, $id ); $relay = false;
		foreach ( $snapshot['keys'] as $key ) {
			if ( in_array( $key, $p['streaming']['property_keys'], true ) ) { return true; }
			if ( is_string( $key ) && str_starts_with( $key, 'site-manager-' ) ) { $relay = true; }
		}
		return ! $relay; // Unclassified legacy plans keep their existing registration behavior.
	}

	/** Advisory hooks run after commit and can never turn a committed edit into an error. */
	public static function emit_account( $db, $id, array $before ) {
		try {
			do_action( 'vws_crm_account_changed_v1', (int) $id, $before, self::account_snapshot( $db, $id ) ); } catch ( Throwable $e ) {
			/* The active-use refresh remains the consistency fallback. */ }
	}
	/** Shared-plan changes include removed properties from the pre-change snapshot. */
	public static function emit_plan( $db, $id, array $before ) {
		try {
			do_action( 'vws_crm_plan_changed_v1', (int) $id, $before, self::plan_snapshot( $db, $id ) ); } catch ( Throwable $e ) {
			/* No customer mutation is replayed. */ }
	}

	/** Notify from exact pre- and post-commit properties in a bulk editor. */
	public static function emit_plan_properties( int $id, $before, string $after ) {
		try {
			do_action( 'vws_crm_plan_changed_v1', $id, array( 'keys' => self::keys( $before ) ), array( 'keys' => self::keys( $after ) ) );
		} catch ( Throwable $error ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Notifications are advisory.
			// A committed plan edit must not be replayed if a listener fails.
		}
	}

	/** Committed account mutation hook. */
	public static function account_changed( $id, $before, $after ) {
		self::changed( 'account', $id, $before, $after ); }
	/** Committed shared-plan mutation hook. */
	public static function plan_changed( $id, $before, $after ) {
		self::changed( 'plan', $id, $before, $after ); }

	/** Match both old/new service properties: removals and downgrades matter too. */
	public static function changed( $kind, $id, $before, $after ) {
		if ( ! in_array( $kind, array( 'account', 'plan' ), true ) || ! is_int( $id ) || $id < 1 || ! is_array( $before ) || ! is_array( $after ) ) {
			return; }
		$settings = (array) get_option( self::SETTINGS, array() );
		$keys     = array_merge( (array) ( $before['keys'] ?? array() ), (array) ( $after['keys'] ?? array() ) );
		foreach ( self::providers() as $provider_id => $provider ) {
			if ( empty( $settings['enabled'][ $provider_id ] ) ) {
				continue; }
			$rules   = $settings['keys'][ $provider_id ] ?? $provider['property_keys'];
			$matches = false;
			foreach ( $keys as $key ) {
				foreach ( $rules as $rule ) {
					if ( is_string( $key ) && is_string( $rule ) && ( $key === $rule || ( str_ends_with( $rule, '*' ) && str_starts_with( $key, substr( $rule, 0, -1 ) ) ) ) ) {
						$matches = true;
						break 2; }
				}
			}
			if ( ! $matches ) {
				continue; }
			$job    = array(
				'provider'  => $provider_id,
				'identity'  => $provider['identity'],
				'kind'      => $kind,
				'id'        => $id,
				'event_id'  => wp_generate_uuid4(),
				'queued_at' => time(),
				'attempts'  => 0,
				'next_at'   => time(),
			);
			$key    = 'streaming' === $provider_id ? 'streaming:reload' : $provider_id . ':' . $kind . ':' . $id;
			$queued = false;
			self::mutate(
				self::QUEUE,
				static function ( $q ) use ( $key, $job, &$queued ) {
					$queued = false;
					foreach ( $q as $k => $v ) {
						if ( ! is_array( $v ) || (int) ( $v['queued_at'] ?? 0 ) < time() - HOUR_IN_SECONDS ) {
										unset( $q[ $k ] ); }
					}
					if ( isset( $q[ $key ] ) || count( $q ) < 100 ) {
						$q[ $key ] = $job;
						$queued    = true; }
					return $q;
				}
			);
			if ( ! $queued ) {
				self::receipt( $job, 'queue_full' ); }
		}
		self::schedule();
	}

	/** Reject malformed advisory cache rows instead of failing during plugin startup. */
	private static function jobs() {
		$value = get_option( self::QUEUE, array() );
		if ( ! is_array( $value ) ) { return array(); }
		return array_filter( array_slice( $value, 0, 100, true ), static function ( $job ) {
			return is_array( $job ) && is_string( $job['provider'] ?? null ) && is_string( $job['identity'] ?? null ) && is_string( $job['event_id'] ?? null ) && in_array( $job['kind'] ?? null, array( 'account', 'plan' ), true ) && is_int( $job['id'] ?? null ) && $job['id'] > 0 && is_int( $job['queued_at'] ?? null ) && is_int( $job['next_at'] ?? null ) && is_int( $job['attempts'] ?? null );
		} );
	}

	/** Only a nonempty event queue schedules work; no account inventory sweep. */
	public static function schedule() {
		$queue = self::jobs();
		if ( ! $queue ) { return; }
		$next = max( time() + 5, (int) min( array_column( $queue, 'next_at' ) ) );
		$event = wp_get_scheduled_event( self::HOOK );
		if ( $event && $event->timestamp > $next + 5 ) { wp_unschedule_event( $event->timestamp, self::HOOK ); $event = false; }
		if ( ! $event ) { wp_schedule_single_event( $next, self::HOOK ); }
	}

	/** Short provider slices with same-event retries and no credential-bearing receipts. */
	public static function work() {
		$lock = array(
			'owner'   => wp_generate_uuid4(),
			'expires' => time() + 30,
		);
		$old  = get_option( 'vws_service_sync_lock_v1', array() );
		if ( $old && (int) ( $old['expires'] ?? PHP_INT_MAX ) < time() ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND BINARY option_value=BINARY %s", 'vws_service_sync_lock_v1', maybe_serialize( $old ) ) );
			wp_cache_delete( 'vws_service_sync_lock_v1', 'options' );
		}
		if ( ! add_option( 'vws_service_sync_lock_v1', $lock, '', false ) ) {
			return; }
		try {
			$providers = self::providers();
			$settings  = (array) get_option( self::SETTINGS, array() );
			$start     = microtime( true );
			$count     = 0;
			foreach ( self::jobs() as $key => $job ) {
				if ( $count >= 2 || microtime( true ) - $start >= 8 || get_option( 'vws_service_sync_lock_v1' ) !== $lock || $lock['expires'] <= time() ) {
					break; }
				if ( (int) $job['next_at'] > time() ) {
					continue; }
				++$count;
				$p      = $providers[ $job['provider'] ] ?? null;
				$result = new WP_Error( 'connection_changed' );
				if ( ! empty( $settings['enabled'][ $job['provider'] ] ) && is_array( $p ) && hash_equals( $job['identity'], $p['identity'] ) && (int) $job['queued_at'] > time() - HOUR_IN_SECONDS ) {
					try {
						$result = call_user_func(
							$p['deliver'],
							array(
								'version'  => 1,
								'event_id' => $job['event_id'],
								'kind'     => $job['kind'],
								'id'       => $job['id'],
								'sent_at'  => time(),
							)
						);
					} catch ( Throwable $e ) {
						$result = new WP_Error( 'delivery_failed' ); }
				}
				$ok   = is_array( $result ) && true === ( $result['accepted'] ?? false );
				$code = is_wp_error( $result ) ? sanitize_key( $result->get_error_code() ) : 'invalid_response';
				self::receipt( $job, $ok ? 'accepted' : $code );
				self::mutate(
					self::QUEUE,
					static function ( $q ) use ( $key, $job, $ok, $code, $lock ) {
						if ( get_option( 'vws_service_sync_lock_v1' ) !== $lock || $lock['expires'] <= time() || ( $q[ $key ]['event_id'] ?? '' ) !== $job['event_id'] ) {
							return $q; }
						if ( ! $ok && 'connection_changed' !== $code && (int) $job['attempts'] < 2 ) {
							$q[ $key ]['attempts']++;
							$q[ $key ]['next_at'] = time() + 60 * ( 1 + (int) $job['attempts'] ); } else {
												unset( $q[ $key ] ); }
							return $q;
					},
					$lock
				);
			}
		} finally {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND BINARY option_value=BINARY %s", 'vws_service_sync_lock_v1', maybe_serialize( $lock ) ) );
			wp_cache_delete( 'vws_service_sync_lock_v1', 'options' );
		}
		$q = self::jobs();
		if ( $q && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( max( time() + 5, (int) min( array_column( $q, 'next_at' ) ) ), self::HOOK ); }
	}

	/** Existing streaming API supports a global reload, not a per-account reload. */
	public static function streaming( array $event ) {
		$o   = VWliveSupport::getOptions();
		$url = untrailingslashit( (string) ( $o['accountsAPI'] ?? '' ) );
		$u   = wp_parse_url( $url );
		if ( ! is_array( $u ) || 'https' !== ( $u['scheme'] ?? '' ) || empty( $u['host'] ) || isset( $u['user'] ) || isset( $u['pass'] ) || isset( $u['query'] ) || isset( $u['fragment'] ) || empty( $o['accountsAPIkey'] ) ) {
			return new WP_Error( 'streaming_configuration' ); }
		$r = wp_remote_get(
			$url . '/update-accounts',
			array(
				'headers'             => array( 'x-api-key' => trim( (string) $o['accountsAPIkey'] ) ),
				'timeout'             => 5,
				'redirection'         => 0,
				'sslverify'           => true,
				'limit_response_size' => 16385,
			)
		);
		if ( is_wp_error( $r ) || strlen( wp_remote_retrieve_body( $r ) ) > 16384 || wp_remote_retrieve_response_code( $r ) < 200 || wp_remote_retrieve_response_code( $r ) >= 300 ) {
			return new WP_Error( 'streaming_notice_failed' ); }
		return array( 'accepted' => true );
	}

	/** Prepared CAS avoids losing a concurrent administrator's queued event. */
	private static function mutate( $name, $callback, $fence = null ) {
		global $wpdb;
		for ( $i = 0; $i < 4; ++$i ) {
			$row = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $name ) );
			$old = null === $row ? array() : ( is_serialized( $row ) ? unserialize( $row, array( 'allowed_classes' => false ) ) : $row ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Own CAS option; object construction is disabled.
			if ( ! is_array( $old ) ) {
				return false; }
			$next = $callback( $old );
			if ( null === $row ) {
				if ( null !== $fence ) {
					return false;
				} if ( add_option( $name, $next, '', false ) ) {
					return true;
				} continue; }
			$new = maybe_serialize( $next );
			if ( $new === $row ) {
				return true; }
			if ( null !== $fence ) {
				$ok = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} AS target INNER JOIN {$wpdb->options} AS reservation ON reservation.option_name=%s SET target.option_value=%s WHERE target.option_name=%s AND BINARY target.option_value=BINARY %s AND BINARY reservation.option_value=BINARY %s AND %d > UNIX_TIMESTAMP()", 'vws_service_sync_lock_v1', $new, $name, $row, maybe_serialize( $fence ), $fence['expires'] ) );
			} else {
				$ok = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s", $new, $name, $row ) );
			}
			wp_cache_delete( $name, 'options' );
			if ( 1 === $ok ) {
				return true; }
		}
		return false;
	}

	/** Bounded delivery evidence omits account properties, tokens and response bodies. */
	private static function receipt( array $job, $status ) {
		self::mutate(
			self::RECEIPTS,
			static function ( $rows ) use ( $job, $status ) {
				$rows[] = array(
					'provider' => $job['provider'],
					'kind'     => $job['kind'],
					'id'       => $job['id'],
					'status'   => $status,
					'time'     => time(),
				);
				return array_slice( $rows, -20 );
			}
		);
	}

	/** A quiet setup link on the related editors, not a site-wide warning. */
	public static function setup_link() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return; }
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( in_array( $page, array( 'vw-support-accounts', 'vw-support-plans', 'vw-support-organization-plans' ), true ) ) {
			echo '<p class="vws-server-sync-help">' . esc_html__( 'Connected servers can receive notifications when accounts or account plans change.', 'live-support-tickets' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=vws-server-sync' ) ) . '">' . esc_html__( 'Configure server sync notifications', 'live-support-tickets' ) . '</a></p>';
		}
	}

	/** Put setup beside native CRM account and plan tools. */
	public static function menu() {
		add_submenu_page( 'vw-support', __( 'Server sync', 'live-support-tickets' ), __( 'Server sync', 'live-support-tickets' ), 'manage_options', 'vws-server-sync', array( __CLASS__, 'page' ) ); }

	/** Native configuration; provider callbacks/credentials cannot be supplied by a form. */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) || get_current_user_id() !== wp_validate_auth_cookie( '', 'logged_in' ) || 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'Native administrator POST is required.', 'live-support-tickets' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'vws_service_sync_save' );
		$enabled = array();
		foreach ( isset( $_POST['providers'] ) && is_array( $_POST['providers'] ) ? wp_unslash( $_POST['providers'] ) : array() as $value ) {
			if ( is_string( $value ) ) {
				$enabled[] = sanitize_key( $value ); }
		}
		$settings = array(
			'enabled' => array(),
			'keys'    => array(),
		);
		foreach ( self::providers() as $id => $p ) {
			$settings['enabled'][ $id ] = in_array( $id, $enabled, true );
			$raw                        = isset( $_POST['keys'][ $id ] ) && is_string( $_POST['keys'][ $id ] ) ? sanitize_textarea_field( wp_unslash( $_POST['keys'][ $id ] ) ) : implode( ',', $p['property_keys'] );
			$rules                      = array();
			foreach ( array_slice( preg_split( '/[\s,]+/', substr( $raw, 0, 10000 ) ), 0, 100 ) as $rule ) {
				if ( preg_match( '/^[A-Za-z0-9_.-]{1,100}\*?$/D', $rule ) ) {
					$rules[] = $rule; }
			}
			$settings['keys'][ $id ] = array_values( array_unique( $rules ) );
		}
		update_option( self::SETTINGS, $settings, false );
		wp_safe_redirect( admin_url( 'admin.php?page=vws-server-sync&saved=1' ) );
		exit;
	}

	/** Run a bounded slice without waiting for the next cron opportunity. */
	public static function run_now() {
		if ( ! current_user_can( 'manage_options' ) || get_current_user_id() !== wp_validate_auth_cookie( '', 'logged_in' ) || 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'Native administrator POST is required.', 'live-support-tickets' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'vws_service_sync_run', 'vws_sync_run_nonce' );
		self::work();
		wp_safe_redirect( admin_url( 'admin.php?page=vws-server-sync' ) );
		exit;
	}

	/** Concise connection switches first, advanced rules and receipts last. */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return; }
		$s         = (array) get_option( self::SETTINGS, array() );
		$providers = self::providers();
		echo '<div class="wrap"><h1>' . esc_html__( 'Server sync', 'live-support-tickets' ) . '</h1><p>' . esc_html__( 'Notify connected services after an account or plan changes. Each service retrieves its own current configuration; customer tokens and plan values are not included in change notices. Nothing is polled for inactive accounts.', 'live-support-tickets' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_service_sync_save">';
		wp_nonce_field( 'vws_service_sync_save' );
		if ( ! $providers ) {
			echo '<p>' . esc_html__( 'No connected service was detected. Configure an Accounts API or register this CRM site through Site Manager to add a relay connection.', 'live-support-tickets' ) . '</p>'; }
		foreach ( $providers as $id => $p ) {
			echo '<h2><label><input type="checkbox" name="providers[]" value="' . esc_attr( $id ) . '" ' . checked( ! empty( $s['enabled'][ $id ] ), true, false ) . '> ' . esc_html( $p['label'] ) . '</label></h2><p><code>' . esc_html( $p['url'] ) . '</code> <a href="' . esc_url( $p['settings_url'] ) . '">' . esc_html__( 'Connection settings', 'live-support-tickets' ) . '</a></p>';
			echo '<details><summary>' . esc_html__( 'Service property rules', 'live-support-tickets' ) . '</summary><p>' . esc_html__( 'Notify this service when either the previous or current plan contains a matching property name. A final * matches a prefix. Both services may match a mixed plan. These rules select notifications only; they never change customer entitlements.', 'live-support-tickets' ) . '</p><textarea class="large-text" rows="3" name="keys[' . esc_attr( $id ) . ']">' . esc_textarea( implode( ', ', array_filter( is_array( $s['keys'][ $id ] ?? null ) ? $s['keys'][ $id ] : $p['property_keys'], 'is_string' ) ) ) . '</textarea></details>';
		}
		submit_button( __( 'Save server sync', 'live-support-tickets' ) );
		echo '</form><h2>' . esc_html__( 'Delivery status', 'live-support-tickets' ) . '</h2>';
		/* translators: %d: queued change notices. */
		echo '<p>' . esc_html( sprintf( _n( '%d notice is queued.', '%d notices are queued.', count( self::jobs() ), 'live-support-tickets' ), count( self::jobs() ) ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_service_sync_run">';
		wp_nonce_field( 'vws_service_sync_run', 'vws_sync_run_nonce' );
		submit_button( __( 'Send pending notices', 'live-support-tickets' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '<p>' . esc_html__( 'WordPress cron sends at most two notices per short slice, coalesces repeated changes, and retries failures up to three times. Configure hosting cron for predictable delivery. Streaming currently supports a full account reload; relay notices target the changed account or plan. The existing streaming-registration reload remains available when queued streaming notices are off. Accepted means the server accepted the notice, not that its refresh has completed.', 'live-support-tickets' ) . '</p><table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Service', 'live-support-tickets' ), __( 'Change', 'live-support-tickets' ), __( 'Status', 'live-support-tickets' ), __( 'Time (UTC)', 'live-support-tickets' ) ) as $label ) {
			echo '<th>' . esc_html( $label ) . '</th>'; }
		echo '</tr></thead><tbody>';
		foreach ( array_reverse( (array) get_option( self::RECEIPTS, array() ) ) as $r ) {
			echo '<tr><td>' . esc_html( $r['provider'] ) . '</td><td>' . esc_html( $r['kind'] . ' #' . $r['id'] ) . '</td><td>' . esc_html( $r['status'] ) . '</td><td>' . esc_html( gmdate( 'Y-m-d H:i:s', $r['time'] ) ) . '</td></tr>'; }
		echo '</tbody></table></div>';
	}
}
