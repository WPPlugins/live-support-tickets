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
			'plan'         => "connections|number\ntotalBitrate|number\nbitrate|number\naudioBitrate|number\nwidth|number\nheight|number\nframeRate|number\nstreamPlayers|number\nrecord|number\nrestream|number\nrestreamMax|number\nrestreamConcurrent|number\nschedule|number\nscheduleMax|number",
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
			foreach ( array(
				'vws_trial_enabled'          => 'boolean',
				'vws_trial_days'             => 'number',
				'vws_trial_renew_days'       => 'number',
				'vws_trial_renew_limit'      => 'number',
				'vws_inactivity_days'        => 'number',
				'vws_warning_days'           => 'number',
				'vws_legacy_inactivity_days' => 'number',
				'vws_free_accounts'          => 'number',
				'vws_domain_required'        => 'boolean',
			) as $key => $type ) {
				if ( ! isset( $fields[ $key ] ) ) {
					$fields[ $key ] = $type; }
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
		if ( 'organization' === $kind ) {
			$fields['accountPlan'] = 'number';
		}
		if ( 'plan' === $kind ) {
			$fields['vws_plan_type'] = 'text';
			$fields['vws_trial_end'] = 'text';
			$fields['vws_trial_fallback_plan'] = 'number';
		}
		if ( isset( $fields['framerate'] ) ) {
			$fields['frameRate'] = $fields['frameRate'] ?? $fields['framerate'];
			unset( $fields['framerate'] );
		}
		return $fields;
	}

	/**
	 * Group suggested plan fields without changing their stored values or types.
	 *
	 * @param string $kind Property context.
	 * @param array  $fields Configured property definitions.
	 * @param array  $download_keys Catalog Access keys.
	 * @return array
	 */
	public static function groups( $kind, $fields, $download_keys ) {
		if ( ! in_array( $kind, array( 'plan', 'organization' ), true ) ) {
			return array();
		}
		$groups    = array(
			'trial'        => array(
				'label' => __( 'Trial', 'live-support-tickets' ),
				'help'  => __( 'Optional trial, renewal, inactivity and free-account policy. Opening this section does not enable restrictions or change a plan.', 'live-support-tickets' ),
				'keys'  => array(),
			),
			'downloads'    => array(
				'label' => __( 'Downloads', 'live-support-tickets' ),
				'help'  => 'plan' === $kind ? __( 'Select items included on each account using this plan, without consuming organization slots. Unchecked items can still use an available organization slot. Existing values are preserved until you change a checkbox.', 'live-support-tickets' ) : __( 'Set the number of organization accounts allowed to use each item. Accounts covered by their own account plan do not consume these slots. Zero provides no organization allowance.', 'live-support-tickets' ),
				'keys'  => array(),
			),
			'streaming'    => array(
				'label' => __( 'Streaming Server', 'live-support-tickets' ),
				'help'  => __( 'Streaming capabilities for accounts using this plan.', 'live-support-tickets' ),
				'keys'  => array(),
			),
			'site_manager' => array(
				'label' => __( 'Site Manager Server', 'live-support-tickets' ),
				'help'  => __( 'Relay users, request rates, context and attachment capabilities. Server policy and reviewed site permissions still apply.', 'live-support-tickets' ),
				'keys'  => array(),
			),
			'other'        => array(
				'label' => 'organization' === $kind ? __( 'Accounts', 'live-support-tickets' ) : __( 'Other properties', 'live-support-tickets' ),
				'help'  => 'organization' === $kind ? __( 'Choose the plan for new accounts owned by contacts in this organization and set the shared account allowance.', 'live-support-tickets' ) : __( 'Additional configured fields, including organization account limits. Unlisted properties remain available in the manual JSON editor.', 'live-support-tickets' ),
				'keys'  => array(),
			),
		);
		$trial     = array( 'vws_plan_type', 'vws_trial_end', 'vws_trial_enabled', 'vws_trial_days', 'vws_trial_renew_days', 'vws_trial_renew_limit', 'vws_inactivity_days', 'vws_warning_days', 'vws_legacy_inactivity_days', 'vws_free_accounts', 'vws_domain_required', 'vws_trial_fallback_plan' );
		$streaming = array( 'connections', 'totalBitrate', 'bitrate', 'audioBitrate', 'width', 'height', 'frameRate', 'streamPlayers', 'record', 'restream', 'restreamMax', 'restreamConcurrent', 'schedule', 'scheduleMax' );
		foreach ( $fields as $key => $type ) {
			if ( 'organization' === $kind && in_array( $key, array( 'accounts', 'accountPlan' ), true ) ) {
				$group = 'other';
			} elseif ( in_array( $key, $download_keys, true ) ) {
				$group = 'downloads';
			} elseif ( in_array( $key, $trial, true ) ) {
				$group = 'trial';
			} elseif ( 0 === strpos( $key, 'site-manager-' ) || 0 === strpos( $key, 'site_manager_' ) ) {
				$group = 'site_manager';
			} elseif ( 'plan' === $kind && in_array( $key, $streaming, true ) ) {
				$group = 'streaming';
			} else {
				$group = 'other';
			}
			$groups[ $group ]['keys'][] = $key;
		}
		return array_filter( $groups, static fn( $group ) => ! empty( $group['keys'] ) );
	}

	/** Match fields to the configured download catalog. */
	public static function download_names( $kind, $fields, $options ) {
		$names = array();
		if ( in_array( $kind, array( 'plan', 'organization' ), true ) && is_array( $options['downloadsCatalog'] ?? null ) ) {
			foreach ( $options['downloadsCatalog'] as $item ) {
				$key = is_array( $item ) ? ( $item['access'] ?? null ) : null;
				if ( is_string( $key ) && isset( $fields[ $key ] ) && ! ( 'organization' === $kind && in_array( $key, array( 'accounts', 'accountPlan' ), true ) ) ) {
					$names[ $key ] = is_string( $item['name'] ?? null ) ? $item['name'] : $key;
				}
			}
		}
		return $names;
	}

	/**
	 * Render a single record or a patch for selected plans.
	 *
	 * @param string $kind Property context.
	 * @param string $value Existing properties.
	 * @param array  $options CRM options.
	 * @param array  $account_plans Native registration plan labels keyed by ID.
	 * @param bool   $bulk Whether fields start unset and represent a patch.
	 * @return void
	 */
	public static function render( $kind, $value, $options, array $account_plans = array(), $bulk = false ) {
		$fields         = self::definitions( $kind, $options );
		$download_names = self::download_names( $kind, $fields, $options );
		$download_keys  = array_keys( $download_names );
		// Separate the final editor assets from caches of the private review candidate.
		$asset_version = VWLS_VERSION . '-properties-5';
		wp_enqueue_script( 'vws-property-editor', plugins_url( 'static/js/property-editor.js', dirname( __DIR__ ) . '/live-support-tickets.php' ), array(), $asset_version, true );
		wp_enqueue_style( 'vws-property-editor', plugins_url( 'static/css/property-editor.css', dirname( __DIR__ ) . '/live-support-tickets.php' ), array(), $asset_version );
		$config = array(
			'bulk'               => $bulk,
			'keep'               => __( 'Leave unchanged', 'live-support-tickets' ),
			'enabled'            => __( 'Enabled', 'live-support-tickets' ),
			'disabled'           => __( 'Disabled', 'live-support-tickets' ),
			'fields'             => $fields,
			'groups'             => self::groups( $kind, $fields, $download_keys ),
			'downloadKeys'       => $download_keys,
			'downloadNames'      => $download_names,
			'downloadCheckboxes' => 'plan' === $kind,
			'fieldChoices'       => 'plan' === $kind ? array(
				'vws_plan_type' => array( 'free' => __( 'Free', 'live-support-tickets' ), 'paid' => __( 'Paid', 'live-support-tickets' ) ),
				'vws_trial_end' => array( 'suspend' => __( 'Suspend the account', 'live-support-tickets' ), 'free_plan' => __( 'Return to a free plan', 'live-support-tickets' ) ),
			) : ( 'organization' === $kind ? array( 'accountPlan' => (object) $account_plans ) : array() ),
			'fieldLabels'        => array(
				'accountPlan' => __( 'New account plan', 'live-support-tickets' ),
				'vws_plan_type' => __( 'Plan type', 'live-support-tickets' ),
				'vws_trial_end' => __( 'At the end of the trial', 'live-support-tickets' ),
				'vws_trial_fallback_plan' => __( 'Free fallback plan ID', 'live-support-tickets' ),
			),
			'fieldHelp'          => array(
				'accountPlan' => __( 'Leave unset to use the site registration plan. A persistent plan has no trial deadline. Trial plans require reviewed trial enrollment in Accounts → Trial lifecycle. Existing accounts can be converted when changing an organization’s plan.', 'live-support-tickets' ),
				'frameRate'                             => __( 'Maximum frames per second. Legacy framerate is read for compatibility; conflicting positive limits use the lower value. Opening the editor preserves the original JSON. Changing this field writes frameRate and removes its legacy alias. Update the streaming server before migrating saved properties.', 'live-support-tickets' ),
				'accounts'                              => __( 'Shared organization pool for active free and trial accounts across all contacts. Suspended and non-trial premium accounts do not consume slots. Pro-plugin allowances are separate.', 'live-support-tickets' ),
				'vws_free_accounts'                     => 'organization' === $kind ? __( 'Optional per-contact ceiling, from zero to 100, within the shared organization pool. It cannot increase the organization total.', 'live-support-tickets' ) : __( 'Per-contact trial-policy default when no organization project allowance is configured. Shared organization capacity and explicit per-contact overrides still apply.', 'live-support-tickets' ),
				'vws_trial_enabled'                     => 'organization' === $kind ? __( 'Optional agency trial: enrolled organizations return to the configured Default organization plan after expiry. Their account plans remain independent.', 'live-support-tickets' ) : __( 'Enroll accounts in a timed trial when enforcement is enabled. Free trial accounts count toward project capacity.', 'live-support-tickets' ),
				'vws_trial_renew_days'                  => __( 'Set to zero to disable renewals for this plan.', 'live-support-tickets' ),
				'vws_trial_fallback_plan'               => __( 'For regular account trials, leave blank to use the free registration plan. A connection bonus returns to the original free plan and resumes its remaining trial time.', 'live-support-tickets' ),
				'site-manager-context-shared-max-chars' => __( 'Character allowance for the Promptaur user’s private cross-site text summary stored on the relay server. Uses the highest effective allowance among accessible accounts with advanced context enabled, with a 12,000-character minimum and 50,000-character maximum. Account overrides can change the effective value. This is not a workspace document or total-storage limit.', 'live-support-tickets' ),
				'site-manager-context-advanced'         => __( 'Makes advanced context eligible for accounts on this plan. It does not grant tool permissions. The shared-text allowance only considers eligible accessible accounts.', 'live-support-tickets' ),
			),
			'downloadHelp'       => 'plan' === $kind ? __( 'A positive value includes this download and managed Pro plugin on each account using this plan, without consuming an organization slot. Zero uses the organization allowance, if available.', 'live-support-tickets' ) : __( 'A positive value grants download access and sets the number of organization accounts allowed to run this managed Pro plugin. Accounts covered by their own account plan do not consume these slots. Zero provides no organization allowance.', 'live-support-tickets' ),
			'typeHelp'           => array(
				'text'    => __( 'Text', 'live-support-tickets' ),
				'number'  => __( 'Number', 'live-support-tickets' ),
				'boolean' => __( 'True or false', 'live-support-tickets' ),
				'json'    => __( 'JSON value', 'live-support-tickets' ),
			),
			'invalid'            => __( 'Structured editing requires a JSON object with unique property names. Correct the manual JSON first.', 'live-support-tickets' ),
			'invalidValue'       => __( 'Correct the highlighted property value before continuing.', 'live-support-tickets' ),
			'notSet'             => __( 'Not set', 'live-support-tickets' ),
			'yes'                => __( 'True', 'live-support-tickets' ),
			'no'                 => __( 'False', 'live-support-tickets' ),
			'removed'            => __( 'Not set', 'live-support-tickets' ),
		);
		echo '<tr><th><label for="vws-properties">' . esc_html__( 'Properties', 'live-support-tickets' ) . '</label></th><td>';
		echo '<div class="vws-property-editor" data-config="' . esc_attr( wp_json_encode( $config ) ) . '">';
		echo '<div class="vws-properties-raw"' . ( $bulk ? ' hidden' : '' ) . '><textarea id="vws-properties" name="properties" cols="100" rows="4">' . esc_textarea( (string) $value ) . '</textarea></div>';
		echo '<details class="vws-properties-details" hidden' . ( $bulk ? ' open' : '' ) . '><summary>' . esc_html__( 'Edit common properties', 'live-support-tickets' ) . '</summary>';
		echo '<p class="description">' . ( $bulk ? esc_html__( 'Enter a value to change it on every selected plan. Select Leave unchanged again to discard that field’s edit.', 'live-support-tickets' ) : esc_html__( 'Only changed fields are applied. Clear a field to remove it. Other properties are preserved.', 'live-support-tickets' ) ) . '</p>';
		echo '<div class="vws-properties-fields"></div></details><div class="vws-properties-review" hidden><strong>' . esc_html__( 'Changes to review before saving', 'live-support-tickets' ) . '</strong><ul></ul></div><p class="vws-properties-status" role="status"></p>';
		echo '<p class="description"><a href="' . esc_url( admin_url( 'admin.php?page=vw-support&tab=accounts#vws-property-settings' ) ) . '">' . esc_html__( 'Configure property fields', 'live-support-tickets' ) . '</a></p></div></td></tr>';
	}
}
