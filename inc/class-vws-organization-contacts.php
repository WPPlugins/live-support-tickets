<?php
/**
 * Organization directory for the authenticated CRM contact.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** No caller-supplied organization identifier controls the directory. */
class VWS_Organization_Contacts {

	/**
	 * Render one page, deriving membership again from the native logged-in user.
	 *
	 * @param int $contact_id Current contact selected by the organization view.
	 * @return string Escaped HTML.
	 */
	public static function render( $contact_id ) {
		if ( ! is_user_logged_in() || ! is_int( $contact_id ) || $contact_id < 1 ) {
			return '';
		}
		global $wpdb;
		$table = $wpdb->prefix . 'vws_contacts';
		$owner = $wpdb->get_row( $wpdb->prepare( 'SELECT id,organizationId AS organization_id FROM %i WHERE id=%d AND uid=%d AND confirmed>0', $table, $contact_id, get_current_user_id() ) );
		if ( ! $owner || (int) $owner->organization_id < 1 ) {
			return '';
		}
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE organizationId=%d', $table, $owner->organization_id ) );
		$pages = max( 1, (int) ceil( $total / 25 ) );
		$input = $_GET['vws_org_contacts_page'] ?? '1';
		$page  = is_string( $input ) && preg_match( '/\A[1-9][0-9]{0,6}\z/', $input ) ? min( $pages, (int) $input ) : 1;
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id,name,contact,confirmed FROM %i WHERE organizationId=%d ORDER BY (id=%d) DESC,name ASC,id ASC LIMIT 25 OFFSET %d', $table, $owner->organization_id, $contact_id, ( $page - 1 ) * 25 ) );
		$html  = '<section class="vws-organization-contacts"><h4>' . esc_html__( 'Organization contacts', 'live-support-tickets' ) . '</h4><div style="overflow-x:auto"><table class="ui table small"><thead><tr><th>' . esc_html__( 'Name', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Contact', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Status', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$html .= '<tr><td>' . esc_html( $row->name );
			if ( (int) $row->id === $contact_id ) {
				$html .= ' <strong>(' . esc_html__( 'You', 'live-support-tickets' ) . ')</strong>';
			}
			$html .= '</td><td style="overflow-wrap:anywhere">' . esc_html( $row->contact ) . '</td><td>' . esc_html( $row->confirmed ? __( 'Confirmed', 'live-support-tickets' ) : __( 'Unconfirmed', 'live-support-tickets' ) ) . '</td></tr>';
		}
		$html .= '</tbody></table></div>';
		/* translators: 1: current directory page, 2: total pages, 3: total contacts. */
		$html .= '<p>' . esc_html( sprintf( _n( 'Page %1$d of %2$d · %3$d contact', 'Page %1$d of %2$d · %3$d contacts', $total, 'live-support-tickets' ), $page, $pages, $total ) ) . '</p>';
		foreach ( array(
			$page - 1 => __( 'Previous', 'live-support-tickets' ),
			$page + 1 => __( 'Next', 'live-support-tickets' ),
		) as $target => $label ) {
			if ( $target > 0 && $target <= $pages ) {
				$html .= '<a class="ui button small" href="' . esc_url(
					add_query_arg(
						array(
							'vws_account_tab'       => 'organization',
							'vws_org_contacts_page' => $target,
						)
					)
				) . '">' . esc_html( $label ) . '</a> ';
			}
		}
		return $html . '</section>';
	}
}
