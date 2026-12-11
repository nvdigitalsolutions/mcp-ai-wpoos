<?php
/**
 * Shared-state trust adapters (Proposal 198 WS5).
 *
 * The core runtime labels content it reads during a turn. This class labels
 * content at the Pro stores where it is *written*, so the label survives the
 * turn that produced it:
 *
 *  - a memory capture gets a label keyed `memory:<context_id>`;
 *  - a mesh peer connection gets a label keyed `peer:<url>`, so content later
 *    attributed to that peer has a recorded origin;
 *  - the Paper Store driver labels each record it writes (see
 *    `WP_MCP_AI_Paper_Markdown_Yaml_Driver::write()`).
 *
 * Everything is inert unless `wp_mcp_ai_shared_state_trust_enabled` returns
 * true. The flag is a filter rather than a setting because the proposal's
 * rollout stages this workstream: annotate first, enforce later. A site that
 * never flips the filter writes no labels and behaves exactly as before.
 *
 * A capture whose source is not explicitly `user` is labelled `tool`, which is
 * tainted. Guessing that an unknown source is a user would be the one error the
 * label exists to prevent.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.6.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Pro_Trust_Store' ) ) {
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-pro-trust-store.php';
}

/**
 * Writes trust labels for Pro shared-state stores.
 *
 * @since 3.6.0
 */
class WP_MCP_AI_Pro_Trust_Adapters {

	/**
	 * Whether the workstream is enabled for this site.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		/**
		 * Filter whether shared-state trust annotation is enabled.
		 *
		 * @param bool $enabled Default false.
		 */
		return (bool) apply_filters( 'wp_mcp_ai_shared_state_trust_enabled', false );
	}

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'wp_mcp_ai_memory_stored', array( __CLASS__, 'annotate_memory' ), 10, 1 );
		add_action( 'wp_mcp_ai_pro_remote_site_saved', array( __CLASS__, 'annotate_peer' ), 10, 2 );
	}

	/**
	 * Label a memory capture.
	 *
	 * @param array $record Normalised, stored capture.
	 */
	public static function annotate_memory( $record ): void {
		if ( ! self::enabled() || ! is_array( $record ) ) {
			return;
		}

		if ( ! class_exists( '\Nvoos\Core\Domain\ValueObject\ContentTrust' ) ) {
			return;
		}

		$context_id = isset( $record['context_id'] ) ? (string) $record['context_id'] : '';

		if ( '' === $context_id ) {
			return;
		}

		$source    = isset( $record['source'] ) ? (string) $record['source'] : '';
		$namespace = isset( $record['wing'] ) ? (string) $record['wing'] : '';

		$trust = 'user' === $source
			? \Nvoos\Core\Domain\ValueObject\ContentTrust::user( $source, $namespace )
			: \Nvoos\Core\Domain\ValueObject\ContentTrust::tool( $source, $namespace );

		( new WP_MCP_AI_Pro_Trust_Store() )->write( 'memory:' . $context_id, $trust );
	}

	/**
	 * Label a mesh peer connection.
	 *
	 * The connection is not content, but it is the origin every later payload
	 * from that peer inherits. Recording it once means a reader does not have to
	 * trust an unlabelled URL.
	 *
	 * @param string $connection_id Connection ID.
	 * @param array  $connection    Connection data.
	 */
	public static function annotate_peer( $connection_id, $connection ): void {
		unset( $connection_id );

		if ( ! self::enabled() || ! is_array( $connection ) ) {
			return;
		}

		if ( ! class_exists( '\Nvoos\Core\Domain\ValueObject\ContentTrust' ) ) {
			return;
		}

		if ( ! isset( $connection['connection_type'] ) || 'mesh_peer' !== $connection['connection_type'] ) {
			return;
		}

		$url = isset( $connection['url'] ) ? (string) $connection['url'] : '';

		if ( '' === $url ) {
			return;
		}

		( new WP_MCP_AI_Pro_Trust_Store() )->write(
			'peer:' . $url,
			\Nvoos\Core\Domain\ValueObject\ContentTrust::peer( $url, 'mesh_peer' )
		);
	}
}
