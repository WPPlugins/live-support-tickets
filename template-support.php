<?php
/*
Template Name: VideoWhisper Support - Full Page, without Site Template
*/

// as this full page app template does not include site header/footer, all scripts and css need to be loaded manually

defined( 'ABSPATH' ) or exit;

// WordPress loads templates in a caller scope; keep temporary view variables local.
(static function () {

wp_enqueue_script( 'jquery' );
// This standalone template skips wp_head's normal enqueue action.
if ( function_exists( 'wp_enqueue_emoji_styles' ) ) wp_enqueue_emoji_styles();

?><!doctype html>
<html lang="en">
	<head>
		<meta charset="utf-8"/>
		<meta name="viewport" content="width=device-width,initial-scale=1,shrink-to-fit=no"/>
		<link rel="manifest" href="./manifest.json"/>
<?php
		$options = get_option( 'VWsupportOptions', array() );

		$appComponents = array();
		if ( class_exists( 'VWliveSupport' ) && method_exists( 'VWliveSupport', 'getFomanticComponents' ) ) {
			$appComponents = VWliveSupport::getFomanticComponents( 'app_css' );
		}

		if ( ! is_array( $appComponents ) || empty( $appComponents ) ) {
			$appComponents = array( 'reset', 'site', 'button', 'dropdown', 'flag', 'form', 'header', 'icon', 'input', 'label', 'loader', 'menu', 'message', 'modal', 'segment', 'table', 'transition' );
		}

		$appComponents = array_values( array_unique( array_map( 'sanitize_key', $appComponents ) ) );

		foreach ( $appComponents as $component ) {
			$localPath = dirname( __FILE__ ) . '/semantic/components/' . $component . '.min.css';
			$localUrl  = plugin_dir_url( __FILE__ ) . 'semantic/components/' . $component . '.min.css';
			$fallbackLocalUrl = plugin_dir_url( __FILE__ ) . 'semantic/semantic.min.css';
			if ( file_exists( $localPath ) ) {
				$componentUrl = $localUrl;
			} else {
				$componentUrl = $fallbackLocalUrl;
			}
			wp_enqueue_style( 'vw-support-app-' . $component, $componentUrl, array(), '2.9.4' );
		}
?>
<?php
		$CSSfiles = scandir( dirname( __FILE__ ) . '/static/css/' );
foreach ( $CSSfiles as $filename ) {
	if ( '.css' === substr( $filename, -4 ) ) {
		$handle = 'vw-support-app-' . sanitize_key( str_replace( '.', '-', $filename ) );
		wp_enqueue_style( $handle, plugin_dir_url( __FILE__ ) . 'static/css/' . $filename, array(), null );
	}
}
?>
		  <?php wp_print_styles(); ?>
		  <title><?php esc_attr_e( 'Support', 'live-support-tickets' ); ?></title>
		  <?php wp_print_head_scripts(); ?>
	</head>
		<body>
<?php
if ( have_posts() ) :
	while ( have_posts() ) :
		the_post();
		the_content();
endwhile;
else :
	echo 'No content: ' . esc_html( get_the_ID() );
endif;

// The Support shortcode queued its runtime scripts while rendering the content.
// Re-scanning this folder would execute the app twice and could enqueue license files.
wp_print_footer_scripts();
?>
</body></html>
<?php })();
