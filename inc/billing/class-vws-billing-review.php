<?php
/**
 * Private administrator billing context, search and bounded review lists.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Cached provider descriptions are review information, never access grants. */
class VWS_Billing_Review {
	/**
	 * Fixed criteria for a dated, positive paid invoice; this is a review label, not payment authorization.
	 *
	 * @return string
	 */
	private static function paid_invoice_conditions() {
		return "paid.state='invoices' AND JSON_UNQUOTE(JSON_EXTRACT(paid.payload,'$.status'))='paid' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(paid.payload,'$.amount_paid')) AS SIGNED)>0 AND JSON_UNQUOTE(JSON_EXTRACT(paid.payload,'$.status_transitions.paid_at')) REGEXP '^[0-9]{1,12}$' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(paid.payload,'$.status_transitions.paid_at')) AS UNSIGNED)>0";
	}

	/**
	 * Read a minimal cached object in the current provider namespace.
	 *
	 * @param mixed $scope Scope.
	 * @param mixed $kind Kind.
	 * @param mixed $id Id.
	 * @return mixed
	 * @throws VWS_Billing_Error When a provider identifier or review operation is invalid.
	 */
	private static function cached( $scope, $kind, $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/\A[a-z]+_[A-Za-z0-9]{1,160}\z/', $id ) ) {
			return array();
		}
		$row = VWS_Billing_Store::get( 'records', $scope, $kind . ':' . $id );
		return $row['data'] ?? array();
	}

	/**
	 * Build review labels only from explicitly related, same-scope cached objects.
	 *
	 * @param mixed $scope Scope.
	 * @param mixed $kind Kind.
	 * @param mixed $data Data.
	 * @return mixed
	 * @throws VWS_Billing_Error When a provider identifier or review operation is invalid.
	 */
	public static function context( $scope, $kind, $data ) {
		$customer = self::cached( $scope, 'customers', $data['customer'] ?? '' );
		$email    = $data['customer_email'] ?? $data['email'] ?? '';
		$name     = $data['customer_name'] ?? $data['name'] ?? '';
		$out      = array(
			'name'     => sanitize_text_field( $name ? $name : ( $customer['name'] ?? '' ) ),
			'email'    => sanitize_email( $email ? $email : ( $customer['email'] ?? '' ) ),
			'items'    => array(),
			'invoices' => array(),
		);
		$lines    = 'subscriptions' === $kind ? ( $data['items'] ?? array() ) : ( $data['lines'] ?? array() );
		if ( 'charges' === $kind ) {
			$invoice_ids = array();
			if ( ! empty( $data['invoice'] ) ) {
				$invoice_ids[] = $data['invoice'];
			}
			if ( ! empty( $data['payment_intent'] ) && is_string( $data['payment_intent'] ) ) {
				global $wpdb;
				$payments                    = $wpdb->get_col( $wpdb->prepare( "SELECT payload FROM %i WHERE scope=%s AND state='invoice_payments' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.payment.payment_intent'))=%s ORDER BY id DESC LIMIT 21", VWS_Billing_Store::table( 'records' ), $scope, $data['payment_intent'] ) );
				$out['relations_incomplete'] = count( $payments ) > 20;
				foreach ( array_slice( $payments, 0, 20 ) as $payment ) {
					$payment = json_decode( $payment, true );
					if ( ! empty( $payment['invoice'] ) ) {
						$invoice_ids[] = $payment['invoice'];
					}
				}
			}
			foreach ( array_unique( $invoice_ids ) as $invoice_id ) {
				$invoice = self::cached( $scope, 'invoices', $invoice_id );
				// Never infer a purchase from a different customer's latest invoice.
				if ( ! $invoice || empty( $data['customer'] ) || ( $invoice['customer'] ?? '' ) !== $data['customer'] ) {
					continue;
				}
				$out['invoices'][]       = $invoice_id;
				$out['items_incomplete'] = ! empty( $out['items_incomplete'] ) || ! empty( $invoice['lines_incomplete'] );
				$lines                   = array_merge( $lines, $invoice['lines'] ?? array() );
				$out['email']            = $out['email'] ? $out['email'] : sanitize_email( $invoice['customer_email'] ?? '' );
				$out['name']             = $out['name'] ? $out['name'] : sanitize_text_field( $invoice['customer_name'] ?? '' );
			}
		}
		foreach ( array_slice( $lines, 0, 100 ) as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$price          = self::cached( $scope, 'prices', $line['price'] ?? '' );
			$product        = self::cached( $scope, 'products', $line['product'] ?? $price['product'] ?? '' );
			$label          = $product['name'] ?? $line['description'] ?? $price['nickname'] ?? '';
			$out['items'][] = array(
				'name'    => sanitize_text_field( $label ),
				'price'   => sanitize_text_field( $line['price'] ?? '' ),
				'product' => sanitize_text_field( $line['product'] ?? $price['product'] ?? '' ),
			);
		}
		$out['search']           = implode( ' ', array_merge( array( $out['name'], $out['email'], $data['customer'] ?? '', $data['description'] ?? '' ), $out['invoices'], array_map( static fn( $item ) => implode( ' ', $item ), $out['items'] ) ) );
		$out['items_incomplete'] = ! empty( $out['items_incomplete'] ) || ! empty( $data['lines_incomplete'] ) || ! empty( $data['items_incomplete'] ) || count( $lines ) > 100;
		return $out;
	}

	/**
	 * Rebuild at most 100 local review indexes; never call a provider or CRM mutator.
	 *
	 * @param mixed $scope Scope.
	 * @param mixed $cursor Cursor.
	 * @return mixed
	 * @throws VWS_Billing_Error When a provider identifier or review operation is invalid.
	 */
	public static function index_page( $scope, $cursor ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE scope=%s AND state IN ('invoices','charges','subscriptions') AND id>%d ORDER BY id ASC LIMIT 100", VWS_Billing_Store::table( 'records' ), $scope, (int) $cursor ), ARRAY_A );
		foreach ( $rows as $row ) {
			$data           = json_decode( $row['payload'], true );
			$data['review'] = self::context( $scope, $row['state'], $data );
			VWS_Billing_Store::put( 'records', $scope, $row['object_key'], $row['state'], $data, (int) $row['revision'] );
			$cursor = (int) $row['id'];
		}
		return array(
			'cursor'   => $cursor,
			'count'    => count( $rows ),
			'has_more' => count( $rows ) === 100,
		);
	}

	/**
	 * Filter before pagination, retaining current account, environment and contact boundaries.
	 *
	 * @param mixed $scope Scope.
	 * @param mixed $kind Kind.
	 * @param mixed $page Page.
	 * @param mixed $search Search.
	 * @param mixed $filter Filter.
	 * @param mixed $contact Contact.
	 * @return mixed
	 * @throws VWS_Billing_Error When a provider identifier or review operation is invalid.
	 */
	public static function page( $scope, $kind, $page, $search = '', $filter = '', $contact = 0 ) {
		if ( ! in_array( $kind, array( 'invoices', 'subscriptions', 'charges' ), true ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Unsupported billing list.', 'live-support-tickets' ) );
		}
		global $wpdb;
		$table  = VWS_Billing_Store::table( 'records' );
		$where  = 'scope=%s AND state=%s';
		$args   = array( $table, $scope, $kind );
		$active = 'active' === $filter && 'subscriptions' === $kind;
		if ( $active ) {
			$where .= " AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.status'))='active'";
		} elseif ( 'issues' === $filter && 'invoices' === $kind ) {
			$where .= " AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.status')) IN ('open','uncollectible')";
		} elseif ( 'issues' === $filter && 'charges' === $kind ) {
			$where .= " AND (COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.paid')),'false')<>'true' OR JSON_UNQUOTE(JSON_EXTRACT(payload,'$.refunded'))='true' OR JSON_UNQUOTE(JSON_EXTRACT(payload,'$.disputed'))='true' OR CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.amount_refunded')) AS UNSIGNED)>0)";
		} elseif ( 'orders' === $filter ) {
			$where .= " AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.status'))='paid' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.billing_reason')) IN ('manual','subscription_create')";
		}
		if ( $search ) {
			$where .= " AND CONCAT_WS(' ',object_key,JSON_UNQUOTE(JSON_EXTRACT(payload,'$.review.search')),JSON_UNQUOTE(JSON_EXTRACT(payload,'$.status')),JSON_UNQUOTE(JSON_EXTRACT(payload,'$.customer')),JSON_UNQUOTE(JSON_EXTRACT(payload,'$.customer_email')),JSON_UNQUOTE(JSON_EXTRACT(payload,'$.email'))) LIKE %s";
			$args[] = '%' . $wpdb->esc_like( $search ) . '%';
		}
		if ( $contact ) {
			$c      = VWS_Billing::contact( $contact );
			$email  = $c ? $c['contact'] : '';
			$where .= " AND (EXISTS (SELECT 1 FROM %i AS buyer WHERE buyer.scope=%s AND buyer.object_key=JSON_UNQUOTE(JSON_EXTRACT(%i.payload,'$.customer')) AND JSON_UNQUOTE(JSON_EXTRACT(buyer.payload,'$.contact'))=%s) OR (%s<>'' AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.review.email')),JSON_UNQUOTE(JSON_EXTRACT(payload,'$.customer_email')),''))=LOWER(%s)))";
			$args   = array_merge( $args, array( VWS_Billing_Store::table( 'links' ), $scope, $table, (string) $contact, $email, $email ) );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- All values prepared above; fragments are fixed, identifiers use %i.
		$total     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $args ) );
		$pages     = max( 1, (int) ceil( $total / 10 ) );
		$page      = max( 1, min( $pages, (int) $page ) );
		$selection = '*';
		$order     = 'occurred DESC,id DESC';
		$row_args  = $args;
		if ( $active ) {
			$paid_conditions = self::paid_invoice_conditions();
			$selection      .= ", (SELECT COALESCE(MAX(CAST(JSON_UNQUOTE(JSON_EXTRACT(paid.payload,'$.status_transitions.paid_at')) AS UNSIGNED)),0) FROM %i AS paid WHERE paid.scope=%s AND $paid_conditions AND BINARY JSON_UNQUOTE(JSON_EXTRACT(paid.payload,'$.customer'))=BINARY JSON_UNQUOTE(JSON_EXTRACT(%i.payload,'$.customer')) AND JSON_CONTAINS(JSON_EXTRACT(paid.payload,'$.lines[*].subscription'),JSON_EXTRACT(%i.payload,'$.id'))=1) AS latest_paid";
			$row_args        = array_merge( array( $table, $scope, $table, $table ), $args );
			$order           = 'latest_paid DESC,occurred DESC,id DESC';
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only fixed SQL fragments; all values/identifiers use the single prepared argument list.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $selection FROM %i WHERE $where ORDER BY $order LIMIT 10 OFFSET %d", array_merge( $row_args, array( ( $page - 1 ) * 10 ) ) ), ARRAY_A );
		foreach ( $rows as &$row ) {
			$row['data'] = json_decode( $row['payload'], true );
			unset( $row['payload'] );
			if ( $active && ! empty( $row['latest_paid'] ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same fixed paid-invoice criteria; exact scope/customer/subscription/date values are prepared.
				$row['latest_invoice_key'] = $wpdb->get_var( $wpdb->prepare( "SELECT paid.object_key FROM %i AS paid WHERE paid.scope=%s AND $paid_conditions AND BINARY JSON_UNQUOTE(JSON_EXTRACT(paid.payload,'$.customer'))=BINARY %s AND JSON_CONTAINS(JSON_EXTRACT(paid.payload,'$.lines[*].subscription'),JSON_QUOTE(%s))=1 AND CAST(JSON_UNQUOTE(JSON_EXTRACT(paid.payload,'$.status_transitions.paid_at')) AS UNSIGNED)=%d ORDER BY paid.id DESC LIMIT 1", $table, $scope, $row['data']['customer'] ?? '', $row['data']['id'], (int) $row['latest_paid'] ) );
			}
		}
		return array(
			'rows'  => $rows,
			'total' => $total,
			'pages' => $pages,
			'page'  => $page,
		);
	}

	/**
	 * Official account- and mode-bound Dashboard link; no private URL supplied by Stripe.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $kind Kind.
	 * @param mixed $id Id.
	 * @return mixed
	 * @throws VWS_Billing_Error When a provider identifier or review operation is invalid.
	 */
	public static function dashboard_url( $mode, $kind, $id ) {
		$paths = array(
			'invoices'      => 'invoices',
			'charges'       => 'payments',
			'subscriptions' => 'subscriptions',
			'customers'     => 'customers',
		);
		if ( ! isset( $paths[ $kind ] ) ) {
			return '';
		}
		$cfg = VWS_Billing_Stripe::config( $mode );
		return 'https://dashboard.stripe.com/' . rawurlencode( VWS_Billing_Stripe::id( $cfg['account'], 'acct' ) ) . '/' . ( 'live' === $mode ? '' : 'test/' ) . $paths[ $kind ] . '/' . rawurlencode( VWS_Billing_Stripe::id( $id ) );
	}

	/**
	 * Describe one cached price without inventing a subscription quantity.
	 *
	 * @param string $scope Billing namespace.
	 * @param array $price Cached exact price.
	 * @return array Display-only amount and interval.
	 */
	public static function price_terms( $scope, $price ) {
		$one_time = array_key_exists( 'recurring', $price ) && null === $price['recurring'];
		if ( $one_time ) { $price['recurring'] = array( 'usage_type' => 'licensed' ); }
		$terms = self::subscription_details( $scope, array( 'items' => array( array( 'price' => $price['id'] ?? '', 'price_terms' => $price, 'quantity' => 1 ) ) ) )[0];
		if ( $one_time ) { $terms['interval'] = __( 'One-time payment', 'live-support-tickets' ); }
		return $terms;
	}

	/**
	 * Describe base recurring rates and an estimated collection date from the exact subscription item.
	 *
	 * @param string $scope Billing namespace.
	 * @param array  $data Cached subscription.
	 * @return array Display-only descriptions, in subscription item order.
	 */
	public static function subscription_details( $scope, $data ) {
		$details = array();
		foreach ( array_slice( $data['items'] ?? array(), 0, 100 ) as $item ) {
			$price = $item['price_terms'] ?? array();
			if ( ! is_array( $price ) || empty( $item['price'] ) || ( $price['id'] ?? '' ) !== $item['price'] ) {
				$price = self::cached( $scope, 'prices', $item['price'] ?? '' );
			}
			$recurring = is_array( $price['recurring'] ?? null ) ? $price['recurring'] : array();
			$count     = $recurring['interval_count'] ?? null;
			$interval  = __( 'Interval unavailable', 'live-support-tickets' );
			if ( is_int( $count ) && $count > 0 && $count <= 1000 ) {
				switch ( $recurring['interval'] ?? '' ) {
					case 'day':
						/* translators: %d: number of days between billings. */
						$interval = sprintf( _n( 'Every %1$d day', 'Every %1$d days', $count, 'live-support-tickets' ), $count );
						break;
					case 'week':
						/* translators: %d: number of weeks between billings. */
						$interval = sprintf( _n( 'Every %1$d week', 'Every %1$d weeks', $count, 'live-support-tickets' ), $count );
						break;
					case 'month':
						/* translators: %d: number of months between billings. */
						$interval = sprintf( _n( 'Every %1$d month', 'Every %1$d months', $count, 'live-support-tickets' ), $count );
						break;
					case 'year':
						/* translators: %d: number of years between billings. */
						$interval = sprintf( _n( 'Every %1$d year', 'Every %1$d years', $count, 'live-support-tickets' ), $count );
						break;
				}
			}
			$amount   = __( 'Amount unavailable; synchronize or review in Stripe.', 'live-support-tickets' );
			$unit     = $price['unit_amount'] ?? null;
			$quantity = $item['quantity'] ?? null;
			$currency = $price['currency'] ?? '';
			if ( 'tiered' === ( $price['billing_scheme'] ?? '' ) || 'metered' === ( $recurring['usage_type'] ?? '' ) || ! empty( $price['transform_quantity'] ) ) {
				$amount = __( 'Variable pricing; review in Stripe.', 'live-support-tickets' );
			} elseif ( 'per_unit' === ( $price['billing_scheme'] ?? '' ) && 'licensed' === ( $recurring['usage_type'] ?? '' ) && is_int( $unit ) && $unit >= 0 && is_string( $currency ) && preg_match( '/\A[a-zA-Z]{3}\z/', $currency ) ) {
				if ( is_int( $quantity ) && $quantity >= 0 && $quantity <= 1000000 && $unit <= intdiv( PHP_INT_MAX, max( 1, $quantity ) ) ) {
					$amount = VWS_Billing_Customer::amount( $unit * $quantity, $currency );
					if ( 1 !== $quantity ) {
						/* translators: 1: base recurring amount including quantity, 2: quantity of units. */
						$amount = sprintf( _n( '%1$s for %2$d unit', '%1$s for %2$d units', $quantity, 'live-support-tickets' ), $amount, $quantity );
					}
				} else {
					/* translators: %s: recurring price for one unit; subscription quantity is unavailable. */
					$amount = sprintf( __( '%1$s per unit; quantity unavailable.', 'live-support-tickets' ), VWS_Billing_Customer::amount( $unit, $currency ) );
				}
			}
			$next   = __( 'Payment schedule unavailable; synchronize or review in Stripe.', 'live-support-tickets' );
			$end    = $item['end'] ?? 0;
			$cancel = $data['cancel_at'] ?? null;
			if ( ! empty( $data['pause_collection'] ) ) {
				$next = __( 'Payment collection paused.', 'live-support-tickets' );
			} elseif ( ( ! empty( $data['cancel_at_period_end'] ) && ! $cancel ) || ( is_int( $cancel ) && $cancel > 0 && is_int( $end ) && $cancel <= $end ) ) {
				$next = __( 'No renewal payment scheduled; cancellation is scheduled.', 'live-support-tickets' );
			} elseif ( is_int( $end ) && $end > time() && $end < 253402300800 && array_key_exists( 'pause_collection', $data ) && null === $data['pause_collection'] ) {
				$date = gmdate( 'Y-m-d H:i', $end ) . ' UTC';
				if ( 'charge_automatically' === ( $data['collection_method'] ?? '' ) ) {
					$next = $date;
				} elseif ( 'send_invoice' === ( $data['collection_method'] ?? '' ) ) {
					/* translators: %s: estimated next invoice date in UTC, not a payment commitment. */
					$next = sprintf( __( 'Invoice expected: %1$s; payment date varies.', 'live-support-tickets' ), $date );
				}
			}
			$details[] = array(
				'amount'   => $amount,
				'interval' => $interval,
				'next'     => $next,
			);
		}
		return $details;
	}

	/**
	 * Resolve current confirmed or suggested CRM contacts without persisting an association.
	 *
	 * @param string $scope Billing namespace.
	 * @param array  $data Provider snapshot.
	 * @param array  $review Display context.
	 * @return array
	 */
	private static function buyer_contacts( $scope, $data, $review ) {
		$link = ! empty( $data['customer'] ) ? VWS_Billing_Store::get( 'links', $scope, $data['customer'] ) : null;
		return $link ? array_filter( array( VWS_Billing::contact( (int) $link['data']['contact'] ) ) ) : VWS_Billing::contacts( $review['email'] );
	}

	/**
	 * Render one selected section. Only this bounded page is loaded into HTML.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $scope Scope.
	 * @param mixed $kind Kind.
	 * @param mixed $tab Tab.
	 * @param mixed $section Section.
	 * @param mixed $filter Filter.
	 * @return mixed
	 * @throws VWS_Billing_Error When a provider identifier or review operation is invalid.
	 */
	public static function render( $mode, $scope, $kind, $tab, $section, $filter = '' ) {
		$search  = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['s'] ) ), 0, 200 ) : '';
		$page    = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, min( 1000000, (int) $_GET['paged'] ) ) : 1;
		$contact = isset( $_GET['contact'] ) && is_string( $_GET['contact'] ) ? absint( $_GET['contact'] ) : 0;
		$result  = self::page( $scope, $kind, $page, $search, $filter, $contact );
		$active  = 'active' === $filter && 'subscriptions' === $kind;
		$catalog = null;
		$buyers  = array();
		$counts  = null;
		if ( $active ) {
			$contact_ids = array();
			foreach ( $result['rows'] as $row ) {
				$d                    = $row['data'];
				$r                    = $d['review'] ?? self::context( $scope, $kind, $d );
				$buyers[ $row['id'] ] = self::buyer_contacts( $scope, $d, $r );
				$contact_ids          = array_merge( $contact_ids, array_column( $buyers[ $row['id'] ], 'id' ) );
			}
			try {
				$counts = VWS_Billing::account_counts( $contact_ids );
			} catch ( Throwable $e ) {
				// An unavailable CRM database must not be presented as a zero-account result.
				$counts = null;
			}
		}
		$titles = array(
			'invoices'      => __( 'Invoices and orders', 'live-support-tickets' ),
			'charges'       => __( 'Recent payments, refunds and disputes', 'live-support-tickets' ),
			'subscriptions' => __( 'Subscriptions and cancellations', 'live-support-tickets' ),
		);
		echo '<h2>' . esc_html( $active ? __( 'Active Subscriptions', 'live-support-tickets' ) : $titles[ $kind ] ) . '</h2><form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="vws-billing-search">';
		foreach ( array(
			'page'    => 'vws-billing',
			'mode'    => $mode,
			'tab'     => $tab,
			'section' => $section,
			'contact' => $contact,
		) as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		echo '<p><label for="vws-billing-search">' . esc_html__( 'Search name, email, item or Stripe ID', 'live-support-tickets' ) . '</label><br><input id="vws-billing-search" type="search" name="s" maxlength="200" value="' . esc_attr( $search ) . '"> <button class="button" type="submit">' . esc_html__( 'Search', 'live-support-tickets' ) . '</button></p></form><p>' . esc_html( $active ? __( 'Active subscriptions, latest paid invoice first, 10 per page. Subscriptions without a dated paid invoice appear last. Email matches are suggestions and grant no access.', 'live-support-tickets' ) : __( 'Newest first, 10 records per page. Names and items use synchronized Stripe data; email matches are suggestions and grant no access.', 'live-support-tickets' ) ) . ' <a href="' . esc_url( VWS_Billing_Admin::url( $mode, 'health' ) ) . '">' . esc_html__( 'Synchronize customer and item details', 'live-support-tickets' ) . '</a></p>';
		echo '<div style="overflow-x:auto"><table class="widefat striped vws-billing-records"><thead><tr><th>' . esc_html__( 'Record / date', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Customer / CRM contact', 'live-support-tickets' ) . '</th><th>' . esc_html( $active ? __( 'Product / plan', 'live-support-tickets' ) : __( 'Purchased items', 'live-support-tickets' ) ) . '</th>' . ( $active ? '<th>' . esc_html__( 'Amount / billing interval', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Next payment (estimated)', 'live-support-tickets' ) . '</th>' : '' ) . '<th>' . esc_html__( 'Status / payment', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
		foreach ( $result['rows'] as $row ) {
			$d = $row['data'];
			$r = $d['review'] ?? self::context( $scope, $kind, $d );
			echo '<tr><td><a target="_blank" rel="noopener noreferrer" href="' . esc_url( self::dashboard_url( $mode, $kind, $d['id'] ) ) . '">' . esc_html( $d['id'] ) . '</a><br>';
			if ( $active ) {
				if ( ! empty( $row['latest_paid'] ) ) {
					/* translators: %s: timestamp of the latest dated paid invoice associated with this subscription. */
					echo esc_html( sprintf( __( 'Latest paid invoice: %s', 'live-support-tickets' ), gmdate( 'Y-m-d H:i', (int) $row['latest_paid'] ) ) );
				} else {
					echo esc_html__( 'No dated paid invoice found.', 'live-support-tickets' );
				}
			} else {
				echo esc_html( ! empty( $d['created'] ) ? gmdate( 'Y-m-d H:i', (int) $d['created'] ) : __( 'Date unavailable', 'live-support-tickets' ) );
			}
			echo '</td><td>';
			self::buyer( $mode, $scope, $d, $r, $active ? $buyers[ $row['id'] ] : null, $counts, $active );
			echo '</td><td>';
			foreach ( $r['items'] as $item ) {
				echo '<p>' . esc_html( $item['name'] ? $item['name'] : $item['price'] );
				if ( $item['price'] ) {
					echo '<br><a href="' . esc_url( VWS_Billing_Admin::url( $mode, 'mappings', array( 'price' => $item['price'] ) ) ) . '">' . esc_html( $item['price'] ) . '</a>';
					$mapping = VWS_Billing_Store::get( 'mappings', $scope, $item['price'] );
					if ( ! $mapping ) {
						echo '<br>' . esc_html__( 'Not mapped to a CRM plan', 'live-support-tickets' );
					} else {
						if ( null === $catalog ) {
							try {
								$catalog = VWS_Billing::catalog();
							} catch ( Throwable $e ) {
								$catalog = array();
							}
						}
						foreach ( array(
							'plan'     => 'plans',
							'org_plan' => 'organizationPlans',
						) as $key => $type ) {
							$id = (int) ( $mapping['data'][ $key ] ?? 0 );
							if ( ! $id ) {
								continue;
							}
							$names = array_column( $catalog[ $type ] ?? array(), 'name', 'id' );
							/* translators: 1: account plan name, 2: plan ID. */
							$label = __( 'Account plan: %1$s (#%2$d)', 'live-support-tickets' );
							if ( 'org_plan' === $key ) {
								/* translators: 1: organization plan name, 2: plan ID. */
								$label = __( 'Organization plan: %1$s (#%2$d)', 'live-support-tickets' );
							}
							echo '<br>' . esc_html( sprintf( $label, $names[ $id ] ?? __( 'Name unavailable', 'live-support-tickets' ), $id ) );
						}
					}
				}
				echo '</p>';
			}
			if ( ! $r['items'] ) {
				echo esc_html( ! empty( $d['description'] ) ? $d['description'] : __( 'Item details unavailable; synchronize or review in Stripe.', 'live-support-tickets' ) );
			}
			if ( ! empty( $r['items_incomplete'] ) ) {
				echo '<p>' . esc_html__( 'Item details are incomplete. Open the order or Stripe record to review all items.', 'live-support-tickets' ) . '</p>';
			}
			$invoices = 'invoices' === $kind ? array( $d['id'] ) : $r['invoices'];
			if ( $active && ! empty( $row['latest_invoice_key'] ) ) {
				$invoices[] = substr( $row['latest_invoice_key'], strlen( 'invoices:' ) );
			}
			foreach ( $invoices as $invoice ) {
				echo '<p><a href="' . esc_url( VWS_Billing_Admin::url( $mode, 'orders', array( 'invoice' => $invoice ) ) ) . '">' . esc_html__( 'Review order and payment', 'live-support-tickets' ) . '</a></p>';
			}
			if ( $active ) {
				$details = self::subscription_details( $scope, $d );
				echo '</td><td class="vws-subscription-rate">';
				foreach ( $details as $i => $detail ) {
					echo '<p>';
					if ( count( $details ) > 1 ) {
						echo '<strong>' . esc_html( $r['items'][ $i ]['name'] ?? $d['items'][ $i ]['price'] ?? '' ) . '</strong><br>';
					}
					echo esc_html( $detail['amount'] ) . '<br>' . esc_html( $detail['interval'] ) . '</p>';
				}
				if ( ! $details ) {
					echo esc_html__( 'Amount and interval unavailable.', 'live-support-tickets' );
				}
				echo '</td><td class="vws-subscription-next">';
				foreach ( $details as $i => $detail ) {
					echo '<p>';
					if ( count( $details ) > 1 ) {
						echo '<strong>' . esc_html( $r['items'][ $i ]['name'] ?? $d['items'][ $i ]['price'] ?? '' ) . '</strong><br>';
					}
					echo esc_html( $detail['next'] ) . '</p>';
				}
				if ( ! $details ) {
					echo esc_html__( 'Payment schedule unavailable; synchronize or review in Stripe.', 'live-support-tickets' );
				}
			}
			echo '</td><td>' . esc_html( $d['status'] ?? '' );
			if ( 'subscriptions' === $kind ) {
				echo '<br>' . esc_html( ! empty( $d['cancel_at_period_end'] ) ? __( 'Cancellation scheduled; review paid-through dates before acting.', 'live-support-tickets' ) : __( 'No period-end cancellation scheduled.', 'live-support-tickets' ) );
				foreach ( $d['items'] ?? array() as $item ) {
					if ( ! empty( $item['end'] ) ) {
						/* translators: %s: subscription item period-end date. */
						echo '<br>' . esc_html( sprintf( __( 'Current period ends: %s', 'live-support-tickets' ), gmdate( 'Y-m-d', (int) $item['end'] ) ) );
					}
				}
			} else {
				echo ' / ' . esc_html( VWS_Billing_Customer::amount( $d[ 'charges' === $kind ? 'amount' : 'amount_paid' ] ?? 0, $d['currency'] ?? '' ) );
				if ( 'charges' === $kind ) {
					echo '<br>' . esc_html__( 'Refunded amount:', 'live-support-tickets' ) . ' ' . esc_html( VWS_Billing_Customer::amount( $d['amount_refunded'] ?? 0, $d['currency'] ?? '' ) ) . '<br>' . esc_html__( 'Disputed:', 'live-support-tickets' ) . ' ' . esc_html( ! empty( $d['disputed'] ) ? __( 'Yes', 'live-support-tickets' ) : __( 'No', 'live-support-tickets' ) ) . '<br>' . esc_html( $d['failure_code'] ?? '' );
				} else {
					$late = VWS_Billing_Stripe::days_late( $d );
					echo '<br>' . esc_html__( 'Days late:', 'live-support-tickets' ) . ' ' . esc_html( null === $late ? __( 'Unknown', 'live-support-tickets' ) : $late );
				}
			}
			echo '</td></tr>';
		}
		if ( ! $result['rows'] ) {
			echo '<tr><td colspan="' . ( $active ? '6' : '4' ) . '">' . esc_html__( 'No matching billing records.', 'live-support-tickets' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( $active ) {
			echo '<details><summary>' . esc_html__( 'About subscription amounts and dates', 'live-support-tickets' ) . '</summary><p>' . esc_html__( 'Amounts show base recurring rates before discounts, tax, credits, proration or usage. Dates estimate renewal from synchronized subscription periods in UTC; they do not guarantee a charge. Review Stripe for the final invoice and schedule changes. Account counts include all CRM accounts belonging to the displayed contact.', 'live-support-tickets' ) . '</p></details>';
		}
		echo '<nav class="tablenav aria-label="' . esc_attr__( 'Billing record pages', 'live-support-tickets' ) . '"><div class="tablenav-pages">';
		/* translators: 1: total records, 2: current page, 3: total pages. */
		echo '<span class="displaying-num">' . esc_html( sprintf( _n( '%1$d record. Page %2$d of %3$d.', '%1$d records. Page %2$d of %3$d.', $result['total'], 'live-support-tickets' ), $result['total'], $result['page'], $result['pages'] ) ) . '</span> ';
		foreach ( array(
			-1 => __( 'Previous page', 'live-support-tickets' ),
			1  => __( 'Next page', 'live-support-tickets' ),
		) as $delta => $label ) {
			$next = $result['page'] + $delta;
			if ( $next >= 1 && $next <= $result['pages'] ) {
				echo '<a class="button" href="' . esc_url(
					VWS_Billing_Admin::url(
						$mode,
						$tab,
						array(
							'section' => $section,
							's'       => $search,
							'contact' => $contact,
							'paged'   => $next,
						)
					)
				) . '">' . esc_html( $label ) . '</a> ';
			}
		}
		echo '</div></nav>';
	}

	/**
	 * Clearly distinguish a manually confirmed buyer from possible email matches.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $scope Scope.
	 * @param mixed $data Data.
	 * @param mixed $review Review.
	 * @param mixed $contacts Resolved contacts or null to resolve now.
	 * @param mixed $counts Account counts or null when unavailable.
	 * @param bool  $active Whether to show the active-subscription contact summary.
	 * @return mixed
	 * @throws VWS_Billing_Error When a provider identifier or review operation is invalid.
	 */
	private static function buyer( $mode, $scope, $data, $review, $contacts = null, $counts = null, $active = false ) {
		echo '<strong>' . esc_html( $review['name'] ? $review['name'] : __( 'Name unavailable', 'live-support-tickets' ) ) . '</strong><br>' . esc_html( $review['email'] ? $review['email'] : __( 'Email unavailable', 'live-support-tickets' ) );
		if ( ! empty( $data['customer'] ) ) {
			echo '<br><a target="_blank" rel="noopener noreferrer" href="' . esc_url( self::dashboard_url( $mode, 'customers', $data['customer'] ) ) . '">' . esc_html( $data['customer'] ) . '</a>';
		}
		$link     = ! empty( $data['customer'] ) ? VWS_Billing_Store::get( 'links', $scope, $data['customer'] ) : null;
		$contacts = null === $contacts ? self::buyer_contacts( $scope, $data, $review ) : $contacts;
		echo '<p>' . esc_html( $link ? __( 'Confirmed buyer association', 'live-support-tickets' ) : __( 'Possible email matches; review required', 'live-support-tickets' ) ) . '</p>';
		foreach ( $contacts as $c ) {
			/* translators: 1: CRM contact name, 2: CRM contact ID. */
			$label       = sprintf( __( '%1$s (contact #%2$d)', 'live-support-tickets' ), $c['name'], $c['id'] );
			$buyer_url   = VWS_Billing_Admin::url(
				$mode,
				'issues',
				array(
					'section'  => 'buyers',
					'contact'  => (int) $c['id'],
					'customer' => $data['customer'] ?? '',
				)
			);
			$contact_url = wp_nonce_url( admin_url( 'admin.php?page=vw-support-contacts&edit=' . (int) $c['id'] ), 'vwsec' );
			echo '<a href="' . esc_url( $active ? $contact_url : $buyer_url ) . '">' . esc_html( $label ) . '</a><br>';
			if ( $active ) {
				if ( null === $counts ) {
					echo esc_html__( 'CRM account count unavailable.', 'live-support-tickets' ) . '<br>';
				} else {
					$count = $counts[ (int) $c['id'] ] ?? 0;
					/* translators: %d: total CRM accounts belonging to this contact. */
					$count_label = sprintf( _n( '%1$d CRM account', '%1$d CRM accounts', $count, 'live-support-tickets' ), $count );
					echo '<a class="vws-contact-account-count" href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=vw-support-accounts&cid=' . (int) $c['id'] ), 'vwsec' ) ) . '">' . esc_html( $count_label ) . '</a><br>';
				}
				echo '<a href="' . esc_url( $buyer_url ) . '">' . esc_html__( 'Review buyer association', 'live-support-tickets' ) . '</a><br>';
				continue;
			}
			echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=vw-support-contacts&edit=' . (int) $c['id'] ), 'vwsec' ) ) . '">' . esc_html__( 'Contact details', 'live-support-tickets' ) . '</a> | <a href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=vw-support-accounts&cid=' . (int) $c['id'] ), 'vwsec' ) ) . '">' . esc_html__( 'CRM accounts', 'live-support-tickets' ) . '</a><br>';
		}
		if ( ! $contacts ) {
			echo esc_html__( 'No CRM contact matched.', 'live-support-tickets' );
		}
	}
}
