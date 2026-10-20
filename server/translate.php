<?php
// Direct authenticated translation entry point: bootstrap full WordPress before authorization.
// Full WordPress bootstrap is required for administrator and contact access checks.
require_once dirname( __DIR__, 4 ) . '/wp-load.php';
if ( ! defined( 'ABSPATH' ) ) { exit; }

// Keep this direct entry point's temporary variables out of WordPress globals.
(static function () {
$time0 = microtime( true );

$response = array();
header( 'Content-Type: application/json; charset=UTF-8' );
if ( ! class_exists( 'VWliveSupport' ) ) {
	status_header( 404 );
	echo wp_json_encode( array( 'error' => 'Support translation is unavailable.' ) );
	exit;
}
nocache_headers();

//global $wpdb;
$options = get_option( 'VWsupportOptions', array() );
if ( ! is_array( $options ) ) {
	$options = array();
}

$normalize_origin = static function ( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}

	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}

	$origin = strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] );
	if ( ! empty( $parts['port'] ) ) {
		$origin .= ':' . intval( $parts['port'] );
	}

	return $origin;
};

$http_origin = '';
if ( ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
	$http_origin = $normalize_origin( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) );
} elseif ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
	$http_origin = $normalize_origin( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
}

if ( ! empty( $options['corsACLO'] ) && $http_origin ) {
	$allowed_origins = array_filter(
		array_map(
			$normalize_origin,
			explode( ',', (string) $options['corsACLO'] )
		)
	);

	if ( in_array( $http_origin, $allowed_origins, true ) ) {
		header( 'Access-Control-Allow-Origin: ' . $http_origin );
		header( 'Access-Control-Allow-Methods: POST, GET, OPTIONS' );
		header( 'Access-Control-Allow-Credentials: true' );
		header( 'Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With' );
		header( 'Vary: Origin' );
	}
}

if ( 'OPTIONS' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
	status_header( 204 );
	exit;
}

if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
	status_header( 405 );
	echo wp_json_encode( array( 'error' => 'POST required.' ) );
	exit;
}

			
//https://github.com/DeepLcom/deepl-php 
//https://www.deepl.com/account/summary

$authKey = trim( (string) ( $options['deepLkey'] ?? '' ) );


if (!$authKey) 
{
	$response['error'] = 'Missing DeepL key from plugin settings.';
	
	echo json_encode( $response );
	die();	
}


    //identification
$contact_id = intval( $_POST['contact_id'] ?? 0 );
$ticket_id = intval( $_POST['ticket_id'] ?? 0 );
$rep = isset( $_POST['rep'] ) && is_string( $_POST['rep'] ) ? wp_unslash( $_POST['rep'] ) : '';
$pin = isset( $_POST['pin'] ) && is_string( $_POST['pin'] ) ? wp_unslash( $_POST['pin'] ) : '';

$message = $_POST['message'] ?? array();
if ( is_string( $message ) ) {
	$decoded_message = json_decode( wp_unslash( $message ), true );
	$message = is_array( $decoded_message ) ? $decoded_message : array();
}
if ( ! is_array( $message ) ) {
	$message = array();
}

$m_text = sanitize_textarea_field( wp_unslash( $message['text'] ?? '' ) );
$m_language = sanitize_text_field( wp_unslash( $message['language'] ?? '' ) );
$m_flag = sanitize_text_field( wp_unslash( $message['flag'] ?? '' ) );
    
// target language
$language = sanitize_text_field( wp_unslash( $_POST['language'] ?? '' ) );
$flag = sanitize_text_field( wp_unslash( $_POST['flag'] ?? '' ) );
$update_languages = sanitize_text_field( wp_unslash( $_GET['update_languages'] ?? '' ) );

$normalize_deepl_language = static function ( $language_code, $target = false ) {
	$language_code = strtolower( str_replace( '_', '-', trim( (string) $language_code ) ) );
	if ( '' === $language_code ) {
		return null;
	}

	$aliases = array(
		'no' => 'nb',
		'nn' => 'nb',
	);
	if ( isset( $aliases[ $language_code ] ) ) {
		$language_code = $aliases[ $language_code ];
	}

	if ( ! $target ) {
		$language_parts = explode( '-', $language_code );
		$language_code = $language_parts[0];
		if ( isset( $aliases[ $language_code ] ) ) {
			$language_code = $aliases[ $language_code ];
		}
	}

	return strtoupper( $language_code );
};

