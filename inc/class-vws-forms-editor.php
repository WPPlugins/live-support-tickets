<?php
/**
 * Visual and INI editors for contact forms and their shared fields.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

final class VWS_Forms_Editor {
	private const CONFIGS = array( 'fields', 'forms' );

	private static function error( string $message ): WP_Error {
		return new WP_Error( 'vws_form_configuration', $message );
	}

	public static function parse( string $source ) {
		if ( strlen( $source ) > 262144 ) {
			return self::error( __( 'Configuration exceeds 256 KB.', 'live-support-tickets' ) );
		}
		$warning = '';
		set_error_handler( static function ( $level, $message ) use ( &$warning ) {
			$warning = $message;
			return true;
		}, E_WARNING );
		try {
			$rows = parse_ini_string( $source, true, INI_SCANNER_RAW );
		} finally {
			restore_error_handler();
		}
		if ( false === $rows ) {
			if ( preg_match( '/\bline (\d+)/', $warning, $matches ) ) {
				/* translators: %1$d: line number in the INI editor. */
				return self::error( sprintf( __( 'Check the INI syntax at line %1$d.', 'live-support-tickets' ), (int) $matches[1] ) );
			}
			return self::error( __( 'Check the INI section names and quoted values.', 'live-support-tickets' ) );
		}
		foreach ( $rows as &$row ) {
			if ( is_array( $row ) ) {
				foreach ( $row as &$value ) {
					if ( is_string( $value ) ) {
						$value = strtr( $value, array( '\\"' => '"', '\\\\' => '\\' ) );
					}
				}
				unset( $value );
			}
		}
		unset( $row );
		return $rows;
	}

	private static function encode( array $rows ): string {
		$sections = array();
		foreach ( $rows as $name => $settings ) {
			$lines = array( '[' . $name . ']' );
			foreach ( $settings as $key => $value ) {
				$lines[] = $key . '="' . addcslashes( $value, '\\"' ) . '"';
			}
			$sections[] = implode( "\n", $lines );
		}
		return implode( "\n\n", $sections );
	}

	private static function visual_rows( $rows ) {
		if ( ! is_array( $rows ) || count( $rows ) > 200 ) {
			return self::error( __( 'Use up to 200 entries in each configuration.', 'live-support-tickets' ) );
		}
		$out = array();
		foreach ( $rows as $row ) {
			$name = is_array( $row ) && is_string( $row['name'] ?? null ) ? trim( $row['name'] ) : '';
			if ( '' === $name || array_key_exists( $name, $out ) || ! is_array( $row['settings'] ?? null ) ) {
				return self::error( __( 'Each field and form needs a unique name.', 'live-support-tickets' ) );
			}
			$out[ $name ] = $row['settings'];
		}
		return $out;
	}

	public static function validate( array $fields, array $forms ): ?WP_Error {
		foreach ( array( $fields, $forms ) as $rows ) {
			if ( count( $rows ) > 200 ) {
				return self::error( __( 'Use up to 200 entries in each configuration.', 'live-support-tickets' ) );
			}
			foreach ( $rows as $name => $settings ) {
				if ( ! is_string( $name ) || ! preg_match( '/\A[^\[\]\r\n|]{1,150}\z/u', $name ) || $name !== trim( $name ) || ! is_array( $settings ) ) {
					/* translators: %1$s: field or form configuration section. */
					return self::error( sprintf( __( 'Check the configuration section “%1$s”.', 'live-support-tickets' ), (string) $name ) );
				}
				foreach ( $settings as $key => $value ) {
					if ( ! is_string( $key ) || ! preg_match( '/\A[a-z][a-z0-9_-]{0,49}\z/i', $key ) || ! is_string( $value ) || strlen( $value ) > 12000 ) {
						/* translators: %1$s: setting name, %2$s: configuration section. */
						return self::error( sprintf( __( 'Check “%1$s” in “%2$s”. Use a single text value for this setting.', 'live-support-tickets' ), (string) $key, $name ) );
					}
				}
			}
		}
		foreach ( $fields as $name => $field ) {
			$type = $field['type'] ?? 'text';
			if ( ! in_array( $type, VWS_Connect_Registration::TYPES, true ) ) {
				/* translators: %1$s: field name. */
				return self::error( sprintf( __( 'Select a supported type for “%1$s”.', 'live-support-tickets' ), $name ) );
			}
			if ( in_array( $type, array( 'select', 'multiselect' ), true ) && ! VWS_Connect_Registration::choices( $field['options'] ?? '' ) ) {
				/* translators: %1$s: field name. */
				return self::error( sprintf( __( 'Add choices for “%1$s”.', 'live-support-tickets' ), $name ) );
			}
		}
		foreach ( $forms as $name => $form ) {
			foreach ( VWS_Connect_Registration::choices( stripslashes( $form['fields'] ?? '' ) ) as $field ) {
				if ( ! isset( $fields[ $field ] ) ) {
					/* translators: %1$s: form name, %2$s: missing field name. */
					return self::error( sprintf( __( '“%1$s” references an undefined field, “%2$s”.', 'live-support-tickets' ), $name, $field ) );
				}
			}
		}
		return null;
	}

	public static function submitted( array $input, array $options ) {
		if ( ! is_string( $input['vws_forms_revision'] ?? null ) || ! hash_equals( self::revision( $options ), $input['vws_forms_revision'] ) ) {
			return self::error( __( 'These settings changed. Reload the Forms tab and review the latest settings before saving.', 'live-support-tickets' ) );
		}
		$visual = 'visual' === ( $input['vws_forms_mode'] ?? '' );
		$result = array();
		$model = $input['vws_forms_model'] ?? '';
		$decoded = $visual && is_string( $model ) && strlen( $model ) <= 524288 ? json_decode( $model, true ) : null;
		foreach ( self::CONFIGS as $kind ) {
			$key = $kind . 'Config';
			$raw = $input[ $key ] ?? ( $options[ $key ] ?? '' );
			$raw = is_string( $raw ) ? sanitize_textarea_field( $raw ) : $raw;
			$rows = $visual ? self::visual_rows( $decoded[ $kind ] ?? null ) : ( is_string( $raw ) ? self::parse( $raw ) : self::error( __( 'Enter valid INI text.', 'live-support-tickets' ) ) );
			if ( is_wp_error( $rows ) ) {
				/* translators: %1$s: configuration name, %2$s: validation error. */
				return self::error( sprintf( __( '%1$s: %2$s', 'live-support-tickets' ), self::label( $kind ), $rows->get_error_message() ) );
			}
			$result[ $kind ] = $rows;
			$result[ $key ] = $raw;
		}
		$error = self::validate( $result['fields'], $result['forms'] );
		if ( $error ) {
			return $error;
		}
		if ( $visual ) {
			foreach ( self::CONFIGS as $kind ) {
				$result[ $kind ] = array_map( static fn( $settings ) => array_map( 'sanitize_textarea_field', $settings ), $result[ $kind ] );
				$result[ $kind . 'Config' ] = self::encode( $result[ $kind ] );
				if ( self::parse( $result[ $kind . 'Config' ] ) !== $result[ $kind ] ) {
					return self::error( __( 'A value cannot be represented in the INI configuration. Review the section name and its values.', 'live-support-tickets' ) );
				}
			}
		}
		return $result;
	}

	private static function revision( array $options ): string {
		return hash( 'sha256', serialize( array_intersect_key( $options, array_flip( array( 'fields', 'forms', 'fieldsConfig', 'formsConfig' ) ) ) ) );
	}

	private static function label( string $kind ): string {
		return 'fields' === $kind ? __( 'Fields', 'live-support-tickets' ) : __( 'Forms', 'live-support-tickets' );
	}

	public static function render( array $options, ?WP_Error $error, array $draft ): void {
		wp_enqueue_script( 'vws-forms-editor', plugins_url( 'admin/forms-editor.js', __FILE__ ), array( 'wp-i18n' ), VWLS_VERSION, true );
		wp_set_script_translations( 'vws-forms-editor', 'live-support-tickets' );
		$data = array();
		$current_error = null;
		foreach ( self::CONFIGS as $kind ) {
			$data[ $kind ] = (array) ( $options[ $kind ] ?? array() );
			if ( 'forms' === $kind ) {
				foreach ( $data[ $kind ] as &$form ) {
					if ( is_string( $form['fields'] ?? null ) ) {
						$form['fields'] = stripslashes( $form['fields'] );
					}
				}
				unset( $form );
			}
			$raw = $options[ $kind . 'Config' ] ?? '';
			if ( is_string( $raw ) && '' !== trim( $raw ) ) {
				$parsed = self::parse( $raw );
				if ( is_wp_error( $parsed ) ) {
					$current_error = $parsed;
				}
			}
		}
		$error = $error ?? $current_error ?? self::validate( $data['fields'], $data['forms'] );
		$visual_draft = isset( $draft['vws_forms_model'] ) && is_string( $draft['vws_forms_model'] ) ? json_decode( $draft['vws_forms_model'], true ) : null;
		$initial_mode = ( $draft['vws_forms_mode'] ?? '' ) === 'ini' || $current_error ? 'ini' : 'visual';
		echo '<section id="vws-form-settings" data-mode="' . esc_attr( $initial_mode ) . '" data-saved="' . esc_attr( wp_json_encode( $data ) ) . '" data-draft="' . esc_attr( wp_json_encode( $visual_draft ) ) . '">';
		echo '<h3>' . esc_html__( 'Fields and contact forms', 'live-support-tickets' ) . '</h3>';
		echo '<p>' . esc_html__( 'Define shared questions, then choose which ones appear on each form. Connect uses the registration form selected in Connect bonuses.', 'live-support-tickets' ) . '</p>';
		echo '<p role="status">' . esc_html( $error ? $error->get_error_message() : __( 'The saved configuration is valid.', 'live-support-tickets' ) ) . '</p>';
		echo '<input type="hidden" name="vws_forms_mode" value="ini"><input type="hidden" name="vws_forms_model" value="">';
		echo '<input type="hidden" name="vws_forms_revision" value="' . esc_attr( self::revision( $options ) ) . '">';
		echo '<p class="vws-editor-switch" hidden><button type="button" class="button" data-mode="visual">' . esc_html__( 'Visual editor', 'live-support-tickets' ) . '</button> <button type="button" class="button" data-mode="ini">' . esc_html__( 'INI editor', 'live-support-tickets' ) . '</button></p>';
		echo '<div class="vws-editor-visual" hidden></div><div class="vws-editor-ini">';
		foreach ( self::CONFIGS as $kind ) {
			$key = $kind . 'Config';
			$raw = is_string( $draft[ $key ] ?? null ) ? $draft[ $key ] : (string) ( $options[ $key ] ?? '' );
			echo '<p><label for="' . esc_attr( $key ) . '"><strong>' . esc_html( self::label( $kind ) ) . '</strong></label></p>';
			echo '<textarea class="large-text code" rows="12" name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '">' . esc_textarea( $raw ) . '</textarea>';
		}
		echo '<p>' . esc_html__( 'Use one section per field or form. Separate choices and ordered field names with |. Quote values that contain punctuation.', 'live-support-tickets' ) . '</p></div></section>';
	}
}
