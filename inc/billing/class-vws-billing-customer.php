<?php
/**
 * Signed-in customer billing summaries and account navigation.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Billing reads never establish CRM provisioning or account-change authority. */
class VWS_Billing_Customer {
	/**
	 * Return the independently configured customer-facing environment.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	public static function settings() {
		$stored = get_option( 'vws_billing_customer', array() );
		return array_merge(
			array(
				'enabled' => true,
				'mode'    => 'live',
				'portals' => array(),
				'plans'   => array(),
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	/**
	 * A configured connection is required; browser parameters cannot select its mode.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	public static function active() {
		$s = self::settings();
		if ( empty( $s['enabled'] ) || ! in_array( $s['mode'], VWS_Billing_Stripe::MODES, true ) ) {
			return false;
		}
		$c    = VWS_Billing_Stripe::config( $s['mode'] );
		$host = defined( 'VWS_STRIPE_CREDENTIALS' ) && isset( VWS_STRIPE_CREDENTIALS[ get_current_blog_id() ][ $s['mode'] ] );
		return ! empty( $c['account'] ) && ( ! empty( $c['secret'] ) || $host );
	}

	/**
	 * Resolve only the current WP user's single confirmed email contact.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	public static function contact() {
		if ( ! is_user_logged_in() ) {
			throw new VWS_Billing_Error( esc_html__( 'Sign in to view your billing information.', 'live-support-tickets' ) );
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,uid,name,contact,type,confirmed FROM %i WHERE uid=%d LIMIT 2', $wpdb->prefix . 'vws_contacts', get_current_user_id() ), ARRAY_A );
		if ( 1 !== count( $rows ) || 'email' !== $rows[0]['type'] || empty( $rows[0]['confirmed'] ) || ! is_email( $rows[0]['contact'] ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Billing requires one confirmed email contact linked to your WordPress user. Contact support to review your contact record.', 'live-support-tickets' ) );
		}
		return $rows[0];
	}

	/**
	 * Validate administrator-configured public HTTPS destinations.
	 *
	 * @param mixed $value Value.
	 * @param mixed $portal Portal.
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	private static function https_url( $value, $portal = false ) {
		if ( ! is_string( $value ) || strlen( $value ) > 2000 ) {
			throw new VWS_Billing_Error( esc_html__( 'Enter a valid public HTTPS URL.', 'live-support-tickets' ) );
		}
		$url = esc_url_raw( trim( $value ), array( 'https' ) );
		$p   = wp_parse_url( $url );
		if ( ! $url || ! is_array( $p ) || 'https' !== ( $p['scheme'] ?? '' ) || empty( $p['host'] ) || ! filter_var( $url, FILTER_VALIDATE_URL ) || isset( $p['user'] ) || isset( $p['pass'] ) || ( isset( $p['port'] ) && 443 !== $p['port'] ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Enter a valid public HTTPS URL.', 'live-support-tickets' ) );
		}
		if ( $portal && ( ! preg_match( '#\A/p/login/[A-Za-z0-9_]{8,240}/?\z#', $p['path'] ?? '' ) || isset( $p['query'] ) || isset( $p['fragment'] ) ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Use the public Stripe customer portal login link, not a private customer session URL.', 'live-support-tickets' ) );
		}
		return $url;
	}

	/**
	 * Save global visibility/plan links and the selected mode's public portal login.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $input Input.
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	public static function save_settings( $mode, $input ) {
		VWS_Billing::guard();
		$old                     = self::settings();
		$old['enabled']          = ! empty( $input['customer_enabled'] );
		$old['mode']             = VWS_Billing_Stripe::mode( VWS_Billing::text( $input, 'customer_mode' ) );
		$portal                  = VWS_Billing::text( $input, 'portal_url', 2000 );
		$old['portals'][ $mode ] = '' === $portal ? '' : self::https_url( $portal, true );
		$raw                     = $input['plan_pages'] ?? '';
		if ( ! is_string( $raw ) || strlen( $raw ) > 16000 ) {
			throw new VWS_Billing_Error( esc_html__( 'Plan links are too long.', 'live-support-tickets' ) );
		}
		$plans = array();
		foreach ( preg_split( '/\R/', trim( $raw ) ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue; }
			$parts = explode( '|', $line, 2 );
			if ( 2 !== count( $parts ) || '' === trim( $parts[0] ) || strlen( $parts[0] ) > 160 || count( $plans ) >= 20 ) {
				throw new VWS_Billing_Error( esc_html__( 'Use up to 20 plan links, one per line: Title | HTTPS URL.', 'live-support-tickets' ) );
			}
			$plans[] = array(
				'title' => sanitize_text_field( trim( $parts[0] ) ),
				'url'   => self::https_url( trim( $parts[1] ) ),
			);
		}
		$old['plans'] = $plans;
		update_option( 'vws_billing_customer', $old, false );
		if ( ! empty( VWS_Billing_Stripe::config( $mode )['account'] ) ) {
			VWS_Billing_Store::audit(
				VWS_Billing_Stripe::scope( $mode ),
				'customer_display_saved',
				array(
					'mode'       => $old['mode'],
					'enabled'    => $old['enabled'],
					'plan_links' => count( $plans ),
				)
			);
		}
	}

	/**
	 * Settings are available beside the native connection setup.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	public static function settings_form( $mode ) {
		$s     = self::settings();
		$plans = array();
		foreach ( $s['plans'] as $p ) {
			$plans[] = $p['title'] . ' | ' . $p['url']; }
		echo '<h2>' . esc_html__( 'Customer billing on My Accounts', 'live-support-tickets' ) . '</h2><p>' . esc_html__( 'A confirmed CRM contact linked to the signed-in WordPress user is required. Only the environment selected here appears to customers. CRM changes can remain disabled.', 'live-support-tickets' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'vws_billing_customer_settings' );
		echo '<input type="hidden" name="action" value="vws_billing"><input type="hidden" name="operation" value="customer_settings"><input type="hidden" name="mode" value="' . esc_attr( $mode ) . '">';
		echo '<p><label><input type="checkbox" name="customer_enabled" value="1" ' . checked( ! empty( $s['enabled'] ), true, false ) . '> ' . esc_html__( 'Show Billing when the selected connection is configured', 'live-support-tickets' ) . '</label></p><p><label>' . esc_html__( 'Customer-facing environment', 'live-support-tickets' ) . ' <select name="customer_mode">';
		foreach ( array(
			'live'    => __( 'Live', 'live-support-tickets' ),
			'sandbox' => __( 'Sandbox', 'live-support-tickets' ),
			'test'    => __( 'Test', 'live-support-tickets' ),
		) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $s['mode'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p><p><label>' . esc_html__( 'Public Stripe portal login URL for this environment', 'live-support-tickets' ) . '<br><input type="url" name="portal_url" class="large-text" value="' . esc_attr( $s['portals'][ $mode ] ?? '' ) . '"></label></p><p>' . esc_html__( 'Activate the public login link in Stripe customer portal settings. Stripe verifies the customer email and controls plan changes, cancellation and invoices. A portal-session API key or private session link is not required.', 'live-support-tickets' ) . ' <a href="https://dashboard.stripe.com/settings/billing/portal" target="_blank" rel="noopener noreferrer">Stripe</a></p>';
		echo '<p><label>' . esc_html__( 'Plan pages: Title | HTTPS URL, one per line', 'live-support-tickets' ) . '<br><textarea class="large-text" rows="5" name="plan_pages" placeholder="Turnkey sites | https://example.com/plans/">' . esc_textarea( implode( "\n", $plans ) ) . '</textarea></label></p>';
		echo '<p>' . esc_html__( 'Up to 20 public plan pages can be listed, such as turnkey sites and Promptaur AI. These links do not change CRM access.', 'live-support-tickets' ) . '</p>';
		submit_button( __( 'Save customer billing display', 'live-support-tickets' ) );
		echo '</form>';
	}

	/**
	 * Require provider lists to be complete within the selected bounded review.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $path Path.
	 * @param mixed $query Query.
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	private static function listing( $mode, $path, $query ) {
		$r = VWS_Billing_Stripe::request( $mode, $path, $query );
		if ( ! is_array( $r['data'] ?? null ) || ! empty( $r['has_more'] ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Your billing history needs a larger review. Use the billing portal or contact support.', 'live-support-tickets' ) );
		}
		return $r['data'];
	}

	/**
	 * Retrieve a bounded read-only summary, never accepting browser-selected identity.
	 *
	 * @return mixed
	 * @throws Throwable On provider or storage failure.
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	public static function summary() {
		$contact = self::contact();
		if ( ! self::active() ) {
			throw new VWS_Billing_Error( esc_html__( 'Customer billing is not available.', 'live-support-tickets' ) ); }
		$s      = self::settings();
		$mode   = $s['mode'];
		$cfg    = VWS_Billing_Stripe::config( $mode );
		$key    = 'vws_bill_own_' . hash( 'sha256', wp_json_encode( array( get_current_blog_id(), get_current_user_id(), $contact, $mode, $cfg['account'], $cfg['epoch'] ?? '' ) ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			if ( ! empty( $cached['error'] ) ) {
				throw new VWS_Billing_Error( esc_html__( 'Billing is temporarily unavailable. Use the billing portal or try again later.', 'live-support-tickets' ) ); }
			foreach ( $cached['_customers'] ?? array() as $id ) {
				self::check_link( $mode, $id, $contact['id'] ); }
			return $cached;
		}
		// Keep a slow provider from consuming an unbounded customer-page request.
		$deadline = microtime( true ) + 20;
		$budget   = static function ( $args, $url ) use ( $deadline ) {
			if ( 'api.stripe.com' === wp_parse_url( $url, PHP_URL_HOST ) ) {
				$remaining = (int) floor( $deadline - microtime( true ) );
				if ( $remaining < 1 ) {
					throw new VWS_Billing_Error( esc_html__( 'Billing is temporarily unavailable. Use the billing portal or try again later.', 'live-support-tickets' ) ); }
				$args['timeout'] = min( 5, $remaining );
			}
			return $args;
		};
		add_filter( 'http_request_args', $budget, 10, 2 );
		try {
			$email     = $contact['contact'];
			$customers = self::listing(
				$mode,
				'/customers',
				array(
					'email' => $email,
					'limit' => 4,
				)
			);
			// Stripe's email list filter is case-sensitive. An existing reviewed buyer link
			// can resolve a case-only difference; never infer a different buyer from a name.
			if ( ! $customers ) {
				foreach ( VWS_Billing_Store::rows( 'links', VWS_Billing_Stripe::scope( $mode ), 'confirmed', 1000 ) as $link ) {
					if ( (int) ( $link['data']['contact'] ?? 0 ) !== (int) $contact['id'] ) {
						continue; }
					$customers[] = VWS_Billing_Stripe::request( $mode, '/customers/' . VWS_Billing_Stripe::id( $link['object_key'], 'cus' ) );
					if ( count( $customers ) > 3 ) {
						break; }
				}
			}
			if ( count( $customers ) > 3 ) {
				throw new VWS_Billing_Error( esc_html__( 'Your billing history needs a larger review. Use the billing portal or contact support.', 'live-support-tickets' ) ); }
			$out   = array(
				'_customers'    => array(),
				'subscriptions' => array(),
				'payments'      => array(),
				'updated'       => time(),
				'more'          => false,
			);
			$scope = VWS_Billing_Stripe::scope( $mode );
			foreach ( $customers as $customer ) {
				$id   = VWS_Billing_Stripe::id( $customer['id'] ?? '', 'cus' );
				$link = VWS_Billing_Store::get( 'links', $scope, $id );
				if ( strcasecmp( $customer['email'] ?? '', $email ) || ( $link && (int) $link['data']['contact'] !== (int) $contact['id'] ) ) {
					throw new VWS_Billing_Error( esc_html__( 'Billing association needs a support review.', 'live-support-tickets' ) );
				}
				$out['_customers'][] = $id;
				$subs                = VWS_Billing_Stripe::request(
					$mode,
					'/subscriptions',
					array(
						'customer' => $id,
						'status'   => 'all',
						'limit'    => 20,
					)
				);
				$invoices            = VWS_Billing_Stripe::request(
					$mode,
					'/invoices',
					array(
						'customer' => $id,
						'limit'    => 20,
					)
				);
				$charges             = VWS_Billing_Stripe::request(
					$mode,
					'/charges',
					array(
						'customer' => $id,
						'limit'    => 5,
					)
				);
				foreach ( array( $subs, $invoices, $charges ) as $list ) {
					if ( ! is_array( $list['data'] ?? null ) ) {
						throw new VWS_Billing_Error( esc_html__( 'Billing response could not be read.', 'live-support-tickets' ) ); }
					foreach ( $list['data'] as $object ) {
						if ( VWS_Billing_Stripe::id( $object['customer'] ?? '', 'cus' ) !== $id ) {
							throw new VWS_Billing_Error( esc_html__( 'Billing association needs a support review.', 'live-support-tickets' ) ); }
					}
				}
				$out['more'] = $out['more'] || ! empty( $subs['has_more'] ) || ! empty( $invoices['has_more'] ) || ! empty( $charges['has_more'] );
				foreach ( $subs['data'] as $sub ) {
					$invoice = null;
					foreach ( $invoices['data'] as $i ) {
						if ( ( $i['parent']['subscription_details']['subscription'] ?? $i['subscription'] ?? '' ) === $sub['id'] || ( $sub['latest_invoice'] ?? '' ) === $i['id'] ) {
							$invoice = $i;
							break; }
					}
					$label = '';
					foreach ( $sub['items']['data'] ?? array() as $item ) {
						$label = sanitize_text_field( $item['price']['nickname'] ?? '' );
						if ( $label ) {
							break; }
					}
					if ( ! $label ) {
						$label = sanitize_text_field( $invoice['lines']['data'][0]['description'] ?? '' ); }
					$label      = mb_substr( $label, 0, 180 );
					$period_end = 0;
					foreach ( $sub['items']['data'] ?? array() as $item ) {
						$period_end = max( $period_end, (int) ( $item['current_period_end'] ?? 0 ) ); }
					$out['subscriptions'][] = array(
						'label'                => $label,
						'status'               => $sub['status'] ?? '',
						'cancel_at'            => (int) ( $sub['cancel_at'] ?? 0 ),
						'cancel_at_period_end' => ! empty( $sub['cancel_at_period_end'] ),
						'period_end'           => $period_end,
						'invoice_status'       => $invoice['status'] ?? '',
						'paid_at'              => (int) ( $invoice['status_transitions']['paid_at'] ?? 0 ),
						'due'                  => (int) ( $invoice['due_date'] ?? 0 ),
						'retry'                => (int) ( $invoice['next_payment_attempt'] ?? 0 ),
					);
				}
				foreach ( $charges['data'] as $ch ) {
					$out['payments'][] = array(
						'status'   => ! empty( $ch['disputed'] ) ? 'disputed' : ( ! empty( $ch['amount_refunded'] ) ? 'refunded' : ( $ch['status'] ?? '' ) ),
						'time'     => (int) ( $ch['created'] ?? 0 ),
						'amount'   => (int) ( $ch['amount'] ?? 0 ),
						'currency' => sanitize_key( $ch['currency'] ?? '' ),
					);
				}
			}
			usort( $out['payments'], static fn( $a, $b ) => $b['time'] <=> $a['time'] );
			$out['payments'] = array_slice( $out['payments'], 0, 10 );
			foreach ( $out['_customers'] as $id ) {
				self::check_link( $mode, $id, $contact['id'] ); }
			set_transient( $key, $out, 300 );
			return $out;
		} catch ( Throwable $e ) {
			set_transient( $key, array( 'error' => true ), 30 );
			throw $e;
		} finally {
			remove_filter( 'http_request_args', $budget, 10 );
		}
	}

	/**
	 * Recheck local buyer ownership even when returning a short-lived cached summary.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $customer Customer.
	 * @param mixed $contact Contact.
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	private static function check_link( $mode, $customer, $contact ) {
		$link = VWS_Billing_Store::get( 'links', VWS_Billing_Stripe::scope( $mode ), $customer );
		if ( $link && (int) $link['data']['contact'] !== (int) $contact ) {
			throw new VWS_Billing_Error( esc_html__( 'Billing association needs a support review.', 'live-support-tickets' ) );
		}
	}

	/**
	 * Prevent account/billing pages from entering shared page caches before output.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	public static function privacy_headers() {
		global $post;
		if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'videowhisper_support_accounts' ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); }
			nocache_headers();
		}
	}

	/**
	 * Localized provider status labels, never used as authorization keys.
	 *
	 * @param mixed $status Status.
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	private static function status( $status ) {
		$labels = array(
			'active'             => __( 'Active', 'live-support-tickets' ),
			'trialing'           => __( 'Trial', 'live-support-tickets' ),
			'past_due'           => __( 'Payment overdue', 'live-support-tickets' ),
			'unpaid'             => __( 'Unpaid', 'live-support-tickets' ),
			'canceled'           => __( 'Canceled', 'live-support-tickets' ),
			'incomplete'         => __( 'Payment incomplete', 'live-support-tickets' ),
			'incomplete_expired' => __( 'Initial payment expired', 'live-support-tickets' ),
			'paused'             => __( 'Paused', 'live-support-tickets' ),
			'paid'               => __( 'Paid', 'live-support-tickets' ),
			'open'               => __( 'Payment due', 'live-support-tickets' ),
			'draft'              => __( 'Draft', 'live-support-tickets' ),
			'void'               => __( 'Voided', 'live-support-tickets' ),
			'uncollectible'      => __( 'Uncollectible', 'live-support-tickets' ),
			'succeeded'          => __( 'Charged', 'live-support-tickets' ),
			'failed'             => __( 'Failed', 'live-support-tickets' ),
			'pending'            => __( 'Pending', 'live-support-tickets' ),
			'refunded'           => __( 'Refunded or partially refunded', 'live-support-tickets' ),
			'disputed'           => __( 'Disputed', 'live-support-tickets' ),
		);
		return $labels[ $status ] ?? __( 'Status unavailable', 'live-support-tickets' );
	}

	/**
	 * Format common merchant currencies without guessing unfamiliar currency exponents.
	 *
	 * @param mixed $amount Amount in minor units.
	 * @param mixed $currency Currency code.
	 * @return string
	 */
	public static function amount( $amount, $currency ) {
		if ( ( ! is_int( $amount ) && ( ! is_string( $amount ) || ! preg_match( '/\A-?[0-9]{1,12}\z/', $amount ) ) ) || ! is_string( $currency ) || ! preg_match( '/\A[a-z]{3}\z/i', $currency ) ) {
			return __( 'Amount unavailable', 'live-support-tickets' );
		}
		$amount = (int) $amount;
		if ( abs( $amount ) > 999999999999 ) {
			return __( 'Amount unavailable', 'live-support-tickets' );
		}
		$currency = strtolower( $currency );
		if ( in_array( $currency, array( 'usd', 'eur', 'gbp', 'cad', 'aud', 'nzd', 'ron', 'chf', 'pln', 'sek', 'nok', 'dkk', 'brl' ), true ) ) {
			return number_format_i18n( $amount / 100, 2 ) . ' ' . strtoupper( $currency );
		}
		if ( in_array( $currency, array( 'jpy', 'krw' ), true ) ) {
			return number_format_i18n( $amount, 0 ) . ' ' . strtoupper( $currency ); }
		/* translators: 1: amount in the provider's minor units, 2: currency code. */
		return sprintf( __( '%1$d minor units (%2$s)', 'live-support-tickets' ), $amount, strtoupper( $currency ) );
	}