if ( ! $update_languages ) {
	$missing = array();
	if ( ! $contact_id ) {
		$missing[] = 'contact_id';
	}
	if ( ! $rep && ! $ticket_id ) {
		$missing[] = 'ticket_id';
	}
	if ( '' === $m_text ) {
		$missing[] = 'message[text]';
	}
	if ( '' === $language ) {
		$missing[] = 'language';
	}

	if ( $missing ) {
		$response['error'] = 'Missing required parameters.';
		$response['missing'] = $missing;
		echo wp_json_encode( $response );
		exit;
	}
}

if ( $update_languages ) {
	$nonce = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] ) ? wp_unslash( $_GET['_wpnonce'] ) : '';
	if ( 'videowhisper' !== $update_languages || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'vws_update_translation_languages' ) ) {
		status_header( 403 );
		echo wp_json_encode( array( 'error' => 'Translation settings access denied.' ) );
		exit;
	}
} else {
	if ( ! VWliveSupport::translationAccessAllowed( $contact_id, $ticket_id, $pin, $rep, $options ) ) {
		status_header( 403 );
		echo wp_json_encode( array( 'error' => 'Translation session authentication failed.' ) );
		exit;
	}
	if ( strlen( $m_text ) > 10000 ) {
		status_header( 413 );
		echo wp_json_encode( array( 'error' => 'Translation text is too long.' ) );
		exit;
	}
	$rate_key = 'vws_translate_' . $contact_id . '_' . gmdate( 'YmdHi' );
	$count = (int) get_transient( $rate_key );
	if ( $count >= 60 ) {
		status_header( 429 );
		echo wp_json_encode( array( 'error' => 'Translation request limit reached. Try again shortly.' ) );
		exit;
	}
	set_transient( $rate_key, $count + 1, MINUTE_IN_SECONDS );
}

//DeepL API
include_once __DIR__ . '/vendor/autoload.php';

try {
	$translator = new \DeepL\Translator( $authKey );
} catch ( \Throwable $error ) {
	$response['error'] = $error->getMessage();
	echo wp_json_encode( $response );
	exit;
}

//update supported languages
if ( 'videowhisper' === $update_languages )
{
	try {
		$sources = array();
		$sourceLanguages = $translator->getTargetLanguages();
		foreach ( $sourceLanguages as $sourceLanguage ) {
			$sources[ strtolower( $sourceLanguage->code ) ] = $sourceLanguage->name;
		}

		update_option( 'VWdeepLlangs', $sources );
		$response['updated'] = count( $sources );
		$response['languages'] = $sources;
	} catch ( \Throwable $error ) {
		$response['error'] = $error->getMessage();
	}

	echo wp_json_encode( $response );
	exit;
}

//translate
if ( $m_text && $language )
{
	try {
		$source_language = $normalize_deepl_language( $m_language, false );
		$target_language = $normalize_deepl_language( $language, true );
		try {
			$translation = $translator->translateText( $m_text, $source_language, $target_language );
		} catch ( \Throwable $source_error ) {
			if ( $source_language && false !== stripos( $source_error->getMessage(), 'source_lang' ) ) {
				$translation = $translator->translateText( $m_text, null, $target_language );
				$response['sourceLanguageFallback'] = 'auto';
			} else {
				throw $source_error;
			}
		}
		$response['translation'] = $translation->text;
		$response['detectedSourceLang'] = $translation->detectedSourceLang;
	} catch ( \Throwable $error ) {
		$response['error'] = $error->getMessage();
	}

	$response['language'] = $language;
	$response['flag'] = $flag;
	$response['sourceFlag'] = $m_flag;
	$response['duration'] = microtime( true ) - $time0;

	echo wp_json_encode( $response );
	exit;
}
})();
