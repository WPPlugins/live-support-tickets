<?php
/** Preserve serialized CRM plan properties during a scoped edit. */
defined( 'ABSPATH' ) || exit;

final class VWS_JSON_Properties {
	/** Patch top-level JSON keys and retain the original bytes of every other value. */
	public static function patch_json( $raw, $patch ) {
		$raw = (string) $raw;

		if ( '' === trim( $raw ) || '[]' === trim( $raw ) ) {

			$raw = '{}';
		}

		$decoded = json_decode( $raw );

		if ( ! is_object( $decoded ) || JSON_ERROR_NONE !== json_last_error() ) {

			throw new RuntimeException( esc_html__( 'Existing JSON needs native review.', 'live-support-tickets' ) );
		}

		preg_match_all( '/"(?:[^"\\\\]|\\\\.)*"|[{}\[\],:]|[^\s{}\[\],:]+/s', $raw, $matches, PREG_OFFSET_CAPTURE );

		$tokens = $matches[0];

		$entries = array();

		$seen = array();

		$i = 1;

		while ( isset( $tokens[ $i ] ) && '}' !== $tokens[ $i ][0] ) {

			$key = json_decode( $tokens[ $i ][0] );

			if ( ! is_string( $key ) || isset( $seen[ $key ] ) || ( $tokens[ $i + 1 ][0] ?? '' ) !== ':' ) {

				throw new RuntimeException( esc_html__( 'Duplicate or malformed JSON properties require review.', 'live-support-tickets' ) );

			}
			$seen[ $key ] = true;

			$i += 2;

			$start = $tokens[ $i ][1];

			$depth = 0;

			while ( isset( $tokens[ $i ] ) ) {

				$v = $tokens[ $i ][0];

				if ( ( ',' === $v || '}' === $v ) && 0 === $depth ) {

							break;

				}
				if ( '{' === $v || '[' === $v ) {

							++$depth;

				}
				if ( '}' === $v || ']' === $v ) {

						--$depth;

				}
				++$i;
			}

			$end = $tokens[ $i ][1];

			$entries[ $key ] = trim( substr( $raw, $start, $end - $start ) );

			if ( ( $tokens[ $i ][0] ?? '' ) === ',' ) {

				++$i;
			}
		}

		foreach ( $patch as $k => $v ) {

			$entries[ $k ] = wp_json_encode( $v, JSON_UNESCAPED_SLASHES );

		}
		$out = array();

		foreach ( $entries as $k => $v ) {

			$out[] = wp_json_encode( (string) $k ) . ':' . $v;

		}
		return '{' . implode( ',', $out ) . '}';
	}
}
