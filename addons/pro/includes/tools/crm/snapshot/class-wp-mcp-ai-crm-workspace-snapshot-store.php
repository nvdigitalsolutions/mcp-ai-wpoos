<?php
/**
 * Workspace snapshot store — one option document for every workspace.
 *
 * The shared import service decides what to create, update or skip; this class
 * only persists the applied map. A workspace id is normalised to a stable key
 * so two callers that spell the same estate differently do not fork its store,
 * and the document is size-checked so a bundle cannot quietly bloat the option
 * table.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- WorkspaceSnapshotStoreInterface declares camelCase parameters; keep the contract names.

use Nvoos\Core\Domain\Contract\WorkspaceSnapshotStoreInterface;
use Nvoos\Core\Domain\Crm\WorkspaceSnapshot;

/**
 * Option-backed workspace snapshot store implementing the core contract.
 *
 * @since 3.5.0
 */
final class WP_MCP_AI_CRM_Workspace_Snapshot_Store implements WorkspaceSnapshotStoreInterface {

	/**
	 * Option key holding every workspace snapshot.
	 *
	 * @var string
	 */
	const OPTION = 'wp_mcp_ai_crm_workspace_snapshots';

	/**
	 * Storage schema version.
	 *
	 * @var int
	 */
	const SCHEMA = 1;

	/**
	 * Largest document the option may hold, in bytes.
	 *
	 * Configuration only: a bundle that needs more than a megabyte is not a
	 * workspace snapshot, and refusing it keeps the option table honest.
	 *
	 * @var int
	 */
	const MAX_BYTES = 1048576;

	/**
	 * Whether the shared domain is present.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return class_exists( WorkspaceSnapshot::class )
			&& interface_exists( WorkspaceSnapshotStoreInterface::class );
	}

	/**
	 * Read the stored document, tolerating a missing or corrupt option.
	 *
	 * @return array{version: int, workspaces: array<string, array<string, mixed>>}
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$workspaces = isset( $stored['workspaces'] ) && is_array( $stored['workspaces'] ) ? $stored['workspaces'] : array();

		return array(
			'version'    => isset( $stored['version'] ) ? (int) $stored['version'] : self::SCHEMA,
			'workspaces' => $workspaces,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $workspaceId Workspace id.
	 * @return array<string, array<string, mixed>>
	 */
	public function sections( string $workspaceId ): array {
		$key = self::workspace_key( $workspaceId );

		if ( '' === $key ) {
			return array();
		}

		$all = self::all();
		$row = isset( $all['workspaces'][ $key ] ) && is_array( $all['workspaces'][ $key ] ) ? $all['workspaces'][ $key ] : array();

		$sections = isset( $row['sections'] ) && is_array( $row['sections'] ) ? $row['sections'] : array();

		$clean = array();

		foreach ( $sections as $section => $records ) {
			if ( is_string( $section ) && '' !== $section && is_array( $records ) ) {
				$clean[ $section ] = $records;
			}
		}

		return $clean;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string                              $workspaceId Workspace id.
	 * @param array<string, array<string, mixed>> $sections    Sections to persist.
	 * @param array<string, mixed>                $unknown     Unknown sections.
	 * @throws InvalidArgumentException When the id is empty or the document is too large.
	 */
	public function persist( string $workspaceId, array $sections, array $unknown ): void {
		$key = self::workspace_key( $workspaceId );

		if ( '' === $key ) {
			throw new InvalidArgumentException( 'A workspace id is required.' );
		}

		$all        = self::all();
		$workspaces = $all['workspaces'];

		$workspaces[ $key ] = array(
			'sections'   => $sections,
			'unknown'    => $unknown,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);

		$document = array(
			'version'    => self::SCHEMA,
			'workspaces' => $workspaces,
		);

		if ( strlen( (string) maybe_serialize( $document ) ) > self::MAX_BYTES ) {
			throw new InvalidArgumentException( 'The workspace snapshot is larger than the 1 MB store limit.' );
		}

		update_option( self::OPTION, $document, false );
	}

	/**
	 * Normalise a workspace id to a stable storage key.
	 *
	 * Lowercase, runs of unsupported characters collapse to a hyphen, and the
	 * result is capped at 100 characters.
	 *
	 * @param string $workspaceId Workspace id.
	 * @return string
	 */
	public static function workspace_key( string $workspaceId ) {
		$key = strtolower( trim( $workspaceId ) );
		$key = preg_replace( '/[^a-z0-9_.-]+/', '-', $key );
		$key = is_string( $key ) ? trim( $key, '.-_' ) : '';

		return substr( $key, 0, 100 );
	}
}
