<?php
/**
 * Domain-bound private plugin allocations.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Existing external CRM schema and ZipArchive property names are fixed contracts.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Service exceptions are encoded as REST data or escaped at their final HTML sink.


/** This authority does not provision services or enable lifecycle/billing changes. */
final class VWS_Pro_Installs {
	const CONTRACT = 'videowhisper.pro-entitlements/1';
	const LEASE    = 3 * DAY_IN_SECONDS;

	/**
	 * Register native routes, schedules and account controls.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_post_vws_pro_preference', array( __CLASS__, 'post' ) );
		add_action( 'admin_post_vws_pro_setup', array( __CLASS__, 'setup' ) );
		add_action(
			'admin_menu',
			static function () {
				add_submenu_page( 'vw-support', __( 'Pro installs', 'live-support-tickets' ), __( 'Pro installs', 'live-support-tickets' ), 'manage_options', 'vws-pro-installs', array( __CLASS__, 'admin' ) );
			}
		);
	}

	/**
	 * Read independent install distribution switches.
	 *
	 * @return mixed
	 */
	public static function settings() {
		$s = get_option( 'vws_pro_distribution', array() );
		return array_merge(
			array(
				'prepared' => false,
				'enabled'  => false,
			),
			is_array( $s ) ? $s : array()
		);
	}

