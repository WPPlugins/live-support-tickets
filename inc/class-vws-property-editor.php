<?php
/**
 * Structured editor for administrator-managed account properties.
 *
 * @package LiveSupportTickets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Render configured property controls. */
class VWS_Property_Editor {
	/** Default key/type pairs; values are never applied automatically. */
	public static function defaults() {
		return array(
			'account'      => "loginURL|text\nstreamUrl|text\nstreamsUrl|text\nnotifyUrl|text\nrestreamURL|text\nbroadcastPin|text\nplaybackPin|text\nrestrictPublish|text\nsuspended|boolean\nschedule|number\nschedulePath|text\nrecord|number\nrecordUser|text\nrecordPath|text\nrecordClean|number",
			'plan'         => "connections|number\ntotalBitrate|number\nbitrate|number\naudioBitrate|number\nwidth|number\nheight|number\nframeRate|number\nframerate|number\nstreamPlayers|number\nrecord|number\nrestream|number\nrestreamMax|number\nrestreamConcurrent|number\nschedule|number\nscheduleMax|number\nsite-manager-users|number\nsite-manager-rate-x|number\nsite-manager-context-advanced|number\nsite-manager-context-shared-max-chars|number\nsite-manager-attachment-types|json\nsite-manager-attachment-max-mb|number\nsite-manager-attachment-uploads-per-hour-user|number\nsite-manager-attachment-uploads-per-hour-server-user|number\nsite-manager-attachment-uploads-per-hour-account|number",
			'organization' => 'accounts|number',
		);
	}

	/**
	 * Parse administrator-configured definitions.
	 *
	 * @param string $kind Property context.
	 * @param array  $options CRM options.
	 * @return array Property types by key.
	 */
	public static function definitions( $kind, $options ) {
		$defaults = self::defaults();
		$names    = array(
			'account'      => 'accountPropertyFields',
			'plan'         => 'planPropertyFields',
			'organization' => 'organizationPlanPropertyFields',
		);
		if ( ! isset( $defaults[ $kind ] ) ) {
			return array();
		}
		$raw    = $options[ $names[ $kind ] ] ?? $defaults[ $kind ];
		$raw    = is_string( $raw ) ? $raw : '';
		$fields = array();
		foreach ( array_slice( preg_split( '/\R/', $raw ), 0, 200 ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$key   = $parts[0];
			$type  = $parts[1] ?? 'text';
			if ( preg_match( '/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,99}$/D', $key ) && in_array( $type, array( 'text', 'number', 'boolean', 'json' ), true ) && ! in_array( $key, array( 'constructor', 'prototype', '__proto__' ), true ) ) {
				$fields[ $key ] = $type;
			}
		}
		if ( in_array( $kind, array( 'plan', 'organization' ), true ) ) {
			foreach ( array( 'vws_trial_enabled' => 'boolean', 'vws_trial_days' => 'number', 'vws_trial_renew_days' => 'number', 'vws_trial_renew_limit' => 'number', 'vws_inactivity_days' => 'number', 'vws_warning_days' => 'number', 'vws_legacy_inactivity_days' => 'number', 'vws_free_accounts' => 'number', 'vws_domain_required' => 'boolean', 'vws_trial_fallback_plan' => 'number' ) as $key => $type ) {
				if ( ! isset( $fields[ $key ] ) ) { $fields[ $key ] = $type; }
			}
		}
		if ( in_array( $kind, array( 'plan', 'organization' ), true ) && isset( $options['downloadsCatalog'] ) && is_array( $options['downloadsCatalog'] ) ) {
			foreach ( $options['downloadsCatalog'] as $item ) {
				$key = is_array( $item ) && isset( $item['access'] ) && is_string( $item['access'] ) ? $item['access'] : '';
				if ( preg_match( '/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,99}$/D', $key ) && ! in_array( $key, array( 'constructor', 'prototype', '__proto__' ), true ) ) {
					$fields[ $key ] = 'number';
				}
			}
		}
		return $fields;
	}

	/**
	 * Render the editor and preserve the raw field.
	 *
	 * @param string $kind Property context.
	 * @param string $value Existing properties.
	 * @param array  $options CRM options.
	 * @return void
	 */
	public static function render( $kind, $value, $options ) {
		$fields        = self::definitions( $kind, $options );
		$download_keys = array();
		if ( in_array( $kind, array( 'plan', 'organization' ), true ) && ! empty( $options['downloadsCatalog'] ) && is_array( $options['downloadsCatalog'] ) ) {
			foreach ( $options['downloadsCatalog'] as $item ) {
				if ( is_array( $item ) && isset( $item['access'] ) && is_string( $item['access'] ) && isset( $fields[ $item['access'] ] ) ) {
					$download_keys[] = $item['access'];
				}
			}
		}
		wp_enqueue_script( 'vws-property-editor', plugins_url( 'static/js/property-editor.js', dirname( __DIR__ ) . '/live-support-tickets.php' ), array(), VWLS_VERSION, true );
		$config = array(
			'fields'       => $fields,
			'downloadKeys' => $download_keys,
			'downloadHelp' => 'plan' === $kind ? __( 'A positive value includes this download and managed Pro plugin on each account using this plan, without consuming an organization slot. Zero uses the organization allowance, if available.', 'live-support-tickets' ) : __( 'A positive value grants download access and sets the number of organization accounts allowed to run this managed Pro plugin. Accounts covered by their own account plan do not consume these slots. Zero provides no organization allowance.', 'live-support-tickets' ),
			'typeHelp'     => array(
				'text'    => __( 'Text', 'live-support-tickets' ),
				'number'  => __( 'Number', 'live-support-tickets' ),
				'boolean' => __( 'True or false', 'live-support-tickets' ),
				'json'    => __( 'JSON value', 'live-support-tickets' ),
			),
			'invalid'      => __( 'Structured editing requires a JSON object with unique property names. Correct the manual JSON first.', 'live-support-tickets' ),
			'invalidValue' => __( 'Correct the highlighted property value before continuing.', 'live-support-tickets' ),
			'notSet'       => __( 'Not set', 'live-support-tickets' ),
			'yes'          => __( 'True', 'live-support-tickets' ),
			'no'           => __( 'False', 'live-support-tickets' ),
			'removed'      => __( 'Not set', 'live-support-tickets' ),
		);
		echo '<tr><th><label for="vws-properties">' . esc_html__( 'Properties', 'live-support-tickets' ) . '</label></th><td>';
		echo '<div class="vws-property-editor" data-config="' . esc_attr( wp_json_encode( $config ) ) . '">';
		echo '<div class="vws-properties-raw"><textarea id="vws-properties" name="properties" cols="100" rows="4">' . esc_textarea( (string) $value ) . '</textarea></div>';
		echo '<details class="vws-properties-details" hidden><summary>' . esc_html__( 'Edit common properties', 'live-support-tickets' ) . '</summary>';
		echo '<p class="description">' . esc_html__( 'Only changed fields are applied. Clear a field to remove it. Other properties are preserved.', 'live-support-tickets' ) . '</p>';
		echo '<div class="vws-properties-fields"></div></details><div class="vws-properties-review" hidden><strong>' . esc_html__( 'Changes to review before saving', 'live-support-tickets' ) . '</strong><ul></ul></div><p class="vws-properties-status" role="status"></p>';
		echo '<p class="description"><a href="' . esc_url( admin_url( 'admin.php?page=vw-support&tab=accounts#vws-property-settings' ) ) . '">' . esc_html__( 'Configure property fields', 'live-support-tickets' ) . '</a></p></div></td></tr>';
	}
}
