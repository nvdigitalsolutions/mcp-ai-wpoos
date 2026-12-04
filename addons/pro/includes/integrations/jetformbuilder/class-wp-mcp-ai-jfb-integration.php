<?php
/**
 * JetFormBuilder Integration Bootstrap
 *
 * Registers the NV oOS actions with JetFormBuilder and enqueues their
 * action-editor scripts. Loaded by the Pro module registry only when
 * JetFormBuilder's action base class is available.
 *
 * @package   WP_MCP_AI_Pro
 * @subpackage Integrations\JetFormBuilder
 * @since     2.4.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wp-mcp-ai-jfb-action-helpers.php';

/**
 * Wires the NV oOS actions into JetFormBuilder.
 *
 * @since 2.4.0
 */
class WP_MCP_AI_JFB_Integration {

	/**
	 * Sync action editor script handle.
	 *
	 * @since 2.4.0
	 * @var string
	 */
	const EDITOR_HANDLE = 'wp-mcp-ai-jfb-nvoos-sync';

	/**
	 * Reservation action editor script handle.
	 *
	 * @since 2.4.0
	 * @var string
	 */
	const RESERVATION_EDITOR_HANDLE = 'wp-mcp-ai-jfb-nvoos-reservation';

	/**
	 * Register hooks.
	 *
	 * @since 2.4.0
	 * @return void
	 */
	public static function init() {
		add_action( 'jet-form-builder/actions/register', array( __CLASS__, 'register_actions' ) );
		add_action( 'jet-form-builder/editor-assets/before', array( __CLASS__, 'enqueue_editor_assets' ) );
	}

	/**
	 * Register the actions with the JFB action manager.
	 *
	 * The action classes are required here, not at plugin-load time: this
	 * callback only fires once JetFormBuilder is loaded, so activation order
	 * cannot leave the integration silently disabled by an early class_exists()
	 * probe.
	 *
	 * @since 2.4.0
	 *
	 * @param object $manager JFB action manager.
	 * @return void
	 */
	public static function register_actions( $manager ) {
		if ( ! is_object( $manager ) || ! method_exists( $manager, 'register_action_type' ) ) {
			return;
		}

		$actions = array(
			'WP_MCP_AI_JFB_Action_Nvoos_Sync'        => 'class-wp-mcp-ai-jfb-action-nvoos-sync.php',
			'WP_MCP_AI_JFB_Action_Nvoos_Reservation' => 'class-wp-mcp-ai-jfb-action-reservation.php',
		);

		foreach ( $actions as $action_class => $action_file ) {
			if ( ! class_exists( $action_class ) ) {
				$path = __DIR__ . '/' . $action_file;

				if ( ! file_exists( $path ) ) {
					continue;
				}

				require_once $path;
			}

			if ( class_exists( $action_class ) ) {
				$manager->register_action_type( new $action_class() );
			}
		}
	}

	/**
	 * Enqueue the action-editor scripts on JFB editor screens.
	 *
	 * `jet-fb-components` is required — it exposes window.jfb. The v2 editor
	 * handles are added only when registered, because older JFB versions do
	 * not ship them and an unconditional dependency would break loading.
	 *
	 * @since 2.4.0
	 * @return void
	 */
	public static function enqueue_editor_assets() {
		$dependencies = array(
			'jet-fb-components',
			'wp-element',
			'wp-components',
			'wp-i18n',
		);

		foreach ( array( 'jet-fb-actions-v2', 'jet-fb-blocks-v2-to-actions-v2' ) as $maybe_dependency ) {
			if ( wp_script_is( $maybe_dependency, 'registered' ) ) {
				$dependencies[] = $maybe_dependency;
			}
		}

		$scripts = array(
			self::EDITOR_HANDLE             => 'nvoos-sync-editor.js',
			self::RESERVATION_EDITOR_HANDLE => 'nvoos-reservation-editor.js',
		);

		foreach ( $scripts as $handle => $file ) {
			wp_enqueue_script(
				$handle,
				WP_MCP_AI_PRO_URL . 'assets/js/' . $file,
				$dependencies,
				WP_MCP_AI_PRO_VERSION,
				true
			);

			if ( function_exists( 'wp_set_script_translations' ) ) {
				wp_set_script_translations( $handle, 'mcp-ai-wpoos-pro' );
			}
		}
	}
}
