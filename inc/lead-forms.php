<?php
namespace VideoWhisper\LiveSupport;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public lead-form embeds and their central CRM reporting.
 *
 * The embed is intentionally a small vanilla JS client. The CRM stores the
 * submission server-side, then the visitor is redirected with an opaque token
 * rather than personally identifiable data in the URL.
 */
trait LeadForms {
	function lead_forms_init() {
		add_action( 'rest_api_init', array( $this, 'lead_forms_rest_routes' ) );
		add_action( 'admin_bar_menu', array( $this, 'lead_forms_admin_bar_menu' ), 95 );
		add_action( 'vws_lead_forms_cleanup', array( $this, 'lead_forms_cleanup' ) );
		if ( ! wp_next_scheduled( 'vws_lead_forms_cleanup' ) ) wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'vws_lead_forms_cleanup' );
	}

	function lead_forms_cleanup() {
		global $wpdb;
		$days = max( 1, absint( get_option( 'vws_lead_forms_retention_days', 730 ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->prefix}vws_leads` WHERE created < %d", time() - $days * DAY_IN_SECONDS ) );
	}

	function lead_forms_rest_routes() {
		register_rest_route( 'video-live-support/v1', '/lead-forms/(?P<id>[a-zA-Z0-9_-]+)', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'lead_form_public_config' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'video-live-support/v1', '/lead-forms/(?P<id>[a-zA-Z0-9_-]+)/submit', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'lead_form_submit' ),
			'permission_callback' => '__return_true',
		) );
	}

	function lead_forms_admin_bar_menu( $wp_admin_bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$wp_admin_bar->add_node( array(
			'parent' => 'videowhisper-support',
			'id'     => 'videowhisper-support-lead-forms',
			'title'  => __( 'Lead Forms', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-lead-forms' ),
		) );
	}

	function lead_forms_table() { global $wpdb; return $wpdb->prefix . 'vws_lead_forms'; }
	function leads_table() { global $wpdb; return $wpdb->prefix . 'vws_leads'; }

	/**
	 * Decodes current form definitions and preserves the pre-defaults array for
	 * existing forms created before defaults were introduced.
	 */
	static function lead_form_definition( $form ) {
		$raw = $form && ! empty( $form->fields ) ? json_decode( $form->fields, true ) : array();
		if ( ! is_array( $raw ) ) return array( 'selected' => array(), 'defaults' => array() );
		$selected = isset( $raw['selected'] ) && is_array( $raw['selected'] ) ? $raw['selected'] : $raw;
		$defaults = isset( $raw['defaults'] ) && is_array( $raw['defaults'] ) ? $raw['defaults'] : array();
		return array(
			'selected' => array_values( array_unique( array_map( 'sanitize_text_field', $selected ) ) ),
			'defaults' => $defaults,
		);
	}

	static function lead_form_sanitize_defaults( $selected, $defaults, $options = null ) {
		$defaults = is_array( $defaults ) ? $defaults : array();
		$clean = array();
		foreach ( (array) $selected as $field_name ) {
			if ( 'contact' === $field_name || ! array_key_exists( $field_name, $defaults ) ) continue;
			if ( 'department' === $field_name ) {
				$department_id = absint( $defaults[ $field_name ] );
				if ( $department_id ) $clean[ $field_name ] = $department_id;
				continue;
			}
			$clean[ $field_name ] = self::prepareFieldValueForStorage( $field_name, $defaults[ $field_name ], $options );
		}
		return $clean;
	}

	/**
	 * Returns the field names that a lead form may expose.
	 *
	 * This is deliberately public so approved integrations, such as Site
	 * Manager Pro, can create a form without accepting arbitrary CRM metadata.
	 *
	 * @param array|null $options Support CRM options.
	 * @return array
	 */
	static function lead_form_allowed_fields( $options = null ) {
		$options = is_array( $options ) ? $options : self::getOptions();
		$custom  = isset( $options['fields'] ) && is_array( $options['fields'] ) ? array_keys( $options['fields'] ) : array();
		return array_values( array_unique( array_merge( array( 'contact', 'department' ), array_map( 'sanitize_text_field', $custom ) ) ) );
	}

	/**
	 * Provides the approved embed variants for a stored lead form.
	 *
	 * @param object $form Lead form row.
	 * @return array
	 */
	static function lead_form_embed_data( $form ) {
		if ( ! $form || empty( $form->form_key ) ) return array();
		$script_url = plugins_url( 'static/lead-form.js', dirname( __DIR__ ) . '/live-support-tickets.php' );
		$form_key   = sanitize_key( $form->form_key );
		$script_src = add_query_arg( array( 'form' => $form_key, 'ver' => defined( 'VWLS_VERSION' ) ? VWLS_VERSION : '1' ), $script_url );
		return array(
			'script_url'                   => $script_url,
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Copyable HTML for a destination outside this WordPress site.
			'html'                         => '<div class="vw-lead-form"></div><script async src="' . esc_url( $script_src ) . '"></script>',
			'site_manager_embed_shortcode' => '[vwsm_embed_script src="' . esc_url( $script_url ) . '" form="' . esc_attr( $form_key ) . '"]',
		);
	}

	static function lead_form_by_identifier( $identifier, $active_only = false ) {
		global $wpdb;
		$identifier = sanitize_key( $identifier );
		if ( ! $identifier ) return null;
		$table = $wpdb->prefix . 'vws_lead_forms';
		$where = ctype_digit( $identifier ) ? $wpdb->prepare( 'id = %d', absint( $identifier ) ) : $wpdb->prepare( 'form_key = %s', $identifier );
		if ( $active_only ) $where .= ' AND status = 1';
		return $wpdb->get_row( "SELECT * FROM `$table` WHERE $where LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	static function lead_form_fields( $form, $for_public = false ) {
		$definition = self::lead_form_definition( $form );
		$selected   = $definition['selected'];
		$defaults   = $definition['defaults'];
		$options  = self::getOptions();
		$fields   = array();
		foreach ( $selected as $field_name ) {
			if ( 'contact' === $field_name ) {
				$fields[] = array( 'name' => 'contact', 'label' => __( 'Contact', 'live-support-tickets' ), 'type' => 'contact', 'required' => true );
				continue;
			}
			if ( 'department' === $field_name ) {
				$fields[] = array( 'name' => 'department', 'label' => __( 'Department', 'live-support-tickets' ), 'type' => 'department', 'required' => true, 'options' => self::departments( 0, 0, 0, $options ), 'default' => absint( $defaults['department'] ?? 0 ) );
				continue;
			}
			$expanded = self::fields( $field_name, $options );
			if ( empty( $expanded[ $field_name ] ) ) continue;
			$field = $expanded[ $field_name ];
			$fields[] = array(
				'name'         => $field_name,
				'label'        => $field_name,
				'type'         => sanitize_key( $field['type'] ?? 'text' ),
				'placeholder'  => sanitize_text_field( $field['placeholder'] ?? '' ),
				'instructions' => wp_kses_post( $field['instructions'] ?? '' ),
				'options'      => isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array(),
				'required'     => ! empty( $field['required'] ),
				'default'      => self::prepareFieldValueForForm( $field_name, $defaults[ $field_name ] ?? '', $options ),
			);
		}
		return $fields;
	}

	function lead_form_public_config( \WP_REST_Request $request ) {
		$form = self::lead_form_by_identifier( $request['id'], true );
		if ( ! $form ) return new \WP_Error( 'lead_form_not_found', __( 'Lead form not found.', 'live-support-tickets' ), array( 'status' => 404 ) );
		$options = self::getOptions();
		$response = new \WP_REST_Response( array(
			'id'        => $form->form_key,
			'title'     => $form->title,
			'fields'    => self::lead_form_fields( $form, true ),
			'submit'    => rest_url( 'video-live-support/v1/lead-forms/' . rawurlencode( $form->form_key ) . '/submit' ),
			'recaptcha' => self::recaptchaClientConfig( $options ),
		) );
		$response->header( 'Access-Control-Allow-Origin', '*' );
		$response->header( 'Access-Control-Allow-Headers', 'Content-Type' );
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Sanitizes the limited, non-contact attribution values sent by the embed.
	 *
	 * @param mixed $raw Attribution payload.
	 * @return array
	 */
	static function lead_form_attribution( $raw ) {
		if ( is_string( $raw ) ) $raw = json_decode( wp_unslash( $raw ), true );
		$raw = is_array( $raw ) ? $raw : array();
		$attribution = array();
		foreach ( array( 'landing_url', 'referrer' ) as $key ) {
			$value = esc_url_raw( (string) ( $raw[ $key ] ?? '' ) );
			if ( $value ) $attribution[ $key ] = substr( $value, 0, 2048 );
		}
		$params = is_array( $raw['params'] ?? null ) ? $raw['params'] : array();
		$allowed = array( '_gl', 'gclid', 'gbraid', 'wbraid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' );
		foreach ( $allowed as $key ) {
			$value = sanitize_text_field( (string) ( $params[ $key ] ?? '' ) );
			if ( '' !== $value ) $attribution[ $key ] = substr( $value, 0, 2048 );
		}
		return $attribution;
	}

	static function lead_form_redirect_url( $token = '', $attribution = array() ) {
		$options = self::getOptions();
		$url = ! empty( $options['appURL'] ) ? $options['appURL'] : home_url( '/' );
		$args = array();
		if ( $token ) $args['lead'] = rawurlencode( $token );
		foreach ( array( '_gl', 'gclid', 'gbraid', 'wbraid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $key ) {
			if ( ! empty( $attribution[ $key ] ) ) $args[ $key ] = $attribution[ $key ];
		}
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	static function lead_form_count_spam( $form_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->prefix}vws_lead_forms` SET spam_submissions = spam_submissions + 1, updated = %d WHERE id = %d", time(), $form_id ) );
	}

	function lead_form_submit( \WP_REST_Request $request ) {
		$form = self::lead_form_by_identifier( $request['id'], true );
		if ( ! $form ) return new \WP_Error( 'lead_form_not_found', __( 'Lead form not found.', 'live-support-tickets' ), array( 'status' => 404 ) );
		$options = self::getOptions();
		$ip = self::get_ip_address();
		$limit = max( 0, absint( $options['leadFormsRateLimit'] ?? 3 ) );
		global $wpdb;
		$leads_table = $wpdb->prefix . 'vws_leads';
		$honeypot = sanitize_text_field( (string) $request->get_param( 'website' ) );
		$started_at = absint( $request->get_param( 'started_at' ) );
		if ( '' !== $honeypot || ( $started_at && (int) floor( microtime( true ) * 1000 ) - $started_at < 1500 ) ) {
			self::lead_form_count_spam( $form->id );
			return self::lead_form_submit_response( false, self::lead_form_redirect_url(), __( 'Please continue on the support page.', 'live-support-tickets' ) );
		}
		if ( $limit && $ip ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$leads_table` WHERE form_id = %d AND ip = %s AND created >= %d", $form->id, $ip, time() - DAY_IN_SECONDS ) );
			if ( $count >= $limit ) {
				self::lead_form_count_spam( $form->id );
				return self::lead_form_submit_response( false, self::lead_form_redirect_url(), __( 'Please continue on the support page.', 'live-support-tickets' ) );
			}
		}
		$recaptcha = self::verifyRecaptchaV3( $request->get_param( 'recaptcha_token' ), 'lead_form', $options );
		if ( is_wp_error( $recaptcha ) ) {
			self::lead_form_count_spam( $form->id );
			return self::lead_form_submit_response( false, self::lead_form_redirect_url(), __( 'Please continue on the support page.', 'live-support-tickets' ) );
		}
		$values = $request->get_param( 'values' );
		if ( is_string( $values ) ) $values = json_decode( wp_unslash( $values ), true );
		$values = is_array( $values ) ? $values : array();
		$selected = self::lead_form_fields( $form );
		$allowed = array();
		foreach ( $selected as $field ) $allowed[ $field['name'] ] = $field;
		$stored = array();
		foreach ( $allowed as $name => $field ) {
			if ( 'contact' === $name ) {
				$contact = is_array( $values['contact'] ?? null ) ? $values['contact'] : array();
				$name_value = sanitize_text_field( $contact['name'] ?? '' );
				$email = sanitize_email( $contact['email'] ?? '' );
				if ( strlen( $name_value ) < 3 || ! is_email( $email ) ) return new \WP_Error( 'lead_form_contact', __( 'A valid name and email are required.', 'live-support-tickets' ), array( 'status' => 400 ) );
				$stored['name'] = $name_value;
				$stored['email'] = $email;
				continue;
			}
			$value = $values[ $name ] ?? '';
			if ( ! empty( $field['required'] ) && ( '' === $value || array() === $value ) ) return new \WP_Error( 'lead_form_required', sprintf( /* translators: %s: field. */ __( '%s is required.', 'live-support-tickets' ), $field['label'] ), array( 'status' => 400 ) );
			if ( 'department' === $name ) $stored['department_id'] = absint( $value );
			else $stored['fields'][ $name ] = self::prepareFieldValueForStorage( $name, $value, $options );
		}
		$attribution = self::lead_form_attribution( $request->get_param( 'attribution' ) );
		if ( $attribution ) $stored['attribution'] = $attribution;
		$token = hash( 'sha256', wp_generate_uuid4() . '|' . wp_salt( 'auth' ) . '|' . microtime( true ) );
		$referral = esc_url_raw( (string) $request->get_param( 'referral' ) );
		$user_agent = substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), 0, 1000 );
		$country = $ip ? self::ip2location( $ip ) : '';
		$wpdb->insert( $leads_table, array( 'form_id' => $form->id, 'token' => $token, 'fields' => wp_json_encode( $stored ), 'referral' => $referral, 'ip' => $ip, 'user_agent' => $user_agent, 'country' => $country, 'created' => time() ), array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d' ) );
		$wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->prefix}vws_lead_forms` SET submissions = submissions + 1, updated = %d WHERE id = %d", time(), $form->id ) );
		return self::lead_form_submit_response( true, self::lead_form_redirect_url( $token, $attribution ) );
	}

	static function lead_form_submit_response( $recorded, $redirect, $message = '' ) {
		$response = new \WP_REST_Response( array( 'recorded' => (bool) $recorded, 'redirect' => esc_url_raw( $redirect ), 'message' => $message ) );
		$response->header( 'Access-Control-Allow-Origin', '*' );
		$response->header( 'Access-Control-Allow-Headers', 'Content-Type' );
		return $response;
	}

	static function lead_form_app_payload( $token ) {
		$token = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $token ) );
		if ( 64 !== strlen( $token ) ) return array();
		global $wpdb;
		$lead = $wpdb->get_row( $wpdb->prepare( "SELECT l.*, f.title, f.form_key FROM `{$wpdb->prefix}vws_leads` l INNER JOIN `{$wpdb->prefix}vws_lead_forms` f ON f.id = l.form_id WHERE l.token = %s LIMIT 1", $token ) );
		if ( ! $lead || $lead->created < time() - self::LEAD_TOKEN_TTL ) return array();
		$fields = json_decode( $lead->fields, true );
		if ( ! is_array( $fields ) ) return array();
		$form = self::lead_form_by_identifier( $lead->form_key, true );
		if ( ! $form ) return array();
		$app_fields = array();
		foreach ( self::lead_form_fields( $form ) as $field ) {
			if ( in_array( $field['name'], array( 'contact', 'department' ), true ) ) continue;
			$field['value'] = self::prepareFieldValueForForm( $field['name'], $fields['fields'][ $field['name'] ] ?? '', self::getOptions() );
			$app_fields[ $field['name'] ] = $field;
		}
		return array( 'token' => $token, 'form_name' => $lead->title, 'form_key' => $lead->form_key, 'name' => sanitize_text_field( $fields['name'] ?? '' ), 'email' => sanitize_email( $fields['email'] ?? '' ), 'department_id' => absint( $fields['department_id'] ?? 0 ), 'fields' => is_array( $fields['fields'] ?? null ) ? $fields['fields'] : array(), 'form' => array( 'instructions' => '', 'terms' => '', 'fields' => $app_fields ) );
	}

	static function lead_form_mark_contact( $token, $contact_id, $conversation_id = 0 ) {
		$token = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $token ) );
		if ( 64 !== strlen( $token ) || ! $contact_id ) return;
		global $wpdb;
		$leads_table = $wpdb->prefix . 'vws_leads';
		$wpdb->update( $leads_table, array( 'contact_id' => absint( $contact_id ), 'conversation_id' => absint( $conversation_id ) ), array( 'token' => $token ), array( '%d', '%d' ), array( '%s' ) );
		$lead = $wpdb->get_row( $wpdb->prepare( "SELECT l.fields, l.referral, l.created, f.form_key FROM `$leads_table` l INNER JOIN `{$wpdb->prefix}vws_lead_forms` f ON f.id = l.form_id WHERE l.token = %s LIMIT 1", $token ) );
		$contact = $wpdb->get_row( $wpdb->prepare( "SELECT meta FROM `{$wpdb->prefix}vws_contacts` WHERE id = %d LIMIT 1", absint( $contact_id ) ) );
		if ( ! $lead || ! $contact ) return;
		$stored = json_decode( $lead->fields, true );
		$stored = is_array( $stored ) ? $stored : array();
		$meta = self::dataUnserialize(  $contact->meta );
		$meta = is_array( $meta ) ? $meta : array();
		$meta['lead_form'] = sanitize_key( $lead->form_key );
		$meta['lead_landing'] = esc_url_raw( (string) ( $stored['attribution']['landing_url'] ?? $lead->referral ) );
		$meta['lead_created'] = absint( $lead->created );
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid' ) as $key ) {
			if ( ! empty( $stored['attribution'][ $key ] ) ) $meta[ $key ] = sanitize_text_field( $stored['attribution'][ $key ] );
		}
		$wpdb->update( $wpdb->prefix . 'vws_contacts', array( 'meta' => maybe_serialize( $meta ) ), array( 'id' => absint( $contact_id ) ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Returns the Lead Form conversion funnel for one form and period.
	 *
	 * @param int $form_id Lead form ID.
	 * @param int $days Period in days; 0 means all retained records.
	 * @return array
	 */
	static function lead_form_stats( $form_id, $days = 30 ) {
		global $wpdb;
		$form_id = absint( $form_id );
		$days = absint( $days );
		$where = 'l.form_id = %d';
		$args = array( $form_id );
		if ( $days ) {
			$where .= ' AND l.created >= %d';
			$args[] = time() - $days * DAY_IN_SECONDS;
		}
		$sql = "SELECT COUNT(*) AS recorded_submissions, SUM(CASE WHEN l.contact_id > 0 THEN 1 ELSE 0 END) AS contact_created, SUM(CASE WHEN c.confirmed > 0 THEN 1 ELSE 0 END) AS contact_confirmed, SUM(CASE WHEN l.conversation_id > 0 THEN 1 ELSE 0 END) AS conversation_opened FROM `{$wpdb->prefix}vws_leads` l LEFT JOIN `{$wpdb->prefix}vws_contacts` c ON c.id = l.contact_id WHERE $where";
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$recorded = absint( $row->recorded_submissions ?? 0 );
		return array(
			'days'                 => $days,
			'recorded_submissions' => $recorded,
			'contact_created'      => absint( $row->contact_created ?? 0 ),
			'contact_confirmed'    => absint( $row->contact_confirmed ?? 0 ),
			'conversation_opened'  => absint( $row->conversation_opened ?? 0 ),
			'contact_created_rate' => $recorded ? round( absint( $row->contact_created ?? 0 ) * 100 / $recorded, 1 ) : 0,
			'confirmed_rate'       => $recorded ? round( absint( $row->contact_confirmed ?? 0 ) * 100 / $recorded, 1 ) : 0,
			'conversation_rate'    => $recorded ? round( absint( $row->conversation_opened ?? 0 ) * 100 / $recorded, 1 ) : 0,
		);
	}

	function adminLeadForms() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'live-support-tickets' ) );
		global $wpdb;
		$forms_table = $this->lead_forms_table();
		$leads_table = $this->leads_table();
		$action = sanitize_key( wp_unslash( $_REQUEST['lead_action'] ?? '' ) );
		if ( 'save' === $action && check_admin_referer( 'vws_lead_form_save' ) ) {
			$id = absint( $_POST['id'] ?? 0 );
			$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
			$selected = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? array_values( array_unique( array_map( 'sanitize_text_field', wp_unslash( $_POST['fields'] ) ) ) ) : array();
			$field_defaults = isset( $_POST['field_defaults'] ) && is_array( $_POST['field_defaults'] ) ? wp_unslash( $_POST['field_defaults'] ) : array();
			$definition = wp_json_encode( array( 'selected' => $selected, 'defaults' => self::lead_form_sanitize_defaults( $selected, $field_defaults, self::getOptions() ) ) );
			if ( ! $title || empty( $selected ) ) add_settings_error( 'vws_lead_forms', 'invalid', __( 'Title and at least one field are required.', 'live-support-tickets' ), 'error' );
			else if ( $id ) $wpdb->update( $forms_table, array( 'title' => $title, 'fields' => $definition, 'status' => isset( $_POST['status'] ) ? 1 : 0, 'updated' => time() ), array( 'id' => $id ), array( '%s', '%s', '%d', '%d' ), array( '%d' ) );
			else { $key = sanitize_key( $title ); if ( ! $key ) $key = 'lead-form'; $key = sanitize_key( substr( $key, 0, 50 ) . '-' . strtolower( wp_generate_password( 6, false, false ) ) ); $wpdb->insert( $forms_table, array( 'title' => $title, 'form_key' => $key, 'fields' => $definition, 'status' => 1, 'created' => time(), 'updated' => time() ), array( '%s', '%s', '%s', '%d', '%d', '%d' ) ); }
		}
		if ( 'delete' === $action && check_admin_referer( 'vws_lead_form_delete' ) ) $wpdb->delete( $forms_table, array( 'id' => absint( $_GET['id'] ?? 0 ) ), array( '%d' ) );
		if ( 'clean' === $action && check_admin_referer( 'vws_lead_form_clean' ) ) { $days = max( 1, absint( $_POST['retention_days'] ?? 730 ) ); update_option( 'vws_lead_forms_retention_days', $days ); $options = self::getOptions(); $options['leadFormsRateLimit'] = max( 0, absint( $_POST['rate_limit'] ?? 3 ) ); update_option( 'VWsupportOptions', $options ); $wpdb->query( $wpdb->prepare( "DELETE FROM `$leads_table` WHERE created < %d", time() - $days * DAY_IN_SECONDS ) ); }
		$editing = 'edit' === $action ? self::lead_form_by_identifier( absint( $_GET['id'] ?? 0 ) ) : null;
		$view = sanitize_key( wp_unslash( $_GET['view'] ?? '' ) );
		echo '<div class="wrap"><h1>' . esc_html__( 'Lead Forms', 'live-support-tickets' ) . '</h1>';
		settings_errors( 'vws_lead_forms' );
		if ( 'submissions' === $view || 'analytics' === $view ) { $this->adminLeadFormReport( absint( $_GET['id'] ?? 0 ), $view ); echo '</div>'; return; }
		$this->adminLeadFormEditor( $editing );
		$forms = $wpdb->get_results( "SELECT * FROM `$forms_table` ORDER BY updated DESC" );
		echo '<h2>' . esc_html__( 'Existing forms', 'live-support-tickets' ) . '</h2><table class="widefat striped"><thead><tr><th>Title</th><th>Embed code</th><th>Submissions</th><th>Blocked</th><th>Actions</th></tr></thead><tbody>';
		foreach ( $forms as $form ) { $embed_data = self::lead_form_embed_data( $form ); $embed = $embed_data['html'] ?? ''; $base = admin_url( 'admin.php?page=vw-support-lead-forms' ); echo '<tr><td>' . esc_html( $form->title ) . ( ! $form->status ? ' (disabled)' : '' ) . '</td><td><code>' . esc_html( $embed ) . '</code></td><td>' . absint( $form->submissions ) . '</td><td>' . absint( $form->spam_submissions ) . '</td><td><a href="' . esc_url( add_query_arg( array( 'lead_action' => 'edit', 'id' => $form->id ), $base ) ) . '">Edit</a> | <a href="' . esc_url( add_query_arg( array( 'view' => 'submissions', 'id' => $form->id ), $base ) ) . '">Submissions</a> | <a href="' . esc_url( add_query_arg( array( 'view' => 'analytics', 'id' => $form->id ), $base ) ) . '">Analytics</a> | <a href="' . esc_url( wp_nonce_url( add_query_arg( array( 'lead_action' => 'delete', 'id' => $form->id ), $base ), 'vws_lead_form_delete' ) ) . '" onclick="return confirm(\'Delete this form? Submissions remain for reporting.\')">Delete</a></td></tr>'; }
		$options = self::getOptions();
		echo '</tbody></table><h2>' . esc_html__( 'Analytics retention and abuse limit', 'live-support-tickets' ) . '</h2><form method="post">' ; wp_nonce_field( 'vws_lead_form_clean' ); echo '<input type="hidden" name="lead_action" value="clean"><p><label>Delete submissions older than <input type="number" min="1" name="retention_days" value="' . absint( get_option( 'vws_lead_forms_retention_days', 730 ) ) . '"> days</label></p><p><label>Maximum recorded submissions per IP in 24 hours <input type="number" min="0" name="rate_limit" value="' . absint( $options['leadFormsRateLimit'] ?? 3 ) . '"> (0 disables the limit)</label></p><button class="button">Save settings and clean analytics</button></form></div>';
	}

	function adminLeadFormEditor( $form = null ) {
		$options = self::getOptions();
		$definition = self::lead_form_definition( $form );
		$selected = $form ? $definition['selected'] : array( 'contact', 'department' );
		$defaults = $definition['defaults'];
		echo '<h2>' . esc_html( $form ? __( 'Edit lead form', 'live-support-tickets' ) : __( 'Create lead form', 'live-support-tickets' ) ) . '</h2><form method="post">' ; wp_nonce_field( 'vws_lead_form_save' ); echo '<input type="hidden" name="lead_action" value="save"><input type="hidden" name="id" value="' . absint( $form->id ?? 0 ) . '"><table class="form-table"><tr><th><label for="vws-lead-title">Title</label></th><td><input id="vws-lead-title" class="regular-text" name="title" required value="' . esc_attr( $form->title ?? '' ) . '"></td></tr><tr><th>Fields</th><td>';
		$available = array_merge( array( 'contact' => __( 'Contact (name and email)', 'live-support-tickets' ), 'department' => __( 'Department', 'live-support-tickets' ) ), array_combine( array_keys( (array) ( $options['fields'] ?? array() ) ), array_keys( (array) ( $options['fields'] ?? array() ) ) ) );
		foreach ( $available as $key => $label ) echo '<label style="display:block;margin:.35em 0"><input class="vws-lead-field-toggle" type="checkbox" name="fields[]" value="' . esc_attr( $key ) . '" data-prefill="vws-lead-prefill-' . esc_attr( sanitize_html_class( $key ) ) . '" ' . checked( in_array( $key, $selected, true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
		echo '</td></tr><tr><th>' . esc_html__( 'Prefill values', 'live-support-tickets' ) . '</th><td><p class="description">' . esc_html__( 'Optional defaults are shown on the embedded lead form. Visitors can change them before continuing to Support CRM.', 'live-support-tickets' ) . '</p>';
		foreach ( $available as $key => $label ) {
			if ( 'contact' === $key ) continue;
			$hidden = in_array( $key, $selected, true ) ? '' : ' style="display:none"';
			echo '<div id="vws-lead-prefill-' . esc_attr( sanitize_html_class( $key ) ) . '" class="vws-lead-prefill"' . ( in_array( $key, $selected, true ) ? '' : ' style="display:none"' ) . '><p><strong>' . esc_html( $label ) . '</strong><br />';
			if ( 'department' === $key ) {
				echo '<select name="field_defaults[department]"><option value="">' . esc_html__( 'No default', 'live-support-tickets' ) . '</option>';
				foreach ( self::departments( 0, 0, 0, $options ) as $department ) echo '<option value="' . absint( $department['value'] ) . '" ' . selected( absint( $defaults['department'] ?? 0 ), absint( $department['value'] ), false ) . '>' . esc_html( $department['text'] ) . '</option>';
				echo '</select>';
			} else {
				$field = (array) ( $options['fields'][ $key ] ?? array() );
				$type = sanitize_key( $field['type'] ?? 'text' );
				$value = self::prepareFieldValueForForm( $key, $defaults[ $key ] ?? '', $options );
				$expanded = self::fields( $key, $options );
				$field_options = $expanded[ $key ]['options'] ?? array();
				if ( 'select' === $type ) {
					echo '<select name="field_defaults[' . esc_attr( $key ) . ']"><option value="">' . esc_html__( 'No default', 'live-support-tickets' ) . '</option>';
					foreach ( $field_options as $option ) echo '<option value="' . esc_attr( $option['value'] ) . '" ' . selected( (string) $value, (string) $option['value'], false ) . '>' . esc_html( $option['text'] ) . '</option>';
					echo '</select>';
				} elseif ( 'multiselect' === $type ) {
					echo '<select multiple name="field_defaults[' . esc_attr( $key ) . '][]">';
					foreach ( $field_options as $option ) echo '<option value="' . esc_attr( $option['value'] ) . '" ' . selected( in_array( $option['value'], (array) $value, true ), true, false ) . '>' . esc_html( $option['text'] ) . '</option>';
					echo '</select>';
				} elseif ( 'toggle' === $type ) {
					echo '<label><input type="checkbox" name="field_defaults[' . esc_attr( $key ) . ']" value="1" ' . checked( ! empty( $value ), true, false ) . '> ' . esc_html__( 'Enabled by default', 'live-support-tickets' ) . '</label>';
				} elseif ( 'textarea' === $type ) {
					echo '<textarea class="large-text" rows="3" name="field_defaults[' . esc_attr( $key ) . ']">' . esc_textarea( is_array( $value ) ? implode( ', ', $value ) : $value ) . '</textarea>';
				} else {
					echo '<input class="regular-text" type="text" name="field_defaults[' . esc_attr( $key ) . ']" value="' . esc_attr( is_array( $value ) ? implode( ', ', $value ) : $value ) . '">';
				}
			}
			echo '</p></div>';
		}
		echo '</td></tr><tr><th>Status</th><td><label><input type="checkbox" name="status" value="1" ' . checked( ! $form || ! empty( $form->status ), true, false ) . '> Active</label></td></tr></table><p><button class="button button-primary">Save lead form</button></p></form><script>document.querySelectorAll(".vws-lead-field-toggle").forEach(function(input){input.addEventListener("change",function(){var prefill=document.getElementById(input.dataset.prefill);if(prefill)prefill.style.display=input.checked?"block":"none";});});</script>';
	}

	function adminLeadFormReport( $form_id, $view ) {
		global $wpdb; $form = self::lead_form_by_identifier( $form_id ); if ( ! $form ) { echo '<p>Form not found.</p>'; return; }
		$table = $this->leads_table(); $page = max( 1, absint( $_GET['paged'] ?? 1 ) ); $per_page = 30; $offset = ( $page - 1 ) * $per_page; $range_sql = '';
		echo '<h2>' . esc_html( $form->title ) . ' — ' . esc_html( ucfirst( $view ) ) . '</h2><p><a href="' . esc_url( admin_url( 'admin.php?page=vw-support-lead-forms' ) ) . '">← Lead Forms</a></p>';
		if ( 'analytics' === $view ) { $days = absint( $_GET['days'] ?? 30 ); if ( ! in_array( $days, array( 30, 60, 90, 365, 0 ), true ) ) $days = 30; $range_sql = $days ? $wpdb->prepare( 'AND created >= %d', time() - $days * DAY_IN_SECONDS ) : ''; $stats = self::lead_form_stats( $form_id, $days ); echo '<p><strong>Conversion funnel:</strong> Recorded <strong>' . absint( $stats['recorded_submissions'] ) . '</strong> → Contact created <strong>' . absint( $stats['contact_created'] ) . '</strong> (' . esc_html( $stats['contact_created_rate'] ) . '%) → Confirmed <strong>' . absint( $stats['contact_confirmed'] ) . '</strong> (' . esc_html( $stats['confirmed_rate'] ) . '%) → Conversation <strong>' . absint( $stats['conversation_opened'] ) . '</strong> (' . esc_html( $stats['conversation_rate'] ) . '%).</p><p><a href="' . esc_url( add_query_arg( 'days', 0 ) ) . '">All</a> · <a href="' . esc_url( add_query_arg( 'days', 30 ) ) . '">30 days</a> · <a href="' . esc_url( add_query_arg( 'days', 60 ) ) . '">60 days</a> · <a href="' . esc_url( add_query_arg( 'days', 90 ) ) . '">90 days</a> · <a href="' . esc_url( add_query_arg( 'days', 365 ) ) . '">365 days</a></p>'; }
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE form_id = %d $range_sql ORDER BY created DESC LIMIT %d OFFSET %d", $form_id, $per_page, $offset ) ); echo '<table class="widefat striped"><thead><tr><th>Time</th><th>Values</th><th>Referral</th><th>Visitor</th><th>Contact / conversation</th></tr></thead><tbody>';
		foreach ( $rows as $row ) echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', $row->created ) ) . '</td><td><code>' . esc_html( $row->fields ) . '</code></td><td>' . esc_html( $row->referral ) . '</td><td>' . esc_html( $row->ip . ' · ' . $row->country . ' · ' . $row->user_agent ) . '</td><td>' . absint( $row->contact_id ) . ' / ' . absint( $row->conversation_id ) . '</td></tr>';
		echo '</tbody></table><p>'; if ( $page > 1 ) echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page - 1 ) ) . '">Previous page</a> '; if ( count( $rows ) === $per_page ) echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page + 1 ) ) . '">Next page</a>'; echo '</p>';
	}
}
