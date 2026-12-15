<?php
/**
 * Confidence calibration store (Proposal 198, WS1).
 *
 * Persists fitted calibrations in a single option so the runtime calibrator
 * can resolve one by provider/model/method without touching the filesystem.
 * Rows are stored keyed by `provider:model:method`, but reads also scan by
 * field so a hand-written or JSON-imported store works without using our key
 * format.
 *
 * Validation belongs to {@see \Nvoos\Core\Domain\ValueObject\ConfidenceCalibration}:
 * a malformed or undersized row is skipped, never applied. The raw signal
 * remains in force when nothing valid is found.
 *
 * @package WP_MCP_AI
 * @since   3.5.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Confidence_Calibration_Store' ) ) {
	/**
	 * Option-backed calibration store.
	 */
	class WP_MCP_AI_Confidence_Calibration_Store implements \Nvoos\Core\Domain\Contract\ConfidenceCalibrationStoreInterface {

		/**
		 * Option name holding every fitted calibration.
		 *
		 * @var string
		 */
		const OPTION_NAME = 'wp_mcp_ai_confidence_calibrations';

		/**
		 * Find a calibration by key.
		 *
		 * @param string $provider Provider slug.
		 * @param string $model    Model id.
		 * @param string $method   Aggregation method.
		 * @return \Nvoos\Core\Domain\ValueObject\ConfidenceCalibration|null
		 */
		public function find( string $provider, string $model, string $method ): ?\Nvoos\Core\Domain\ValueObject\ConfidenceCalibration {
			if ( '' === trim( $provider ) || '' === trim( $model ) || '' === trim( $method ) ) {
				return null;
			}

			$rows = $this->rows();
			$key  = self::key( $provider, $model, $method );

			if ( isset( $rows[ $key ] ) && is_array( $rows[ $key ] ) ) {
				$record = $this->hydrate( $rows[ $key ] );

				if ( null !== $record && $record->matches( $provider, $model, $method ) ) {
					return $record;
				}
			}

			// Fall back to a field scan: an imported JSON artefact may use
			// numeric keys rather than the canonical key format.
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}

				$record = $this->hydrate( $row );

				if ( null !== $record && $record->matches( $provider, $model, $method ) ) {
					return $record;
				}
			}

			return null;
		}

		/**
		 * Persist (or replace) a calibration.
		 *
		 * @param \Nvoos\Core\Domain\ValueObject\ConfidenceCalibration $calibration Calibration to store.
		 * @return bool True when stored (including when already identical).
		 */
		public function save( \Nvoos\Core\Domain\ValueObject\ConfidenceCalibration $calibration ): bool {
			$rows = $this->rows();
			$key  = self::key( $calibration->provider(), $calibration->model(), $calibration->method() );
			$row  = $calibration->toArray();

			// update_option() returns false when the value is unchanged, which
			// is not a failure. Short-circuit the idempotent case.
			if ( isset( $rows[ $key ] ) && $rows[ $key ] === $row ) {
				return true;
			}

			$rows[ $key ] = $row;

			return (bool) update_option( self::OPTION_NAME, $rows, false );
		}

		/**
		 * All valid stored calibrations.
		 *
		 * @return list<\Nvoos\Core\Domain\ValueObject\ConfidenceCalibration>
		 */
		public function all(): array {
			$records = array();

			foreach ( $this->rows() as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}

				$record = $this->hydrate( $row );

				if ( null !== $record ) {
					$records[] = $record;
				}
			}

			return $records;
		}

		/**
		 * Delete a calibration by key.
		 *
		 * @param string $provider Provider slug.
		 * @param string $model    Model id.
		 * @param string $method   Aggregation method.
		 * @return bool True when absent or removed.
		 */
		public function delete( string $provider, string $model, string $method ): bool {
			$rows = $this->rows();
			$key  = self::key( $provider, $model, $method );

			if ( ! isset( $rows[ $key ] ) ) {
				return true;
			}

			unset( $rows[ $key ] );

			return (bool) update_option( self::OPTION_NAME, $rows, false );
		}

		/**
		 * Canonical storage key.
		 *
		 * @param string $provider Provider slug.
		 * @param string $model    Model id.
		 * @param string $method   Aggregation method.
		 * @return string
		 */
		public static function key( string $provider, string $model, string $method ): string {
			return strtolower( trim( $provider ) ) . ':' . trim( $model ) . ':' . trim( $method );
		}

		/**
		 * Hydrate one row, skipping anything invalid.
		 *
		 * @param array<string, mixed> $row Raw row.
		 * @return \Nvoos\Core\Domain\ValueObject\ConfidenceCalibration|null
		 */
		private function hydrate( array $row ): ?\Nvoos\Core\Domain\ValueObject\ConfidenceCalibration {
			try {
				return \Nvoos\Core\Domain\ValueObject\ConfidenceCalibration::fromArray( $row );
			} catch ( \InvalidArgumentException $e ) {
				// Invalid artefact: skip it and keep the raw signal in force.
				return null;
			}
		}

		/**
		 * Raw option rows.
		 *
		 * @return array<string, mixed>
		 */
		private function rows(): array {
			$rows = get_option( self::OPTION_NAME, array() );

			return is_array( $rows ) ? $rows : array();
		}
	}
}
