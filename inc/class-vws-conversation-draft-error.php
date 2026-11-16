<?php
/**
 * Validated staff draft operation errors.
 *
 * @package LiveSupportTickets
 */
defined( 'ABSPATH' ) || exit;
/** Safe public failure message; output handlers choose the final escaping context. */
class VWS_Conversation_Draft_Error extends RuntimeException {}
