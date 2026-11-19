<?php
/**
 * Canonical streaming property compatibility.
 *
 * @package VideoWhisper
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'VideoWhisper_Streaming_Properties_V1', false ) ) {
	/** Normalize only the legacy frame-rate alias; never grant access. */
	final class VideoWhisper_Streaming_Properties_V1 {
		/**
		 * Preserve the stricter positive ceiling if both aliases were saved.
		 *
		 * @param mixed $properties Decoded native plan or profile.
		 * @return mixed Same shape, using only frameRate for this property.
		 */
		public static function normalize( $properties ) {
			if ( ! is_array( $properties ) ) {
				return $properties;
			}
			$selected = null;
			foreach ( array( 'frameRate', 'framerate' ) as $key ) {
				if ( array_key_exists( $key, $properties ) && ( is_int( $properties[ $key ] ) || is_float( $properties[ $key ] ) || is_string( $properties[ $key ] ) ) && is_numeric( $properties[ $key ] ) && is_finite( (float) $properties[ $key ] ) && (float) $properties[ $key ] > 0 && ( null === $selected || (float) $properties[ $key ] < (float) $selected ) ) {
					$selected = $properties[ $key ];
				}
			}
			if ( null !== $selected ) {
				$properties['frameRate'] = $selected;
			} elseif ( ! array_key_exists( 'frameRate', $properties ) && array_key_exists( 'framerate', $properties ) ) {
				$properties['frameRate'] = $properties['framerate'];
			}
			unset( $properties['framerate'] );
			return $properties;
		}

		/**
		 * Mirror the canonical value only at a supported old-client wire boundary.
		 *
		 * @param mixed $properties Canonical plan or stream configuration.
		 * @return mixed Compatible projection; no independent legacy setting.
		 */
		public static function for_legacy_client( $properties ) {
			$properties = self::normalize( $properties );
			if ( is_array( $properties ) && array_key_exists( 'frameRate', $properties ) ) {
				$properties['framerate'] = $properties['frameRate'];
			}
			return $properties;
		}
	}
}
