<?php
/**
 * Opt-in trial orchestration. Installation never enrolls or restricts existing accounts.
 *
 * @package LiveSupportTickets
 */
defined( 'ABSPATH' ) || exit;
class VWS_Lifecycle {
	const HOOK = 'vws_lifecycle_tick';
	public static function boot() {
		VWS_Lifecycle_Portal::boot();
		VWS_Lifecycle_Connection_Support::boot();
		add_filter(
			'cron_schedules',
			static function ( $schedules ) {
				$schedules['vws_lifecycle_quarter_hour'] = array(
					'interval' => 15 * MINUTE_IN_SECONDS,
					'display'  => __( 'Every 15 minutes', 'live-support-tickets' ),
				);
				return $schedules;
			}
		);
		add_action( 'admin_menu', array( 'VWS_Lifecycle_Admin', 'menu' ) );
		add_action( 'admin_post_vws_lifecycle', array( 'VWS_Lifecycle_Admin', 'post' ) );
		add_action( 'admin_post_vws_lifecycle_customer', array( 'VWS_Lifecycle_Customer', 'post' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( self::HOOK, array( 'VWS_Lifecycle_Notifications', 'tick' ) );
	}
	public static function routes() {
		VWS_Lifecycle_Connection::routes();
		foreach ( array( 'status', 'verify' ) as $action ) {
			register_rest_route(
				'video-live-support/v1',
				'/lifecycle/' . $action,
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'remote_permission' ),
					'callback'            => array( __CLASS__, 'remote_' . $action ),
				)
			);
		}
	}
	/** Private account credential authenticates this account only, never a CRM login. */
	public static function remote_permission( WP_REST_Request $request ) {
		$token = $request->get_param( 'account_token' );
		if ( ! is_string( $token ) || ! preg_match( '/\A[A-Za-z0-9_.-]{16,255}\z/', $token ) || empty( VWliveSupport::getOptions()['remoteConnectEnabled'] ) ) {
			return new WP_Error( 'vws_lifecycle_auth', __( 'Account authentication required.', 'live-support-tickets' ), array( 'status' => 403 ) ); }
		try {
			$s = VWS_Lifecycle_Store::connect();
			try {
				$row = $s->query( 'SELECT id,contactId FROM accounts WHERE BINARY token=BINARY ? LIMIT 2', 's', array( $token ) )['rows'];
				if ( 1 !== count( $row ) ) {
					throw new RuntimeException(); }
				$contact = self::contact( (int) $row[0]['contactId'] );
				if ( ! $contact ) {
					throw new RuntimeException(); }
				$request->set_param( '_vws_lifecycle_account', (int) $row[0]['id'] );
				$request->set_param( '_vws_lifecycle_contact', (int) $row[0]['contactId'] );
				return true;
			} finally {
				$s->close(); }
		} catch ( Throwable $e ) {
			return new WP_Error( 'vws_lifecycle_auth', __( 'Account authentication required.', 'live-support-tickets' ), array( 'status' => 403 ) ); }
	}
	public static function contact( int $id ) {
		global $wpdb;
		$c = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND confirmed>0', $wpdb->prefix . 'vws_contacts', $id ) );
		if ( ! $c || ! VWliveSupport::contactAccessAllowed( $c ) ) {
			throw new VWS_Lifecycle_Error( __( 'A confirmed, active contact is required.', 'live-support-tickets' ), 'lifecycle_contact', 403 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		return $c;
	}
	/** Recheck revocation and ownership at use, including after an outbound proof request. */
	private static function authorized_account( VWS_Lifecycle_Store $s, WP_REST_Request $request ) {
		$a = $s->account( (int) $request->get_param( '_vws_lifecycle_account' ) );
		$token = $request->get_param( 'account_token' );
		if ( ! is_string( $token ) || ! hash_equals( (string) $a['token'], $token ) || (int) $a['contactId'] !== (int) $request->get_param( '_vws_lifecycle_contact' ) || empty( VWliveSupport::getOptions()['remoteConnectEnabled'] ) ) {
			throw new VWS_Lifecycle_Error( __( 'Account authentication required.', 'live-support-tickets' ), 'vws_lifecycle_auth', 403 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		self::contact( (int) $a['contactId'] );
		return $a;
	}
	/** Row locking and one-use receipts require transactional WordPress tables too. */
	public static function require_wp_storage( array $tables ) {
		global $wpdb;
		foreach ( $tables as $suffix ) {
			if ( ! in_array( $suffix, array( 'vws_lifecycle_messages', 'vws_lifecycle_codes' ), true ) || 'InnoDB' !== $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $wpdb->prefix . $suffix ) ) ) {
				throw new VWS_Lifecycle_Error( __( 'Trial storage requires administrator database preparation. No login code was accepted.', 'live-support-tickets' ), 'lifecycle_storage', 503 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
			}
		}
	}
	/** Service authorization also respects the owner's independent pause. */
	public static function self_paused( int $id, int $contact_id ) {
		$s = VWS_Lifecycle_Store::connect();
		try {
			return $s->config()['prepared'] && $s->self_paused( $id, $contact_id ); } finally {
			$s->close(); }
	}
	public static function links( int $account_id = 0 ) {
		$o   = VWliveSupport::getOptions();
		$url = ! empty( $o['p_videowhisper_support_accounts'] ) ? get_permalink( (int) $o['p_videowhisper_support_accounts'] ) : home_url( '/my-accounts/' );
		return array(
			'account_url' => $url,
			'renew_url'   => add_query_arg(
				array(
					'vws_account_tab'   => 'accounts',
					'vws_trial_account' => $account_id,
				),
				$url
			),
			'upgrade_url' => esc_url_raw( $o['lifecycleUpgradeURL'] ?? 'https://webrtchost.com/hosting-plans/#Streaming-Only' ),
			'support_url' => home_url( '/' ),
		);
	}
	public static function summary( VWS_Lifecycle_Store $s, array $account ) {
		$status        = $s->status( $account );
		$config        = $s->config();
		$r             = $s->enforced_record( (int) $account['id'], $config );
		$free_plan = VWS_Account_Quota::free_plan( $s, $config );
		$quota_record = $r;
		if ( ! $quota_record && $config['prepared'] ) {
			$quota_record = $s->query( 'SELECT plan_id,policy FROM vws_lifecycle_records WHERE object_kind="account" AND object_id=?', 'i', array( (int) $account['id'] ) )['rows'][0] ?? null;
			if ( $quota_record ) { $quota_record['policy'] = json_decode( $quota_record['policy'], true ); }
		}
		$org_id = VWS_Account_Quota::identity( (int) $account['contactId'] )['organization_id'];
		$override = $org_id ? VWS_Account_Quota::organization_account_plan( $s, $s->organization_plan( $org_id ) ) : null;
		$quota_applies = VWS_Account_Quota::non_premium( $account, $free_plan, $quota_record, array_merge( VWS_Account_Quota::prior_free_plans( $config ), array( $override['id'] ?? 0 ) ) );
		return array_merge(
			$status,
			self::links( (int) $account['id'] ),
			array(
				'account_id'          => (int) $account['id'],
				'domain'              => $r['domain'] ?? '',
				'expires_at'          => $r['expires_at'] ?? 0,
				'quota_policy_active' => true,
				'quota_applies'       => $quota_applies,
				'quota_counted'       => $quota_applies && 'paused' !== $status['state'],
				'checked_at'          => $s->now(),
				'revision'            => $r['revision'] ?? 0,
			)
		);
	}
	public static function remote_status( WP_REST_Request $request ) {
		try {
			$s = VWS_Lifecycle_Store::connect();
			try {
				return self::private_response( self::summary( $s, self::authorized_account( $s, $request ) ) );
			} finally {
				$s->close(); }
		} catch ( VWS_Lifecycle_Error $e ) {
			return new WP_Error( $e->reason, $e->getMessage(), array( 'status' => $e->getCode() ) ); }
	}
	private static function private_response( $data ) {
		$r = new WP_REST_Response( $data );
		$r->header( 'Cache-Control', 'private, no-store' );
		return $r;
	}
	/** A fresh challenge proves the exact public site knows its private account credential. */
	public static function remote_verify( WP_REST_Request $request ) {
		try {
			$s = VWS_Lifecycle_Store::connect();
			try {
				$a         = self::authorized_account( $s, $request );
				$r         = $s->record( 'account', (int) $a['id'] );
				$site      = VWS_Lifecycle_Policy::site( $request->get_param( 'site' ) );
				$plugin    = $request->get_param( 'plugin' );
				$proof_key = $request->get_param( 'proof_key' );
				if ( ! is_string( $proof_key ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $proof_key ) ) {
					throw new VWS_Lifecycle_Error( __( 'Update the website connection client and retry domain verification.', 'live-support-tickets' ), 'lifecycle_proof_key', 409 ); }
				$requested_domain = is_wp_error( $site ) ? null : VWS_Lifecycle_Policy::domain( $site );
				if ( ! $r || is_wp_error( $site ) || ! in_array( $plugin, self::plugins(), true ) || ( $r['details']['project_plugin'] ?? $plugin ) !== $plugin || $r['domain'] !== $requested_domain ) {
					throw new VWS_Lifecycle_Error( __( 'This site does not match the trial domain.', 'live-support-tickets' ), 'lifecycle_domain', 403 ); }
				$rate = 'vws_trial_proof_' . $a['id'];
				if ( get_transient( $rate ) ) {
					throw new VWS_Lifecycle_Error( __( 'Wait a minute before requesting another site verification.', 'live-support-tickets' ), 'lifecycle_rate', 429 ); }
				set_transient( $rate, 1, MINUTE_IN_SECONDS );
				$challenge = array(
					'version'    => 1,
					'nonce'      => bin2hex( random_bytes( 24 ) ),
					'expires'    => time() + 60,
					'site'       => $site,
					'provider'   => untrailingslashit( home_url() ),
					'plugin'     => $plugin,
					'account_id' => (int) $a['id'],
				);
				// WordPress safe HTTP rejects local destinations; redirects and alternate ports are prohibited.
				$endpoint = add_query_arg( 'rest_route', '/videowhisper-connection/v1/proof', $site );
				$response = self::proof_request( $endpoint, $challenge );
				$answer   = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
				$expected = hash_hmac( 'sha256', self::proof_text( $challenge ), $proof_key );
				if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || ! is_array( $answer ) || ! is_string( $answer['proof'] ?? null ) || ! hash_equals( $expected, $answer['proof'] ) ) {
					throw new VWS_Lifecycle_Error( __( 'Site verification failed. Save this account in the website plugin first, then retry. DNS or administrator verification is available for other projects.', 'live-support-tickets' ), 'lifecycle_proof', 409 ); }
				$a = self::authorized_account( $s, $request );
				$s->verify( (int) $a['id'], (int) $a['contactId'], $r['domain'], 'wordpress-challenge-v1' );
				$s->notify_services( (int) $a['id'] );
				return self::private_response( self::summary( $s, $a ) );
			} finally {
				$s->close(); }
		} catch ( VWS_Lifecycle_Error $e ) {
			return new WP_Error( $e->reason, $e->getMessage(), array( 'status' => $e->getCode() ) ); }
	}
	/** Public destination policy plus a pinned DNS answer; redirects/proxies cannot re-resolve to a private host. */
	public static function proof_request( string $endpoint, array $challenge ) {
		$fixture = apply_filters( 'pre_vws_lifecycle_proof_v1', null, $endpoint, $challenge );
		if ( null !== $fixture ) {
			return $fixture; }
		$p = wp_parse_url( $endpoint );
		if ( ! is_array( $p ) || 'https' !== ( $p['scheme'] ?? '' ) || ! wp_http_validate_url( $endpoint ) || ! function_exists( 'curl_init' ) || ! defined( 'CURLOPT_RESOLVE' ) || ! \WpOrg\Requests\Transport\Curl::test( array( 'ssl' => true ) ) ) {
			return new WP_Error( 'vws_proof_transport', __( 'Site verification requires a public HTTPS destination and the cURL transport.', 'live-support-tickets' ) ); }
		$host      = strtolower( $p['host'] );
		$addresses = array();
		foreach ( dns_get_record( $host, DNS_A | DNS_AAAA ) ?: array() as $record ) {
			if ( isset( $record['ip'] ) ) {
				$addresses[] = $record['ip'];
			} elseif ( isset( $record['ipv6'] ) ) {
				$addresses[] = $record['ipv6']; }
		}
		if ( ! $addresses ) {
			$addresses = gethostbynamel( $host ) ?: array(); }
		if ( ! $addresses ) {
			return new WP_Error( 'vws_proof_dns', __( 'The website DNS could not be verified.', 'live-support-tickets' ) ); }
		foreach ( $addresses as $address ) {
			if ( ! self::proof_ip( $address ) ) {
				return new WP_Error( 'vws_proof_destination', __( 'Site verification cannot access private or reserved network destinations.', 'live-support-tickets' ) ); }
		}
		$address   = str_contains( $addresses[0], ':' ) ? '[' . $addresses[0] . ']' : $addresses[0];
		$transport = static function ( &$url, &$headers, &$data, &$type, &$options ) use ( $endpoint ) {
			if ( $url === $endpoint ) {
				$options['transport'] = new \WpOrg\Requests\Transport\Curl();
			} };
		$pin       = static function ( $handle, $args, $url ) use ( $endpoint, $host, $address ) {
			if ( $url !== $endpoint ) {
				return; }
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Harden the WordPress HTTP transport with a validated DNS pin and no proxy or redirect.
			if ( ! curl_setopt( $handle, CURLOPT_RESOLVE, array( $host . ':443:' . $address ) ) || ! curl_setopt( $handle, CURLOPT_PROXY, '' ) || ! curl_setopt( $handle, CURLOPT_SSL_VERIFYPEER, true ) || ! curl_setopt( $handle, CURLOPT_SSL_VERIFYHOST, 2 ) || ! curl_setopt( $handle, CURLOPT_FOLLOWLOCATION, false ) ) {
				throw new VWS_Lifecycle_Error( __( 'The site-verification transport could not be secured.', 'live-support-tickets' ), 'lifecycle_transport', 503 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		};
		add_action( 'requests-requests.before_request', $transport, PHP_INT_MAX, 5 );
		add_action( 'http_api_curl', $pin, PHP_INT_MAX, 3 );
		try {
			return wp_safe_remote_post(
				$endpoint,
				array(
					'timeout'             => 10,
					'redirection'         => 0,
					'sslverify'           => true,
					'limit_response_size' => 4096,
					'headers'             => array( 'Content-Type' => 'application/json' ),
					'body'                => wp_json_encode( $challenge ),
				)
			); } finally {
			remove_action( 'requests-requests.before_request', $transport, PHP_INT_MAX );
			remove_action( 'http_api_curl', $pin, PHP_INT_MAX ); }
	}
	/** Reject mapped IPv6 and every non-global address, including shared carrier ranges. */
	public static function proof_ip( string $address ) {
		$packed = inet_pton( $address );
		if ( false === $packed || ( strlen( $packed ) === 16 && substr( $packed, 0, 12 ) === str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			return false; }
		return false !== filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE );
	}

	public static function proof_text( array $c ) {
		return implode( "\n", array( 'vws-site-proof-v1', $c['nonce'], $c['expires'], $c['site'], $c['provider'], $c['plugin'], $c['account_id'] ) ); }
	public static function plugins() {
		return array( 'videowhisper-live-streaming-integration', 'ppv-live-webcams', 'webcam-2way-videochat', 'picture-gallery', 'video-share-vod', 'paid-membership' ); }
	/** Returns null to preserve legacy registration while the global rollout gate is off. */
	public static function create_from_form( int $contact_id, array $form, array $options, ?string $preferred_name = null, ?string $project_plugin = null ) {
		$s = VWS_Lifecycle_Store::connect();
		try {
			$c = $s->config();
			if ( ! $c['enabled'] ) {
				return null; }
			$contact = self::contact( $contact_id );
			$plan    = VWS_Account_Quota::registration_plan( $s, (int) $contact->organizationId, $c );
			$policy  = VWS_Lifecycle_Policy::from_properties( $plan['properties'] );
			if ( is_wp_error( $policy ) || ( ! $policy['enabled'] && ! $plan['organization_override'] ) ) {
				throw new VWS_Lifecycle_Error( __( 'The free trial plan needs administrator configuration.', 'live-support-tickets' ), 'lifecycle_plan', 503 );
			}
			$domain = VWS_Lifecycle_Policy::domain( $form['fields']['Website']['value'] ?? '' );
			if ( is_wp_error( $domain ) ) {
				throw new VWS_Lifecycle_Error( $domain->get_error_message(), 'lifecycle_domain' ); }
			$limit = self::free_limit( $s, $contact, $policy['free_limit'] );
			$a     = $s->create( $contact_id, (int) $contact->organizationId, $domain, $plan['id'], $policy, $limit, $preferred_name, $project_plugin );
			if ( ! empty( $a['newly_created'] ) && ! $policy['enabled'] ) {
				$s->notify_services( (int) $a['id'] );
			}
			$status = $s->status( $a );
			/* translators: %s: account name. */
			$message = __( 'Account %s is available in My Accounts.', 'live-support-tickets' );
			if ( 'verification_required' === $status['state'] ) {
				/* translators: %s: account name. */
				$message = __( 'Account %s is ready for domain verification. Save its connection in your website plugin or contact support for an ownership review.', 'live-support-tickets' );
			}
			return array(
				'created'    => true,
				'account_id' => (int) $a['id'],
				'message'    => sprintf( $message, $a['name'] ),
			);
		} finally {
			$s->close(); }
	}
	/** Legacy callers receive the pool ceiling; mutation checks use current shared usage. */
	public static function free_limit( VWS_Lifecycle_Store $s, object $contact, int $fallback = 3 ) {
		return (int) ( VWS_Account_Quota::context( $s, (int) $contact->id, $fallback )['limit'] ?? 0 );
	}
}
