<?php
/**
 * NV oOS Docs Hub — Shortcode
 *
 * Registers and renders the [nvoos_docs] shortcode, enqueueing
 * the React SPA assets and localizing configuration data.
 *
 * @package NV_oOS_Docs_Hub
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode handler for the Docs Hub SPA.
 *
 * @since 1.0.0
 */
class NV_oOS_Docs_Hub_Shortcode {

	/**
	 * Register the shortcode.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register() {
		add_shortcode( 'nvoos_docs', array( __CLASS__, 'render' ) );
		add_shortcode( 'nvoos_docs_assistant', array( __CLASS__, 'render_assistant' ) );
	}

	/**
	 * Render the [nvoos_docs_assistant] shortcode — a standalone inline assistant.
	 *
	 * Returns an empty string when the assistant is disabled or not configured.
	 *
	 * @since 0.11.0
	 *
	 * @param array $atts Shortcode attributes (theme, show_starters).
	 * @return string HTML output.
	 */
	public static function render_assistant( $atts ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Assistant_Settings' ) || ! NV_oOS_Docs_Hub_Assistant_Settings::is_enabled() ) {
			return '';
		}

		self::disable_emoji_processing();

		$atts = shortcode_atts(
			array(
				'theme'         => 'auto',
				'show_starters' => 'true',
			),
			$atts,
			'nvoos_docs_assistant'
		);

		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$theme    = sanitize_text_field( (string) $atts['theme'] );
		if ( ! in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ) {
			$theme = 'auto';
		}
		if ( 'auto' === $theme && isset( $settings['default_theme'] ) && in_array( $settings['default_theme'], array( 'auto', 'light', 'dark' ), true ) ) {
			$theme = (string) $settings['default_theme'];
		}
		$show_starters = in_array( strtolower( sanitize_text_field( (string) $atts['show_starters'] ) ), array( '1', 'true', 'yes', 'on' ), true ) ? 'true' : 'false';

		self::enqueue_assets();

		$config = self::build_config( array( 'theme' => $theme ) );
		self::localize_once( $config );

		$config_json = wp_json_encode( $config );
		if ( false === $config_json ) {
			$config_json = '{}';
		}

		static $assistant_instance_count = 0;
		++$assistant_instance_count;
		$instance_id = 'nvoos-docs-hub-assistant-root-' . (int) $assistant_instance_count;

