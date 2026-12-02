<?php
/**
 * Registration form shared with contact-only Connect clients.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

final class VWS_Connect_Registration {
	const TYPES = array( 'text', 'textarea', 'select', 'multiselect', 'toggle' );

	public static function form_names( array $options ): array {
		return array_values( array_filter( array_keys( (array) ( $options['forms'] ?? array() ) ), 'is_string' ) );
	}

	public static function route( WP_REST_Request $request ) {
		$options = VWliveSupport::getOptions();
		$slug = $request->get_param( 'client_plugin' );
		if ( empty( $options['remoteConnectEnabled'] ) || ! VWS_Lifecycle_Connection::supports_product( $slug ) ) {
			return new WP_Error( 'vws_registration_unavailable', __( 'Registration is unavailable for this product.', 'live-support-tickets' ), array( 'status' => 403 ) );
		}
		$form = self::schema( $slug, $options );
		return is_wp_error( $form ) ? $form : new WP_REST_Response( $form, 200, array( 'Cache-Control' => 'private, no-store' ) );
	}

	private static function plain( $value, int $max = 1500 ): string {
		return is_string( $value ) ? substr( sanitize_textarea_field( stripslashes( $value ) ), 0, $max ) : '';
	}

	public static function choices( string $list ): array {
		return array_values( array_unique( array_filter( array_map( 'trim', explode( '|', $list ) ), static fn( $value ) => '' !== $value ) ) );
	}

	/** Validate the declared plugin and site for registration attribution. */
	public static function origin( array $params, bool $contact_only ) {
		$plugin = $params['client_plugin'] ?? null;
		$url    = $params['client_site_url'] ?? null;
		$error  = new WP_Error( 'vws_registration_origin', __( 'The registration needs a plugin identifier and website URL. Open Connect in the plugin and reload the registration form.', 'live-support-tickets' ), array( 'status' => 400 ) );
		if ( ! is_string( $plugin ) || ! preg_match( '/\A[a-z0-9][a-z0-9._-]{0,119}\z/', $plugin ) || ! is_string( $url ) || strlen( $url ) > 2048 ) {
			return $error;
		}
		$url  = trim( $url );
		$site = wp_parse_url( $url );
		if ( ! is_array( $site ) || ! in_array( strtolower( $site['scheme'] ?? '' ), array( 'http', 'https' ), true ) || empty( $site['host'] ) || array_intersect_key( $site, array( 'user' => true, 'pass' => true, 'query' => true, 'fragment' => true ) ) ) {
			return $error;
		}
		if ( ! filter_var( $site['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) && ! filter_var( trim( $site['host'], '[]' ), FILTER_VALIDATE_IP ) ) {
			return $error;
		}
		$url = $contact_only ? VWS_Lifecycle_Policy::site( $url ) : esc_url_raw( $url, array( 'http', 'https' ) );
		return $url && ! is_wp_error( $url ) ? array( 'client_plugin' => $plugin, 'client_site_url' => $url ) : $error;
	}

	/** Validate the configured account registration form, including older comma-separated answers. */
	public static function legacy_submission( string $name, $input, array $options ) {
		$form = $options['forms'][ $name ] ?? null;
		if ( ! is_array( $form ) || ! is_string( $form['fields'] ?? '' ) ) {
			return self::unavailable();
		}
		$names = self::choices( stripslashes( $form['fields'] ?? '' ) );
		if ( count( $names ) > 60 ) {
			return self::unavailable();
		}
		if ( ! is_array( $input ) || count( $input ) > 60 ) {
			return self::missing_fields();
		}
		$values = array();
		foreach ( $names as $key ) {
			$definition = $options['fields'][ $key ] ?? array();
			$definition = is_array( $definition ) ? $definition : array();
			$type = $definition['type'] ?? 'text';
			$raw = $input[ $key ] ?? '';
			if ( 'multiselect' === $type && 'Website' !== $key ) {
				$value = self::legacy_choices( $raw, $definition );
			} else {
				$value = is_string( $raw ) && strlen( $raw ) <= 2000 ? sanitize_textarea_field( $raw ) : null;
				if ( null !== $value && '' !== $value ) {
					if ( 'toggle' === $type && ! in_array( $value, array( '1', '0' ), true ) ) {
						$value = null;
					} elseif ( 'select' === $type && ! in_array( $value, self::choices( self::plain( $definition['options'] ?? '', 12000 ) ), true ) ) {
						$value = null;
					}
				}
			}
			$blank = '' === $value || array() === $value;
			if ( null === $value || ( self::required( $definition ) && ( $blank || ( 'toggle' === $type && '1' !== $value ) ) ) ) {
				return self::field_error( $key );
			}
			if ( ! $blank ) {
				$values[ $key ] = $value;
			}
		}
		return $names && ! $values ? self::missing_fields() : $values;
	}

	private static function legacy_choices( $raw, array $definition ): ?array {
		$choices = self::choices( self::plain( $definition['options'] ?? '', 12000 ) );
		if ( is_string( $raw ) && strlen( $raw ) <= 12000 ) {
			$raw = in_array( $raw, $choices, true ) ? array( $raw ) : VWliveSupport::normalizeFieldValueList( $raw );
		}
		if ( ! is_array( $raw ) || ! array_is_list( $raw ) || count( $raw ) > 100 ) {
			return null;
		}
		foreach ( $raw as $item ) {
			if ( ! is_string( $item ) || ! in_array( $item, $choices, true ) ) {
				return null;
			}
		}
		return $raw;
	}

	public static function required( array $field ): bool {
		return in_array( $field['required'] ?? '', array( true, 1, '1', 'true', 'yes' ), true );
	}

	private static function missing_fields(): WP_Error {
		return new WP_Error( 'vws_registration_fields_missing', __( 'Complete the registration form in Connect before registering.', 'live-support-tickets' ), array( 'status' => 400 ) );
	}

	private static function field_error( string $key ): WP_Error {
		/* translators: %1$s: registration field name. */
		return new WP_Error( 'vws_registration_field', sprintf( __( 'Check the registration field “%1$s”.', 'live-support-tickets' ), $key ), array( 'status' => 400 ) );
	}

	public static function schema( string $slug, array $options ) {
		$name = VWS_CRM_Connected_Projects::registration_form( $slug, self::form_names( $options ) );
		$form = $options['forms'][ $name ] ?? null;
		if ( ! is_array( $form ) || ( isset( $form['fields'] ) && ! is_string( $form['fields'] ) ) ) {
			return self::unavailable();
		}
		$fields = self::choices( stripslashes( $form['fields'] ?? '' ) );
		if ( count( $fields ) > 60 ) {
			return self::unavailable();
		}
		$terms_url = esc_url_raw( self::plain( $form['termsUrl'] ?? '', 2048 ), array( 'https' ) );
		$instructions = self::plain( $form['instructions'] ?? '' );
		if ( ! empty( $form['actions'] ) ) {
			$instructions = __( 'Fill in your contact and project details. Confirm your email to connect this website for support.', 'live-support-tickets' );
		}
		$schema = array(
			'name'          => self::plain( $name, 150 ),
			'instructions'  => $instructions,
			'terms'         => self::plain( $form['terms'] ?? '' ),
			'terms_url'     => $terms_url,
			'fields'        => array(),
		);
		foreach ( $fields as $key ) {
			$field = $options['fields'][ $key ] ?? null;
			$type = is_array( $field ) ? ( $field['type'] ?? 'text' ) : '';
			if ( self::plain( $key, 150 ) !== $key || ! in_array( $type, self::TYPES, true ) ) {
				return self::unavailable();
			}
			$choices = in_array( $type, array( 'select', 'multiselect' ), true )
				? self::choices( self::plain( $field['options'] ?? '', 12000 ) ) : array();
			if ( in_array( $type, array( 'select', 'multiselect' ), true ) &&
				( ! $choices || count( $choices ) > 100 || max( array_map( 'strlen', $choices ) ) > 200 ) ) {
				return self::unavailable();
			}
			$schema['fields'][] = array(
				'name'         => $key,
				'type'         => $type,
				'options'      => $choices,
				'required'     => self::required( $field ),
				'instructions' => self::plain( $field['instructions'] ?? '', 500 ),
				'placeholder'  => self::plain( $field['placeholder'] ?? '', 200 ),
			);
		}
		$schema['revision'] = hash_hmac( 'sha256', wp_json_encode( array( $slug, $schema ) ), wp_salt( 'auth' ) );
		return $schema;
	}

	private static function unavailable(): WP_Error {
		return new WP_Error( 'vws_registration_configuration', __( 'The registration form needs administrator review.', 'live-support-tickets' ), array( 'status' => 503 ) );
	}

	public static function submission( string $slug, array $params, array $options ) {
		$schema = self::schema( $slug, $options );
		if ( is_wp_error( $schema ) ) {
			return $schema;
		}
		$revision = $params['registration_revision'] ?? null;
		if ( ! is_string( $revision ) || ! hash_equals( $schema['revision'], $revision ) ) {
			return new WP_Error( 'vws_registration_changed', __( 'The registration form changed. Load it again before submitting.', 'live-support-tickets' ), array( 'status' => 409 ) );
		}
		if ( ( $schema['terms'] || $schema['terms_url'] ) && '1' !== ( $params['registration_terms'] ?? '' ) ) {
			return new WP_Error( 'vws_registration_terms', __( 'Review and accept the registration terms.', 'live-support-tickets' ), array( 'status' => 400 ) );
		}
		$input = $params['fields'] ?? array();
		$definitions = array_column( $schema['fields'], null, 'name' );
		if ( ! is_array( $input ) || array_diff_key( $input, $definitions ) ) {
			return new WP_Error( 'vws_registration_fields', __( 'Submit only the fields shown on the registration form.', 'live-support-tickets' ), array( 'status' => 400 ) );
		}
		$values = array();
		foreach ( $definitions as $key => $field ) {
			$raw = $input[ $key ] ?? '';
			if ( 'multiselect' === $field['type'] ) {
				$value = '' === $raw ? array() : $raw;
				$valid = is_array( $value ) && count( $value ) <= count( $field['options'] );
				if ( $valid ) {
					foreach ( $value as $choice ) {
						$valid = $valid && in_array( $choice, $field['options'], true );
					}
				}
			} else {
				$valid = is_string( $raw ) && strlen( $raw ) <= 2000;
				$value = $valid ? sanitize_textarea_field( $raw ) : '';
				if ( '' !== $value && 'toggle' === $field['type'] ) {
					$valid = in_array( $value, array( '0', '1' ), true );
				} elseif ( '' !== $value && 'select' === $field['type'] ) {
					$valid = in_array( $value, $field['options'], true );
				}
			}
			if ( ! $valid || ( $field['required'] && ( '' === $value || array() === $value || ( 'toggle' === $field['type'] && '1' !== $value ) ) ) ) {
				return self::field_error( $key );
			}
			if ( '' !== $value && array() !== $value ) {
				$values[ $key ] = $value;
			}
		}
		return array( 'name' => $schema['name'], 'fields' => $values );
	}
}
