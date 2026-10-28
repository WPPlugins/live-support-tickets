<?php
/** Generic administrator download-catalog extension contract. @package LiveSupport */
defined( 'ABSPATH' ) || exit;

/** No REST route or AI tool is registered by this service. */
class VWLS_Download_Catalog {
	const CONTRACT = 1;

	/** A record revision excludes counters so ordinary downloads do not invalidate edits. */
	public static function revision( array $item ) {
		foreach ( array( 'count_all', 'count_api', 'count_web' ) as $key ) {
			unset( $item[ $key ] );
		}
		ksort( $item );
		return hash( 'sha256', wp_json_encode( $item ) );
	}

	/** Private file paths and gateway credentials never belong in management responses. */
	public static function summary( array $item ) {
		$out             = array_intersect_key( $item, array_flip( array( 'id', 'name', 'version', 'slug', 'description', 'access', 'disabled', 'type', 'wp_repository', 'home_page', 'file_name', 'file_size', 'package_sha256', 'updated_time' ) ) );
		$out['revision'] = self::revision( $item );
		return $out;
	}

	/** Query is an internal, capability-checked extension API, not a public catalog. */
	public static function query( $id = '' ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'catalog_forbidden', __( 'Download catalog administration is not permitted.', 'live-support-tickets' ), array( 'status' => 403 ) );
		}
		$catalog = VWliveSupport::downloadsCatalog();
		if ( $id ) {
			return isset( $catalog[ $id ] ) ? self::summary( $catalog[ $id ] ) : new WP_Error( 'download_not_found', __( 'Download not found.', 'live-support-tickets' ), array( 'status' => 404 ) );
		}
		return array(
			'downloads'        => array_values( array_map( array( __CLASS__, 'summary' ), $catalog ) ),
			'contract_version' => self::CONTRACT,
		);
	}

	/**
	 * Save metadata and an optional already-staged package, preserving unrelated options.
	 * The package path is a PHP extension argument; remote request handlers must stage it themselves.
	 */
	public static function save( array $input, $package = null ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'catalog_forbidden', __( 'Catalog write and upload permissions are required.', 'live-support-tickets' ), array( 'status' => 403 ) );
		}
		$keys = array( 'id', 'expected_revision', 'name', 'version', 'slug', 'description', 'access', 'disabled', 'type', 'wp_repository', 'home_page' );
		if ( array_diff( array_keys( $input ), $keys ) ) {
			return new WP_Error( 'catalog_invalid', __( 'Unknown catalog field.', 'live-support-tickets' ), array( 'status' => 400 ) );
		}
		foreach ( $input as $value ) {
			if ( ! is_scalar( $value ) ) {
				return new WP_Error( 'catalog_invalid', __( 'Catalog fields must be scalar.', 'live-support-tickets' ), array( 'status' => 400 ) );
			}
		}
		$id = isset( $input['id'] ) ? (string) $input['id'] : '';
		if ( $id && ! preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $id ) ) {
			return new WP_Error( 'catalog_invalid', __( 'Invalid download ID.', 'live-support-tickets' ), array( 'status' => 400 ) );
		}
		$created = ! $id;
		$id      = $id ? $id : 'dl_' . wp_generate_uuid4();
		global $wpdb;
		for ( $attempt = 0; $attempt < 3; ++$attempt ) {
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'VWsupportOptions' ) );
			if ( null === $raw && add_option( 'VWsupportOptions', array( 'downloadsCatalog' => array() ), '', false ) ) {
				continue; }
			$options = is_string( $raw ) ? unserialize( $raw, array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Existing trusted option, classes forbidden.
			if ( ! is_array( $options ) ) {
				return new WP_Error( 'catalog_unavailable', __( 'The configured catalog option is unavailable.', 'live-support-tickets' ), array( 'status' => 503 ) );
			}
			$catalog = isset( $options['downloadsCatalog'] ) && is_array( $options['downloadsCatalog'] ) ? $options['downloadsCatalog'] : array();
			if ( ! $created && ! isset( $catalog[ $id ] ) ) {
				return new WP_Error( 'download_not_found', __( 'Download not found.', 'live-support-tickets' ), array( 'status' => 404 ) );
			}
			$item = $created ? array(
				'id'       => $id,
				'disabled' => 1,
				'type'     => 'generic',
				'access'   => '',
			) : $catalog[ $id ];
			if ( ! $created && ( empty( $input['expected_revision'] ) || ! hash_equals( self::revision( $item ), (string) $input['expected_revision'] ) ) ) {
				return new WP_Error( 'catalog_conflict', __( 'Download changed. Retrieve it again before updating.', 'live-support-tickets' ), array( 'status' => 409 ) );
			}
			foreach ( array( 'name', 'version', 'slug', 'description', 'access', 'disabled', 'type', 'wp_repository', 'home_page' ) as $key ) {
				if ( ! array_key_exists( $key, $input ) ) {
					continue; }
				$value = $input[ $key ];
				if ( in_array( $key, array( 'disabled', 'wp_repository' ), true ) ) {
					if ( ! in_array( $value, array( true, false, 0, 1 ), true ) ) {
						return new WP_Error( 'catalog_invalid', __( 'Expected a boolean.', 'live-support-tickets' ), array( 'status' => 400 ) ); }
					$item[ $key ] = (int) $value;
				} elseif ( 'home_page' === $key ) {
					$item[ $key ] = esc_url_raw( $value, array( 'https' ) );
				} elseif ( 'description' === $key ) {
					$item[ $key ] = sanitize_textarea_field( $value );
				} else {
					$item[ $key ] = in_array( $key, array( 'slug', 'access' ), true ) ? sanitize_key( $value ) : sanitize_text_field( $value );
				}
			}
			if ( empty( $item['name'] ) || ! in_array( $item['type'], array( 'generic', 'wp_plugin', 'wp_theme' ), true ) ) {
				return new WP_Error( 'catalog_invalid', __( 'A name and valid download type are required.', 'live-support-tickets' ), array( 'status' => 400 ) );
			}
			if ( null !== $package ) {
				if ( ! is_array( $package ) || empty( $package['path'] ) || ! is_readable( $package['path'] ) || empty( $package['sha256'] ) || ! hash_equals( $package['sha256'], hash_file( 'sha256', $package['path'] ) ) ) {
					return new WP_Error( 'catalog_package', __( 'The staged package is unavailable or changed.', 'live-support-tickets' ), array( 'status' => 400 ) );
				}
				$item['file_path']      = wp_normalize_path( $package['path'] );
				$item['file_url']       = '';
				$item['file_name']      = sanitize_file_name( $package['name'] );
				$item['file_mime']      = sanitize_mime_type( $package['mime'] ?? 'application/zip' );
				$item['file_size']      = filesize( $package['path'] );
				$item['package_sha256'] = $package['sha256'];
				$item['upload_time']    = time();
				$item['upload_user']    = get_current_user_id();
			}
			if ( empty( $item['file_path'] ) && empty( $item['file_url'] ) ) {
				return new WP_Error( 'catalog_package', __( 'A file is required.', 'live-support-tickets' ), array( 'status' => 400 ) );
			}
			$item['updated_time']        = time();
			$item['updated_user']        = get_current_user_id();
			$catalog[ $id ]              = $item;
			$options['downloadsCatalog'] = $catalog;
			if ( maybe_serialize( $options ) === $raw ) {
				return array(
					'download' => self::summary( $item ),
					'created'  => false,
				); }
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize( $options ), 'VWsupportOptions', $raw ) );
			if ( 1 === $changed ) {
				wp_cache_delete( 'VWsupportOptions', 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				$summary = self::summary( $item );
				do_action( 'vwls_download_catalog_saved', $id, $summary, $created );
				return array(
					'download' => $summary,
					'created'  => $created,
				);
			}
		}
		return new WP_Error( 'catalog_busy', __( 'The catalog is busy; retrieve it again before retrying.', 'live-support-tickets' ), array( 'status' => 409 ) );
	}
}
