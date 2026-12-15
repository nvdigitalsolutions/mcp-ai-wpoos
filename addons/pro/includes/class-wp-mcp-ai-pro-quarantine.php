<?php
/**
 * Quarantine store (Proposal 198 WS5).
 *
 * Persists {@see \Nvoos\Core\Domain\ValueObject\QuarantineRecord} entries. One
 * non-autoloaded option holds the map; there is no new table because the state
 * is small, read on every guarded tool call, and already cached by WordPress's
 * options API.
 *
 * The registry in `lib/core` owns TTL and expiry. This class only stores and
 * hydrates, and it drops a malformed record rather than throwing: one corrupt
 * entry must not take the whole policy surface down.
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

if ( ! interface_exists( '\Nvoos\Core\Domain\Contract\QuarantineStoreInterface' ) ) {
	return;
}

/**
 * Option-backed quarantine store.
 *
 * @since 3.6.0
 */
class WP_MCP_AI_Pro_Quarantine implements \Nvoos\Core\Domain\Contract\QuarantineStoreInterface {

	/**
	 * Option name.
	 */
	const OPTION = 'wp_mcp_ai_quarantine_records';

	/**
	 * Maximum number of records retained.
	 */
	const MAX_ENTRIES = 200;

	/**
	 * Read the record for a principal.
	 *
	 * @param string $principal Principal key.
	 * @return \Nvoos\Core\Domain\ValueObject\QuarantineRecord|null
	 */
	public function find( string $principal ): ?\Nvoos\Core\Domain\ValueObject\QuarantineRecord {
		$principal = $this->normalise_principal( $principal );

		if ( '' === $principal ) {
			return null;
		}

		$map = $this->load();

		if ( ! isset( $map[ $principal ] ) || ! is_array( $map[ $principal ] ) ) {
			return null;
		}

		try {
			return \Nvoos\Core\Domain\ValueObject\QuarantineRecord::fromArray( $map[ $principal ] );
		} catch ( \InvalidArgumentException $exception ) {
			unset( $exception );

			return null;
		}
	}

	/**
	 * Store or replace a record.
	 *
	 * @param \Nvoos\Core\Domain\ValueObject\QuarantineRecord $record Record.
	 * @return void
	 */
	public function save( \Nvoos\Core\Domain\ValueObject\QuarantineRecord $record ): void {
		$principal = $this->normalise_principal( $record->principal );

		if ( '' === $principal ) {
			return;
		}

		$map               = $this->load();
		$map[ $principal ] = $record->toArray();

		$this->save_map( $this->bound( $map ) );
	}

	/**
	 * Remove a record.
	 *
	 * @param string $principal Principal key.
	 * @return void
	 */
	public function delete( string $principal ): void {
		$principal = $this->normalise_principal( $principal );

		if ( '' === $principal ) {
			return;
		}

		$map = $this->load();

		if ( ! isset( $map[ $principal ] ) ) {
			return;
		}

		unset( $map[ $principal ] );

		$this->save_map( $map );
	}

	/**
	 * {@inheritDoc}
	 */
	public function all(): array {
		$records = array();

		foreach ( $this->load() as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			try {
				$records[] = \Nvoos\Core\Domain\ValueObject\QuarantineRecord::fromArray( $entry );
			} catch ( \InvalidArgumentException $exception ) {
				unset( $exception );
			}
		}

		return $records;
	}

	/**
	 * Delete every record. Operator escape hatch after a bad import.
	 */
	public function flush(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Load the stored map.
	 *
	 * @return array<string, array<string,mixed>>
	 */
	private function load(): array {
		$map = get_option( self::OPTION, array() );

		return is_array( $map ) ? $map : array();
	}

	/**
	 * Persist the map without autoloading it.
	 *
	 * @param array<string, array<string,mixed>> $map Map to persist.
	 * @return void
	 */
	private function save_map( array $map ): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $map, '', false );

			return;
		}

		update_option( self::OPTION, $map, false );
	}

	/**
	 * Keep the newest entries, judged by creation time.
	 *
	 * @param array<string, array<string,mixed>> $map Map.
	 * @return array<string, array<string,mixed>>
	 */
	private function bound( array $map ): array {
		if ( count( $map ) <= self::MAX_ENTRIES ) {
			return $map;
		}

		uasort(
			$map,
			static function ( $left, $right ) {
				return ( (int) ( $left['created_at'] ?? 0 ) ) <=> ( (int) ( $right['created_at'] ?? 0 ) );
			}
		);

		return array_slice( $map, -self::MAX_ENTRIES, null, true );
	}

	/**
	 * Sanitise a principal key.
	 *
	 * @param string $principal Candidate principal.
	 * @return string
	 */
	private function normalise_principal( string $principal ): string {
		return trim( $principal );
	}
}
