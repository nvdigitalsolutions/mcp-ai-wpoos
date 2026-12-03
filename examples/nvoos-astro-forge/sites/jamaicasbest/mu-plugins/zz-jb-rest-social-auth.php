<?php
/**
 * Plugin Name: Jamaica's Best - REST social-auth guard
 * Description: The legacy [social_connect_page] shortcode echoes a login form while REST renders post content, which corrupts /wp-json/wp/v2/pages with HTML before the JSON payload. Blank the shortcode for REST requests only; front-end pages are unchanged.
 * Version: 1.0.0
 * Author: NV Digital Solutions
 *
 * @package JamaicaBest
 */

add_action(
	'rest_api_init',
	static function () {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			add_shortcode( 'social_connect_page', '__return_empty_string' );
		}
	},
	999
);
