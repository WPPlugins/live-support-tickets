<?php
/** Independent entitlement-property and plugin ZIP metadata readers. */
defined( 'ABSPATH' ) || exit;

final class VWS_CRM_Download_Metadata {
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
	 * Dependency metadata comes from the stored package, including manual CRM uploads.
	 *
	 * @param array $item Native download catalog item.
	 * @return mixed
	 */
	public static function valid_updater_version( $version ): bool {
		return is_string( $version ) && (bool) preg_match( '/\A[0-9]{1,6}\.[0-9]{1,6}\.[0-9]{1,6}(?:\.[0-9]{1,6})?\z/', $version );
	}

	public static function updater_meets_minimum( $version, $minimum ): bool {
		return VWS_CRM_Download_Metadata::valid_updater_version( $version ) && VWS_CRM_Download_Metadata::valid_updater_version( $minimum ) && version_compare( $version, $minimum, '>=' );
	}

	public static function minimum_updater( array $item ) {
		$explicit = $item['requires_updater'] ?? '';
		if ( VWS_CRM_Download_Metadata::valid_updater_version( $explicit ) ) {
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
					if ( is_string( $header ) && preg_match( '/^[ \t*#\/]*Plugin Name:/mi', $header ) && preg_match( '/^[ \t*#\/]*Requires VideoWhisper Updater:[ \t]*([0-9]{1,6}\.[0-9]{1,6}\.[0-9]{1,6}(?:\.[0-9]{1,6})?)[ \t\r]*$/mi', $header, $m ) ) {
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
}
