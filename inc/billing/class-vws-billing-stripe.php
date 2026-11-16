<?php
/**
 * Read-only Stripe API adapter with isolated environments.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Billing integration implementation. */
class VWS_Billing_Stripe {

	const VERSION = '2025-06-30.basil';

	const MODES = array( 'sandbox', 'test', 'live' );

	const EVENTS = array( 'invoice.paid', 'invoice.payment_failed', 'invoice.payment_action_required', 'invoice.updated', 'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted', 'charge.refunded', 'charge.dispute.created', 'charge.dispute.closed' );

	/**
	 * Mode.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function mode( $value ) {

		if ( ! is_string( $value ) || ! in_array( $value, self::MODES, true ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Invalid billing mode.', 'live-support-tickets' ) );
		}

		return $value;
	}

	/**
	 * Id.
	 *
	 * @param mixed $value Value.
	 * @param mixed $prefix Prefix.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function id( $value, $prefix = '' ) {

		if ( is_array( $value ) ) {

			$value = $value['id'] ?? '';
		}

		if ( ! is_string( $value ) || ! preg_match( '/\A[a-z]+_[A-Za-z0-9]{1,160}\z/', $value ) || ( $prefix && ! str_starts_with( $value, $prefix . '_' ) ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Invalid Stripe identifier.', 'live-support-tickets' ) );
		}

		return $value;
	}

	/**
	 * Config.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function config( $mode ) {

		self::mode( $mode );

		$all = get_option( 'vws_billing_connections', array() );

		return is_array( $all[ $mode ] ?? null ) ? $all[ $mode ] : array();
	}

	/**
	 * Crypt key.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function crypt_key() {

		return hash( 'sha256', wp_salt( 'auth' ) . '|vws-billing|' . get_current_blog_id(), true );
	}

	/**
	 * Resolve host-managed or encrypted per-site credentials.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function credentials( $mode ) {

		$cfg = self::config( $mode );

		if ( defined( 'VWS_STRIPE_CREDENTIALS' ) ) {

			$secrets = VWS_STRIPE_CREDENTIALS[ get_current_blog_id() ][ $mode ] ?? null;

			if ( is_array( $secrets ) ) {

				return $secrets;
			}
		}

		if ( ! function_exists( 'sodium_crypto_secretbox_open' ) || empty( $cfg['secret'] ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Configure Stripe credentials for this site and mode.', 'live-support-tickets' ) );
		}

		$bytes = base64_decode( $cfg['secret'], true );

		$plain = $bytes && strlen( $bytes ) >= 40 ? sodium_crypto_secretbox_open( substr( $bytes, 24 ), substr( $bytes, 0, 24 ), self::crypt_key() ) : false;

		if ( false === $plain ) {

			throw new VWS_Billing_Error( esc_html__( 'Stripe credentials could not be decrypted. Reconnect this mode.', 'live-support-tickets' ) );
		}

		$data = json_decode( $plain, true );

		if ( ! is_array( $data ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Invalid stored credentials.', 'live-support-tickets' ) );
		}

		return $data;
	}

	/**
	 * Verify a restricted key, pin account identity and invalidate older previews.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $key Key.
	 * @param mixed $webhook Webhook.
	 * @param mixed $allow_changes Allow changes.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function save_config( $mode, $key, $webhook, $allow_changes ) {

		self::mode( $mode );

		if ( ! function_exists( 'sodium_crypto_secretbox' ) && ! defined( 'VWS_STRIPE_CREDENTIALS' ) ) {

			throw new VWS_Billing_Error( esc_html__( 'PHP Sodium is required for credential storage.', 'live-support-tickets' ) );
		}

		if ( defined( 'VWS_STRIPE_CREDENTIALS' ) && isset( VWS_STRIPE_CREDENTIALS[ get_current_blog_id() ][ $mode ] ) ) {

			$host = VWS_STRIPE_CREDENTIALS[ get_current_blog_id() ][ $mode ];

			$key = $host['key'] ?? '';

			$webhook = $host['webhook'] ?? '';
		}

		if ( ! is_string( $key ) || ! is_string( $webhook ) ) {
			throw new VWS_Billing_Error( esc_html__( 'API key and webhook signing secret must be text values.', 'live-support-tickets' ) );
		}

		// These Stripe token formats cannot contain whitespace. Remove copy/paste padding only.
		$key     = trim( $key );
		$webhook = trim( $webhook );

		if ( '' === $key || '' === $webhook ) {

			try {

				$old = self::credentials( $mode );

			} catch ( Throwable $e ) {

					$old = array();
			}

			$key = $key ? $key : ( $old['key'] ?? '' );

			$webhook = $webhook ? $webhook : ( $old['webhook'] ?? '' );

		}

		$prefix = 'live' === $mode ? 'rk_live_' : 'rk_test_';

		if ( str_starts_with( $key, 'pk_' ) ) {
			throw new VWS_Billing_Error( esc_html__( 'The API key field contains a publishable key (pk_). Create a restricted read-only key under Stripe API keys and enter its rk_ value instead.', 'live-support-tickets' ) );
		}

		if ( str_starts_with( $key, 'sk_' ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Unrestricted secret keys (sk_) are not accepted. Create a restricted read-only key under Stripe API keys and enter its rk_ value in the API key field.', 'live-support-tickets' ) );
		}

		if ( ! str_starts_with( $key, $prefix ) || ! preg_match( '/\Ark_(test|live)_[A-Za-z0-9]{8,240}\z/', $key ) ) {
			/* translators: %s: required restricted API key prefix, such as rk_test_. */
			throw new VWS_Billing_Error( esc_html( sprintf( __( 'Enter the full restricted API key beginning with %s for the selected environment. Blank keeps a previously saved key; the first connection requires a key.', 'live-support-tickets' ), $prefix ) ) );
		}

		if ( ! preg_match( '/\Awhsec_[A-Za-z0-9]{8,240}\z/', $webhook ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Enter the webhook signing secret beginning with whsec_. In Stripe Workbench > Webhooks, open this environment’s saved CRM endpoint and reveal its Signing secret. The sk_ secret from API keys is not a webhook signing secret.', 'live-support-tickets' ) );
		}

		$account = self::request_key( $key, '/account' );

		$account_id = self::id( $account['id'] ?? '', 'acct' );

		$cfg = self::config( $mode );

		if ( ! empty( $cfg['account'] ) && $cfg['account'] !== $account_id ) {

			throw new VWS_Billing_Error( esc_html__( 'This mode is bound to another Stripe account. Use a separate site for a different account.', 'live-support-tickets' ) );
		}

		$nonce = random_bytes( 24 );

		$host_managed = defined( 'VWS_STRIPE_CREDENTIALS' ) && isset( VWS_STRIPE_CREDENTIALS[ get_current_blog_id() ][ $mode ] );

		$cfg = array_merge(
			$cfg,
			array(
				'account'       => $account_id,
				'secret'        => $host_managed ? '' : base64_encode(
					$nonce . sodium_crypto_secretbox(
						wp_json_encode(
							array(
								'key'     => $key,
								'webhook' => $webhook,
							)
						),
						$nonce,
						self::crypt_key()
					)
				),
				'allow_changes' => (bool) $allow_changes,
				'epoch'         => wp_generate_uuid4(),
				'connected'     => time(),
			)
		);

		$all = get_option( 'vws_billing_connections', array() );

		$all[ $mode ] = $cfg;

		update_option( 'vws_billing_connections', $all, false );

		return $cfg;
	}

	/**
	 * Compute a site-local provider/account/environment namespace.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function scope( $mode ) {

		$cfg = self::config( $mode );

		if ( empty( $cfg['account'] ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Connect Stripe first.', 'live-support-tickets' ) );
		}

		return hash( 'sha256', 'stripe|' . $mode . '|' . $cfg['account'] );
	}

	/**
	 * Read only fixed Stripe resources over verified HTTPS.
	 *
	 * @param mixed $key Key.
	 * @param mixed $path Path.
	 * @param mixed $query Query.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function request_key( $key, $path, $query = array() ) {

		// Only fixed Stripe API resources, never provider-supplied URLs. No write operations.
		if ( ! preg_match( '#\A/(account|customers|invoices|subscriptions|prices|products|payment_intents|charges|invoice_payments|disputes)(/[a-z]+_[A-Za-z0-9]+)?(/lines)?\z#', $path ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Unsupported Stripe resource.', 'live-support-tickets' ) );
		}

		$url = 'https://api.stripe.com/v1' . $path;

		if ( $query ) {

			$url .= '?' . http_build_query( $query );
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'limit_response_size' => 2097152,
				'headers'             => array(
					'Authorization'  => 'Bearer ' . $key,
					'Stripe-Version' => self::VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Stripe is unavailable. No account changes were made.', 'live-support-tickets' ) );
		}

		$code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code ) {

			throw new VWS_Billing_Error( esc_html__( 'Stripe rejected the request. Check restricted-key permissions and connection health.', 'live-support-tickets' ) );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true, 64 );

		if ( ! is_array( $data ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Stripe returned an invalid response.', 'live-support-tickets' ) );
		}

		return $data;
	}

	/**
	 * Read Stripe data and enforce the selected live/test boundary.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $path Path.
	 * @param mixed $query Query.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function request( $mode, $path, $query = array() ) {

		$secrets = self::credentials( $mode );

		$data = self::request_key( $secrets['key'], $path, $query );

		if ( isset( $data['livemode'] ) && ( 'live' === $mode ) !== $data['livemode'] ) {

			throw new VWS_Billing_Error( esc_html__( 'Stripe mode mismatch.', 'live-support-tickets' ) );
		}

		foreach ( $data['data'] ?? array() as $row ) {

			if ( isset( $row['livemode'] ) && ( 'live' === $mode ) !== $row['livemode'] ) {

				throw new VWS_Billing_Error( esc_html__( 'Stripe mode mismatch.', 'live-support-tickets' ) );
			}
		}

		return $data;
	}

	/**
	 * All.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $path Path.
	 * @param mixed $query Query.
	 * @param mixed $max Max.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function all( $mode, $path, $query = array(), $max = 10 ) {

		$out = array();

		for ( $i = 0; $i < $max; $i++ ) {

			$page = self::request( $mode, $path, array_merge( array( 'limit' => 100 ), $query ) );

			if ( ! isset( $page['data'] ) || ! is_array( $page['data'] ) ) {

				throw new VWS_Billing_Error( esc_html__( 'Stripe list is incomplete.', 'live-support-tickets' ) );
			}

			$out = array_merge( $out, $page['data'] );

			if ( empty( $page['has_more'] ) ) {

				return $out;
			}

			if ( ! $page['data'] ) {

				break;
			}

			$query['starting_after'] = self::id( end( $page['data'] )['id'] );

		}

		throw new VWS_Billing_Error( esc_html__( 'Stripe list exceeds this review limit. Review it in Stripe.', 'live-support-tickets' ) );
	}

	/**
	 * Invoice.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $id Id.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function invoice( $mode, $id ) {

		$id = self::id( $id, 'in' );

		$invoice = self::request( $mode, '/invoices/' . $id );

		$invoice['lines']['data'] = self::all( $mode, '/invoices/' . $id . '/lines' );

		$invoice['lines']['has_more'] = false;

		return $invoice;
	}

	/**
	 * Require current successful, unrefunded provider payments covering the invoice.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $invoice Invoice.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function paid_evidence( $mode, $invoice ) {

		if ( 'paid' !== ( $invoice['status'] ?? '' ) || (int) ( $invoice['amount_paid'] ?? 0 ) <= 0 || ! empty( $invoice['paid_out_of_band'] ) || ! empty( $invoice['post_payment_credit_notes_amount'] ) ) {

			throw new VWS_Billing_Error( esc_html__( 'This invoice requires manual payment evidence review.', 'live-support-tickets' ) );
		}

		$payments = self::all(
			$mode,
			'/invoice_payments',
			array(
				'invoice' => $invoice['id'],
				'status'  => 'paid',
			)
		);

		$total = 0;

		foreach ( $payments as $payment ) {

			$pi = self::id( $payment['payment']['payment_intent'] ?? '', 'pi' );

			$intent = self::request( $mode, '/payment_intents/' . $pi );

			$charge = self::request( $mode, '/charges/' . self::id( $intent['latest_charge'] ?? '', 'ch' ) );

			if ( self::id( $payment['invoice'] ?? '', 'in' ) !== $invoice['id'] || 'paid' !== ( $payment['status'] ?? '' ) || 'payment_intent' !== ( $payment['payment']['type'] ?? '' ) || (int) ( $intent['amount_received'] ?? 0 ) < (int) $payment['amount_paid'] || (int) ( $charge['amount'] ?? 0 ) < (int) $payment['amount_paid'] || ( $charge['currency'] ?? '' ) !== $invoice['currency'] || self::id( $charge['customer'] ?? '', 'cus' ) !== self::id( $invoice['customer'], 'cus' ) || 'succeeded' !== ( $intent['status'] ?? '' ) || empty( $charge['paid'] ) || ! empty( $charge['disputed'] ) || ! empty( $charge['refunded'] ) || ! empty( $charge['amount_refunded'] ) || $payment['currency'] !== $invoice['currency'] || self::id( $intent['customer'] ?? '', 'cus' ) !== self::id( $invoice['customer'], 'cus' ) ) {

				throw new VWS_Billing_Error( esc_html__( 'Payment is pending, refunded, disputed or mismatched. Review it in Stripe.', 'live-support-tickets' ) );
			}

			$total += max( 0, (int) $payment['amount_paid'] );

		}

		if ( $total < (int) $invoice['amount_paid'] ) {

			throw new VWS_Billing_Error( esc_html__( 'Verified Stripe payments do not cover this invoice.', 'live-support-tickets' ) );
		}

		return $total;
	}

	/**
	 * Days late.
	 *
	 * @param mixed $invoice Invoice.
	 * @param mixed $now Now.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function days_late( $invoice, $now = null ) {

		if ( ! in_array( $invoice['status'] ?? '', array( 'open', 'uncollectible' ), true ) || empty( $invoice['amount_remaining'] ) ) {

			return 0;
		}

		$start = (int) ( $invoice['due_date'] ?? 0 );

		if ( ! $start && ! empty( $invoice['attempted'] ) ) {

			$start = (int) ( $invoice['status_transitions']['finalized_at'] ?? 0 );
		}

		return $start ? max( 0, (int) floor( ( ( $now ?? time() ) - $start ) / DAY_IN_SECONDS ) ) : null;
	}

	/**
	 * Line.
	 *
	 * @param mixed $line Line.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function line( $line ) {

		return array(
			'id'           => self::id( $line['id'] ),
			'price'        => self::id( $line['pricing']['price_details']['price'] ?? $line['price']['id'] ?? '', 'price' ),
			'product'      => self::id( $line['pricing']['price_details']['product'] ?? $line['price']['product'] ?? '', 'prod' ),
			'description'  => sanitize_text_field( $line['description'] ?? '' ),
			'quantity'     => (int) ( $line['quantity'] ?? 1 ),
			'amount'       => (int) ( $line['amount'] ?? 0 ),
			'period'       => $line['period'] ?? array(),
			'proration'    => (bool) ( $line['parent']['subscription_item_details']['proration'] ?? $line['proration'] ?? false ),
			'subscription' => $line['parent']['subscription_item_details']['subscription'] ?? $line['subscription'] ?? '',
		);
	}

	/**
	 * Snapshot.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $kind Kind.
	 * @param mixed $data Data.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function snapshot( $mode, $kind, $data ) {

		$fields = array(
			'invoices'         => array( 'id', 'customer', 'customer_email', 'customer_name', 'status', 'created', 'currency', 'amount_paid', 'amount_due', 'amount_remaining', 'due_date', 'attempted', 'attempt_count', 'next_payment_attempt', 'billing_reason', 'status_transitions' ),
			'subscriptions'    => array( 'id', 'customer', 'status', 'created', 'cancel_at_period_end', 'cancel_at', 'ended_at', 'trial_end', 'collection_method', 'pause_collection', 'current_period_end' ),
			'prices'           => array( 'id', 'product', 'active', 'currency', 'unit_amount', 'recurring', 'nickname', 'billing_scheme', 'transform_quantity' ),
			'charges'          => array( 'id', 'customer', 'invoice', 'payment_intent', 'description', 'created', 'currency', 'amount', 'amount_refunded', 'paid', 'refunded', 'disputed', 'status', 'failure_code' ),
			'customers'        => array( 'id', 'name', 'email', 'created', 'deleted' ),
			'products'         => array( 'id', 'name', 'active', 'created' ),
			'invoice_payments' => array( 'id', 'invoice', 'payment', 'created' ),
		);

		if ( ! isset( $fields[ $kind ] ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Unsupported billing snapshot.', 'live-support-tickets' ) );
		}

		$out = array_intersect_key( $data, array_flip( $fields[ $kind ] ) );

		foreach ( array( 'customer', 'invoice', 'payment_intent', 'product' ) as $relation ) {
			if ( ! empty( $out[ $relation ] ) ) {
				$out[ $relation ] = self::id( $out[ $relation ] );
			}
		}

		if ( 'charges' === $kind ) {

			$out['email'] = sanitize_email( $data['billing_details']['email'] ?? $data['receipt_email'] ?? '' );
			$out['name']  = sanitize_text_field( $data['billing_details']['name'] ?? '' );

		}

		if ( 'invoices' === $kind ) {

			$out['lines'] = array();

			foreach ( $data['lines']['data'] ?? array() as $line ) {

				try {

							$out['lines'][] = self::line( $line );

				} catch ( Throwable $e ) {

					$out['unmapped_lines'] = true;
				}
			}

			$out['lines_incomplete'] = ! empty( $data['lines']['has_more'] );

		}

		if ( 'subscriptions' === $kind ) {

			$out['items']            = array();
			$out['items_incomplete'] = ! empty( $data['items']['has_more'] );

			foreach ( $data['items']['data'] ?? array() as $item ) {

				$out['items'][] = array(
					'id'          => $item['id'],
					'price'       => $item['price']['id'] ?? '',
					'product'     => $item['price']['product'] ?? '',
					'end'         => $item['current_period_end'] ?? $data['current_period_end'] ?? 0,
					'quantity'    => $item['quantity'] ?? null,
					'price_terms' => array_intersect_key( $item['price'] ?? array(), array_flip( array( 'id', 'currency', 'unit_amount', 'recurring', 'billing_scheme', 'transform_quantity' ) ) ),
				);
			}
		}

		if ( in_array( $kind, array( 'invoices', 'subscriptions', 'charges' ), true ) ) {
			$out['review'] = VWS_Billing_Review::context( self::scope( $mode ), $kind, $out );
		}
		VWS_Billing_Store::put( 'records', self::scope( $mode ), $kind . ':' . self::id( $data['id'] ), $kind, $out );

		return $out;
	}
}
