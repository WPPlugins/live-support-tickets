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
		'picture-gallery'                  => 'Picture Gallery',
		'video-share-vod'                  => 'Video Share VOD',
		'paid-membership'                  => 'MicroPayments',
		'fanspaysite'                      => 'FansPaysite',
		'video-posts-webcam-recorder'      => 'Video Posts Recorder',
		'video-comments-webcam-recorder'   => 'Video Comments Recorder',
		'videowhisper-video-for-tutor-lms' => 'Video for Tutor LMS',
	);

	private static function product_label( string $slug ): string {
		return self::PRODUCT_LABELS[ $slug ] ?? $slug;
	}

	public static function boot(): void {
		add_action( 'admin_post_vws_connect_support', array( __CLASS__, 'open' ) );
		add_action( 'admin_post_nopriv_vws_connect_support', array( __CLASS__, 'open' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), PHP_INT_MAX, 3 );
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
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe transport for public fields, with separate integrity protection.
			$body          = rtrim( strtr( base64_encode( wp_json_encode( $intent ) ), '+/', '-_' ), '=' );
			$links[ $key ] = add_query_arg(
				array(
					'action'  => 'vws_connect_support',
					'context' => $body . '.' . hash_hmac( 'sha256', 'vws-support-context-v1|' . $body, wp_salt( 'auth' ) ),
				),
				admin_url( 'admin-post.php' )
			);
		}
		$links['support_url'] = self::destination(
			array(
				'view'   => 'inquiry',
				'site'   => $session['site'],
				'plugin' => $session['plugin'],
			)
		);
		return $links;
	}

	private static function destination( array $intent ): string {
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
		if ( ! is_array( $value ) || ! in_array( $value['view'] ?? '', array( 'inquiry', 'previous', 'downloads' ), true ) || ! is_string( $value['plugin'] ?? null ) || ! VWS_Lifecycle_Connection::supports_product( $value['plugin'] ) || ! is_int( $value['expires'] ?? null ) || $value['expires'] < time() || is_wp_error( VWS_Lifecycle_Policy::site( $value['site'] ?? '' ) ) ) {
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
		if ( ! is_user_logged_in() ) {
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
}
