<?php
/**
 * Safe operator errors for the native billing interface.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Unexpected database and provider exceptions must never be exposed by the UI. */
class VWS_Billing_Error extends RuntimeException {}
