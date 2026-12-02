<?php
/** Site-bound contact-only sessions for optional non-streaming plugin connections. @package LiveSupportTickets */
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exceptions are escaped by native HTML handlers or serialized as REST errors.

class VWS_Lifecycle_Connection {
	public static function requested( array $params ) {
		return in_array( $params['connection_only'] ?? 0, array( 1, '1' ), true );
	}
	public static function supports_product( $slug ): bool {
		return is_string( $slug ) && array_key_exists( $slug, VWS_CRM_Connected_Projects::products() );
	}
	public static function validate_product( array $params ): ?WP_Error {
		if ( self::requested( $params ) && ! self::supports_product( $params['client_plugin'] ?? null ) ) {
			return self::product_error();
		}
		return null;
	}
	private static function product_error(): WP_Error {
		return new WP_Error( 'vws_connection_product', __( 'This CRM has not enabled connections for that plugin.', 'live-support-tickets' ), array( 'status' => 403 ) );
	}
	public static function issue( object $contact, array $params, array $updater = array() ) {
		if ( ! self::supports_product( $params['client_plugin'] ?? null ) ) {
			return self::product_error();
		}
		$site = VWS_Lifecycle_Policy::site( $params['client_site_url'] ?? '' );
		if ( is_wp_error( $site ) ) {
			return new WP_Error( 'vws_connection_site', $site->get_error_message(), array( 'status' => 400 ) ); }
		$token   = 'vwc_' . bin2hex( random_bytes( 32 ) );
		$expires = time() + 30 * DAY_IN_SECONDS;
		set_transient(
			'vws_connection_' . hash( 'sha256', $token ),
			array(
				'contact_id'   => (int) $contact->id,
				'contact_hash' => hash( 'sha256', strtolower( $contact->contact ) ),
				'site'       => $site,
				'plugin'     => $params['client_plugin'],
				'expires'    => $expires,
				'updater'    => $updater,
			),
			30 * DAY_IN_SECONDS
		);
		return new WP_REST_Response(
			array(
				'connection_token' => $token,
				'expires'          => $expires,
				'scope'            => 'site_connection.read',
			),
			200,
			array( 'Cache-Control' => 'private, no-store' )
		);
	}
	public static function routes() {
		register_rest_route(
			'video-live-support/v1',
			'/connection/registration-form',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( 'VWS_Connect_Registration', 'route' ),
			)
		);
		register_rest_route(
			'video-live-support/v1',
			'/connection/capabilities',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					$products = array_map( 'strval', array_keys( VWS_CRM_Connected_Projects::products() ) );
					return array( 'kind' => 'contact_only', 'products' => $products, 'updater_connection' => (bool) $products && (bool) apply_filters( 'vws_crm_updater_identity_available_v1', false ) );
				},
			)
		);
		foreach ( array( 'status', 'verify', 'disconnect' ) as $action ) {
			register_rest_route(
				'video-live-support/v1',
				'/connection/' . $action,
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'permission' ),
					'callback'            => array( __CLASS__, $action ),
				)
			); }
	}
	/** Reuse a verified Updater site after a separate, explicit plugin opt-in. */
	public static function from_updater( WP_REST_Request $request ) {
		$allowed = apply_filters( 'vws_crm_updater_identity_permission_v1', null, $request );
		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : new WP_Error( 'vws_updater_unavailable', __( 'A managed Updater connection is unavailable.', 'live-support-tickets' ), array( 'status' => 503 ) );
		}
		$body = $request->get_json_params();
		$site = VWS_Lifecycle_Policy::site( $body['site'] ?? '' );
		$slug = $body['plugin'] ?? null;
		$id = $body['account_id'] ?? null;
		$credential = $body['credential'] ?? null;
		if ( ! is_array( $body ) || true !== ( $body['report_plugin'] ?? false ) || empty( VWliveSupport::getOptions()['remoteConnectEnabled'] ) || ! self::supports_product( $slug ) || is_wp_error( $site ) || ! is_int( $id ) || $id < 1 || ! is_string( $credential ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $credential ) ) {
			return new WP_Error( 'vws_updater_request', __( 'A verified Updater connection and your approval are required.', 'live-support-tickets' ), array( 'status' => 400 ) );
		}
		$store = null;
		try {
			$store = VWS_Lifecycle_Store::connect();
			$digest = hash( 'sha256', $credential );
			$owner = apply_filters( 'vws_crm_updater_bound_owner_v1', null, $store, $id, $site, $digest );
			if ( ! is_object( $owner ) || empty( $owner->id ) ) {
				return new WP_Error( 'vws_updater_unavailable', __( 'A managed Updater connection is unavailable.', 'live-support-tickets' ), array( 'status' => 503 ) );
			}
			$identity = array( 'account' => $id, 'digest' => $digest );
			$rate = 'vws_updater_connect_' . hash( 'sha256', $id . '|' . $slug );
			if ( get_transient( $rate ) ) {
				return new WP_Error( 'vws_updater_rate', __( 'Wait a minute before reconnecting this plugin.', 'live-support-tickets' ), array( 'status' => 429 ) );
			}
			$session = array( 'contact_id' => (int) $owner->id, 'site' => $site, 'plugin' => $slug );
			$r = self::issue( $owner, array( 'client_plugin' => $slug, 'client_site_url' => $site ), $identity );
			$token = $r->get_data()['connection_token'];
			try {
				self::record_proof( $store, $session, $token, $identity );
			} catch ( Throwable $e ) {
				delete_transient( 'vws_connection_' . hash( 'sha256', $token ) );
				throw $e;
			}
			set_transient( $rate, 1, MINUTE_IN_SECONDS );
			return $r;
		} catch ( VWS_Lifecycle_Error $e ) {
			return new WP_Error( $e->reason, $e->getMessage(), array( 'status' => $e->getCode() ) );
		} finally {
			if ( $store ) {
				$store->close();
			}
		}
	}

	public static function permission( WP_REST_Request $request ) {
		$token   = $request->get_param( 'connection_token' );
		$session = is_string( $token ) && preg_match( '/\Avwc_[a-f0-9]{64}\z/', $token ) ? get_transient( 'vws_connection_' . hash( 'sha256', $token ) ) : null;
		if ( ! is_array( $session ) || ! is_int( $session['expires'] ?? null ) || ! is_int( $session['contact_id'] ?? null ) || $session['expires'] < time() || empty( VWliveSupport::getOptions()['remoteConnectEnabled'] ) || $session['site'] !== $request->get_param( 'site' ) || $session['plugin'] !== $request->get_param( 'plugin' ) ) {
			return new WP_Error( 'vws_connection_auth', __( 'This site connection expired or is invalid. Request a fresh email login code.', 'live-support-tickets' ), array( 'status' => 403 ) ); }
		try {
			$contact = VWS_Lifecycle::contact( $session['contact_id'] );
			self::verify_updater_link( $session );
			if ( isset( $session['contact_hash'] ) && ! hash_equals( $session['contact_hash'], hash( 'sha256', strtolower( $contact->contact ) ) ) ) {
				return new WP_Error( 'vws_connection_auth', __( 'The contact changed. Connect again with a fresh email code.', 'live-support-tickets' ), array( 'status' => 403 ) );
			}
		} catch ( VWS_Lifecycle_Error $e ) {
			return new WP_Error( 'vws_connection_auth', __( 'This contact connection needs review.', 'live-support-tickets' ), array( 'status' => 403 ) ); }
		$request->set_param( '_vws_connection', $session );
		return true;
	}
	public static function disconnect( WP_REST_Request $request ) {
		delete_transient( 'vws_connection_' . hash( 'sha256', $request->get_param( 'connection_token' ) ) );
		return new WP_REST_Response( array( 'state' => 'disconnected' ), 200, array( 'Cache-Control' => 'private, no-store' ) );
	}
	public static function status( WP_REST_Request $request ) {
		$authorized = self::permission( $request );
		if ( is_wp_error( $authorized ) ) {
			return $authorized; }
		$session = $request->get_param( '_vws_connection' );
		$links = array_replace( VWS_Lifecycle::links(), VWS_Lifecycle_Connection_Support::links( $session ) );
		unset( $links['renew_url'] );
		try {
			$s = VWS_Lifecycle_Store::connect(); try {
				$c       = VWS_Lifecycle::contact( $session['contact_id'] );
				$config  = $s->config();
				$r       = $config['enabled'] && $c->organizationId ? $s->record( 'organization', (int) $c->organizationId ) : null;
				$plan    = $c->organizationId ? $s->organization_plan( (int) $c->organizationId ) : null;
				$current = $c->organizationId ? ( $s->query( 'SELECT organizationPlanId FROM organizations WHERE id=?', 'i', array( (int) $c->organizationId ) )['rows'][0]['organizationPlanId'] ?? 0 ) : 0;
				$state   = $r && $config['enabled'] ? VWS_Lifecycle_Policy::evaluate( $r, $r['policy'], $s->now(), (int) $current, true ) : array(
					'state'             => 'legacy',
					'due_at'            => 0,
					'remaining_seconds' => null,
				);
				if ( 'paused' === $state['state'] ) {
					$state['state'] = 'trial_ended'; }
				$offer = apply_filters( 'vws_crm_connected_trial_offer_v1', null, $s, $session, $request->get_param( 'connection_token' ) );
				$account = VWS_CRM_Connected_Projects::connected_account( $s, $session, $request->get_param( 'connection_token' ) );

				return new WP_REST_Response(
					array_merge(
						$state,
						$links,
						array(
							'contract'          => 1,
							'scope'             => 'site_connection.read',
							'organization_plan' => $plan['name'] ?? '',
							'checked_at'        => $s->now(),
							'bonus_offer'       => $offer,
							'site_account'      => $account,
						)
					),
					200,
					array( 'Cache-Control' => 'private, no-store' )
				);
			} finally {
				$s->close(); }
		} catch ( VWS_Lifecycle_Error $e ) {
			// The support connection is independent of the optional account database.
			return new WP_REST_Response(
				$links + array( 'contract' => 1, 'scope' => 'site_connection.read', 'state' => 'unavailable', 'checked_at' => time() ),
				200,
				array( 'Cache-Control' => 'private, no-store' )
			); }
	}
	public static function verify( WP_REST_Request $request ) {
		$authorized = self::permission( $request );
		if ( is_wp_error( $authorized ) ) {
			return $authorized; }
		try {
			$session   = $request->get_param( '_vws_connection' );
			$token     = $request->get_param( 'connection_token' );
			$proof_key = $request->get_param( 'proof_key' );
			if ( ! is_string( $proof_key ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $proof_key ) ) {
				throw new VWS_Lifecycle_Error( __( 'Update the website connection client and retry domain verification.', 'live-support-tickets' ), 'lifecycle_proof_key', 409 ); }
			$key = 'vws_connection_proof_' . hash( 'sha256', $session['site'] . $session['plugin'] );
			if ( get_transient( $key ) ) {
				throw new VWS_Lifecycle_Error( __( 'Wait a minute before requesting another site verification.', 'live-support-tickets' ), 'lifecycle_rate', 429 ); }
			set_transient( $key, 1, MINUTE_IN_SECONDS );
			$challenge = array(
				'version'    => 1,
				'nonce'      => bin2hex( random_bytes( 24 ) ),
				'expires'    => time() + 60,
				'site'       => $session['site'],
				'provider'   => untrailingslashit( home_url() ),
				'plugin'     => $session['plugin'],
				'account_id' => 0,
			);
			$response  = VWS_Lifecycle::proof_request( add_query_arg( 'rest_route', '/videowhisper-connection/v1/proof', $session['site'] ), $challenge );
			$answer    = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || ! is_string( $answer['proof'] ?? null ) || ! hash_equals( hash_hmac( 'sha256', VWS_Lifecycle::proof_text( $challenge ), $proof_key ), $answer['proof'] ) ) {
				throw new VWS_Lifecycle_Error( __( 'The connected site could not be verified.', 'live-support-tickets' ), 'lifecycle_proof', 409 ); }
			$authorized = self::permission( $request );
			if ( is_wp_error( $authorized ) ) {
				return $authorized; }
			$s = VWS_Lifecycle_Store::connect(); try {
				self::record_proof( $s, $session, $token, $session['updater'] ?? array() );
			} finally {
				$s->close(); }
			return self::status( $request );
		} catch ( VWS_Lifecycle_Error $e ) {
			return new WP_Error( $e->reason, $e->getMessage(), array( 'status' => $e->getCode() ) ); }
	}
	/** Keep the latest verified, explicitly reported product for this contact and website. */
	private static function record_proof( VWS_Lifecycle_Store $store, array $session, string $token, array $updater ): void {
		if ( ! $store->config()['prepared'] ) {
			throw new VWS_Lifecycle_Error( __( 'Ask the CRM administrator to prepare optional connection storage.', 'live-support-tickets' ), 'lifecycle_prepare', 409 );
		}
		$domain = VWS_Lifecycle_Policy::domain( $session['site'] );
		$scopes = array( 'contact:' . $session['contact_id'], 'domain:' . $domain );
		if ( $updater ) {
			$scopes[] = 'pro-account:' . $updater['account'];
		}
		$store->locks(
			$scopes,
			static function () use ( $store, $domain, $session, $token, $updater ) {
				self::verify_updater_link( array( 'updater' => $updater ) + $session, $store );
				$store->transaction(
					static function () use ( $store, $domain, $session, $token, $updater ) {
						$prior = $store->query( 'SELECT contact_id,meta FROM vws_lifecycle_sites WHERE domain=? AND plugin=? FOR UPDATE', 'ss', array( $domain, $session['plugin'] ) )['rows'][0] ?? null;
						if ( $prior && (int) $prior['contact_id'] !== $session['contact_id'] ) {
							throw new VWS_Lifecycle_Error( __( 'This site connection needs an ownership review.', 'live-support-tickets' ), 'lifecycle_owner', 409 );
						}
						$meta = $prior ? json_decode( $prior['meta'], true ) : array();
						$meta = is_array( $meta ) ? $meta : array();
						$meta['bonus_proof'] = hash( 'sha256', $token );
						if ( $updater ) {
							$meta['support_account_id'] = $updater['account'];
						} else {
							unset( $meta['support_account_id'] );
						}
						if ( ! $prior ) {
							$store->query( 'INSERT INTO vws_lifecycle_sites (domain,contact_id,plugin,site_url,consented_at,verified_at,meta) VALUES (?,?,?,?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP(),?)', 'sisss', array( $domain, $session['contact_id'], $session['plugin'], $session['site'], wp_json_encode( $meta ) ) );
						} else {
							$store->query( 'UPDATE vws_lifecycle_sites SET site_url=?,verified_at=UNIX_TIMESTAMP(),meta=? WHERE domain=? AND plugin=? AND contact_id=?', 'ssssi', array( $session['site'], wp_json_encode( $meta ), $domain, $session['plugin'], $session['contact_id'] ) );
						}
					}
				);
			}
		);
	}

	/** Recheck the account after Updater disconnects, moves domains or rotates credentials. */
	public static function verify_updater_link( array $session, ?VWS_Lifecycle_Store $store = null ): void {
		$link = $session['updater'] ?? array();
		if ( ! $link ) {
			return;
		}
		$owned = ! $store;
		$store = $store ?? VWS_Lifecycle_Store::connect();
		try {
			$owner = apply_filters( 'vws_crm_updater_bound_owner_v1', null, $store, $link['account'], $session['site'], $link['digest'] );
			if ( ! is_object( $owner ) || (int) ( $owner->id ?? 0 ) !== $session['contact_id'] ) {
				throw new VWS_Lifecycle_Error( __( 'Reconnect the website in VideoWhisper Updater.', 'live-support-tickets' ), 'vws_connection_auth', 403 );
			}
		} finally {
			if ( $owned ) {
				$store->close();
			}
		}
	}

	/** Review explicitly verified connections on the CRM contact screen. */
	public static function show_reported_plugins( int $contact_id ): void {
		if ( ! current_user_can( 'manage_options' ) || $contact_id < 1 ) {
			return;
		}
		$store = null;
		try {
			$store = VWS_Lifecycle_Store::connect();
			$rows = $store->config()['prepared'] ? $store->query( 'SELECT plugin,site_url,verified_at FROM vws_lifecycle_sites WHERE contact_id=? AND verified_at>0 ORDER BY verified_at DESC LIMIT 30', 'i', array( $contact_id ) )['rows'] : array();
		} catch ( VWS_Lifecycle_Error $e ) {
			return;
		} finally {
			if ( $store ) {
				$store->close();
			}
		}
		if ( $rows ) {
			echo '<h3>' . esc_html__( 'Reported plugin connections', 'live-support-tickets' ) . '</h3><ul>';
			foreach ( $rows as $row ) {
				$name = $row['plugin'];
				echo '<li>' . esc_html( $name ) . ' · ' . esc_html( $row['site_url'] ) . ' · ' . esc_html( wp_date( get_option( 'date_format' ), (int) $row['verified_at'] ) ) . '</li>';
			}
			echo '</ul>';
		}
	}

}