		return sprintf(
			'<div id="%1$s" class="nvoos-docs-hub-assistant-root" role="region" aria-label="%2$s" data-config="%3$s" data-theme="%4$s" data-show-starters="%5$s"></div>',
			esc_attr( $instance_id ),
			esc_attr__( 'Documentation assistant', 'nvoos-docs-hub' ),
			esc_attr( $config_json ),
			esc_attr( $theme ),
			esc_attr( $show_starters )
		);
	}

	/**
	 * Render the [nvoos_docs] shortcode.
	 *
	 * @since 1.0.0
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public static function render( $atts ) {
		// The core emoji loader rewrites text nodes anywhere in the document,
		// including inside the React-managed SPA, which corrupts React's DOM
		// references and crashes the app on the next commit ("Failed to
		// execute 'removeChild'/'insertBefore' on 'Node'"). See
		// {@see disable_emoji_processing()} — must run before any output.
		self::disable_emoji_processing();

		// Multiple shortcode / block instances per page must not re-localize
		// identical data — track which instance we're on so the static guards
		// in enqueue_assets() / localize_once() can no-op cleanly. The counter
		// is only incremented once we're actually about to emit a mount div
		// (just before the sprintf below) so any early return added in the
		// future does not skew instance numbering.
		static $instance_count = 0;
		$atts                  = shortcode_atts(
			array(
				'section'    => 'all',
				'theme'      => 'auto',
				'search'     => 'true',
				'sidebar'    => 'true',
				'home'       => '',
				'layout'     => '',
				'height'     => '',
				'fullscreen' => 'false',
			),
			$atts,
			'nvoos_docs'
		);

		// Sanitize all attributes.
		$section    = sanitize_text_field( $atts['section'] );
		$theme      = sanitize_text_field( $atts['theme'] );
		$search     = 'false' !== strtolower( sanitize_text_field( $atts['search'] ) ) ? 'true' : 'false';
		$sidebar    = 'false' !== strtolower( sanitize_text_field( $atts['sidebar'] ) ) ? 'true' : 'false';
		$home       = sanitize_text_field( $atts['home'] );
		$layout     = sanitize_text_field( $atts['layout'] );
		$height     = self::sanitize_height( $atts['height'] );
		$fullscreen = in_array( strtolower( sanitize_text_field( $atts['fullscreen'] ) ), array( '1', 'true', 'yes', 'on' ), true ) ? 'true' : 'false';

		// Validate theme value.
		if ( ! in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ) {
			$theme = 'auto';
		}

		// Use plugin settings as fallback for home page.
		if ( '' === $home ) {
			$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
			$home     = sanitize_text_field( $settings['default_home'] );
		}

		/**
		 * Filter whether the shortcode should render at all.
		 *
		 * Return false to suppress output entirely (e.g. when the addon is
		 * disabled or the current user lacks access).
		 *
		 * @since 0.4.0
		 *
		 * @param bool $can_render Whether to render the shortcode.
		 */
		if ( ! apply_filters( 'nvoos_docs_hub_can_render', true ) ) {
			return '';
		}

		// When an admin views a page with the shortcode while public access is
		// disabled, surface a dismissible notice so they know guests will be
		// blocked. The notice is injected into the page via an admin_notices
		// hook rather than inline so it renders in the standard WP notice area.
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();

		// Layout mode: explicit shortcode attribute wins, then the site-wide
		// setting, then the locked default. Height/offset are whitelisted CSS
		// lengths only (see sanitize_height()/sanitize_offset()).
		if ( ! in_array( $layout, array( 'locked', 'bounded', 'auto' ), true ) ) {
			$layout = isset( $settings['layout_mode'] ) ? sanitize_text_field( (string) $settings['layout_mode'] ) : 'locked';
		}
		if ( ! in_array( $layout, array( 'locked', 'bounded', 'auto' ), true ) ) {
			$layout = 'locked';
		}

		/**
		 * Filter the top offset (e.g. a theme's sticky header height) applied to
		 * the locked shell via the --dh-top-offset CSS variable.
		 *
		 * @since 0.6.0
		 *
		 * @param string $offset CSS length (px/vh/dvh/svh/rem) or empty string.
		 * @param string $layout Active layout mode (locked|bounded|auto).
		 */
		$top_offset = self::sanitize_offset( apply_filters( 'nvoos_docs_hub_layout_top_offset', '', $layout ) );

		$theme_source = isset( $settings['theme_source'] ) ? sanitize_text_field( (string) $settings['theme_source'] ) : 'auto';
		/**
		 * Filter the design-token source for the Docs Hub SPA.
		 *
		 * `auto` maps verified NDS tokens with local fallbacks, `nds` forces the
		 * NDS mapping, `plugin` ignores NDS and uses the plugin palette.
		 *
		 * @since 0.6.0
		 *
		 * @param string $source auto|nds|plugin.
		 */
		$theme_source = apply_filters( 'nvoos_docs_hub_theme_source', $theme_source );
		if ( ! in_array( $theme_source, array( 'auto', 'nds', 'plugin' ), true ) ) {
			$theme_source = 'auto';
		}

		if ( is_admin() && current_user_can( 'manage_options' ) && empty( $settings['public_access'] ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-warning is-dismissible"><p>';
					printf(
						/* translators: %s: settings page link */
						esc_html__( 'Docs Hub: Public (guest) access is currently disabled. Visitors who are not logged in will see a login prompt instead of the documentation browser. %s', 'nvoos-docs-hub' ),
						'<a href="' . esc_url( admin_url( 'options-general.php?page=nvoos-docs-hub' ) ) . '">' . esc_html__( 'Update settings', 'nvoos-docs-hub' ) . '</a>'
					);
					echo '</p></div>';
				}
			);
		}

		self::enqueue_assets();

		$config = self::build_config(
			array(
				'section'      => $section,
				'theme'        => $theme,
				'search'       => $search,
				'sidebar'      => $sidebar,
				'home'         => $home,
				'layout'       => $layout,
				'height'       => $height,
				'top_offset'   => $top_offset,
				'theme_source' => $theme_source,
				'fullscreen'   => $fullscreen,
			)
		);

		// Localize once per page-load. wp_localize_script is idempotent in
		// principle, but emitting the same script tag multiple times bloats
		// the page and means later instances overwrite the earlier global.
		self::localize_once( $config );

		$config_json = wp_json_encode( $config );
		if ( false === $config_json ) {
			$config_json = '{}';
		}

		// A11y: the root mount point declares its role + label up-front so
		// screen readers and a11y test runners (axe, Lighthouse) can describe
		// the region even before React hydrates. The `dir` class lets RTL
		// locales mirror the layout via CSS without relying on `<html dir>`.
		$root_classes = 'nvoos-docs-hub-root';
		if ( function_exists( 'is_rtl' ) && is_rtl() ) {
			$root_classes .= ' nvoos-docs-hub-rtl';
		}

		// A unique id per instance so multiple mounts on the same page keep
		// their `aria-labelledby` / skip-link targets distinct. Increment is
		// deferred to here so any early return above leaves the counter alone.
		++$instance_count;
		$instance_id = 'nvoos-docs-hub-root-' . (int) $instance_count;

		// Inline CSS variables consumed by the app-shell rules. Both values have
		// already passed the strict length whitelist, so this string is safe.
		$inline_style = '';
		if ( '' !== $height ) {
			$inline_style .= '--dh-bounded-height:' . $height . ';';
		}
		if ( '' !== $top_offset ) {
			$inline_style .= '--dh-top-offset:' . $top_offset . ';';
		}
		$style_attr = '' !== $inline_style ? ' style="' . esc_attr( $inline_style ) . '"' : '';

		return sprintf(
			'<div id="%1$s" class="%2$s" role="application" aria-label="%3$s" data-config="%4$s" data-layout="%5$s"%6$s></div>',
			esc_attr( $instance_id ),
			esc_attr( $root_classes ),
			esc_attr__( 'Documentation browser', 'nvoos-docs-hub' ),
			esc_attr( $config_json ),
			esc_attr( $layout ),
			$style_attr // Escaped above.
		);
	}

	/**
	 * Parse a CSS length from the whitelist used by the layout attributes.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Raw value.
	 * @return array{value: string, number: float, unit: string}|false
	 */
	protected static function parse_css_length( $value ) {
		$value = trim( sanitize_text_field( (string) $value ) );
		if ( '' === $value || ! preg_match( '/^(\d+(?:\.\d+)?)(px|vh|dvh|svh|rem)$/', $value, $matches ) ) {
			return false;
		}
		return array(
			'value'  => $value,
			'number' => (float) $matches[1],
			'unit'   => $matches[2],
		);
	}

	/**
	 * Validate a shortcode `height` value.
	 *
	 * Accepts a bounded CSS length (px/vh/dvh/svh/rem) for the bounded layout
	 * shell. Values below the readable minimum are discarded (empty string) so
	 * the CSS fallback (`min(80dvh, 900px)`) applies instead.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Raw height attribute.
	 * @return string Sanitized CSS length or empty string.
	 */
	public static function sanitize_height( $value ) {
		$parsed = self::parse_css_length( $value );
		if ( ! $parsed ) {
			return '';
		}
		$minimums = array(
			'px'  => 240,
			'vh'  => 20,
			'dvh' => 20,
			'svh' => 20,
			'rem' => 15,
		);
		$maximums = array(
			'px'  => 4000,
			'vh'  => 100,
			'dvh' => 100,
			'svh' => 100,
			'rem' => 200,
		);
		$number   = $parsed['number'];
		$unit     = $parsed['unit'];
		return $number >= $minimums[ $unit ] && $number <= $maximums[ $unit ] ? $parsed['value'] : '';
	}

	/**
	 * Validate a top-offset CSS length (theme sticky header, admin bar, …).
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Raw offset value.
	 * @return string Sanitized CSS length or empty string.
	 */
	public static function sanitize_offset( $value ) {
		$parsed = self::parse_css_length( $value );
		if ( ! $parsed ) {
			return '';
		}
		$maximums = array(
			'px'  => 1000,
			'vh'  => 50,
			'dvh' => 50,
			'svh' => 50,
			'rem' => 60,
		);
		return $parsed['number'] <= $maximums[ $parsed['unit'] ] ? $parsed['value'] : '';
	}

	/**
	 * Prevent WordPress's emoji loader from rewriting the SPA's DOM.
	 *
	 * The core emoji loader (the inline `wp-emoji-loader` module script)
	 * installs a MutationObserver that replaces emoji text nodes with
	 * `<img class="emoji">` elements anywhere in the document — including
	 * inside the React-managed SPA, whose documentation is full of emoji
	 * (checkmarks, arrows, stars). React keeps direct references to those
	 * text nodes, so the next commit (clicking a sidebar link, navigating)
	 * throws `NotFoundError: Failed to execute 'removeChild'/'insertBefore'
	 * on 'Node': The node ... is not a child of this node` and unmounts the
	 * whole app — which is why "the left panel links stopped working".
	 *
	 * The loader is printed by `_print_emoji_detection_script()` on
	 * `wp_print_footer_scripts`, which fires after `the_content` — so
	 * unhooking it here, while the shortcode/block renders, reliably
	 * prevents the observer from ever being installed on pages that embed
	 * the docs browser. Native emoji rendering in browsers is unaffected;
	 * only the legacy emoji-to-image fallback is skipped on these pages.
	 *
	 * @since 0.4.2
	 *
	 * @return void
	 */
	public static function disable_emoji_processing() {
		// Intentionally no static done-guard: the removals are idempotent and
		// cheap, and a guard would no-op when multiple shortcode/block
		// instances render (fine in production, but it also breaks test
		// isolation when other suites render the shortcode first).

		// The footer action is what actually prints the settings JSON and the
		// MutationObserver loader — removing it disables the whole pipeline.
		remove_action( 'wp_print_footer_scripts', '_print_emoji_detection_script' );

		// Back-compat removals so the legacy detection script and emoji styles
		// do not get scheduled / printed on SPA pages either.
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	}

	/**
	 * Build the SPA runtime config from settings plus per-mount overrides.
	 *
	 * Used by the shortcode/block renderer and by the route-mode front
	 * controller (which mounts the same SPA on /{base}/{slug}).
	 *
	 * @since 0.10.0
	 *
	 * @param array $args Optional overrides: section, theme, search, sidebar, home,
	 *                    layout, height, top_offset, theme_source, fullscreen,
	 *                    router, initial_route.
	 * @return array
	 */
	public static function build_config( $args = array() ) {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$args     = wp_parse_args(
			is_array( $args ) ? $args : array(),
			array(
				'section'       => 'all',
				'theme'         => 'auto',
				'search'        => 'true',
				'sidebar'       => 'true',
				'home'          => isset( $settings['default_home'] ) ? sanitize_text_field( (string) $settings['default_home'] ) : 'readme',
				'layout'        => isset( $settings['layout_mode'] ) ? (string) $settings['layout_mode'] : 'locked',
				'height'        => '',
				'top_offset'    => '',
				'theme_source'  => isset( $settings['theme_source'] ) ? (string) $settings['theme_source'] : 'auto',
				'fullscreen'    => 'false',
				'router'        => 'hash',
				'initial_route' => '',
			)
		);

		$theme = sanitize_text_field( (string) $args['theme'] );
		if ( ! in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ) {
			$theme = 'auto';
		}
		$layout = sanitize_text_field( (string) $args['layout'] );
		if ( ! in_array( $layout, array( 'locked', 'bounded', 'auto' ), true ) ) {
			$layout = 'locked';
		}
		$theme_source = sanitize_text_field( (string) $args['theme_source'] );
		if ( ! in_array( $theme_source, array( 'auto', 'nds', 'plugin' ), true ) ) {
			$theme_source = 'auto';
		}
		$router = sanitize_text_field( (string) $args['router'] );
		if ( ! in_array( $router, array( 'hash', 'memory', 'browser' ), true ) ) {
			$router = 'hash';
		}

		// Brand identity (0.17.0): resolved once and shipped to the SPA so the
		// header logo/wordmark, footer, favicon and accent can match the site.
		$brand = class_exists( 'NV_oOS_Docs_Hub_Brand' ) ? NV_oOS_Docs_Hub_Brand::to_config( NV_oOS_Docs_Hub_Brand::get() ) : array();

		// Agent-ready surfaces for the Connect AI menu. Classes are loaded by the
		// main bootstrap; the class_exists guards keep isolated shortcode tests
		// (which only require plugin + shortcode) from fataling.
		$has_routes       = class_exists( 'NV_oOS_Docs_Hub_Routes' );
		$topic_collision  = $has_routes ? NV_oOS_Docs_Hub_Routes::has_base_collision() : false;
		$markdown_enabled = $has_routes && ! $topic_collision;
		$mcp_url          = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? NV_oOS_Docs_Hub_Llms::mcp_url() : '';
		$llms_url         = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? NV_oOS_Docs_Hub_Llms::llms_url() : '';
		$markdown_base    = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? untrailingslashit( home_url( '/' . NV_oOS_Docs_Hub_Llms::route_base() ) ) : '';
		$asset_base_url   = class_exists( 'NV_oOS_Docs_Hub_Media' ) ? NV_oOS_Docs_Hub_Media::asset_base_url() : '';
		$mcp_enabled      = ! empty( $settings['mcp_enabled'] ) && '' !== $mcp_url;
		$llms_enabled     = ! empty( $settings['llms_txt_enabled'] ) && '' !== $llms_url;
		$connect_enabled  = $mcp_enabled || $llms_enabled || ( $markdown_enabled && '' !== $markdown_base );

		$route_base_path = '';
		if ( '' !== $markdown_base ) {
			$parsed          = wp_parse_url( $markdown_base );
			$route_base_path = isset( $parsed['path'] ) && '' !== (string) $parsed['path'] ? untrailingslashit( (string) $parsed['path'] ) : '/docs';
		}

		$analytics_enabled = ! empty( $settings['analytics_enabled'] );
		$feedback_enabled  = ! empty( $settings['feedback_enabled'] );
		$feedback_types    = array();
		if ( isset( $settings['feedback_types'] ) && is_array( $settings['feedback_types'] ) ) {
			$feedback_types = array_values(
				array_intersect( array( 'page', 'section', 'code' ), $settings['feedback_types'] )
			);
		}
		if ( ! in_array( 'page', $feedback_types, true ) ) {
			$feedback_types[] = 'page';
		}
		$feedback_collect_email = ! empty( $settings['feedback_collect_email'] );
		$search_page_enabled    = ! empty( $settings['search_page_enabled'] );
		$search_max_results     = isset( $settings['search_max_results'] ) ? max( 1, min( 50, (int) $settings['search_max_results'] ) ) : 20;

		// AI assistant (0.11.0). Guarded so isolated shortcode tests that only
		// load plugin + shortcode never fatal.
		$assistant_enabled  = false;
		$assistant_starters = array();
		$assistant_support  = array(
			'email' => '',
			'url'   => '',
		);
		if ( class_exists( 'NV_oOS_Docs_Hub_Assistant_Settings' ) ) {
			$assistant_enabled = NV_oOS_Docs_Hub_Assistant_Settings::is_ready( $settings );
			if ( $assistant_enabled ) {
				$assistant_starters = NV_oOS_Docs_Hub_Assistant_Settings::get_starters( $settings );
			}
			$assistant_support = NV_oOS_Docs_Hub_Assistant_Settings::get_support( $settings );
		}

		// Docs Editor (0.12.0). Only users who can edit see the admin edit link.
		$editor_enabled      = false;
		$can_edit            = false;
		$editor_url_template = '';
		if ( class_exists( 'NV_oOS_Docs_Hub_Writer' ) ) {
			$editor_enabled = NV_oOS_Docs_Hub_Writer::is_enabled( $settings );
			if ( $editor_enabled && NV_oOS_Docs_Hub_Writer::can_edit() ) {
				$can_edit            = true;
				$editor_url_template = admin_url( 'options-general.php?page=' . NV_oOS_Docs_Hub_Writer::EDITOR_PAGE_SLUG ) . '&slug={slug}';
			}
		}

		return array(
			'section'                 => sanitize_text_field( (string) $args['section'] ),
			'theme'                   => $theme,
			'search'                  => 'false' !== strtolower( sanitize_text_field( (string) $args['search'] ) ) ? 'true' : 'false',
			'sidebar'                 => 'false' !== strtolower( sanitize_text_field( (string) $args['sidebar'] ) ) ? 'true' : 'false',
			'home'                    => sanitize_text_field( (string) $args['home'] ),
			// Include the REST base URL in the per-instance data attribute so the
			// React bundle can bootstrap without relying solely on the
			// wp_localize_script global (which may be absent when the script is
			// loaded async or the global is overwritten by another instance).
			'api_url'                 => esc_url_raw( rest_url( 'nvoos-docs/v1' ) ),
			'layout'                  => $layout,
			'layout_height'           => (string) $args['height'],
			'top_offset'              => (string) $args['top_offset'],
			'theme_source'            => $theme_source,
			'fullscreen'              => 'true' === (string) $args['fullscreen'] ? 'true' : 'false',
			'enabled'                 => (bool) $connect_enabled,
			'mcp_enabled'             => (bool) $mcp_enabled,
			'llms_enabled'            => (bool) $llms_enabled,
			'markdown_enabled'        => (bool) $markdown_enabled,
			'analytics_enabled'       => (bool) $analytics_enabled,
			'feedback_enabled'        => (bool) $feedback_enabled,
			'feedback_types'          => $feedback_types,
			'feedback_collect_email'  => (bool) $feedback_collect_email,
			'search_page_enabled'     => (bool) $search_page_enabled,
			'search_max_results'      => $search_max_results,
			'assistant_enabled'       => (bool) $assistant_enabled,
			'assistant_starters'      => $assistant_starters,
			'assistant_support_email' => (string) $assistant_support['email'],
			'assistant_support_url'   => (string) $assistant_support['url'],
			'editor_enabled'          => (bool) $editor_enabled,
			'can_edit'                => (bool) $can_edit,
			'editor_url_template'     => (string) $editor_url_template,
			'mcp_url'                 => esc_url_raw( $mcp_url ),
			'llms_url'                => esc_url_raw( $llms_url ),
			'markdown_base_url'       => esc_url_raw( $markdown_base ),
			'route_base_url'          => esc_url_raw( $markdown_base ),
			'route_base_path'         => $route_base_path,
			'asset_base_url'          => esc_url_raw( $asset_base_url ),
			'router'                  => $router,
			'initial_route'           => (string) $args['initial_route'],
			'brand'                   => $brand,
			// Carried in data-config as well as the localized global so island
			// hosts and tests that only read the mount div still get the map.
			'strings'                 => self::get_strings(),
		);
	}

	/**
	 * Localize the runtime config exactly once per page-load.
	 *
	 * @since 0.3.7
	 *
	 * @param array $config Per-instance shortcode config (theme/section/etc.).
	 * @return void
	 */
	public static function localize_once( $config ) {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		self::localize_config( $config );
	}

	/**
	 * Localize a runtime config onto the `NVOOS_DOCS_HUB` global.
	 *
	 * Unlike localize_once(), this always writes the latest config — used by
	 * the self-contained route-mode document, which prints scripts directly
	 * and may build more than one config in a request (tests).
	 *
	 * @since 0.10.0
	 *
	 * @param array $config Runtime config.
	 * @return void
	 */
	public static function localize_config( $config ) {
		wp_localize_script(
			'nvoos-docs-hub',
			'NVOOS_DOCS_HUB',
			array(
				'apiUrl'        => esc_url_raw( rest_url( 'nvoos-docs/v1' ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'config'        => $config,
				'strings'       => $config['strings'] ?? self::get_strings(),
				'isRtl'         => function_exists( 'is_rtl' ) ? is_rtl() : false,
				'githubRepoUrl' => esc_url_raw( NV_oOS_Docs_Hub_Plugin::get_settings()['github_repo_url'] ?? '' ),
			)
		);
	}

	/**
	 * Build the localized UI string map consumed by the React bundle.
	 *
	 * Keys are the English source strings; values are the translated text.
	 * The SPA's `__()` helper falls back to the key when a translation is
	 * missing, so adding a new UI string only requires adding it here.
	 *
	 * @since 0.6.0
	 *
	 * @return array<string, string> Translation map keyed by English source text.
	 */
	public static function get_strings() {
		$strings = array(
			// App shell.
			'Documentation browser'                        => __( 'Documentation browser', 'nvoos-docs-hub' ),
			'No documentation pages found.'                => __( 'No documentation pages found.', 'nvoos-docs-hub' ),
			'Add Markdown files to your'                   => __( 'Add Markdown files to your', 'nvoos-docs-hub' ),
			'directory and trigger a rebuild.'             => __( 'directory and trigger a rebuild.', 'nvoos-docs-hub' ),
			'Could not load documentation'                 => __( 'Could not load documentation', 'nvoos-docs-hub' ),
			'Loading documentation'                        => __( 'Loading documentation', 'nvoos-docs-hub' ),
			'Loading documentation…'                       => __( 'Loading documentation…', 'nvoos-docs-hub' ),
			'Skip to main content'                         => __( 'Skip to main content', 'nvoos-docs-hub' ),
			'Docs'                                         => __( 'Docs', 'nvoos-docs-hub' ),
			'Open navigation'                              => __( 'Open navigation', 'nvoos-docs-hub' ),
			'Close navigation'                             => __( 'Close navigation', 'nvoos-docs-hub' ),
			'Switch to light theme'                        => __( 'Switch to light theme', 'nvoos-docs-hub' ),
			'Switch to dark theme'                         => __( 'Switch to dark theme', 'nvoos-docs-hub' ),
			'Focus mode'                                   => __( 'Focus mode', 'nvoos-docs-hub' ),
			'Enter focus mode'                             => __( 'Enter focus mode', 'nvoos-docs-hub' ),
			'Exit focus mode'                              => __( 'Exit focus mode', 'nvoos-docs-hub' ),

			// Connect AI menu.
			'Connect AI'                                   => __( 'Connect AI', 'nvoos-docs-hub' ),
			'Copy MCP server URL'                          => __( 'Copy MCP server URL', 'nvoos-docs-hub' ),
			'Copy install command'                         => __( 'Copy install command', 'nvoos-docs-hub' ),
			'View llms.txt'                                => __( 'View llms.txt', 'nvoos-docs-hub' ),
			'View this page as Markdown'                   => __( 'View this page as Markdown', 'nvoos-docs-hub' ),
			'Copy failed'                                  => __( 'Copy failed', 'nvoos-docs-hub' ),

			// Page states.
			'Loading'                                      => __( 'Loading', 'nvoos-docs-hub' ),
			'Loading…'                                     => __( 'Loading…', 'nvoos-docs-hub' ),
			'Could not load page'                          => __( 'Could not load page', 'nvoos-docs-hub' ),

			// Breadcrumbs.
			'Breadcrumb'                                   => __( 'Breadcrumb', 'nvoos-docs-hub' ),
			'Home'                                         => __( 'Home', 'nvoos-docs-hub' ),

			// Callouts.
			'Note'                                         => __( 'Note', 'nvoos-docs-hub' ),
			'Tip'                                          => __( 'Tip', 'nvoos-docs-hub' ),
			'Warning'                                      => __( 'Warning', 'nvoos-docs-hub' ),
			'Danger'                                       => __( 'Danger', 'nvoos-docs-hub' ),
			/* translators: %s: callout type label (Note, Tip, Warning or Danger). */
			'%s callout'                                   => __( '%s callout', 'nvoos-docs-hub' ),

			// Code block.
			'Copy code'                                    => __( 'Copy code', 'nvoos-docs-hub' ),
			'Copied!'                                      => __( 'Copied!', 'nvoos-docs-hub' ),
			'Copy'                                         => __( 'Copy', 'nvoos-docs-hub' ),
			'✓ Copied'                                     => __( '✓ Copied', 'nvoos-docs-hub' ),

			// Page navigation.
			'Page navigation'                              => __( 'Page navigation', 'nvoos-docs-hub' ),
			/* translators: %s: title of the previous documentation page. */
			'Previous: %s'                                 => __( 'Previous: %s', 'nvoos-docs-hub' ),
			'← Previous'                                   => __( '← Previous', 'nvoos-docs-hub' ),
			/* translators: %s: title of the next documentation page. */
			'Next: %s'                                     => __( 'Next: %s', 'nvoos-docs-hub' ),
			'Next →'                                       => __( 'Next →', 'nvoos-docs-hub' ),

			// Table of contents.
			'On this page'                                 => __( 'On this page', 'nvoos-docs-hub' ),

			// Search.
			'Search docs…'                                 => __( 'Search docs…', 'nvoos-docs-hub' ),
			'Search documentation'                         => __( 'Search documentation', 'nvoos-docs-hub' ),
			'Search results'                               => __( 'Search results', 'nvoos-docs-hub' ),
			'No results found.'                            => __( 'No results found.', 'nvoos-docs-hub' ),

			// Search results page (0.9.0).
			'Search'                                       => __( 'Search', 'nvoos-docs-hub' ),
			/* translators: %s: search query. */
			'Search results for “%s”'                      => __( 'Search results for “%s”', 'nvoos-docs-hub' ),
			/* translators: %s: search query. */
			'Search results for “%s” — Docs'               => __( 'Search results for “%s” — Docs', 'nvoos-docs-hub' ),
			/* translators: %d: number of matching results. */
			'%d results'                                   => __( '%d results', 'nvoos-docs-hub' ),
			'Searching…'                                   => __( 'Searching…', 'nvoos-docs-hub' ),
			'Enter a search term to find documentation pages.' => __( 'Enter a search term to find documentation pages.', 'nvoos-docs-hub' ),
			'Source'                                       => __( 'Source', 'nvoos-docs-hub' ),
			'Type'                                         => __( 'Type', 'nvoos-docs-hub' ),
			'Tag'                                          => __( 'Tag', 'nvoos-docs-hub' ),
			'Filter by source'                             => __( 'Filter by source', 'nvoos-docs-hub' ),
			'Filter by type'                               => __( 'Filter by type', 'nvoos-docs-hub' ),
			'Filter by tag'                                => __( 'Filter by tag', 'nvoos-docs-hub' ),
			'All sources'                                  => __( 'All sources', 'nvoos-docs-hub' ),
			'All types'                                    => __( 'All types', 'nvoos-docs-hub' ),
			'All tags'                                     => __( 'All tags', 'nvoos-docs-hub' ),
			'Clear filters'                                => __( 'Clear filters', 'nvoos-docs-hub' ),
			'Could not load search results.'               => __( 'Could not load search results.', 'nvoos-docs-hub' ),
			'Try again'                                    => __( 'Try again', 'nvoos-docs-hub' ),
			/* translators: %s: search query. */
			'No results for “%s”. Try a different search or browse the documentation.' => __( 'No results for “%s”. Try a different search or browse the documentation.', 'nvoos-docs-hub' ),
			'Go to documentation home'                     => __( 'Go to documentation home', 'nvoos-docs-hub' ),
			'Search pagination'                            => __( 'Search pagination', 'nvoos-docs-hub' ),
			/* translators: 1: current page number, 2: total pages. */
			'Page %1$d of %2$d'                            => __( 'Page %1$d of %2$d', 'nvoos-docs-hub' ),
			/* translators: 1: total number of results, 2: search query. */
			'See all %1$d results for “%2$s”'              => __( 'See all %1$d results for “%2$s”', 'nvoos-docs-hub' ),

			// Sidebar.
			'Documentation navigation'                     => __( 'Documentation navigation', 'nvoos-docs-hub' ),
			'No documents indexed yet.'                    => __( 'No documents indexed yet.', 'nvoos-docs-hub' ),

			// Not found.
			'Page Not Found'                               => __( 'Page Not Found', 'nvoos-docs-hub' ),
			'No documentation page exists for:'            => __( 'No documentation page exists for:', 'nvoos-docs-hub' ),
			'← Back to documentation home'                 => __( '← Back to documentation home', 'nvoos-docs-hub' ),

			// Page footer.
			'Last updated:'                                => __( 'Last updated:', 'nvoos-docs-hub' ),
			'Edit this page on GitHub (opens in a new tab)' => __( 'Edit this page on GitHub (opens in a new tab)', 'nvoos-docs-hub' ),
			'✏ Edit on GitHub'                             => __( '✏ Edit on GitHub', 'nvoos-docs-hub' ),
			'Edit this page'                               => __( 'Edit this page', 'nvoos-docs-hub' ),
			'✏ Edit this page'                             => __( '✏ Edit this page', 'nvoos-docs-hub' ),
			'Edit this page in the Docs Editor (opens in a new tab)' => __( 'Edit this page in the Docs Editor (opens in a new tab)', 'nvoos-docs-hub' ),

			// Page metadata.
			'Verified'                                     => __( 'Verified', 'nvoos-docs-hub' ),
			'Expired'                                      => __( 'Expired', 'nvoos-docs-hub' ),
			'Outdated'                                     => __( 'Outdated', 'nvoos-docs-hub' ),
			'Not verified'                                 => __( 'Not verified', 'nvoos-docs-hub' ),
			/* translators: %s: verification status label (Verified, Expired, Outdated or Not verified). */
			'Verification status: %s'                      => __( 'Verification status: %s', 'nvoos-docs-hub' ),
			/* translators: %s: page owner / team name. */
			'Owner: %s'                                    => __( 'Owner: %s', 'nvoos-docs-hub' ),
			/* translators: %s: verification expiry date. */
			'Expires: %s'                                  => __( 'Expires: %s', 'nvoos-docs-hub' ),
			/* translators: %d: estimated reading time in minutes. */
			'%d min read'                                  => __( '%d min read', 'nvoos-docs-hub' ),
			/* translators: %s: documentation page title. */
			'%s — Docs'                                    => __( '%s — Docs', 'nvoos-docs-hub' ),

			// Feedback widgets.
			'Was this page helpful?'                       => __( 'Was this page helpful?', 'nvoos-docs-hub' ),
			'Was this section helpful?'                    => __( 'Was this section helpful?', 'nvoos-docs-hub' ),
			'Was this code helpful?'                       => __( 'Was this code helpful?', 'nvoos-docs-hub' ),
			'Thanks for your feedback'                     => __( 'Thanks for your feedback', 'nvoos-docs-hub' ),
			'Yes, this was helpful'                        => __( 'Yes, this was helpful', 'nvoos-docs-hub' ),
			'No, this was not helpful'                     => __( 'No, this was not helpful', 'nvoos-docs-hub' ),
			'👍 Yes'                                        => __( '👍 Yes', 'nvoos-docs-hub' ),
			'👎 No'                                         => __( '👎 No', 'nvoos-docs-hub' ),
			'👍'                                            => __( '👍', 'nvoos-docs-hub' ),
			'👎'                                            => __( '👎', 'nvoos-docs-hub' ),
			'Add a comment (optional)'                     => __( 'Add a comment (optional)', 'nvoos-docs-hub' ),
			'Tell us what could be better…'                => __( 'Tell us what could be better…', 'nvoos-docs-hub' ),
			'Email (optional)'                             => __( 'Email (optional)', 'nvoos-docs-hub' ),
			'Submit feedback'                              => __( 'Submit feedback', 'nvoos-docs-hub' ),
			'Could not submit feedback. Please try again.' => __( 'Could not submit feedback. Please try again.', 'nvoos-docs-hub' ),
			'Page feedback'                                => __( 'Page feedback', 'nvoos-docs-hub' ),

			// AI assistant (0.11.0).
			'Ask AI'                                       => __( 'Ask AI', 'nvoos-docs-hub' ),
			'Ask about this page'                          => __( 'Ask about this page', 'nvoos-docs-hub' ),
			'Documentation assistant'                      => __( 'Documentation assistant', 'nvoos-docs-hub' ),
			'Close assistant'                              => __( 'Close assistant', 'nvoos-docs-hub' ),
			'Ask a question about the documentation'       => __( 'Ask a question about the documentation', 'nvoos-docs-hub' ),
			'Ask a question about the docs…'               => __( 'Ask a question about the docs…', 'nvoos-docs-hub' ),
			'Send'                                         => __( 'Send', 'nvoos-docs-hub' ),
			'Thinking…'                                    => __( 'Thinking…', 'nvoos-docs-hub' ),
			'Answers are generated from these docs; verify critical details.' => __( 'Answers are generated from these docs; verify critical details.', 'nvoos-docs-hub' ),
			'Sources'                                      => __( 'Sources', 'nvoos-docs-hub' ),
			'Try asking:'                                  => __( 'Try asking:', 'nvoos-docs-hub' ),
			/* translators: %s: documentation page title. */
			'Using page context: %s'                       => __( 'Using page context: %s', 'nvoos-docs-hub' ),
			'Including the selected text.'                 => __( 'Including the selected text.', 'nvoos-docs-hub' ),
			'Need more help?'                              => __( 'Need more help?', 'nvoos-docs-hub' ),
			'Contact support'                              => __( 'Contact support', 'nvoos-docs-hub' ),
			'Could not get an answer. Please try again.'   => __( 'Could not get an answer. Please try again.', 'nvoos-docs-hub' ),
			'Too many questions right now. Please wait a moment and try again.' => __( 'Too many questions right now. Please wait a moment and try again.', 'nvoos-docs-hub' ),
			'Yes, this answer was helpful'                 => __( 'Yes, this answer was helpful', 'nvoos-docs-hub' ),
			'No, this answer was not helpful'              => __( 'No, this answer was not helpful', 'nvoos-docs-hub' ),
			'Assistant'                                    => __( 'Assistant', 'nvoos-docs-hub' ),
			'You'                                          => __( 'You', 'nvoos-docs-hub' ),
		);

		/**
		 * Filter the localized UI string map for the Docs Hub SPA.
		 *
		 * @since 0.6.0
		 *
		 * @param array<string, string> $strings Map keyed by English source text.
		 */
		return apply_filters( 'nvoos_docs_hub_ui_strings', $strings );
	}

	/**
	 * Enqueue the SPA JavaScript and CSS bundles.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		static $registered = false;
		if ( $registered ) {
			// wp_enqueue_* are idempotent, but skipping the second pair of
			// register calls saves a few microseconds and silences potential
			// "already registered" notices on hosts that flip them on.
			wp_enqueue_style( 'nvoos-docs-hub' );
			wp_enqueue_script( 'nvoos-docs-hub' );
			return;
		}
		$registered = true;

		$js_path  = NVOOS_DOCS_HUB_PATH . 'assets/dist/docs-hub.js';
		$css_path = NVOOS_DOCS_HUB_PATH . 'assets/dist/docs-hub.css';
		$js_ver   = file_exists( $js_path ) ? filemtime( $js_path ) : NVOOS_DOCS_HUB_VERSION;
		$css_ver  = file_exists( $css_path ) ? filemtime( $css_path ) : NVOOS_DOCS_HUB_VERSION;

		wp_register_style(
			'nvoos-docs-hub',
			NVOOS_DOCS_HUB_URL . 'assets/dist/docs-hub.css',
			array(),
			$css_ver
		);

		// React and ReactDOM come from WordPress's registered script handles
		// (enqueued since WP 5.0) instead of being bundled — Plugin Check flags
		// inlined react-dom, and this follows WordPress's React upgrades.
		wp_register_script(
			'nvoos-docs-hub',
			NVOOS_DOCS_HUB_URL . 'assets/dist/docs-hub.js',
			array( 'react', 'react-dom' ),
			$js_ver,
			true
		);

		wp_enqueue_style( 'nvoos-docs-hub' );
		wp_enqueue_script( 'nvoos-docs-hub' );
	}
}
