<?php
/**
 * Preserve public setup context across the CRM's existing native sign-in.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

final class VWS_Lifecycle_Connection_Support {
	private const COOKIE = '__Host-vws_support_context';

	private const PRODUCT_LABELS = array(
		'videowhisper-video-conference'     => 'VideoWhisper Video Conference',
		'picture-gallery'                  => 'Picture Gallery',
		'video-share-vod'                  => 'Video Share VOD',
		'paid-membership'                  => 'MicroPayments',
		'fanspaysite'                      => 'FansPaysite',
		'video-posts-webcam-recorder'      => 'Video Posts Recorder',
		'video-comments-webcam-recorder'   => 'Video Comments Recorder',
		'videowhisper-video-for-tutor-lms' => 'Video for Tutor LMS',
	);

	public static function product_label( string $slug ): string {
		return self::PRODUCT_LABELS[ $slug ] ?? $slug;
	}

	public static function boot(): void {
		add_action( 'admin_post_vws_connect_support', array( __CLASS__, 'open' ) );
		add_action( 'admin_post_nopriv_vws_connect_support', array( __CLASS__, 'open' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), PHP_INT_MAX, 3 );
		add_action( 'admin_post_vws_connected_inquiry', array( __CLASS__, 'inquiry' ) );
		add_action( 'admin_post_nopriv_vws_connected_inquiry', array( __CLASS__, 'inquiry' ) );
		add_action( 'rest_api_init', static function () {
			register_rest_route(
				'video-live-support/v1',
				'/connection/support',
				array(
					'methods'             => 'POST',
					'permission_callback' => array( 'VWS_Lifecycle_Connection', 'permission' ),
					'callback'            => array( __CLASS__, 'prepare' ),
				)
			);

		} );
	}

	public static function links( array $session ): array {
		$links = array();
		foreach ( array(
			'inquiry'  => 'support_login_url',
			'previous' => 'conversations_url',
			'downloads' => 'downloads_login_url',
		) as $view => $key ) {
			$intent = array(
				'view'    => $view,
				'site'    => $session['site'],
				'plugin'  => $session['plugin'],
				'expires' => time() + DAY_IN_SECONDS,
			);
			$links[ $key ] = self::link( $intent );
		}
		$links['support_url'] = self::destination(
			array(
				'view'   => 'inquiry',
				'site'   => $session['site'],
				'plugin' => $session['plugin'],
			)
		);
		return $links + array( 'support_intake' => self::available() );
	}

	private static function link( array $intent ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Signed, URL-safe intent. Private diagnostics are stored server-side.
		$body = rtrim( strtr( base64_encode( wp_json_encode( $intent ) ), '+/', '-_' ), '=' );
		return add_query_arg(
			array(
				'action'  => 'vws_connect_support',
				'context' => $body . '.' . hash_hmac( 'sha256', 'vws-support-context-v1|' . $body, wp_salt( 'auth' ) ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	private static function destination( array $intent ): string {
		if ( 'intake' === $intent['view'] ) {
			return add_query_arg( array( 'action' => 'vws_connected_inquiry', 'request' => $intent['request'] ), admin_url( 'admin-post.php' ) );
		}
		if ( 'downloads' === $intent['view'] ) {
			return self::downloads_url();
		}
		$options = VWliveSupport::getOptions();
		$support = ! empty( $options['p_videowhisper_support'] ) ? get_permalink( (int) $options['p_videowhisper_support'] ) : false;
		$support = $support ?: home_url( '/' );
		if ( 'previous' === $intent['view'] ) {
			$page = ! empty( $options['p_videowhisper_support_conversations'] ) ? get_permalink( (int) $options['p_videowhisper_support_conversations'] ) : false;
			return $page ?: add_query_arg( 'list', '1', $support );
		}
		return add_query_arg(
			array(
				'Website' => $intent['site'],
				'Plugin'  => self::product_label( $intent['plugin'] ),
			),
			$support
		);
	}

	/** Use the site's configured Downloads page when available. */
	public static function downloads_url(): string {
		$id = (int) ( VWliveSupport::getOptions()['p_videowhisper_support_downloads'] ?? 0 );
		return ( $id ? get_permalink( $id ) : false ) ?: home_url( '/downloads/' );
	}

	private static function intent( string $context ): ?array {
		if ( strlen( $context ) > 3500 || ! preg_match( '/\A([A-Za-z0-9_-]+)\.([a-f0-9]{64})\z/', $context, $parts ) || ! hash_equals( hash_hmac( 'sha256', 'vws-support-context-v1|' . $parts[1], wp_salt( 'auth' ) ), $parts[2] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode the bounded, signed context after verifying its integrity.
		$json  = base64_decode( strtr( $parts[1], '-_', '+/' ), true );
		$value = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $value ) || ! in_array( $value['view'] ?? '', array( 'inquiry', 'previous', 'downloads', 'intake' ), true ) || ! is_string( $value['plugin'] ?? null ) || ! VWS_Lifecycle_Connection::supports_product( $value['plugin'] ) || ! is_int( $value['expires'] ?? null ) || $value['expires'] < time() || is_wp_error( VWS_Lifecycle_Policy::site( $value['site'] ?? '' ) ) ) {
			return null;
		}
		if ( 'intake' === $value['view'] && ! self::valid_id( $value['request'] ?? null ) ) {
			return null;
		}
		return $value;
	}

	private static function cookie( string $value, int $expires ): void {
		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => '/',
				'secure'   => true,
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	public static function open(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A signed context is validated below. This GET never authenticates or mutates CRM records.
		$context = isset( $_GET['context'] ) && is_string( $_GET['context'] ) ? sanitize_text_field( wp_unslash( $_GET['context'] ) ) : '';
		$intent  = self::intent( $context );
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		if ( ! $intent ) {
			wp_safe_redirect( home_url( '/' ), 303 );
			exit;
		}
		$url = self::destination( $intent );
		if ( ! is_user_logged_in() && ( 'intake' !== $intent['view'] || ! VWS_Lifecycle_Portal::session() ) ) {
			self::cookie( $context, min( $intent['expires'], time() + 30 * MINUTE_IN_SECONDS ) );
			$url = wp_login_url( $url );
		}
		wp_safe_redirect( $url, 303 );
		exit;
	}

	public static function login_redirect( $url, $requested, $user ) {
		if ( ! $user instanceof WP_User || user_can( $user, 'manage_options' ) || ! is_string( $_COOKIE[ self::COOKIE ] ?? null ) ) {
			return $url;
		}
		$intent = self::intent( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) );
		if ( $intent ) {
			self::cookie( '', time() - HOUR_IN_SECONDS );
			return self::destination( $intent );
		}
		return $url;
	}
	private static function valid_id( $id ): bool {
		return is_string( $id ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/', $id );
	}

	private static function request_key( string $id ): string {
		return 'vws_connected_support_' . hash( 'sha256', $id );
	}

	private static function available(): bool {
		try {
			VWS_Lifecycle::require_wp_storage( array( 'vws_lifecycle_messages' ) );
			return true;
		} catch ( VWS_Lifecycle_Error $e ) {
			return false;
		}
	}

	/** Accept bounded, explicitly selected inventory. Keep the diagnostic payload out of URLs. */
	public static function prepare( WP_REST_Request $request ) {
		if ( strlen( $request->get_body() ) > 65536 ) {
			return new WP_Error( 'vws_support_size', __( 'The selected support details are too large.', 'live-support-tickets' ), array( 'status' => 413 ) );
		}
		$allowed = VWS_Lifecycle_Connection::permission( $request );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$session = $request->get_param( '_vws_connection' );
		if ( 1 !== $request->get_param( 'main_app' ) ) {
			return self::prepare_draft( $request, $session );
		}

		try {
			$kind = 'setup';
			$token = $request->get_param( 'connection_token' );
			try {
				$store = VWS_Lifecycle_Store::connect();
				try {
					if ( ! empty( $session['updater']['account'] ) ) {
						VWS_Lifecycle_Connection::verify_updater_link( $session, $store );
						$owned = $store->account( (int) $session['updater']['account'], $session['contact_id'] );
						$account = VWS_Lifecycle::summary( $store, $owned );
					} else {
						$account = VWS_CRM_Connected_Projects::connected_account( $store, $session, $token, true );
					}
					if ( $account && false === $account['quota_applies'] ) {
						$kind = 'support';
					}
				} finally {
					$store->close();
				}
			} catch ( VWS_Lifecycle_Error $unavailable ) {
				// The connected inquiry remains available when the optional account store is offline.
			}
			$session['connection'] = hash( 'sha256', $token );
			return self::prepare_draft( $request, $session, VWS_Lifecycle::contact( $session['contact_id'] ), $kind );
		} catch ( VWS_Lifecycle_Error $error ) {
			return new WP_Error( $error->reason, $error->getMessage(), array( 'status' => (int) $error->getCode() ) );
		}
	}


	/** Prepare a native inquiry or handoff after the caller validates the connected identity. */
	public static function prepare_draft( WP_REST_Request $request, array $session, ?object $contact = null, string $kind = 'setup' ) {
		if ( ! self::available() ) {
			return new WP_Error( 'vws_support_storage', __( 'The connected support form needs administrator setup.', 'live-support-tickets' ), array( 'status' => 503 ) );
		}
		$rate = 'vws_connected_support_rate_' . $session['contact_id'];
		$attempts = (int) get_transient( $rate );
		if ( $attempts >= 8 ) {
			return new WP_Error( 'vws_support_rate', __( 'Wait before opening another support request.', 'live-support-tickets' ), array( 'status' => 429 ) );
		}
		$diagnostics = array();
		foreach ( array( 'videowhisper_plugins', 'all_plugins', 'theme' ) as $key ) {
			$submitted = $request->get_param( $key );
			if ( null === $submitted ) {
				continue;
			}
			if ( ! is_array( $submitted ) || ! array_is_list( $submitted ) || count( $submitted ) > ( 'theme' === $key ? 1 : 300 ) ) {
				return new WP_Error( 'vws_support_shape', __( 'The selected site details could not be read.', 'live-support-tickets' ), array( 'status' => 400 ) );
			}
			foreach ( $submitted as $item ) {
				if ( ! is_array( $item ) || ! is_string( $item['name'] ?? null ) || strlen( $item['name'] ) > 180 || ! is_string( $item['version'] ?? null ) || strlen( $item['version'] ) > 60 || ! in_array( $item['status'] ?? null, array( 'active', 'inactive', 'network-active' ), true ) ) {
					return new WP_Error( 'vws_support_shape', __( 'The selected site details could not be read.', 'live-support-tickets' ), array( 'status' => 400 ) );
				}
				$diagnostics[ $key ][] = array(
					'name'    => sanitize_text_field( $item['name'] ),
					'version' => sanitize_text_field( $item['version'] ),
					'status'  => $item['status'],
				);
			}
		}
		set_transient( $rate, $attempts + 1, 15 * MINUTE_IN_SECONDS );
		if ( $contact ) {
			$review = apply_filters( 'vws_crm_connected_support_review_v1', null, $contact, $session, $diagnostics, $request->get_param( 'message' ), $kind );
			if ( $review instanceof WP_REST_Response ) {
				return $review;
			}
			if ( ! $request->get_param( 'connection_token' ) ) {
				return new WP_Error( 'vws_support_review_unavailable', __( 'Support handoff is unavailable. Open the support page directly.', 'live-support-tickets' ), array( 'status' => 409 ) );
			}
		}
		$id = bin2hex( random_bytes( 32 ) );
		$expires = time() + 30 * MINUTE_IN_SECONDS;
		if ( ! set_transient( self::request_key( $id ), array(
			'connection'  => hash( 'sha256', $request->get_param( 'connection_token' ) ),
			'contact_id'  => $session['contact_id'],
			'diagnostics' => $diagnostics,
			'site'        => $session['site'],
			'plugin'      => $session['plugin'],
			'expires'     => $expires,
		), 30 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'vws_support_storage', __( 'The support request could not be prepared. Try again.', 'live-support-tickets' ), array( 'status' => 503 ) );
		}
		$url = self::link( array( 'view' => 'intake', 'site' => $session['site'], 'plugin' => $session['plugin'], 'request' => $id, 'expires' => $expires ) );
		return new WP_REST_Response( array( 'inquiry_url' => $url ), 200, array( 'Cache-Control' => 'private, no-store' ) );
	}

	private static function purposes(): array {
		return array(
			'issue'         => __( 'Troubleshoot an issue', 'live-support-tickets' ),
			'clarification' => __( 'Ask for clarification', 'live-support-tickets' ),
			'feature'       => __( 'Suggest or request a feature', 'live-support-tickets' ),
			'upgrade'       => __( 'Ask about a service or upgrade', 'live-support-tickets' ),
		);
	}

	private static function diagnostic_labels(): array {
		return array(
			'videowhisper_plugins' => __( 'VideoWhisper plugins', 'live-support-tickets' ),
			'all_plugins'         => __( 'All installed plugins', 'live-support-tickets' ),
			'theme'               => __( 'Active theme', 'live-support-tickets' ),
		);
	}

	private static function diagnostic_text( array $items ): string {
		$states = array(
			'active'         => __( 'Active', 'live-support-tickets' ),
			'inactive'       => __( 'Installed, inactive', 'live-support-tickets' ),
			'network-active' => __( 'Network active', 'live-support-tickets' ),
		);
		$lines = array();
		foreach ( $items as $item ) {
			/* translators: 1: plugin or theme name, 2: version, 3: activation status. */
			$lines[] = sprintf( __( '%1$s %2$s (%3$s)', 'live-support-tickets' ), $item['name'], $item['version'], $states[ $item['status'] ] );
		}
		return implode( "\n", $lines );
	}

	/** Display a private review. Only the authenticated matching contact can open the conversation. */
	public static function inquiry(): void {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( "Content-Security-Policy: frame-ancestors 'none'; form-action 'self'" );
		$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact opaque ID checked by valid_id(); POST requires a contact-bound nonce below.
		$id = wp_unslash( 'POST' === $method ? ( $_POST['request'] ?? '' ) : ( $_GET['request'] ?? '' ) );
		if ( ! self::valid_id( $id ) || ! ( is_user_logged_in() || VWS_Lifecycle_Portal::session() ) ) {
			wp_die( esc_html__( 'Open the request from the connected plugin and sign in to VideoWhisper.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
		}
		try {
			$contact = VWS_Lifecycle_Customer::owner();
			$data = get_transient( self::request_key( $id ) );
			$session = is_array( $data ) ? get_transient( 'vws_connection_' . $data['connection'] ) : false;
			if ( ! is_array( $data ) || $data['expires'] < time() || ! VWS_Lifecycle_Connection::supports_product( $data['plugin'] ?? null ) || $data['contact_id'] !== (int) $contact->id || ! is_array( $session ) || $session['contact_id'] !== $data['contact_id'] || $session['expires'] < time() || empty( VWliveSupport::getOptions()['remoteConnectEnabled'] ) || ! hash_equals( $session['contact_hash'] ?? '', hash( 'sha256', strtolower( $contact->contact ) ) ) ) {
				throw new VWS_Lifecycle_Error( __( 'This private request expired or belongs to another contact. Open a new request from the connected plugin.', 'live-support-tickets' ), 'vws_support_owner', 403 );
			}
			VWS_Lifecycle_Connection::verify_updater_link( $session );
			$nonce = 'vws_connected_support_' . $id;
			if ( 'POST' === $method ) {
				if ( is_user_logged_in() ) {
					check_admin_referer( $nonce );
				} else {
					VWS_Lifecycle_Portal::verify_csrf( (int) $contact->id );
				}
				$in = wp_unslash( $_POST );
				$purpose = is_string( $in['purpose'] ?? null ) ? $in['purpose'] : '';
				$message = is_string( $in['message'] ?? null ) ? sanitize_textarea_field( $in['message'] ) : '';
				if ( ! isset( self::purposes()[ $purpose ] ) || '' === $message || strlen( $message ) > 10000 ) {
					throw new VWS_Lifecycle_Error( __( 'Choose a purpose and enter your question or issue.', 'live-support-tickets' ), 'vws_support_message', 400 );
				}
				$fields = array(
					'Website' => $data['site'],
					'Plugin'  => self::product_label( $data['plugin'] ),
					'Inquiry purpose' => self::purposes()[ $purpose ],
				);
				foreach ( self::diagnostic_labels() as $key => $label ) {
					if ( '1' === ( $in[ $key ] ?? '' ) && ! empty( $data['diagnostics'][ $key ] ) ) {
						$fields[ $label ] = self::diagnostic_text( $data['diagnostics'][ $key ] );
					}
				}
				$options = VWliveSupport::getOptions();
				$department = VWS_Support_Departments::pick( $options, VWliveSupport::departments( 0, 0, 0, $options ) );
				$tid = VWS_Lifecycle_Customer::create_conversation(
					hash( 'sha256', 'vws-connected-inquiry|' . $id ),
					$contact,
					(int) $department['value'],
					array( 'created_contact' => (int) $contact->id, 'created_by' => 'connected_plugin_support', 'purpose' => $purpose, 'fields' => $fields ),
					$message
				);
				VWliveSupport::updateCounters();
				wp_safe_redirect( add_query_arg( 'ticket', $tid, self::destination( array( 'view' => 'previous' ) ) ), 303 );
				exit;
			}
			$html = '<h1>' . esc_html__( 'Connected plugin support', 'live-support-tickets' ) . '</h1><p>' . esc_html( self::product_label( $data['plugin'] ) ) . '<br>' . esc_html( $data['site'] ) . '</p>';
			$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_connected_inquiry"><input type="hidden" name="request" value="' . esc_attr( $id ) . '">';
			$html .= is_user_logged_in() ? wp_nonce_field( $nonce, '_wpnonce', false, false ) : '<input type="hidden" name="portal_csrf" value="' . esc_attr( VWS_Lifecycle_Portal::csrf( (int) $contact->id ) ) . '">';
			$html .= '<p><label>' . esc_html__( 'Inquiry purpose', 'live-support-tickets' ) . '<br><select name="purpose" required><option value="">' . esc_html__( 'Choose a purpose', 'live-support-tickets' ) . '</option>';
			foreach ( self::purposes() as $key => $title ) {
				$html .= '<option value="' . esc_attr( $key ) . '">' . esc_html( $title ) . '</option>';
			}
			$html .= '</select></label></p><p><label>' . esc_html__( 'Question or issue', 'live-support-tickets' ) . '<br><textarea name="message" rows="7" cols="48" style="box-sizing:border-box;max-width:100%" maxlength="10000" required></textarea></label></p>';
			foreach ( self::diagnostic_labels() as $key => $label ) {
				if ( ! empty( $data['diagnostics'][ $key ] ) ) {
					$html .= '<details><summary>' . esc_html( $label ) . '</summary><p><label><input type="checkbox" name="' . esc_attr( $key ) . '" value="1" checked> ' . esc_html__( 'Include these details in the conversation', 'live-support-tickets' ) . '</label></p><pre style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html( self::diagnostic_text( $data['diagnostics'][ $key ] ) ) . '</pre></details>';
				}
			}
			$html .= '<p><button class="button button-primary" type="submit">' . esc_html__( 'Send support request', 'live-support-tickets' ) . '</button></p></form>';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The HTML has final-context escaping and native nonce markup.
			wp_die( $html, esc_html__( 'Connected plugin support', 'live-support-tickets' ), array( 'response' => 200 ) );
		} catch ( VWS_Lifecycle_Error $e ) {
			wp_die( esc_html( $e->getMessage() ), '', array( 'response' => (int) $e->getCode() ) );
		}
	}

}
