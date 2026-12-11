<?php
/**
 * Concept ruler store (Proposal 198 WS7).
 *
 * Persists the {@see \Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler} for each
 * concept — the anchor-derived direction and its quantile bounds — so a host can
 * score memory salience without rebuilding the ruler on every request.
 *
 * Storage is a single non-autoloaded option keyed by concept. One ruler per
 * concept, latest wins: a stale ruler still produces a confident score, which is
 * worse than having none.
 *
 * The map is bounded. Rulers are small, but an unbounded option is still a leak;
 * on write the oldest entries are dropped past {@see self::MAX_ENTRIES}.
 *
 * A malformed stored ruler reads as null, not as a repaired one. The value
 * object requires a model, version, bounds, and anchor hash; inventing any of
 * them would make the ruler look more auditable than the record allows.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.8.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( '\Nvoos\Core\Domain\Contract\ConceptRulerStoreInterface' ) ) {
	return;
}

/**
 * Option-backed concept ruler store.
 *
 * @since 3.8.0
 */
class WP_MCP_AI_Concept_Ruler_Store implements \Nvoos\Core\Domain\Contract\ConceptRulerStoreInterface {

	/**
	 * Option name.
	 */
	const OPTION = 'wp_mcp_ai_concept_rulers';

	/**
	 * Maximum number of rulers retained.
	 */
	const MAX_ENTRIES = 100;

	/**
	 * Maximum concept length.
	 */
	const MAX_CONCEPT_LENGTH = 191;

	/**
	 * Read the ruler for a concept, or null when none is usable.
	 *
	 * @param string $concept Concept name.
	 * @return \Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler|null
	 */
	public function find( string $concept ): ?\Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler {
		$concept = $this->normalise_concept( $concept );

		if ( '' === $concept ) {
			return null;
		}

		$map = $this->load();

		if ( ! isset( $map[ $concept ]['ruler'] ) || ! is_array( $map[ $concept ]['ruler'] ) ) {
			return null;
		}

		try {
			return \Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler::fromArray( $map[ $concept ]['ruler'] );
		} catch ( \InvalidArgumentException $exception ) {
			unset( $exception );

			return null;
		}
	}

	/**
	 * Store or replace the ruler for its concept.
	 *
	 * @param \Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler $ruler Ruler.
	 * @return void
	 */
	public function save( \Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler $ruler ): void {
		$concept = $this->normalise_concept( $ruler->concept() );

		if ( '' === $concept ) {
			return;
		}

		$map             = $this->load();
		$map[ $concept ] = array(
			'ruler'     => $ruler->toArray(),
			'stored_at' => time(),
		);

		$this->save_map( $this->bound( $map ) );
	}

	/**
	 * Remove the ruler for a concept.
	 *
	 * @param string $concept Concept name.
	 * @return void
	 */
	public function delete( string $concept ): void {
		$concept = $this->normalise_concept( $concept );

		if ( '' === $concept ) {
			return;
		}

		$map = $this->load();

		if ( ! isset( $map[ $concept ] ) ) {
			return;
		}

		unset( $map[ $concept ] );

		$this->save_map( $map );
	}

	/**
	 * Every stored ruler that can be hydrated.
	 *
	 * @return list<\Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler>
	 */
	public function all(): array {
		$rulers = array();

		foreach ( $this->load() as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['ruler'] ) || ! is_array( $entry['ruler'] ) ) {
				continue;
			}

			try {
				$rulers[] = \Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler::fromArray( $entry['ruler'] );
			} catch ( \InvalidArgumentException $exception ) {
				unset( $exception );
			}
		}

		return $rulers;
	}

	/**
	 * Drop every ruler. Operator escape hatch, e.g. after changing embedding models.
	 */
	public function flush(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Number of stored entries, including any malformed ones.
	 */
	public function count(): int {
		return count( $this->load() );
	}

	/**
	 * Load the stored map.
	 *
	 * @return array<string, array{ruler: array<string,mixed>, stored_at: int}>
	 */
	private function load(): array {
		$map = get_option( self::OPTION, array() );

		return is_array( $map ) ? $map : array();
	}

	/**
	 * Persist the map without autoloading it.
	 *
	 * @param array<string, array{ruler: array<string,mixed>, stored_at: int}> $map Map to persist.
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
	 * Keep the newest entries.
	 *
	 * @param array<string, array{ruler: array<string,mixed>, stored_at: int}> $map Map.
	 * @return array<string, array{ruler: array<string,mixed>, stored_at: int}>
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
	 * Sanitise a concept name.
	 *
	 * @param string $concept Candidate concept.
	 * @return string
	 */
	private function normalise_concept( string $concept ): string {
		$concept = trim( $concept );

		if ( '' === $concept ) {
			return '';
		}

		return substr( $concept, 0, self::MAX_CONCEPT_LENGTH );
	}
}
