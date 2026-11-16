<?php
/** Lifecycle errors with safe public messages and fixed diagnostic identifiers. @package LiveSupportTickets */
defined( 'ABSPATH' ) || exit;

/** Raw database/provider errors never cross the service boundary. */
class VWS_Lifecycle_Error extends RuntimeException {
	public string $reason;
	public function __construct( string $message, string $reason = 'lifecycle_unavailable', int $status = 400 ) {
		parent::__construct( $message, $status );
		$this->reason = $reason;
	}
}
