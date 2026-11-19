<?php
/**
 * Versioned administrator billing contract without service provisioning.
 *
 * @package LiveSupportTickets
 */
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This contract returns plain data or caught errors. Native HTML callers escape at output; REST/Pro callers use JSON serialization.
/** Exposes bounded safe billing records, configuration and private delivery drafts. */
class VWS_Billing_Agent_API {
	const CONTRACT = 1;
	private static function guard() {
		VWS_Billing::guard(); }
	private static function text( $a, $k, $max = 200 ) {
		return VWS_Conversation_Drafts::text( $a, $k, $max ); }
	private static function num( $a, $k, $fallback = 0 ) {
		return VWS_Conversation_Drafts::number( $a, $k, $fallback ); }
	private static function scope( $mode ) {
		VWS_Billing_Stripe::mode( $mode );
		if ( empty( VWS_Billing_Stripe::config( $mode )['account'] ) ) {
			throw new VWS_Billing_Error( __( 'Connect the selected billing environment first.', 'live-support-tickets' ) );
		} return VWS_Billing_Stripe::scope( $mode ); }
	public static function records( $a, $orders = false ) {
		self::guard();
		$mode  = self::text( $a, 'mode', 10 );
		$scope = self::scope( $mode );
		$kind  = self::text( $a, 'kind', 20 );
		$kind  = $orders ? 'invoices' : ( '' !== $kind ? $kind : 'charges' );
		$r     = VWS_Billing_Review::page( $scope, $kind, self::num( $a, 'page', 1 ), self::text( $a, 'search' ), $orders ? 'orders' : '', self::num( $a, 'contact_id' ) );
		$out   = array();
		foreach ( $r['rows'] as $row ) {
			$d       = $row['data'];
			$review  = $d['review'] ?? VWS_Billing_Review::context( $scope, $kind, $d );
			$matches = VWS_Billing::contacts( $review['email'] ?? '' );
			$item    = array(
				'id'               => $d['id'],
				'kind'             => $kind,
				'status'           => $d['status'] ?? '',
				'created'          => (int) ( $d['created'] ?? 0 ),
				'customer_name'    => $review['name'],
				'customer_email'   => $review['email'],
				'items'            => array_slice( $review['items'], 0, 20 ),
				'items_incomplete' => ! empty( $review['items_incomplete'] ) || count( $review['items'] ) > 20,
				'contact_matches'  => array_map( static fn( $c ) => array_intersect_key( $c, array_flip( array( 'id', 'name', 'contact' ) ) ), $matches ),
				'review_url'       => VWS_Billing_Admin::url( $mode, $orders ? 'orders' : 'transactions', $orders ? array( 'invoice' => $d['id'] ) : array() ),
			);
			foreach ( array( 'amount', 'amount_paid', 'amount_refunded', 'currency', 'due_date', 'next_payment_attempt', 'cancel_at_period_end' ) as $k ) {
				if ( isset( $d[ $k ] ) && is_scalar( $d[ $k ] ) ) {
					$item[ $k ] = $d[ $k ]; }
			}
			if ( 'subscriptions' === $kind ) {
				$item['terms'] = array_slice( VWS_Billing_Review::subscription_details( $scope, $d ), 0, 20 ); }
			$out[] = $item;
		}
		return array(
			'mode'                            => $mode,
			'items'                           => $out,
			'total'                           => $r['total'],
			'page'                            => $r['page'],
			'pages'                           => $r['pages'],
			'read_only'                       => true,
			'contact_matches_are_suggestions' => true,
		);
	}
	public static function catalog( $a, $kind ) {
		self::guard();
		$mode  = self::text( $a, 'mode', 10 );
		$scope = self::scope( $mode );
		$r     = VWS_Billing_Store::catalog_page( $scope, $kind, self::num( $a, 'page', 1 ), self::text( $a, 'search' ) );
		$out   = array();
		foreach ( $r['rows'] as $row ) {
			$d = $row['data'];
			if ( 'prices' === $kind ) {
				$pid   = $d['id'];
				$price = $d;
			} else {
				$pid   = $row['object_key'];
				$price = VWS_Billing_Store::get( 'records', $scope, 'prices:' . $pid )['data'] ?? array(); }
			$product = ! empty( $price['product'] ) && is_string( $price['product'] ) ? VWS_Billing_Store::get( 'records', $scope, 'products:' . $price['product'] ) : null;
			$terms   = VWS_Billing_Review::price_terms( $scope, $price );
			$item    = array(
				'price'            => $pid,
				'product_name'     => sanitize_text_field( $product['data']['name'] ?? $price['nickname'] ?? '' ),
				'amount'           => $terms['amount'],
				'billing_interval' => $terms['interval'],
				'revision'         => (int) $row['revision'],
			);
			if ( 'mappings' === $kind ) {
				$item['mapping']    = array_intersect_key( $d, array_flip( array( 'plan', 'org_plan', 'template', 'cpanel' ) ) );
				$item['plan_names'] = VWS_Billing::plan_names( array( (int) ( $d['plan'] ?? 0 ) ), array( (int) ( $d['org_plan'] ?? 0 ) ) ); } else {
				$mapping                  = VWS_Billing_Store::get( 'mappings', $scope, $pid );
				$item['mapping']          = $mapping['data'] ?? null;
				$item['mapping_revision'] = (int) ( $mapping['revision'] ?? 0 ); }
				$out[] = $item;
		}
		return array(
			'mode'  => $mode,
			'items' => $out,
			'total' => $r['total'],
			'page'  => $r['page'],
			'pages' => $r['pages'],
		);
	}
	public static function plans( $a ) {
		self::guard();
		$type = self::text( $a, 'type', 20 );
		$type = '' !== $type ? $type : 'account';
		if ( ! in_array( $type, array( 'account', 'organization' ), true ) ) {
			throw new VWS_Billing_Error( __( 'Choose account or organization plans.', 'live-support-tickets' ) ); }
		$table  = 'account' === $type ? 'plans' : 'organizationPlans';
		$search = self::text( $a, 'search' );
		$like   = '%' . addcslashes( $search, '%_\\' ) . '%';
		$page   = max( 1, self::num( $a, 'page', 1 ) );
		$db     = VWS_Billing::db();
		try {
			$total = (int) VWS_Billing::query( $db, "SELECT COUNT(*) AS total FROM $table WHERE name LIKE ? OR CAST(id AS CHAR) LIKE ?", 'ss', array( $like, $like ) )[0]['total'];
			$pages = max( 1, (int) ceil( $total / 10 ) );
			$page  = min( $page, $pages );
			$rows  = VWS_Billing::query( $db, "SELECT id,name,properties FROM $table WHERE name LIKE ? OR CAST(id AS CHAR) LIKE ? ORDER BY id DESC LIMIT 10 OFFSET ?", 'ssi', array( $like, $like, ( $page - 1 ) * 10 ) );
			$out   = array();
			foreach ( $rows as $r ) {
				$properties = json_decode( $r['properties'], true );
				$properties = is_array( $properties ) ? $properties : array();
				$limits     = array();
				foreach ( array( 'connections', 'totalBitrate', 'accounts', 'site-manager-users', 'site-manager-rate-x', 'site-manager-pro', 'videowhisper-media-pro', 'media-pro', 'short-drama-pro', 'videochat-pro', 'security-audit-pro', 'agentic-optimization-pro' ) as $key ) {
					if ( isset( $properties[ $key ] ) && ( is_numeric( $properties[ $key ] ) || is_bool( $properties[ $key ] ) ) ) {
						$limits[ $key ] = $properties[ $key ];
					}
				} $out[] = array(
					'id'     => (int) $r['id'],
					'name'   => $r['name'],
					'type'   => $type,
					'limits' => $limits,
				); }
			return array(
				'items' => $out,
				'total' => $total,
				'page'  => $page,
				'pages' => $pages,
			);
		} finally {
			$db->close(); }
	}
	public static function mapping( $a ) {
		self::guard();
		$mode = self::text( $a, 'mode', 10 );
		self::scope( $mode );
		$input = array(
			'price'    => self::text( $a, 'price', 170 ),
			'plan'     => self::num( $a, 'plan' ),
			'org_plan' => self::num( $a, 'org_plan' ),
			'template' => self::text( $a, 'template', 30 ),
			'cpanel'   => ! empty( $a['cpanel'] ),
			'revision' => self::num( $a, 'expected_revision' ),
		);
		VWS_Billing::save_mapping( $mode, $input );
		$m = VWS_Billing::mapping( $mode, $input['price'] );
		return array(
			'price'           => $input['price'],
			'revision'        => (int) $m['revision'],
			'mapping'         => $m['data'],
			'service_changes' => false,
		);
	}
	public static function templates() {
		self::guard();
		$saved = get_option( 'vws_billing_templates', false );
		$out   = array();
		foreach ( array( 'live_streaming', 'video_streaming', 'promptaur_pro' ) as $type ) {
			$vars = array();
			foreach ( array( 'customer_name', 'account_name', 'plan_name', 'organization_plan' ) as $key ) {
				$vars[ $key ] = '{' . $key . '}';
			} $out[ $type ] = VWS_Billing::delivery( $type, $vars ); }
		return array(
			'templates' => $out,
			'revision'  => hash( 'sha256', serialize( $saved ) ),
			'variables' => array( 'customer_name', 'account_name', 'plan_name', 'organization_plan' ),
		);
	}
	public static function save_template( $a ) {
		self::guard();
		$message = self::text( $a, 'message', 4000 );
		if ( '' === trim( $message ) ) {
			throw new VWS_Billing_Error( __( 'Delivery template message is required.', 'live-support-tickets' ) ); }
		return self::save_templates( array( self::text( $a, 'template', 30 ) => $message ), self::text( $a, 'expected_revision', 64 ) );
	}
	public static function save_templates( $updates, $expected ) {
		self::guard();
		foreach ( $updates as $type => $message ) {
			if ( ! in_array( $type, array( 'live_streaming', 'video_streaming', 'promptaur_pro' ), true ) || ! is_string( $message ) || strlen( $message ) > 4000 || wp_strip_all_tags( $message ) !== $message || preg_match( '/\{(?!customer_name\}|account_name\}|plan_name\}|organization_plan\})/', $message ) ) {
				throw new VWS_Billing_Error( __( 'Use a supported delivery template and its documented variables, without HTML.', 'live-support-tickets' ) );
			}
		}
		return VWS_Billing_Store::lock(
			static function () use ( $updates, $expected ) {
				$current = get_option( 'vws_billing_templates', false );
				if ( ! hash_equals( hash( 'sha256', serialize( $current ) ), $expected ) ) {
					throw new VWS_Billing_Error( __( 'Delivery templates changed. Reload them before saving.', 'live-support-tickets' ) ); }
				$next = array_merge( is_array( $current ) ? $current : array(), $updates );
				global $wpdb;
				$stored = $wpdb->get_row( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $wpdb->options, 'vws_billing_templates' ), ARRAY_A );
				if ( $stored && (string) maybe_serialize( $current ) !== $stored['option_value'] ) {
					throw new VWS_Billing_Error( __( 'Delivery templates changed. Reload them before saving.', 'live-support-tickets' ) ); }
				$ok = $stored ? $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s', $wpdb->options, maybe_serialize( $next ), 'vws_billing_templates', $stored['option_value'] ) ) : ( add_option( 'vws_billing_templates', $next, '', false ) ? 1 : 0 );
				if ( 1 !== $ok && $next !== $current ) {
					throw new VWS_Billing_Error( __( 'Delivery templates changed. Reload them before saving.', 'live-support-tickets' ) ); }
				wp_cache_delete( 'vws_billing_templates', 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				return self::templates();
			}
		);
	}
	public static function delivery_draft( $a ) {
		self::guard();
		$mode       = self::text( $a, 'mode', 10 );
		$scope      = self::scope( $mode );
		$invoice_id = VWS_Billing_Stripe::id( self::text( $a, 'invoice', 170 ), 'in' );
		$price_id   = VWS_Billing_Stripe::id( self::text( $a, 'price', 170 ), 'price' );
		$invoice    = VWS_Billing_Store::get( 'records', $scope, 'invoices:' . $invoice_id )['data'] ?? null;
		if ( ! $invoice || ( $invoice['status'] ?? '' ) !== 'paid' ) {
			throw new VWS_Billing_Error( __( 'Review a synchronized paid order before preparing delivery.', 'live-support-tickets' ) ); }
		$mapping = VWS_Billing_Store::get( 'mappings', $scope, $price_id );
		if ( ! $mapping ) {
			throw new VWS_Billing_Error( __( 'Map the purchased price to CRM plans before preparing delivery.', 'live-support-tickets' ) ); }
		// A cached paid status alone cannot establish current payment evidence.
		$fresh = VWS_Billing_Stripe::invoice( $mode, $invoice_id );
		VWS_Billing_Stripe::paid_evidence( $mode, $fresh );
		$line_found = false;
		foreach ( $fresh['lines']['data'] ?? array() as $line ) {
			if ( VWS_Billing_Stripe::line( $line )['price'] === $price_id ) {
				$line_found = true; }
		}
		if ( ! $line_found ) {
			throw new VWS_Billing_Error( __( 'The selected price is not a complete line of this order.', 'live-support-tickets' ) ); }
		$contact = VWS_Billing::contact( self::num( $a, 'contact_id' ) );
		$email   = $fresh['customer_email'] ?? '';
		if ( ! $email ) {
			$customer = VWS_Billing_Stripe::request( $mode, '/customers/' . VWS_Billing_Stripe::id( $fresh['customer'] ?? '', 'cus' ) );
			$email    = $customer['email'] ?? ''; }
		if ( ! $contact || ! is_string( $email ) || ! is_email( $email ) || strcasecmp( $contact['contact'], $email ) !== 0 ) {
			throw new VWS_Billing_Error( __( 'Choose the CRM contact matching the order email.', 'live-support-tickets' ) ); }
		$m          = $mapping['data'];
		$account_id = self::num( $a, 'account_id' );
		$db         = VWS_Billing::db();
		try {
			$account = $account_id ? ( VWS_Billing::query( $db, 'SELECT id,name,contactId,planId,organizationId,properties,meta FROM accounts WHERE id=? AND contactId=?', 'ii', array( $account_id, (int) $contact['id'] ) )[0] ?? null ) : null;
			if ( $account_id && ! $account ) {
				throw new VWS_Billing_Error( __( 'Choose an account belonging to the order contact.', 'live-support-tickets' ) ); }
			$org = ! empty( $contact['organizationId'] ) ? ( VWS_Billing::query( $db, 'SELECT id,name,organizationPlanId,properties,meta FROM organizations WHERE id=?', 'i', array( (int) $contact['organizationId'] ) )[0] ?? null ) : null;
			if ( ! empty( $m['plan'] ) && ( ! $account || (int) $account['planId'] !== (int) $m['plan'] ) ) {
				throw new VWS_Billing_Error( __( 'The current account does not yet have the mapped plan. Review provisioning before drafting fulfilled delivery.', 'live-support-tickets' ) ); }
			if ( ! empty( $m['org_plan'] ) && ( ! $org || (int) $org['organizationPlanId'] !== (int) $m['org_plan'] ) ) {
				throw new VWS_Billing_Error( __( 'The current organization does not yet have the mapped plan. Review provisioning before drafting fulfilled delivery.', 'live-support-tickets' ) ); }
			foreach ( array( $account, $org ) as $service ) {
				if ( ! $service ) {
					continue; }
				foreach ( array( 'properties', 'meta' ) as $field ) {
					$data = json_decode( $service[ $field ] ?? '{}', true );
					if ( ! empty( $data['suspended'] ) ) {
						throw new VWS_Billing_Error( __( 'This service is suspended. Review its delivery status before drafting fulfilled delivery.', 'live-support-tickets' ) ); }
				}
			}
		} finally {
			$db->close(); }
		$names   = VWS_Billing::plan_names( array( (int) ( $m['plan'] ?? 0 ) ), array( (int) ( $m['org_plan'] ?? 0 ) ) );
		$message = VWS_Billing::delivery(
			$m['template'],
			array(
				'customer_name'     => $contact['name'],
				'account_name'      => $account['name'] ?? $org['name'] ?? $contact['name'],
				'plan_name'         => $names['plan'][ (int) ( $m['plan'] ?? 0 ) ] ?? __( 'Unchanged', 'live-support-tickets' ),
				'organization_plan' => $names['org_plan'][ (int) ( $m['org_plan'] ?? 0 ) ] ?? __( 'Unchanged', 'live-support-tickets' ),
			)
		);
		return VWS_Conversation_Drafts::create(
			array(
				'contact_id'      => (int) $contact['id'],
				'conversation_id' => self::num( $a, 'conversation_id' ),
				'department'      => self::num( $a, 'department' ),
				'message'         => $message,
				'request_key'     => self::text( $a, 'request_key', 100 ),
				'source'          => 'billing:' . $mode . ':' . $invoice_id . ':' . $price_id,
			)
		);
	}
}
