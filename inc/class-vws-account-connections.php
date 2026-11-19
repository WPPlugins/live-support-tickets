<?php
/**
 * Bounded, noncredential account connection reporting. Never grants access.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Project only plugin/domain/timestamps; never render arbitrary stored metadata. */
final class VWS_Account_Connections {
	/**
	 * Keep the latest reported plugin/domain pairs without changing unrelated metadata.
	 *
	 * @param array $meta Native account metadata.
	 * @param array $context Authenticated remote-connect context, still untrusted data.
	 * @return array
	 */
	public static function record( array $meta, array $context ) {
		$plugin = $context['plugin'] ?? null;
		$site   = $context['site_url'] ?? null;
		if ( ! is_string( $plugin ) || ! preg_match( '/\A[a-z0-9][a-z0-9-]{0,99}\z/', $plugin ) || ! is_string( $site ) ) {
			return $meta; }
		$domain = VWS_Lifecycle_Policy::domain( $site );
		if ( is_wp_error( $domain ) || ! $domain ) {
			return $meta; }
		$rows                   = self::reported( $meta );
		$key                    = $plugin . '|' . $domain;
		$now                    = time();
		$rows[ $key ]           = array(
			'plugin'  => $plugin,
			'domain'  => $domain,
			'created' => $rows[ $key ]['created'] ?? $now,
			'updated' => $now,
		);
		$meta['remote_plugins'] = array_slice( array_values( $rows ), -32 );
		return $meta;
	}

	/**
	 * Include the recoverable historical first/last reports without inventing installs.
	 *
	 * @param array $meta Native account metadata.
	 * @return array
	 */
	public static function reported( array $meta ) {
		$input = is_array( $meta['remote_plugins'] ?? null ) ? array_slice( $meta['remote_plugins'], 0, 32 ) : array();
		foreach ( array( 'remote_created', 'remote_last_linked', 'remote_last_connect' ) as $prefix ) {
			$input[] = array(
				'plugin'  => $meta[ $prefix . '_plugin' ] ?? '',
				'domain'  => $meta[ $prefix . '_site_url' ] ?? '',
				'created' => $meta[ $prefix . '_time' ] ?? 0,
				'updated' => $meta[ $prefix . '_time' ] ?? 0,
			);
		}
		$out = array();
		foreach ( $input as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['plugin'] ?? null ) || ! preg_match( '/\A[a-z0-9][a-z0-9-]{0,99}\z/', $row['plugin'] ) || ! is_string( $row['domain'] ?? null ) ) {
				continue; }
			$domain = VWS_Lifecycle_Policy::domain( $row['domain'] );
			if ( is_wp_error( $domain ) || ! $domain ) {
				continue; }
			$created     = is_numeric( $row['created'] ?? null ) ? max( 0, min( time(), (int) $row['created'] ) ) : 0;
			$updated     = is_numeric( $row['updated'] ?? null ) ? max( $created, min( time(), (int) $row['updated'] ) ) : $created;
			$key         = $row['plugin'] . '|' . $domain;
			$prior       = $out[ $key ] ?? array(
				'created' => $created,
				'updated' => 0,
			);
			$out[ $key ] = array(
				'plugin'  => $row['plugin'],
				'domain'  => $domain,
				'created' => $created && $prior['created'] ? min( $created, $prior['created'] ) : max( $created, $prior['created'] ),
				'updated' => max( $updated, $prior['updated'] ),
			);
		}
		uasort( $out, static fn( $a, $b ) => $a['updated'] <=> $b['updated'] );
		return array_slice( $out, -32, null, true );
	}
}
