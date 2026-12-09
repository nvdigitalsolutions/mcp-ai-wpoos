<?php
/**
 * Chat option resolution for the `wp mcp-ai chat` command.
 *
 * @package WP_MCP_AI
 * @since   1.2.32
 * @author  NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_CLI_Chat_Options' ) ) {

	/**
	 * Resolve the options handed to the language-model router.
	 *
	 * Precedence, highest first:
	 *
	 * 1. An explicit CLI flag (`--provider`, `--model`, `--temperature`,
	 *    `--max-tokens`).
	 * 2. The assistant's stored configuration.
	 * 3. The router's own default.
	 *
	 * This mirrors the configuration ladder used by most command-line tools
	 * (flag > environment/registry > config > default) and, critically, stops
	 * the command from ignoring a configured assistant. Without the middle
	 * tier the router receives neither provider nor model and walks its
	 * provider priority list instead, so an assistant pinned to Gemini can
	 * silently answer from whichever provider happens to be first.
	 *
	 * Deliberately free of WP-CLI dependencies, because the command class
	 * returns early when `WP_CLI` is undefined and therefore cannot be
	 * loaded under PHPUnit. This class is unit tested on its own.
	 *
	 * @since 1.2.32
	 */
	class WP_MCP_AI_CLI_Chat_Options {

		/**
		 * Resolve router options from CLI arguments and assistant config.
		 *
		 * @since 1.2.32
		 *
		 * @param array $assoc_args Associative CLI arguments ($assoc_args).
		 * @param array $assistant  Assistant config from get_assistant_config().
		 * @return array Options for WP_MCP_AI_Language_Model_Router::create_chat_completion().
		 */
		public static function resolve( array $assoc_args, array $assistant ) {
			$options = array();

			// Temperature: explicit flag, then the assistant, else leave it to the router.
			$temperature = null;
			if ( isset( $assoc_args['temperature'] ) && '' !== $assoc_args['temperature'] ) {
				$temperature = (float) $assoc_args['temperature'];
			} elseif ( isset( $assistant['temperature'] ) && '' !== $assistant['temperature'] && null !== $assistant['temperature'] ) {
				$temperature = (float) $assistant['temperature'];
			}

			if ( null !== $temperature ) {
				$options['temperature'] = $temperature;
			}

			// Output cap.
			if ( isset( $assoc_args['max-tokens'] ) && '' !== $assoc_args['max-tokens'] ) {
				$options['max_completion_tokens'] = absint( $assoc_args['max-tokens'] );
			}

			// Model: explicit flag, then the assistant.
			$model = isset( $assoc_args['model'] ) ? sanitize_text_field( (string) $assoc_args['model'] ) : '';
			if ( '' === $model && ! empty( $assistant['model'] ) ) {
				$model = sanitize_text_field( (string) $assistant['model'] );
			}

			if ( '' !== $model ) {
				$options['model'] = $model;
			}

			// Provider: explicit flag, then the assistant.
			$provider = isset( $assoc_args['provider'] ) ? sanitize_key( (string) $assoc_args['provider'] ) : '';
			if ( '' === $provider && ! empty( $assistant['provider'] ) ) {
				$provider = sanitize_key( (string) $assistant['provider'] );
			}

			if ( '' !== $provider ) {
				$options['provider'] = $provider;
			}

			return $options;
		}
	}
}