	/**
	 * Explicit storage preparation; never activates trial restrictions.
	 *
	 * @param VWS_Lifecycle_Store $s Transactional account store.
	 * @return void
	 */
	public static function prepare( VWS_Lifecycle_Store $s ) {
		$s->query( 'CREATE TABLE IF NOT EXISTS vws_pro_sites (account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,contact_id BIGINT UNSIGNED NOT NULL,organization_id BIGINT UNSIGNED NOT NULL,domain VARBINARY(253) NOT NULL,site_url VARCHAR(2048) NOT NULL,secret_hash CHAR(64) NOT NULL,account_hash CHAR(64) NOT NULL,contact_hash CHAR(64) NOT NULL,created BIGINT NOT NULL,updated BIGINT NOT NULL,KEY pro_site_org(organization_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' );
		$s->query( 'CREATE TABLE IF NOT EXISTS vws_pro_installs (account_id BIGINT UNSIGNED NOT NULL,plugin VARCHAR(100) NOT NULL,organization_id BIGINT UNSIGNED NOT NULL,contact_id BIGINT UNSIGNED NOT NULL,version VARCHAR(40) NOT NULL,state VARCHAR(24) NOT NULL,lease_until BIGINT NOT NULL DEFAULT 0,updated BIGINT NOT NULL,PRIMARY KEY(account_id,plugin),KEY pro_allocation(organization_id,plugin,state,lease_until)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' );
		// Domain belongs to the existing account model; lifecycle preparation is independent.
		if ( ! $s->query( "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='accounts' AND COLUMN_NAME='domain'" )['rows'] ) {
			$s->query( 'ALTER TABLE accounts ADD COLUMN domain VARCHAR(253) NOT NULL DEFAULT ""' );
		}
		self::storage( $s );
	}
	/**
	 * Require transactional tables before allocation or preferences.
	 *
	 * @param VWS_Lifecycle_Store $s Transactional account store.
	 * @return void
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	private static function storage( VWS_Lifecycle_Store $s ) {
		$rows = $s->query( 'SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ("accounts","vws_pro_sites","vws_pro_installs")' )['rows'];
		if ( count( $rows ) !== 3 || array_filter( $rows, static fn( $r ) => 'InnoDB' !== $r['ENGINE'] ) ) {
			throw new VWS_Lifecycle_Error( __( 'Transactional account and install tables are required. Ask an administrator to review storage before enabling managed Pro installs.', 'live-support-tickets' ), 'pro_storage', 503 ); }
	}

	/**
	 * Register bounded site-authenticated Pro operations.
	 *
	 * @return void
	 */
	public static function routes() {
		foreach ( array( 'register', 'status', 'remote_preference', 'disconnect' ) as $operation ) {
			register_rest_route(
				'video-live-support/v1',
				'/pro/' . ( 'remote_preference' === $operation ? 'preference' : $operation ),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'permission' ),
					'callback'            => array( __CLASS__, $operation ),
				)
			);
		}
	}

	/**
	 * Untrusted request fields never establish a cached principal. Rechecked in callbacks.
	 *
	 * @param WP_REST_Request $r Untrusted REST request.
	 * @return mixed
	 */
	public static function permission( WP_REST_Request $r ) {
		if ( strlen( $r->get_body() ) > 65536 ) {
			return new WP_Error( 'pro_shape', __( 'The Pro connection request is too large.', 'live-support-tickets' ), array( 'status' => 413 ) ); }
		if ( ! self::settings()['enabled'] || ! self::settings()['prepared'] ) {
			return new WP_Error( 'pro_not_ready', __( 'Managed Pro installs are not enabled on this CRM yet.', 'live-support-tickets' ), array( 'status' => 503 ) );
		}
		return true;
	}

	/**
	 * Read a bounded required request string without coercing its shape.
	 *
	 * @param WP_REST_Request $r Untrusted REST request.
	 * @param string          $key Stable request or native access key.
	 * @param int             $max Maximum accepted byte count.
	 * @return mixed
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	private static function text( WP_REST_Request $r, string $key, int $max = 2048 ) {
		$v = $r->get_param( $key );
		if ( ! is_string( $v ) || strlen( $v ) > $max || '' === $v ) {
			throw new VWS_Lifecycle_Error( __( 'Invalid Pro connection request.', 'live-support-tickets' ), 'pro_shape', 400 );
		}
		return $v;
	}
	/**
	 * Read a positive decimal object identifier.
	 *
	 * @param WP_REST_Request $r Untrusted REST request.
	 * @param string          $key Stable request or native access key.
	 * @return mixed
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	private static function positive_id( WP_REST_Request $r, string $key ) {
		$id = $r->get_param( $key );
		if ( ! ( is_int( $id ) || is_string( $id ) ) || ! ctype_digit( (string) $id ) || strlen( (string) $id ) > 18 || (int) $id < 1 ) {
			throw new VWS_Lifecycle_Error( __( 'Invalid account identifier.', 'live-support-tickets' ), 'pro_shape', 400 );
		}
		return (int) $id;
	}
	/**
	 * Validate the connecting address for server-side rate limits.
	 *
	 * @return mixed
	 */
	private static function peer_ip() {
		$raw = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $raw, FILTER_VALIDATE_IP ) ? $raw : 'unknown';
	}
	/**
	 * Bind stored credential digests to this CRM salt and purpose.
	 *
	 * @param string $value Untrusted native property value.
	 * @return mixed
	 */
	private static function credential_binding( string $value ) {
		return hash_hmac( 'sha256', $value, wp_salt( 'auth' ) );
	}
	/**
	 * Compare canonical domain and WordPress installation path.
	 *
	 * @param string $site Validated public website URL.
	 * @return mixed
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	private static function site_identity( string $site ) {
		$domain = VWS_Lifecycle_Policy::domain( $site );
		if ( is_wp_error( $domain ) ) {
			throw new VWS_Lifecycle_Error( __( 'The connected domain is invalid.', 'live-support-tickets' ), 'pro_domain', 400 ); }
		return $domain . '/' . trim( (string) wp_parse_url( $site, PHP_URL_PATH ), '/' );
	}

	/**
	 * Validate the bounded active and inactive plugin inventory.
	 *
	 * @param WP_REST_Request $r Untrusted REST request.
	 * @return mixed
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	private static function plugins( WP_REST_Request $r ) {
		$items = $r->get_param( 'plugins' );
		if ( ! is_array( $items ) || count( $items ) > 40 ) {
			throw new VWS_Lifecycle_Error( __( 'Send a bounded plugin inventory.', 'live-support-tickets' ), 'pro_inventory', 400 );
		}
		$out = array();
		foreach ( $items as $slug => $item ) {
			if ( ! is_string( $slug ) || ! preg_match( '/\A[a-z0-9][a-z0-9-]{1,99}\z/', $slug ) || ! is_array( $item ) || ! is_string( $item['version'] ?? null ) || strlen( $item['version'] ) > 40 || ! is_bool( $item['active'] ?? null ) ) {
				throw new VWS_Lifecycle_Error( __( 'Invalid plugin inventory.', 'live-support-tickets' ), 'pro_inventory', 400 );
			}
			$out[ $slug ] = array(
				'version' => sanitize_text_field( $item['version'] ),
				'active'  => $item['active'],
			);
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Access/identity is from the native catalog, never client-supplied plan metadata.
	 *
	 * @return mixed
	 */
	public static function catalog() {
		$out = array();
		foreach ( VWliveSupport::downloadsCatalog() as $item ) {
			$slug = $item['slug'] ?? '';
			if ( is_string( $slug ) && str_ends_with( $slug, '-pro' ) && 'wp_plugin' === ( $item['type'] ?? '' ) && ! empty( $item['access'] ) && ! VWliveSupport::downloadIsDisabled( $item ) ) {
				$out[ $slug ] = array(
					'name'   => $item['name'] ?? $slug,
					'access' => sanitize_key( $item['access'] ),
				);
			}
		}
		return $out;
	}
	/**
	 * Publish only known numeric service limits and native catalog Access keys.
	 * Arbitrary properties, private URLs, credentials and nested data stay server-side.
	 *
	 * @param mixed $properties Effective organization properties.
	 * @param array $catalog Authorized native distribution catalog.
	 * @return array
	 */
	public static function presentation_properties( $properties, array $catalog ) {
		if ( ! is_array( $properties ) ) {
			return array();
		}
		$keys = array( 'accounts', 'site-manager-pro', 'agentic-optimization-pro', 'security-audit-pro', 'media-pro', 'short-drama-pro', 'videochat-pro' );
		$defaults = VWS_Property_Editor::defaults();
		foreach ( explode( "\n", $defaults['plan'] ) as $line ) {
			$pair = explode( '|', $line );
			if ( in_array( $pair[1] ?? '', array( 'number', 'boolean' ), true ) ) {
				$keys[] = $pair[0];
			}
		}
		foreach ( array_slice( $catalog, 0, 100 ) as $item ) {
			if ( is_string( $item['access'] ?? null ) && ! in_array( $item['access'], array( 'constructor', 'prototype', '__proto__' ), true ) && preg_match( '/\A[a-z0-9][a-z0-9-]{0,99}\z/', $item['access'] ) ) {
				$keys[] = $item['access'];
			}
		}
		$out = array();
		foreach ( array_unique( $keys ) as $key ) {
			$value = $properties[ $key ] ?? null;
			if ( ! is_bool( $value ) && ! is_numeric( $value ) ) {
				continue;
			}
			$value = is_bool( $value ) ? (int) $value : $value + 0;
			if ( is_finite( (float) $value ) && abs( $value ) <= 1000000000000 ) {
				$out[ $key ] = $value;
			}
			if ( count( $out ) >= 100 ) {
				break;
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Existing boolean download grants represent one managed account slot.
	 *
	 * @param mixed  $properties Properties.
	 * @param string $key Stable request or native access key.
	 * @return mixed
	 */
	public static function allowance( $properties, string $key ) {
		$value = is_array( $properties ) ? ( $properties[ $key ] ?? 0 ) : 0;
		if ( true === $value ) {
			return 1; }
		if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) && ! ( is_float( $value ) && is_finite( $value ) && floor( $value ) === $value ) ) {
			return 0; }
		return max( 0, min( 100000, (int) $value ) );
	}
	/**
	 * An account-plan entitlement belongs to this account and consumes no shared slot.
	 *
	 * @param VWS_Lifecycle_Store $s Account store.
	 * @param array               $a Current owned account with native plan properties.
	 * @param object              $c Confirmed contact.
	 * @param mixed               $properties Effective organization plan properties.
	 * @param string              $slug Catalog plugin slug.
	 * @param string              $key Catalog Access key.
	 * @return array
	 */
	public static function entitlement( VWS_Lifecycle_Store $s, array $a, object $c, $properties, string $slug, string $key ) {
		if ( '' !== $key && self::allowance( $a['plan_properties'] ?? array(), $key ) > 0 ) {
			return array(
				'source' => 'account_plan',
				'limit'  => 1,
				'used'   => 0,
			);
		}
		$limit = '' !== $key && ! empty( $c->organizationId ) ? self::allowance( $properties, $key ) : 0;
		$used  = $limit ? (int) $s->query( 'SELECT COUNT(*) AS n FROM vws_pro_installs WHERE organization_id=? AND plugin=? AND state="active" AND lease_until>UNIX_TIMESTAMP() AND account_id<>?', 'isi', array( (int) $c->organizationId, $slug, (int) $a['id'] ) )['rows'][0]['n'] : 0;
		return array(
			'source' => $limit ? 'organization_plan' : 'none',
			'limit'  => $limit,
			'used'   => $used,
		);
	}
	/**
	 * Dependency metadata comes from the stored package, including manual CRM uploads.
	 *
	 * @param array $item Native download catalog item.
	 * @return mixed
	 */
	public static function minimum_updater( array $item ) {
		$explicit = $item['requires_updater'] ?? '';
		if ( is_string( $explicit ) && preg_match( '/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $explicit ) ) {
			return $explicit; }
		if ( ! str_ends_with( $item['slug'] ?? '', '-pro' ) || ! class_exists( 'ZipArchive' ) ) {
			return ''; }
		$file = VWliveSupport::downloadResolvePath( $item );
		if ( ! $file || ! is_readable( $file ) ) {
			return ''; }
		$key    = 'vws_pro_package_' . hash( 'sha256', $file . '|' . filesize( $file ) . '|' . filemtime( $file ) . '|' . ( $item['package_sha256'] ?? '' ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached['version']; }
		$z       = new ZipArchive();
		$version = '';
		if ( true === $z->open( $file ) ) {
			try {
				for ( $i = 0, $entries = min( 20000, $z->numFiles ); $i < $entries; $i++ ) {
					$name = $z->getNameIndex( $i );
					if ( ! is_string( $name ) || ! preg_match( '~\A[a-z0-9][a-z0-9-]*/[^/]+\.php\z~', $name ) ) {
						continue; }
					$header = $z->getFromIndex( $i, 8192 );
					if ( is_string( $header ) && preg_match( '/^[ \t*#\/]*Plugin Name:/mi', $header ) && preg_match( '/^[ \t*#\/]*Requires VideoWhisper Updater:[ \t]*([0-9]+\.[0-9]+\.[0-9]+)[ \t\r]*$/mi', $header, $m ) ) {
						$version = $m[1];
						break; }
				}
			} finally {
				$z->close(); }
		}
		set_transient( $key, array( 'version' => $version ), DAY_IN_SECONDS );
		return $version;
	}
	/**
	 * Read bounded prerequisite metadata from the authorized stored plugin ZIP.
	 * Headers describe installation readiness and never grant download access.
	 *
	 * @param array $item Catalog item.
	 * @return array
	 */
	public static function plugin_dependencies( array $item ) {
		$empty = array( 'requires_plugins' => array(), 'requires_any_plugins' => array() );
		if ( ! in_array( $item['type'] ?? '', array( 'plugin', 'wp_plugin' ), true ) || ! class_exists( 'ZipArchive' ) ) {
			return $empty;
		}
		$file = VWliveSupport::downloadResolvePath( $item );
		if ( ! $file || ! is_readable( $file ) ) {
			return $empty;
		}
		$key = 'vws_package_dependencies_' . hash( 'sha256', $file . '|' . filesize( $file ) . '|' . filemtime( $file ) . '|' . ( $item['package_sha256'] ?? '' ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$zip = new ZipArchive();
		$out = $empty;
		if ( true === $zip->open( $file ) ) {
			try {
				$found = false;
				if ( $zip->numFiles > 20000 ) {
					$out['requires_plugins'] = false;
				} else {
					for ( $i = 0; $i < $zip->numFiles; ++$i ) {
						$name = $zip->getNameIndex( $i );
						if ( ! is_string( $name ) || ! preg_match( '~\A[a-z0-9][a-z0-9-]*/(?:trunk/)?[^/]+\.php\z~', $name ) ) {
							continue;
						}
						$header = $zip->getFromIndex( $i, 8192 );
						if ( ! is_string( $header ) || ! preg_match( '/^[ 	*#\/]*Plugin Name:/mi', $header ) ) {
							continue;
						}
						if ( $found ) {
							$out['requires_plugins'] = false;
							break;
						}
						$found = true;
						foreach ( array( 'Requires Plugins' => 'requires_plugins', 'Requires Any Plugins' => 'requires_any_plugins' ) as $label => $field ) {
							if ( preg_match( '/^[ 	*#\/]*' . preg_quote( $label, '/' ) . ':[ 	]*([^\r\n]*)/mi', $header, $value ) ) {
								$slugs = '' === trim( $value[1] ) ? array() : array_map( 'trim', explode( ',', $value[1] ) );
								$valid = count( $slugs ) <= 20;
								foreach ( $slugs as $slug ) {
									$valid = $valid && strlen( $slug ) <= 100 && (bool) preg_match( '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug );
								}
								$out[ $field ] = $valid ? array_values( array_unique( $slugs ) ) : false;
							}
						}
					}
				}
			} finally {
				$zip->close();
			}
		}
		set_transient( $key, $out, DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * Old/unmigrated clients never receive dependency-enforcing updates automatically.
	 *
	 * @param WP_REST_Request $r Untrusted REST request.
	 * @param object          $contact Contact.
	 * @return mixed
	 */
	public static function download_allowances( WP_REST_Request $r, object $contact ) {
		if ( ! self::settings()['enabled'] || ! self::settings()['prepared'] ) {
			return array(); }
		$id     = $r->get_param( 'pro_account_id' );
		$secret = $r->get_param( 'pro_credential' );
		$url    = $r->get_param( 'pro_site_url' );
		if ( ! is_scalar( $id ) || ! ctype_digit( (string) $id ) || ! is_string( $secret ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $secret ) || ! is_string( $url ) ) {
			return array(); }
		$s = null;
		try {
			$site = VWS_Lifecycle_Policy::site( $url );
			if ( is_wp_error( $site ) ) {
				return array(); }
			$c = VWS_Lifecycle::contact( (int) $contact->id );
			$s = VWS_Lifecycle_Store::connect();
			self::storage( $s );
			$a       = $s->account( (int) $id, (int) $c->id );
			$binding = $s->query( 'SELECT * FROM vws_pro_sites WHERE account_id=?', 'i', array( (int) $id ) )['rows'][0] ?? null;
			if ( ! $binding || $binding['site_url'] !== $site || ! hash_equals( $binding['secret_hash'], hash( 'sha256', $secret ) ) || ! hash_equals( $binding['account_hash'], self::credential_binding( 'account|' . $a['token'] ) ) || ! hash_equals( $binding['contact_hash'], self::credential_binding( 'contact|' . $c->pin ) ) || VWS_Lifecycle_Policy::domain( $a['domain'] ?? '' ) !== VWS_Lifecycle_Policy::domain( $site ) || ! empty( $a['properties']['pro_disabled'] ) || in_array( $s->status( $a )['state'], array( 'paused', 'verification_required', 'unavailable' ), true ) ) {
				return array(); }
			$org   = $c->organizationId ? $s->organization_plan( (int) $c->organizationId ) : null;
			$props = $org ? json_decode( $org['properties'], true ) : array();
			$out   = array();
			foreach ( self::catalog() as $slug => $item ) {
				$grant = self::entitlement( $s, $a, $c, $props, $slug, $item['access'] );
				if ( $grant['limit'] > $grant['used'] && ! in_array( $slug, (array) ( $a['properties']['pro_plugins_disabled'] ?? array() ), true ) ) {
					$out[ $slug ] = true; }
			}
			return $out;
		} catch ( VWS_Lifecycle_Error $e ) {
			return array(); } finally {
			if ( $s ) {
				$s->close(); }
			}
	}

	/**
	 * Account + confirmed owner proof precede any outbound callback.
	 *
	 * @param WP_REST_Request $r Untrusted REST request.
	 * @return mixed
	 */
	public static function register( WP_REST_Request $r ) {
		return self::response( $r, true, $r->has_param( 'disabled' ) ? 'preference' : 'status' );
	}
	/**
	 * Return the safe cached public entitlement for a plugin.
	 *
	 * @param WP_REST_Request $r Untrusted REST request.
	 * @return mixed
	 */
	public static function status( WP_REST_Request $r ) {
		return self::response( $r, false );
	}
	/**
	 * Persist an authenticated website plugin preference.
	 *
	 * @param WP_REST_Request $r Untrusted REST request.
	 * @return mixed
	 */
	public static function remote_preference( WP_REST_Request $r ) {
		return self::response( $r, false, 'preference' );
	}
	/**
	 * Revoke a website credential and release its reservations.
	 *
	 * @param WP_REST_Request $r Untrusted REST request.
	 * @return mixed
	 */
	public static function disconnect( WP_REST_Request $r ) {
		return self::response( $r, false, 'disconnect' );
	}
	/**
	 * Authorize and serialize a transactional Pro website operation.
	 *
	 * @param WP_REST_Request $r Untrusted REST request.
	 * @param bool            $register Whether this is a new website enrollment.
	 * @param string          $operation Allowlisted refresh operation.
	 * @return mixed
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	private static function response( WP_REST_Request $r, bool $register, string $operation = 'status' ) {
		$allowed = self::permission( $r );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		$s = null;
		try {
			$rate_key   = 'vws_pro_request_' . hash( 'sha256', self::peer_ip() . '|' . wp_salt( 'auth' ) );
			$rate_count = (int) get_transient( $rate_key );
			if ( $rate_count >= 120 ) {
				throw new VWS_Lifecycle_Error( __( 'Too many Pro status requests. Retry shortly.', 'live-support-tickets' ), 'pro_rate', 429 ); }
			set_transient( $rate_key, $rate_count + 1, MINUTE_IN_SECONDS );
			$site = VWS_Lifecycle_Policy::site( self::text( $r, 'site_url' ) );
			if ( is_wp_error( $site ) ) {
				return new WP_Error( 'pro_domain', $site->get_error_message(), array( 'status' => 400 ) ); }
			$domain = VWS_Lifecycle_Policy::domain( $site );
			$secret = self::text( $r, 'credential', 64 );
			$nonce  = self::text( $r, 'nonce', 64 );
			if ( ! preg_match( '/\A[a-f0-9]{64}\z/', $secret ) || ! preg_match( '/\A[a-f0-9]{32,64}\z/', $nonce ) ) {
				throw new VWS_Lifecycle_Error( __( 'Invalid site credential.', 'live-support-tickets' ), 'pro_auth', 403 ); }
			$plugins = self::plugins( $r );
			if ( $register ) {
				$bucket   = 'vws_pro_auth_' . hash( 'sha256', self::peer_ip() . '|' . wp_salt( 'auth' ) );
				$attempts = (int) get_transient( $bucket );
				if ( $attempts >= 10 ) {
					throw new VWS_Lifecycle_Error( __( 'Too many connection attempts. Retry later.', 'live-support-tickets' ), 'pro_rate', 429 ); }
				set_transient( $bucket, $attempts + 1, 15 * MINUTE_IN_SECONDS );
				$cid = self::positive_id( $r, 'contact_id' );
				$pin = self::text( $r, 'confirm', 200 );
				$c   = VWliveSupport::downloadContactByCredentials( $cid, $pin );
				if ( ! $c ) {
					throw new VWS_Lifecycle_Error( __( 'The account connection could not be verified.', 'live-support-tickets' ), 'pro_auth', 403 ); }
				$c     = VWS_Lifecycle::contact( (int) $c->id );
				$token = self::text( $r, 'account_token', 255 );
				$s     = VWS_Lifecycle_Store::connect();
				self::storage( $s );
				$a = $s->query( 'SELECT id FROM accounts WHERE contactId=? AND token=? LIMIT 1', 'is', array( (int) $c->id, $token ) )['rows'][0] ?? null;
				if ( ! $a ) {
					throw new VWS_Lifecycle_Error( __( 'The account connection could not be verified.', 'live-support-tickets' ), 'pro_auth', 403 ); }
				$a    = $s->account( (int) $a['id'], (int) $c->id );
				$rate = 'vws_pro_register_' . $a['id'];
				if ( get_transient( $rate ) ) {
					throw new VWS_Lifecycle_Error( __( 'Wait a minute before verifying this account again.', 'live-support-tickets' ), 'pro_rate', 429 ); }
				set_transient( $rate, 1, MINUTE_IN_SECONDS );
				$challenge = array(
					'version'    => 1,
					'nonce'      => bin2hex( random_bytes( 24 ) ),
					'expires'    => time() + 60,
					'site'       => $site,
					'provider'   => untrailingslashit( home_url() ),
					'plugin'     => 'videowhisper-updater',
					'account_id' => (int) $a['id'],
				);
				$reply     = VWS_Lifecycle::proof_request( add_query_arg( 'rest_route', '/videowhisper-updater/v1/proof', $site ), $challenge );
				$answer    = is_wp_error( $reply ) ? null : json_decode( wp_remote_retrieve_body( $reply ), true );
				if ( is_wp_error( $reply ) || 200 !== wp_remote_retrieve_response_code( $reply ) || ! is_string( $answer['proof'] ?? null ) || ! hash_equals( hash_hmac( 'sha256', VWS_Lifecycle::proof_text( $challenge ), $secret ), $answer['proof'] ) ) {
					throw new VWS_Lifecycle_Error( __( 'The connected website could not be verified. Keep the updater active and retry.', 'live-support-tickets' ), 'pro_proof', 409 ); }
				// Contact and credential revocation may have occurred during HTTPS verification.
				$c = VWS_Lifecycle::contact( (int) $c->id );
				if ( ! hash_equals( (string) $c->pin, $pin ) ) {
					throw new VWS_Lifecycle_Error( __( 'Reconnect with current account credentials.', 'live-support-tickets' ), 'pro_auth', 403 ); }
			} else {
				$s = VWS_Lifecycle_Store::connect();
				self::storage( $s );
				$id    = self::positive_id( $r, 'account_id' );
				$prior = $s->query( 'SELECT * FROM vws_pro_sites WHERE account_id=?', 'i', array( (int) $id ) )['rows'][0] ?? null;
				if ( ! $prior || ! hash_equals( $prior['secret_hash'], hash( 'sha256', $secret ) ) || $prior['site_url'] !== $site ) {
					throw new VWS_Lifecycle_Error( __( 'Reconnect this website to its account.', 'live-support-tickets' ), 'pro_auth', 403 ); }
				$c = VWS_Lifecycle::contact( (int) $prior['contact_id'] );
				$a = $s->account( (int) $id, (int) $c->id );
				if ( ! hash_equals( $prior['contact_hash'], self::credential_binding( 'contact|' . $c->pin ) ) || ! hash_equals( $prior['account_hash'], self::credential_binding( 'account|' . $a['token'] ) ) ) {
					throw new VWS_Lifecycle_Error( __( 'Reconnect with current account credentials.', 'live-support-tickets' ), 'pro_auth', 403 ); }
			}
			$result         = $s->locks(
				array( 'pro-account:' . $a['id'], 'pro-org:' . (int) $c->organizationId ),
				function () use ( $s, $a, $c, $site, $domain, $secret, $nonce, $plugins, $register, $operation, $r ) {
					return $s->transaction(
						function () use ( $s, $a, $c, $site, $domain, $secret, $nonce, $plugins, $register, $operation, $r ) {
							$current       = $s->account( (int) $a['id'], (int) $c->id, true );
							$fresh_contact = VWS_Lifecycle::contact( (int) $c->id );
							if ( (int) $fresh_contact->organizationId !== (int) $c->organizationId || ! hash_equals( (string) $fresh_contact->pin, (string) $c->pin ) ) {
								throw new VWS_Lifecycle_Error( __( 'The contact changed. Reconnect and retry.', 'live-support-tickets' ), 'pro_auth', 403 ); }
							if ( ! hash_equals( $a['token'], $current['token'] ) ) {
								throw new VWS_Lifecycle_Error( __( 'The account changed. Reconnect and retry.', 'live-support-tickets' ), 'pro_auth', 403 ); }
							if ( ! $register ) {
								$binding = $s->query( 'SELECT secret_hash,site_url FROM vws_pro_sites WHERE account_id=? FOR UPDATE', 'i', array( (int) $a['id'] ) )['rows'][0] ?? null;
								if ( ! $binding || $binding['site_url'] !== $site || ! hash_equals( $binding['secret_hash'], hash( 'sha256', $secret ) ) ) {
									throw new VWS_Lifecycle_Error( __( 'Reconnect this website to its account.', 'live-support-tickets' ), 'pro_auth', 403 ); }
							}
							$bound = $current['domain'] ?? '';
							if ( '' !== $bound && VWS_Lifecycle_Policy::domain( $bound ) !== $domain ) {
								throw new VWS_Lifecycle_Error( __( 'This account is linked to a different domain. Select an account for this website or contact support.', 'live-support-tickets' ), 'pro_domain', 403 ); }
							if ( $register ) {
								$existing_site = $s->query( 'SELECT site_url FROM vws_pro_sites WHERE account_id=? FOR UPDATE', 'i', array( (int) $a['id'] ) )['rows'][0] ?? null;
								if ( $existing_site && self::site_identity( $existing_site['site_url'] ) !== self::site_identity( $site ) ) {
									throw new VWS_Lifecycle_Error( __( 'This account already manages another website on this domain. Choose a separate account or ask support to review a transfer.', 'live-support-tickets' ), 'pro_site_conflict', 409 ); }
								$s->query( 'UPDATE accounts SET domain=? WHERE id=?', 'si', array( $domain, (int) $a['id'] ) );
								$s->query( 'INSERT INTO vws_pro_sites (account_id,contact_id,organization_id,domain,site_url,secret_hash,account_hash,contact_hash,created,updated) VALUES (?,?,?,?,?,?,?,?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()) ON DUPLICATE KEY UPDATE contact_id=VALUES(contact_id),organization_id=VALUES(organization_id),domain=VALUES(domain),site_url=VALUES(site_url),secret_hash=VALUES(secret_hash),account_hash=VALUES(account_hash),contact_hash=VALUES(contact_hash),updated=VALUES(updated)', 'iiisssss', array( (int) $a['id'], (int) $c->id, (int) $c->organizationId, $domain, $site, hash( 'sha256', $secret ), self::credential_binding( 'account|' . $a['token'] ), self::credential_binding( 'contact|' . $c->pin ) ) );
							}
							if ( 'preference' === $operation ) {
								$slug     = self::text( $r, 'plugin', 100 );
								$disabled = $r->get_param( 'disabled' );
								if ( ! isset( self::catalog()[ $slug ] ) || ! is_bool( $disabled ) ) {
									throw new VWS_Lifecycle_Error( __( 'Invalid Pro preference.', 'live-support-tickets' ), 'pro_shape', 400 ); }
								$p     = $current['properties'];
								$items = is_array( $p['pro_plugins_disabled'] ?? null ) ? $p['pro_plugins_disabled'] : array();
								$items = array_values( array_diff( $items, array( $slug ) ) );
								if ( $disabled ) {
									$items[] = $slug; }
								$p['pro_plugins_disabled'] = $items;
								$s->query( 'UPDATE accounts SET properties=? WHERE id=?', 'si', array( wp_json_encode( $p ), (int) $a['id'] ) );
								$current['properties'] = $p;
							}
							if ( 'disconnect' === $operation ) {
								$s->query( 'DELETE FROM vws_pro_sites WHERE account_id=?', 'i', array( (int) $a['id'] ) );
								$s->query( 'UPDATE vws_pro_installs SET state="disconnected",lease_until=0 WHERE account_id=?', 'i', array( (int) $a['id'] ) );
								return array(
									'contract' => self::CONTRACT,
									'state'    => 'disconnected',
									'nonce'    => $nonce,
								);
							}
							return self::snapshot( $s, $current, $c, $domain, $plugins, $nonce );
						}
					);
				}
			);
			$client_version = $r->get_param( 'updater_version' );
			if ( ! is_string( $client_version ) || ! preg_match( '/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $client_version ) || version_compare( $client_version, '1.3.0', '<' ) ) {
				unset( $result['account_plan'] );
				foreach ( $result['plugins'] ?? array() as $slug => $item ) {
					unset( $result['plugins'][ $slug ]['source'] ); }
			}
			$payload = wp_json_encode( $result, JSON_UNESCAPED_SLASHES );
			return new WP_REST_Response(
				array(
					'payload'   => $payload,
					'signature' => hash_hmac( 'sha256', $payload, $secret ),
				),
				200,
				array( 'Cache-Control' => 'private, no-store' )
			);
		} catch ( VWS_Lifecycle_Error $e ) {
			return new WP_Error( $e->reason, $e->getMessage(), array( 'status' => $e->getCode() ) );
		} catch ( Throwable $e ) {
			return new WP_Error( 'pro_unavailable', __( 'Pro status is temporarily unavailable. Retry later.', 'live-support-tickets' ), array( 'status' => 503 ) );
		} finally {
			if ( $s ) {
				$s->close(); }
		}
	}

	/**
	 * Allocate native organization slots and return safe signed presentation data.
	 *
	 * @param VWS_Lifecycle_Store $s Transactional account store.
	 * @param array               $a Owned account record.
	 * @param object              $c Confirmed CRM contact.
	 * @param string              $domain Canonical account domain.
	 * @param array               $plugins Validated inventory keyed by product slug.
	 * @param string              $nonce Request nonce for replay binding.
	 * @return mixed
	 */
	private static function snapshot( VWS_Lifecycle_Store $s, array $a, object $c, string $domain, array $plugins, string $nonce ) {
		$org             = $c->organizationId ? $s->organization_plan( (int) $c->organizationId ) : null;
		$props           = $org ? json_decode( $org['properties'], true ) : array();
		$catalog         = self::catalog();
		$state           = $s->status( $a );
		$paused          = ! empty( $a['properties']['pro_disabled'] );
		$blocked         = is_array( $a['properties']['pro_plugins_disabled'] ?? null ) ? $a['properties']['pro_plugins_disabled'] : array();
		$allowed_account = ! $paused && ! in_array( $state['state'], array( 'paused', 'unavailable', 'verification_required' ), true );
		$out             = array();
		$trial           = array(
			'state'             => 'none',
			'expires_at'        => 0,
			'remaining_seconds' => 0,
		);
		if ( $c->organizationId && $s->config()['enabled'] ) {
			$r            = $s->record( 'organization', (int) $c->organizationId );
			$current_plan = (int) ( $s->query( 'SELECT organizationPlanId FROM organizations WHERE id=?', 'i', array( (int) $c->organizationId ) )['rows'][0]['organizationPlanId'] ?? 0 );
			if ( $r && (int) $r['plan_id'] === $current_plan ) {
				$warning_days = max( 0, (int) ( $r['policy']['warning_days'] ?? 5 ) );
				$trial        = array(
					'state'             => $r['expires_at'] <= time() ? 'expired' : ( $warning_days && $r['expires_at'] <= time() + $warning_days * DAY_IN_SECONDS ? 'warning' : 'active' ),
					'expires_at'        => (int) $r['expires_at'],
					'remaining_seconds' => max( 0, $r['expires_at'] - time() ),
				); }
		}
		$issued_at   = time();
		$valid_until = $issued_at + self::LEASE;
		// Keep a paused account's signed denial usable even after its former entitlement deadline.
		if ( $allowed_account && ! empty( $state['enforced'] ) && (int) $state['due_at'] > 0 ) {
			$valid_until = min( $valid_until, (int) $state['due_at'] );
		}
		$uses_organization = false;
		// An organization change cannot keep reservations against its previous plan.
		$s->query( 'UPDATE vws_pro_installs SET state="not_reported",lease_until=0,organization_id=?,contact_id=? WHERE account_id=?', 'iii', array( (int) $c->organizationId, (int) $c->id, (int) $a['id'] ) );
		foreach ( $plugins as $slug => $item ) {
			$key   = $catalog[ $slug ]['access'] ?? '';
			$grant = self::entitlement( $s, $a, $c, $props, $slug, $key );
			$limit = $grant['limit'];
			$used  = $grant['used'];
			$lease = $valid_until;
			if ( 'account_plan' !== $grant['source'] ) {
				$uses_organization = true;
				if ( in_array( $trial['state'], array( 'active', 'warning' ), true ) && $trial['expires_at'] > 0 ) {
					$lease = min( $lease, $trial['expires_at'] );
				}
			}
			$reason  = ! isset( $catalog[ $slug ] ) ? 'not_distributed' : ( ! $allowed_account ? 'account_paused' : ( in_array( $slug, $blocked, true ) ? 'user_disabled' : ( ! $item['active'] ? 'inactive' : ( $limit < 1 ? 'plan_denied' : ( $used >= $limit ? 'limit_reached' : 'allowed' ) ) ) ) );
			$allowed = 'allowed' === $reason;
			if ( isset( $catalog[ $slug ] ) ) {
				$s->query( 'INSERT INTO vws_pro_installs (account_id,plugin,organization_id,contact_id,version,state,lease_until,updated) VALUES (?,?,?,?,?,?,?,UNIX_TIMESTAMP()) ON DUPLICATE KEY UPDATE organization_id=VALUES(organization_id),contact_id=VALUES(contact_id),version=VALUES(version),state=VALUES(state),lease_until=VALUES(lease_until),updated=VALUES(updated)', 'isiissi', array( (int) $a['id'], $slug, (int) $c->organizationId, (int) $c->id, $item['version'], $allowed ? ( 'account_plan' === $grant['source'] ? 'active_account' : 'active' ) : $reason, $allowed ? $lease : 0 ) ); }
			$out[ $slug ] = array(
				'allowed' => $allowed,
				'reason'  => $reason,
				'limit'   => $limit,
				'used'    => $used + ( $allowed ? 1 : 0 ),
				'source'  => $grant['source'],
			);
		}
		if ( $uses_organization && in_array( $trial['state'], array( 'active', 'warning' ), true ) && $trial['expires_at'] > 0 ) {
			$valid_until = min( $valid_until, $trial['expires_at'] );
		} elseif ( ! $uses_organization ) {
			$trial = array(
				'state'             => 'none',
				'expires_at'        => 0,
				'remaining_seconds' => 0,
			);
		}
		$organization = $c->organizationId ? ( $s->query( 'SELECT name FROM organizations WHERE id=? LIMIT 1', 'i', array( (int) $c->organizationId ) )['rows'][0] ?? array() ) : array();
		$organization_name = sanitize_text_field( $organization['name'] ?? '' );
		$organization_name = strlen( $organization_name ) <= 1024 ? $organization_name : '';
		$refresh_at = min( $issued_at + DAY_IN_SECONDS, max( $issued_at, $valid_until - 5 * MINUTE_IN_SECONDS ) );
		return array(
			'contract'          => self::CONTRACT,
			'account_id'        => (int) $a['id'],
			'account_name'      => $a['name'],
			'account_plan'      => $a['plan_name'] ?? '',
			'contact_id'        => (int) $c->id,
			'organization_id'   => (int) $c->organizationId,
			'organization_plan' => $org['name'] ?? '',
			'domain'            => $domain,
			'nonce'             => $nonce,
			'issued_at'         => $issued_at,
			'refresh_at'        => $refresh_at,
			'valid_until'       => $valid_until,
			'trial'             => $trial,
			'plugins'           => $out,
			'plan_details'      => array(
				'schema'                  => 1,
				'organization_name'       => $organization_name,
				'organization_plan_id'    => (int) ( $org['id'] ?? 0 ),
				'organization_properties' => self::presentation_properties( $props, $catalog ),
			),
		);
	}

	/**
	 * Preferences never change the streaming plan, suspension reason or billing state.
	 *
	 * @param VWS_Lifecycle_Store $s Transactional account store.
	 * @param object              $owner Native confirmed acting contact.
	 * @param int                 $id Account identifier.
	 * @param string              $plugin Private plugin slug; empty selects the whole account.
	 * @param bool                $disabled Whether the native preference disables access.
	 * @return mixed
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	public static function preference( VWS_Lifecycle_Store $s, object $owner, int $id, string $plugin, bool $disabled ) {
		self::storage( $s );
		$actor = VWS_Lifecycle_Customer::owner();
		if ( (int) $actor->id !== (int) $owner->id && ! current_user_can( 'manage_options' ) ) {
			throw new VWS_Lifecycle_Error( __( 'Account access denied.', 'live-support-tickets' ), 'pro_owner', 403 ); }
		if ( '' !== $plugin && ! preg_match( '/\A[a-z0-9][a-z0-9-]{1,99}\z/', $plugin ) ) {
			throw new VWS_Lifecycle_Error( __( 'Invalid plugin.', 'live-support-tickets' ), 'pro_shape', 400 ); }
		return $s->locks(
			array( 'pro-account:' . $id, 'pro-org:' . (int) $owner->organizationId ),
			function () use ( $s, $owner, $id, $plugin, $disabled ) {
				return $s->transaction(
					function () use ( $s, $owner, $id, $plugin, $disabled ) {
						$a = $s->account( $id, current_user_can( 'manage_options' ) ? 0 : (int) $owner->id, true );
						$p = $a['properties'];
						if ( '' === $plugin ) {
							$p['pro_disabled'] = $disabled; } else {
											$items = is_array( $p['pro_plugins_disabled'] ?? null ) ? $p['pro_plugins_disabled'] : array();
											$items = array_values( array_filter( $items, static fn( $item ) => $item !== $plugin ) );
							if ( $disabled ) {
								$items[] = $plugin; }
										$p['pro_plugins_disabled'] = $items;
							}
							$s->query( 'UPDATE accounts SET properties=? WHERE id=?', 'si', array( wp_json_encode( $p ), $id ) );
							if ( $disabled ) {
								if ( '' === $plugin ) {
									$s->query( 'UPDATE vws_pro_installs SET state="user_disabled",updated=UNIX_TIMESTAMP() WHERE account_id=?', 'i', array( $id ) ); } else {
									$s->query( 'UPDATE vws_pro_installs SET state="user_disabled",updated=UNIX_TIMESTAMP() WHERE account_id=? AND plugin=?', 'is', array( $id, $plugin ) ); }
							}
							return true;
					}
				);
			}
		);
	}
	/**
	 * Handle native confirmed-owner preference submissions.
	 *
	 * @return void
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	public static function post() {
		try {
			$owner = VWS_Lifecycle_Customer::owner();
			check_admin_referer( 'vws_pro_preference' );
			$input = wp_unslash( $_POST );
			if ( ! is_string( $input['account_id'] ?? null ) || ! ctype_digit( $input['account_id'] ) || strlen( $input['account_id'] ) > 18 || (int) $input['account_id'] < 1 || ! is_string( $input['plugin'] ?? null ) || ! is_string( $input['disabled'] ?? null ) || ! in_array( $input['disabled'], array( '0', '1' ), true ) ) {
				throw new VWS_Lifecycle_Error( __( 'Invalid Pro preference.', 'live-support-tickets' ), 'pro_shape', 400 ); }
			$id       = (int) $input['account_id'];
			$plugin   = $input['plugin'];
			$disabled = '1' === $input['disabled'];
			if ( ! self::settings()['prepared'] ) {
				throw new VWS_Lifecycle_Error( __( 'Pro install storage is not ready.', 'live-support-tickets' ), 'pro_not_ready', 503 ); }
			$s = VWS_Lifecycle_Store::connect();
			try {
				self::preference( $s, $owner, $id, $plugin, $disabled );
			} finally {
				$s->close(); }
			wp_safe_redirect(
				add_query_arg(
					array(
						'vws_account_tab' => 'organization',
						'pro_saved'       => 1,
					),
					VWS_Lifecycle::links()['account_url']
				)
			);
			exit;
		} catch ( VWS_Lifecycle_Error $e ) {
			wp_die( esc_html( $e->getMessage() ), '', array( 'response' => (int) $e->getCode() ) ); }
	}
	/**
	 * Prepare explicitly requested storage and independent distribution switches.
	 *
	 * @return void
	 */
	public static function setup() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Administrator permission is required.', 'live-support-tickets' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'vws_pro_setup' );
		try {
			$s = VWS_Lifecycle_Store::connect();
			try {
				self::prepare( $s );
			} finally {
				$s->close(); }
			update_option(
				'vws_pro_distribution',
				array(
					'prepared' => true,
					'enabled'  => isset( $_POST['enabled'] ) && '1' === $_POST['enabled'],
				),
				false
			);
			wp_safe_redirect( admin_url( 'admin.php?page=vws-pro-installs' ) );
			exit;
		} catch ( VWS_Lifecycle_Error $e ) {
			wp_die( esc_html( $e->getMessage() ) ); }
	}
	/**
	 * Render the native migration preparation form.
	 *
	 * @return void
	 */
	public static function admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return; }
		$s = self::settings();
		echo '<div class="wrap"><h1>' . esc_html__( 'Pro install distribution', 'live-support-tickets' ) . '</h1>';
		self::migration_review();
		echo '<p>' . esc_html__( 'Prepare storage first. Enable new managed website connections only after the updater migration review. This does not activate trial restrictions or billing changes.', 'live-support-tickets' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_pro_setup">';
		wp_nonce_field( 'vws_pro_setup' );
		echo '<p><label><input type="checkbox" name="enabled" value="1" ' . checked( ! empty( $s['enabled'] ), true, false ) . '> ' . esc_html__( 'Enable managed Pro website connections', 'live-support-tickets' ) . '</label></p><p>' . esc_html__( 'A positive download Access property in an account plan includes that plugin on the account without using an organization slot. Otherwise, a positive organization-plan property sets the shared number of accounts allowed to run it. Existing software keeps its behavior until a dependency-enforcing package is installed. Review domains and allowances before rollout.', 'live-support-tickets' ) . '</p><p>' . esc_html__( 'Status refreshes daily. Existing verified grants have a maximum 72-hour offline lease; explicit disconnection or a received denial stops paid operation immediately. A released slot may remain usable by its previous offline website until that lease expires. Stored security protection and recovery must remain effective.', 'live-support-tickets' ) . '</p><button class="button button-primary">' . esc_html__( 'Prepare storage and save', 'live-support-tickets' ) . '</button></form></div>';
	}
	/**
	 * Show a bounded, read-only migration inventory without customer credentials.
	 *
	 * @return void
	 */
	private static function migration_review() {
		$s = null;
		try {
			$s      = VWS_Lifecycle_Store::connect();
			$domain = ! empty( $s->query( "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='accounts' AND COLUMN_NAME='domain'" )['rows'] );
			$row    = $s->query( $domain ? 'SELECT COUNT(*) AS total,COALESCE(SUM(domain<>""),0) AS linked FROM accounts' : 'SELECT COUNT(*) AS total,0 AS linked FROM accounts' )['rows'][0];
			/* translators: 1: total accounts, 2: accounts with a stored domain, 3: accounts without a stored domain. */
			echo '<h2>' . esc_html__( 'Migration review', 'live-support-tickets' ) . '</h2><p>' . esc_html( sprintf( __( 'Accounts: %1$d. With a domain: %2$d. Awaiting verified domain linking: %3$d.', 'live-support-tickets' ), (int) $row['total'], (int) $row['linked'], (int) $row['total'] - (int) $row['linked'] ) ) . '</p><p>' . esc_html__( 'Unlinked accounts are linked only after a successful website proof. This review changes no account, plan, trial or grant. Keep existing Pro packages available until their replacement updater and website allowance have been verified.', 'live-support-tickets' ) . '</p>';
			$plans   = $s->query( 'SELECT id,name,properties FROM organizationPlans ORDER BY id LIMIT 201' )['rows'];
			$catalog = self::catalog();
			echo '<details><summary>' . esc_html__( 'Current organization plugin allowances', 'live-support-tickets' ) . '</summary><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Organization plan', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Accounts per plugin', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $plans, 0, 200 ) as $plan ) {
				$props = json_decode( $plan['properties'] ? $plan['properties'] : '{}', true );
				$items = array();
				if ( is_array( $props ) ) {
					foreach ( $catalog as $plugin ) {
						$limit = self::allowance( $props, $plugin['access'] );
						if ( $limit ) {
							/* translators: 1: plugin name, 2: number of permitted accounts. */
							$items[] = sprintf( __( '%1$s: %2$d', 'live-support-tickets' ), $plugin['name'], $limit );
						}
					}
				}
				echo '<tr><td>' . esc_html( $plan['name'] ) . '</td><td>' . esc_html( $items ? implode( '; ', $items ) : __( 'No managed Pro allowance', 'live-support-tickets' ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( count( $plans ) > 200 ) {
				echo '<p>' . esc_html__( 'Only the first 200 plans are shown. Review additional plans in Organization plans.', 'live-support-tickets' ) . '</p>'; }
			echo '</details>';
		} catch ( Throwable $error ) {
			echo '<p class="notice notice-warning">' . esc_html__( 'The account storage inventory is unavailable. Review the existing account database connection before preparing managed installs.', 'live-support-tickets' ) . '</p>';
		} finally {
			if ( $s ) {
				$s->close(); }
		}
	}
}