	/**
	 * Render only public destinations and minimal account-owner summaries.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	public static function render() {
		$s    = self::settings();
		$mode = $s['mode'];
		$html = '<h3>' . esc_html__( 'Billing', 'live-support-tickets' ) . '</h3>';
		if ( 'live' !== $mode ) {
			$html .= '<p class="ui warning message">' . esc_html__( 'This is a test billing environment. Live subscriptions are not shown here.', 'live-support-tickets' ) . '</p>'; }
		$portal = $s['portals'][ $mode ] ?? '';
		try {
			$portal = $portal ? self::https_url( $portal, true ) : '';
		} catch ( Throwable $e ) {
			$portal = ''; }
		if ( $portal ) {
			$html .= '<p><a class="ui primary button" rel="noopener noreferrer" target="_blank" href="' . esc_url( $portal ) . '">' . esc_html__( 'Manage subscriptions and invoices', 'live-support-tickets' ) . '</a></p>'; }
		if ( ! empty( $s['plans'] ) ) {
			$html .= '<h4>' . esc_html__( 'Plans and services', 'live-support-tickets' ) . '</h4><ul>';
			foreach ( array_slice( $s['plans'], 0, 20 ) as $p ) {
				try {
					$url = self::https_url( $p['url'] ?? '' );
				} catch ( Throwable $e ) {
					continue; }
				$html .= '<li><a rel="noopener noreferrer" target="_blank" href="' . esc_url( $url ) . '">' . esc_html( $p['title'] ?? '' ) . '</a></li>';
			}
			$html .= '</ul>';
		}
		try {
			$summary = self::summary();
			$html   .= '<p>' . esc_html__( 'This read-only summary may be cached for up to five minutes. Subscription changes and invoices are managed on the billing site.', 'live-support-tickets' ) . '</p>';
			$html   .= '<h4>' . esc_html__( 'Subscriptions', 'live-support-tickets' ) . '</h4>';
			if ( ! $summary['subscriptions'] ) {
				$html .= '<p>' . esc_html__( 'No subscriptions were found for your confirmed contact email in this environment.', 'live-support-tickets' ) . '</p>'; } else {
				$html .= '<div class="vws-billing-scroll"><table class="ui small striped table"><thead><tr><th>' . esc_html__( 'Subscription status', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Latest invoice', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Dates', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
				foreach ( $summary['subscriptions'] as $sub ) {
					$html .= '<tr><td><strong>' . esc_html( $sub['label'] ? $sub['label'] : __( 'Subscription', 'live-support-tickets' ) ) . '</strong><br>' . esc_html( self::status( $sub['status'] ) );
					if ( $sub['cancel_at_period_end'] ) {
						$html .= '<br>' . esc_html__( 'Cancellation scheduled', 'live-support-tickets' ); }
					$html .= '</td><td>' . esc_html( $sub['invoice_status'] ? self::status( $sub['invoice_status'] ) : __( 'Not available in this summary', 'live-support-tickets' ) ) . '</td><td>';
					foreach ( array(
						'paid_at'    => __( 'Last paid', 'live-support-tickets' ),
						'due'        => __( 'Due', 'live-support-tickets' ),
						'retry'      => __( 'Next attempt', 'live-support-tickets' ),
						'period_end' => __( 'Current period ends', 'live-support-tickets' ),
						'cancel_at'  => __( 'Cancellation date', 'live-support-tickets' ),
					) as $key => $label ) {
						if ( $sub[ $key ] ) {
							$html .= esc_html( $label ) . ': ' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $sub[ $key ] ) ) . '<br>'; }
					}
					$html .= '</td></tr>';
				}
				$html .= '</tbody></table></div>';
				}
				$html .= '<h4>' . esc_html__( 'Recent payments', 'live-support-tickets' ) . '</h4><ul>';
				foreach ( $summary['payments'] as $pay ) {
					$html .= '<li>' . esc_html( self::status( $pay['status'] ) . ' · ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $pay['time'] ) . ' · ' . self::amount( $pay['amount'], $pay['currency'] ) ) . '</li>'; }
				if ( ! $summary['payments'] ) {
					$html .= '<li>' . esc_html__( 'No recent payments are available in this summary.', 'live-support-tickets' ) . '</li>'; }
				$html .= '</ul>';
				if ( $summary['more'] ) {
					$html .= '<p>' . esc_html__( 'Additional billing history is available in the customer portal.', 'live-support-tickets' ) . '</p>'; }
		} catch ( Throwable $e ) {
			$html .= '<div class="ui warning message">' . esc_html( $e instanceof VWS_Billing_Error ? $e->getMessage() : __( 'Billing is temporarily unavailable. Use the billing portal or contact support.', 'live-support-tickets' ) ) . '</div>';
		}
		return $html;
	}

	/**
	 * Render one active panel; non-selected sections do not execute their handlers.
	 *
	 * @param mixed $atts Atts.
	 * @return mixed
	 * @throws VWS_Billing_Error When identity, configuration or provider validation fails.
	 */
	public static function accounts( $atts ) {
		if ( ! is_user_logged_in() ) {
			try { $trial_portal = VWS_Lifecycle_Portal::render(); } catch ( VWS_Lifecycle_Error $e ) { $trial_portal = '<p>' . esc_html( $e->getMessage() ) . '</p>'; }
			return $trial_portal . VWliveSupport::videowhisper_support_accounts_content( $atts ); }
		nocache_headers();
		VWliveSupport::enqueueUI(
			array(
				'css' => VWliveSupport::getFomanticComponents( 'accounts_css' ),
				'js'  => array(),
			)
		);
		wp_enqueue_style( 'vws-customer-accounts', plugins_url( 'static/css/customer-accounts.css', dirname( __DIR__, 2 ) . '/live-support-tickets.php' ), array(), VWLS_VERSION );
		$tab  = isset( $_GET['vws_account_tab'] ) && is_string( $_GET['vws_account_tab'] ) ? sanitize_key( wp_unslash( $_GET['vws_account_tab'] ) ) : 'accounts';
		$tabs = array(
			'accounts'     => __( 'Accounts', 'live-support-tickets' ),
			'organization' => __( 'Organization', 'live-support-tickets' ),
			'installs'     => __( 'Installs', 'live-support-tickets' ),
		);
		if ( self::active() ) {
			$tabs['billing'] = __( 'Billing', 'live-support-tickets' ); }
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'accounts'; }
		$base = remove_query_arg( array( 'vws_account_tab', 'statistics', 'nonce', 'schedule', 'watch', 'edit', 'streams', 'restream', 'test', 'editAccount', 'editOrg', 'orgNonce', 'accounts_page', 'account_search', 'restreams', 'testStream', 'configureApps', 'status', 'resetPin', 'vws_trial_account', 'trial_page', 'pro_saved' ) );
		$html = '<div class="vws-customer-accounts"><nav class="ui top attached tabular menu vws-accounts-tabs" aria-label="' . esc_attr__( 'Account sections', 'live-support-tickets' ) . '">';
		foreach ( $tabs as $key => $label ) {
			$html .= '<a class="item' . ( $key === $tab ? ' active' : '' ) . '" ' . ( $key === $tab ? 'aria-current="page" ' : '' ) . 'href="' . esc_url( add_query_arg( 'vws_account_tab', $key, $base ) ) . '">' . esc_html( $label ) . '</a>'; }
		$html .= '</nav><section class="ui bottom attached segment vws-accounts-panel">';
		if ( 'billing' === $tab ) {
			$html .= self::render(); } elseif ( 'organization' === $tab ) {
			$html .= VWS_Lifecycle_Customer::organization();
			$html .= VWliveSupport::videowhisper_support_organization( array() ); } elseif ( 'installs' === $tab ) {
			$html .= VWS_Accounts_Portal::installs(); } else {
			$html .= VWS_Accounts_Portal::accounts( $atts ); }
			return $html . '</section></div>';
	}
}
