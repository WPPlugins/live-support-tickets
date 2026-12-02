<?php
/**
 * Email-proof trial-only portal. Never creates a WordPress/CRM login or exposes account credentials.
 *
 * @package LiveSupportTickets
 */
defined( 'ABSPATH' ) || exit;
class VWS_Lifecycle_Portal {
	const COOKIE = 'vws_trial_portal';
	private static function session_cookie() {
		return 'local' === wp_get_environment_type() ? self::COOKIE : '__Host-' . self::COOKIE;
	}
	private static function flow_cookie() {
		return 'local' === wp_get_environment_type() ? 'vws_trial_flow' : '__Host-vws_trial_flow';
	}
	private static function flow_token() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Exact opaque credential codec; never normalize a credential.
		$token = $_COOKIE[ self::flow_cookie() ] ?? '';
		return is_string( $token ) && preg_match( '/\A[a-f0-9]{64}\z/', $token ) ? $token : '';
	}
	private static function flow_csrf() {
		$token = self::flow_token();
		return $token ? hash_hmac( 'sha256', 'vws-trial-login-v1', $token ) : '';
	}
	/** Bind email proof to the requesting browser, without creating a login. */
	private static function issue_flow( string $email ) {
		$token = bin2hex( random_bytes( 32 ) );
		$expires = time() + 10 * MINUTE_IN_SECONDS;
		if ( ! set_transient( 'vws_trial_flow_' . hash( 'sha256', $token ), array( 'email_hash' => hash( 'sha256', $email ), 'expires' => $expires ), 10 * MINUTE_IN_SECONDS ) || ! setcookie( self::flow_cookie(), $token, array( 'expires' => $expires, 'path' => '/', 'secure' => is_ssl() || 'local' !== wp_get_environment_type(), 'httponly' => true, 'samesite' => 'Strict' ) ) ) {
			throw new VWS_Lifecycle_Error( __( 'Trial email access needs administrator database preparation.', 'live-support-tickets' ), 'lifecycle_code_store', 503 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
	}
	private static function verify_flow( string $email, $csrf ) {
		$token = self::flow_token();
		$flow = $token ? get_transient( 'vws_trial_flow_' . hash( 'sha256', $token ) ) : null;
		if ( ! is_array( $flow ) || ! is_int( $flow['expires'] ?? null ) || $flow['expires'] < time() || ! is_string( $flow['email_hash'] ?? null ) || ! hash_equals( $flow['email_hash'], hash( 'sha256', $email ) ) || ! is_string( $csrf ) || ! hash_equals( self::flow_csrf(), $csrf ) ) {
			throw new VWS_Lifecycle_Error( __( 'Request a new email code in this browser before confirming trial access.', 'live-support-tickets' ), 'lifecycle_login_csrf', 403 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
	}
	public static function boot() {
		add_action( 'delete_expired_transients', array( __CLASS__, 'cleanup_codes' ) );
		add_action(
			'template_redirect',
			static function () {
				$post = get_queried_object();
				if ( isset( $_COOKIE[ self::session_cookie() ] ) || ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'videowhisper_support_accounts' ) ) ) {
					if ( ! defined( 'DONOTCACHEPAGE' ) ) {
								define( 'DONOTCACHEPAGE', true );
					} nocache_headers(); }
			},
			1
		);
		add_action( 'admin_post_nopriv_vws_trial_portal', array( __CLASS__, 'post' ) );
		add_action( 'admin_post_vws_trial_portal', array( __CLASS__, 'post' ) );
		add_action( 'admin_post_nopriv_vws_lifecycle_customer', array( 'VWS_Lifecycle_Customer', 'post' ) );
	}
	public static function session() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Exact 64-hex credential codec below rejects escaping, controls and nonstrings; never normalize a credential.
		$token = $_COOKIE[ self::session_cookie() ] ?? '';
		if ( ! is_string( $token ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $token ) ) {
			return null; }
		$data = get_transient( 'vws_trial_portal_' . hash( 'sha256', $token ) );
		if ( ! is_array( $data ) || $data['expires'] < time() ) {
			return null; }
		return array_merge( $data, array( 'token' => $token ) );
	}
	public static function contact() {
		$data = self::session();
		if ( ! $data ) {
			throw new VWS_Lifecycle_Error( __( 'Your trial-management session expired. Request a new email code.', 'live-support-tickets' ), 'lifecycle_portal', 403 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		$c = VWS_Lifecycle::contact( $data['contact_id'] );
		if ( 'email' !== $c->type || ! hash_equals( $data['email_hash'], hash( 'sha256', strtolower( $c->contact ) ) ) ) {
			throw new VWS_Lifecycle_Error( __( 'Your contact changed. Request a fresh email code.', 'live-support-tickets' ), 'lifecycle_portal', 403 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		return $c;
	}
	public static function csrf( int $id ) {
		$s = self::session();
		return $s ? hash_hmac( 'sha256', 'vws-trial-action-v1|' . $id, $s['token'] ) : ''; }
	public static function verify_csrf( int $id ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification.Missing -- This validates the dedicated trial-session CSRF MAC, not a WordPress login nonce.
		$value = $_POST['portal_csrf'] ?? '';
		if ( ! is_string( $value ) || ! self::session() || ! hash_equals( self::csrf( $id ), $value ) ) {
			throw new VWS_Lifecycle_Error( __( 'This trial form expired. Reload it before continuing.', 'live-support-tickets' ), 'lifecycle_csrf', 403 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
	}
	public static function render() {
		nocache_headers();
		if ( self::session() ) {
			return VWS_Lifecycle_Customer::render() . '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_trial_portal"><input type="hidden" name="operation" value="logout"><input type="hidden" name="portal_csrf" value="' . esc_attr( self::csrf( 0 ) ) . '">' . wp_nonce_field( 'vws_trial_portal', '_wpnonce', true, false ) . '<button class="ui button">' . esc_html__( 'End trial-only session', 'live-support-tickets' ) . '</button></form>'; }
		$s = VWS_Lifecycle_Store::connect();
		try {
			if ( ! $s->config()['prepared'] ) {
				return '';
			}
		} finally {
			$s->close(); }
		$html = '<section class="ui segment"><h3>' . esc_html__( 'Manage a trial by email', 'live-support-tickets' ) . '</h3><p>' . esc_html__( 'Request a short-lived code to manage trial renewals and pauses. This grants no WordPress login, billing access or account credentials.', 'live-support-tickets' ) . '</p>';
		foreach ( array(
			'request' => __( 'Email me a trial access code', 'live-support-tickets' ),
			'confirm' => __( 'Open trial management', 'live-support-tickets' ),
		) as $operation => $label ) {
			$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_trial_portal"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">' . wp_nonce_field( 'vws_trial_portal', '_wpnonce', true, false ) . '<p><label>' . esc_html__( 'CRM contact email', 'live-support-tickets' ) . ' <input type="email" required name="email" maxlength="200"></label></p>';
			if ( 'confirm' === $operation ) {
				$html .= '<input type="hidden" name="portal_flow_csrf" value="' . esc_attr( self::flow_csrf() ) . '"><p><label>' . esc_html__( 'Email code', 'live-support-tickets' ) . ' <input required name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{8}" maxlength="8"></label></p>'; }
			$html .= '<button class="ui button" type="submit">' . esc_html( $label ) . '</button></form>';
		}
		return $html . '</section>';
	}
	private static function identity( string $email ) {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE type="email" AND contact=%s AND confirmed>0 LIMIT 2', $wpdb->prefix . 'vws_contacts', $email ) );
		return 1 === count( $rows ) ? VWS_Lifecycle::contact( (int) $rows[0] ) : null;
	}
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vws_lifecycle_codes'; }
	/** Expired credential cleanup also runs while trial restrictions remain disabled. */
	public static function cleanup_codes() {
		global $wpdb;
		try {
			VWS_Lifecycle::require_wp_storage( array( 'vws_lifecycle_codes' ) );
		} catch ( VWS_Lifecycle_Error $e ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires<%d LIMIT 100', self::table(), time() - DAY_IN_SECONDS ) );
	}
	public static function save_code( string $key, int $contact_id, string $code ) {
		global $wpdb;
		VWS_Lifecycle::require_wp_storage( array( 'vws_lifecycle_codes' ) );
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				throw new RuntimeException(); }
			$old = $wpdb->get_row( $wpdb->prepare( 'SELECT expires FROM %i WHERE email_hash=%s FOR UPDATE', self::table(), $key ), ARRAY_A );
			if ( $old && (int) $old['expires'] > time() ) {
				throw new VWS_Lifecycle_Error( __( 'If eligible, a code has already been requested. Wait before requesting another one.', 'live-support-tickets' ), 'lifecycle_rate', 429 ); }
			if ( false === $wpdb->replace(
				self::table(),
				array(
					'email_hash' => $key,
					'contact_id' => $contact_id,
					'code_hash'  => wp_hash_password( $code ),
					'attempts'   => 0,
					'expires'    => time() + 10 * MINUTE_IN_SECONDS,
					'state'      => 'pending',
				)
			) ) {
				throw new RuntimeException(); }
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new RuntimeException(); }
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			if ( $e instanceof VWS_Lifecycle_Error ) {
				throw $e;
			} throw new VWS_Lifecycle_Error( __( 'Trial email access needs administrator database preparation.', 'live-support-tickets' ), 'lifecycle_code_store', 503 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
	}
	public static function consume_code( string $key, $code ) {
		global $wpdb;
		VWS_Lifecycle::require_wp_storage( array( 'vws_lifecycle_codes' ) );
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				throw new RuntimeException(); }
			$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email_hash=%s FOR UPDATE', self::table(), $key ), ARRAY_A );
			$valid = $row && 'pending' === $row['state'] && (int) $row['expires'] >= time() && (int) $row['attempts'] < 5 && is_string( $code ) && preg_match( '/\A[0-9]{8}\z/', $code );
			if ( $row && 'pending' === $row['state'] ) {
				if ( 1 !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET attempts=attempts+1 WHERE email_hash=%s', self::table(), $key ) ) ) {
					throw new RuntimeException(); } }
			$matched = $valid ? wp_check_password( $code, $row['code_hash'] ) : false;
			$valid   = $valid && $matched && (int) $row['contact_id'] > 0;
			if ( $valid && 1 !== $wpdb->update(
				self::table(),
				array( 'state' => 'consumed' ),
				array(
					'email_hash' => $key,
					'state'      => 'pending',
				)
			) ) {
				throw new RuntimeException(); }
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new RuntimeException(); }
			if ( ! $valid ) {
				throw new VWS_Lifecycle_Error( __( 'The trial access code is invalid or expired.', 'live-support-tickets' ), 'lifecycle_code', 403 ); }
			return (int) $row['contact_id'];
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			if ( $e instanceof VWS_Lifecycle_Error ) {
				throw $e;
			} throw new VWS_Lifecycle_Error( __( 'Trial email access needs administrator database preparation.', 'live-support-tickets' ), 'lifecycle_code_store', 503 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
	}
	public static function post() {
		try {
			check_admin_referer( 'vws_trial_portal' );
			$in = wp_unslash( $_POST );
			if ( 'logout' === ( $in['operation'] ?? '' ) ) {
				self::verify_csrf( 0 );
				$session = self::session();
				delete_transient( 'vws_trial_portal_' . hash( 'sha256', $session['token'] ) );
				setcookie(
					self::session_cookie(),
					'',
					array(
						'expires'  => time() - 3600,
						'path'     => '/',
						'secure'   => is_ssl() || 'local' !== wp_get_environment_type(),
						'httponly' => true,
						'samesite' => 'Strict',
					)
				);
				wp_safe_redirect( VWS_Lifecycle::links()['account_url'] );
				exit; }
			$in    = wp_unslash( $_POST );
			$email = $in['email'] ?? '';
			if ( ! is_string( $email ) || ! is_email( $email ) || strlen( $email ) > 200 ) {
				throw new VWS_Lifecycle_Error( __( 'Enter your contact email.', 'live-support-tickets' ), 'lifecycle_email' ); }
			$email = strtolower( $email );
			$key   = 'vws_trial_code_' . hash( 'sha256', $email );
			$s     = VWS_Lifecycle_Store::connect();
			try {
				if ( ! $s->config()['prepared'] ) {
					throw new VWS_Lifecycle_Error( __( 'Trial access is not enabled.', 'live-support-tickets' ), 'lifecycle_disabled', 409 );
				}
			} finally {
				$s->close(); }
			if ( 'request' === ( $in['operation'] ?? '' ) ) {
				$ip     = hash( 'sha256', VWliveSupport::get_ip_address() );
				$ip_key = 'vws_trial_code_ip_' . $ip;
				$count  = (int) get_transient( $ip_key );
				if ( $count >= 10 ) {
					throw new VWS_Lifecycle_Error( __( 'If eligible, a code has already been requested. Wait before requesting another one.', 'live-support-tickets' ), 'lifecycle_rate', 429 ); }
				set_transient( $ip_key, $count + 1, HOUR_IN_SECONDS );
				try {
					$c = self::identity( $email );
				} catch ( VWS_Lifecycle_Error $e ) {
					$c = null; }
				$code = (string) random_int( 10000000, 99999999 );
				self::save_code( hash( 'sha256', $email ), $c ? (int) $c->id : 0, $code );
				self::issue_flow( $email );
				if ( $c ) {
					/* translators: %s: eight-digit code for the trial-only portal. */
					VWliveSupport::notifyContact( (int) $c->id, __( 'Your trial management code', 'live-support-tickets' ), sprintf( __( 'Your trial-only access code is %s. It expires in 10 minutes. This code does not sign you into WordPress or billing. If you did not request it, ignore this email.', 'live-support-tickets' ), $code ), null, true, 0, '', 'login' );
				}
			} elseif ( 'confirm' === ( $in['operation'] ?? '' ) ) {
				self::verify_flow( $email, $in['portal_flow_csrf'] ?? null );
				$code       = $in['code'] ?? '';
				$contact_id = self::consume_code( hash( 'sha256', $email ), $code );
				$c          = self::identity( $email );
				if ( ! $c || (int) $c->id !== $contact_id ) {
					throw new VWS_Lifecycle_Error( __( 'The contact needs an administrator review.', 'live-support-tickets' ), 'lifecycle_contact', 403 ); }
				delete_transient( 'vws_trial_flow_' . hash( 'sha256', self::flow_token() ) );

				$token   = bin2hex( random_bytes( 32 ) );
				$expires = time() + 15 * MINUTE_IN_SECONDS;
				set_transient(
					'vws_trial_portal_' . hash( 'sha256', $token ),
					array(
						'contact_id' => (int) $c->id,
						'email_hash' => hash( 'sha256', $email ),
						'expires'    => $expires,
					),
					15 * MINUTE_IN_SECONDS
				);
				setcookie(
					self::session_cookie(),
					$token,
					array(
						'expires'  => $expires,
						'path'     => '/',
						'secure'   => is_ssl() || 'local' !== wp_get_environment_type(),
						'httponly' => true,
						'samesite' => 'Strict',
					)
				);
			} else {
				throw new VWS_Lifecycle_Error( __( 'Unsupported trial access action.', 'live-support-tickets' ), 'lifecycle_operation' ); }
			wp_safe_redirect( add_query_arg( 'trial_access_requested', 1, VWS_Lifecycle::links()['account_url'] ) );
			exit;
		} catch ( VWS_Lifecycle_Error $e ) {
			wp_die( esc_html( $e->getMessage() ), '', array( 'response' => (int) $e->getCode() ) ); }
	}
}
