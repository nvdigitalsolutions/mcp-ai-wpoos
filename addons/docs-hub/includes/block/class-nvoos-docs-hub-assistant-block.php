<?php
/**
 * NV oOS Docs Hub — AI Assistant Gutenberg Block.
 *
 * Registers the `nvoos/docs-assistant` block which renders the standalone
 * assistant via the `[nvoos_docs_assistant]` shortcode renderer.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gutenberg block handler for the Docs Assistant.
 *
 * @since 0.11.0
 */
class NV_oOS_Docs_Hub_Assistant_Block {

	/**
	 * Register the Gutenberg block.
	 *
	 * @since 0.11.0
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		register_block_type(
			__DIR__ . '/assistant/block.json',
			array(
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	/**
	 * Render the block on the frontend.
	 *
	 * @since 0.11.0
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$atts       = array(
			'theme'         => isset( $attributes['theme'] ) ? sanitize_text_field( (string) $attributes['theme'] ) : 'auto',
			'show_starters' => isset( $attributes['show_starters'] ) ? sanitize_text_field( (string) $attributes['show_starters'] ) : 'true',
		);

		return NV_oOS_Docs_Hub_Shortcode::render_assistant( $atts );
	}
}
