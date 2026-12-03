<?php
/**
 * Eval PII Scrubber
 *
 * Wraps {@see WP_MCP_AI_Pii_Filter} for dataset intake: it walks an arbitrary
 * payload (input, expected output, metadata), redacts every string, and returns
 * a report the importer can store alongside the item.
 *
 * The filter itself returns only a total count. Dataset review needs to know
 * *what* was found, so this class maps the filter's stable redaction tokens back
 * to categories (`email`, `phone`, `card`, `ssn`, `secret`) and can refuse an
 * item outright in strict mode.
 *
 * Refusal is deliberately narrow: by default only payment-card and government-ID
 * shapes are refused, because redacting those changes the meaning of a test case
 * rather than merely hiding an identifier. Sites can widen or narrow the list
 * with the `wp_mcp_ai_eval_pii_refuse_categories` filter.
 *
 * If the filter class is missing (a partial build), every payload is refused —
 * "cannot verify" must never read as "clean".
 *
 * @package WP_MCP_AI
 * @since   1.2.30
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recursive PII scrubber with a category report.
 */
class WP_MCP_AI_Eval_PII_Scrubber {

	const STATUS_CLEAN    = 'clean';
	const STATUS_SCRUBBED = 'scrubbed';
	const STATUS_REFUSED  = 'refused';

	/**
	 * Redaction token to report category.
	 *
	 * Kept in step with `WP_MCP_AI_Pii_Filter::default_patterns()`.
	 *
	 * @var array<string,string>
	 */
	private static $token_categories = array(
		'[REDACTED_KEY]'   => 'secret',
		'[REDACTED_EMAIL]' => 'email',
		'[REDACTED_PHONE]' => 'phone',
		'[REDACTED_CC]'    => 'card',
		'[REDACTED_SSN]'   => 'ssn',
	);

	/**
	 * Categories that force a refusal.
	 *
	 * @var list<string>
	 */
	private $refuse_categories;

	/**
	 * Build a scrubber.
	 *
	 * @param list<string>|null $refuse_categories Categories that force refusal. Defaults to card and ssn.
	 */
	public function __construct( $refuse_categories = null ) {
		if ( null === $refuse_categories ) {
			/**
			 * Filter the categories that make the importer refuse an item.
			 *
			 * @param list<string> $categories Default `array( 'card', 'ssn' )`.
			 */
			$refuse_categories = apply_filters(
				'wp_mcp_ai_eval_pii_refuse_categories',
				array( 'card', 'ssn' )
			);
		}

		$categories = array();

		foreach ( (array) $refuse_categories as $category ) {
			if ( is_string( $category ) && '' !== trim( $category ) ) {
				$categories[] = $category;
			}
		}

		$this->refuse_categories = array_values( array_unique( $categories ) );
	}

	/**
	 * Scrub a scalar or nested array.
	 *
	 * @param mixed $value Payload.
	 * @return array{value:mixed,status:string,redactions:int,categories:array<string,int>}
	 */
	public function scrub( $value ) {
		if ( ! class_exists( 'WP_MCP_AI_Pii_Filter' ) ) {
			return array(
				'value'      => $value,
				'status'     => self::STATUS_REFUSED,
				'redactions' => 0,
				'categories' => array(),
			);
		}

		$categories = array();
		$redactions = 0;
		$clean      = $this->walk( $value, $categories, $redactions );

		$status = self::STATUS_CLEAN;

		if ( $redactions > 0 ) {
			$status = self::STATUS_SCRUBBED;
		}

		foreach ( $this->refuse_categories as $category ) {
			if ( ! empty( $categories[ $category ] ) ) {
				$status = self::STATUS_REFUSED;
				break;
			}
		}

		return array(
			'value'      => $clean,
			'status'     => $status,
			'redactions' => $redactions,
			'categories' => $categories,
		);
	}

	/**
	 * Walk a value, scrubbing strings.
	 *
	 * @param mixed             $value      Payload.
	 * @param array<string,int> $categories Accumulator.
	 * @param int               $redactions Accumulator.
	 * @return mixed
	 */
	private function walk( $value, array &$categories, &$redactions ) {
		if ( is_array( $value ) ) {
			$clean = array();

			foreach ( $value as $key => $item ) {
				$clean[ $key ] = $this->walk( $item, $categories, $redactions );
			}

			return $clean;
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		return $this->scrub_string( $value, $categories, $redactions );
	}

	/**
	 * Scrub one string and attribute its redactions.
	 *
	 * @param string            $text       Input.
	 * @param array<string,int> $categories Accumulator.
	 * @param int               $redactions Accumulator.
	 * @return string
	 */
	private function scrub_string( $text, array &$categories, &$redactions ) {
		$result = WP_MCP_AI_Pii_Filter::scrub( $text );
		$clean  = (string) $result['text'];
		$count  = (int) $result['redactions'];

		if ( $count <= 0 ) {
			return $clean;
		}

		$redactions += $count;

		foreach ( self::$token_categories as $token => $category ) {
			// Subtract tokens that were already present, so a pre-redacted
			// payload does not inflate the report.
			$found = substr_count( $clean, $token ) - substr_count( $text, $token );

			if ( $found > 0 ) {
				$categories[ $category ] = isset( $categories[ $category ] )
					? $categories[ $category ] + $found
					: $found;
			}
		}

		return $clean;
	}
}
