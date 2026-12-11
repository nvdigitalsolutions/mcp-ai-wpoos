<?php
/**
 * Content trust metadata store (Proposal 198 WS5).
 *
 * Persists the {@see \Nvoos\Core\Domain\ValueObject\ContentTrust} label attached
 * to shared-state records — a Paper Store entry, a memory capture, a peer
 * payload — so the reader knows where the content came from long after the turn
 * that wrote it has ended.
 *
 * Storage is a single non-autoloaded option keyed by the record key. No new
 * table: the volume is one small row per annotated record, and a table would be
 * schema debt for a lookup that is always by exact key.
 *
 * The map is bounded. Trust metadata is useful for as long as the record it
 * describes; unbounded growth is how a label store becomes a leak. On write the
 * oldest entries are dropped past {@see self::MAX_ENTRIES}.
 *
 * A malformed stored label reads as null, not as a repaired one. Null has a
 * defined meaning at every call site — untrusted for non-user sources — while a
 * repaired label would invent provenance.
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

if ( ! interface_exists( '\Nvoos\Core\Domain\Contract\TrustMetadataStoreInterface' ) ) {
	return;
}

/**
 * Option-backed trust metadata store.
 *
 * @since 3.6.0
 */
class WP_MCP_AI_Pro_Trust_Store implements \Nvoos\Core\Domain\Contract\TrustMetadataStoreInterface {

	/**
	 * Option name.
	 */
	const OPTION = 'wp_mcp_ai_content_trust';

	/**
	 * Maximum number of labels retained.
	 */
	const MAX_ENTRIES = 500;

	/**
	 * Maximum key length.
	 */
	const MAX_KEY_LENGTH = 191;

	/**
	 * Store or replace the label for a key.
	 *
	 * @param string                                      $key   Record key.
	 * @param \Nvoos\Core\Domain\ValueObject\ContentTrust $trust Label.
	 * @return void
	 */
	public function write( string $key, \Nvoos\Core\Domain\ValueObject\ContentTrust $trust ): void {
		$key = $this->normalise_key( $key );

		if ( '' === $key ) {
			return;
		}

		$map         = $this->load();
		$map[ $key ] = array(
			'trust'     => $trust->toArray(),
			'stored_at' => time(),
		);

		$this->save( $this->bound( $map ) );
	}

	/**
	 * Read a label, or null when none is stored.
	 *
	 * @param string $key Record key.
	 * @return \Nvoos\Core\Domain\ValueObject\ContentTrust|null
	 */
	public function read( string $key ): ?\Nvoos\Core\Domain\ValueObject\ContentTrust {
		$key = $this->normalise_key( $key );

		if ( '' === $key ) {
			return null;
		}

		$map = $this->load();

		if ( ! isset( $map[ $key ]['trust'] ) || ! is_array( $map[ $key ]['trust'] ) ) {
			return null;
		}

		try {
			return \Nvoos\Core\Domain\ValueObject\ContentTrust::fromArray( $map[ $key ]['trust'] );
		} catch ( \InvalidArgumentException $exception ) {
			unset( $exception );

			return null;
		}
	}

	/**
	 * Remove a label.
	 *
	 * @param string $key Record key.
	 * @return void
	 */
	public function forget( string $key ): void {
		$key = $this->normalise_key( $key );

		if ( '' === $key ) {
			return;
		}

		$map = $this->load();

		if ( ! isset( $map[ $key ] ) ) {
			return;
		}

		unset( $map[ $key ] );

		$this->save( $map );
	}

	/**
	 * Drop every label. Operator escape hatch, e.g. after a bad import.
	 */
	public function flush(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Number of stored labels.
	 */
	public function count(): int {
		return count( $this->load() );
	}

	/**
	 * Load the stored map.
	 *
	 * @return array<string, array{trust: array<string,mixed>, stored_at: int}>
	 */
	private function load(): array {
		$map = get_option( self::OPTION, array() );

		return is_array( $map ) ? $map : array();
	}

	/**
	 * Persist the map without autoloading it.
	 *
	 * @param array<string, array{trust: array<string,mixed>, stored_at: int}> $map Map to persist.
	 * @return void
	 */
	private function save( array $map ): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $map, '', false );

			return;
		}

		update_option( self::OPTION, $map, false );
	}

	/**
	 * Keep the newest entries.
	 *
	 * @param array<string, array{trust: array<string,mixed>, stored_at: int}> $map Map.
	 * @return array<string, array{trust: array<string,mixed>, stored_at: int}>
	 */
	private function bound( array $map ): array {
		if ( count( $map ) <= self::MAX_ENTRIES ) {
			return $map;
		}

		uasort(
			$map,
			static function ( $left, $right ) {
				return ( (int) ( $left['stored_at'] ?? 0 ) ) <=> ( (int) ( $right['stored_at'] ?? 0 ) );
			}
		);

		return array_slice( $map, -self::MAX_ENTRIES, null, true );
	}

	/**
	 * Sanitise a record key.
	 *
	 * @param string $key Candidate key.
	 * @return string
	 */
	private function normalise_key( string $key ): string {
		$key = trim( $key );

		if ( '' === $key ) {
			return '';
		}

		return substr( $key, 0, self::MAX_KEY_LENGTH );
	}
}
