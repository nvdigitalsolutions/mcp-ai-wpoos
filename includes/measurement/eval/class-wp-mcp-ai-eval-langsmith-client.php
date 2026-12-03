<?php
/**
 * LangSmith Client
 *
 * Minimal read-only client for the two LangSmith endpoints the dataset foundry
 * needs: dataset lookup by name and paged example reads.
 *
 * The REST API authenticates with `X-Api-Key` and lives at
 * `https://api.smith.langchain.com/api/v1`. Examples are capped at 100 per page
 * by the API, and `as_of` pins the read to a dataset version timestamp — the
 * importer records that timestamp so an import can name the version it saw.
 *
 * The client never logs, returns, or includes the API key in an exception. An
 * error body is truncated before it reaches a message because it can contain
 * dataset content.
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

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are thrown, never echoed to output.

/**
 * Read-only LangSmith API client.
 */
class WP_MCP_AI_Eval_LangSmith_Client {

	const DEFAULT_BASE_URL = 'https://api.smith.langchain.com';
	const MAX_PAGE_SIZE    = 100;

	/**
	 * API key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Base URL without a trailing slash.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Create a client.
	 *
	 * @param string $api_key  LangSmith API key.
	 * @param string $base_url Optional base URL (self-hosted or EU region).
	 *
	 * @throws \InvalidArgumentException When the key is empty.
	 */
	public function __construct( $api_key, $base_url = '' ) {
		$api_key = (string) $api_key;

		if ( '' === trim( $api_key ) ) {
			throw new \InvalidArgumentException( 'A LangSmith API key is required.' );
		}

		$this->api_key  = $api_key;
		$this->base_url = untrailingslashit(
			'' !== (string) $base_url ? (string) $base_url : self::DEFAULT_BASE_URL
		);
	}

	/**
	 * Find a dataset by exact name.
	 *
	 * @param string $name Dataset name.
	 * @return array<string,mixed>|null
	 *
	 * @throws \RuntimeException On transport or API failure.
	 */
	public function find_dataset( $name ) {
		$name     = (string) $name;
		$datasets = $this->get(
			'/api/v1/datasets',
			array(
				'name'  => $name,
				'limit' => 10,
			)
		);

		foreach ( $datasets as $dataset ) {
			if (
				is_array( $dataset )
				&& isset( $dataset['name'], $dataset['id'] )
				&& $name === (string) $dataset['name']
			) {
				return $dataset;
			}
		}

		return null;
	}

	/**
	 * Fetch one page of examples.
	 *
	 * @param string       $dataset_id Dataset UUID.
	 * @param string       $as_of      ISO 8601 timestamp, or '' for latest.
	 * @param list<string> $splits     Split filters.
	 * @param int          $limit      Page size (1–100).
	 * @param int          $offset     Offset.
	 * @return array<int,array<string,mixed>>
	 *
	 * @throws \RuntimeException On transport or API failure.
	 */
	public function examples( $dataset_id, $as_of = '', $splits = array(), $limit = self::MAX_PAGE_SIZE, $offset = 0 ) {
		$query = array(
			'dataset_id' => (string) $dataset_id,
			'limit'      => max( 1, min( self::MAX_PAGE_SIZE, absint( $limit ) ) ),
			'offset'     => absint( $offset ),
		);

		if ( '' !== (string) $as_of ) {
			$query['as_of'] = (string) $as_of;
		}

		if ( array() !== (array) $splits ) {
			$query['splits'] = array_values( array_map( 'strval', (array) $splits ) );
		}

		return $this->get( '/api/v1/examples', $query );
	}

	/**
	 * Perform a GET request and decode the JSON array response.
	 *
	 * @param string              $path  API path.
	 * @param array<string,mixed> $query Query values; arrays become repeated params.
	 * @return array<mixed>
	 *
	 * @throws \RuntimeException On transport or API failure.
	 */
	private function get( $path, array $query ) {
		$url     = $this->base_url . $path . '?' . $this->build_query( $query );
		$timeout = (float) apply_filters( 'wp_mcp_ai_eval_langsmith_timeout', 30 );

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => $timeout > 0 ? $timeout : 30,
				'headers' => array(
					'X-Api-Key' => $this->api_key,
					'Accept'    => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			throw new \RuntimeException( 'LangSmith request failed: ' . $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );

		if ( $code < 200 || $code >= 300 ) {
			throw new \RuntimeException(
				sprintf( 'LangSmith returned HTTP %d: %s', $code, substr( $body, 0, 300 ) )
			);
		}

		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			throw new \RuntimeException( 'LangSmith returned a non-JSON body.' );
		}

		return $data;
	}

	/**
	 * Build a query string, repeating array values.
	 *
	 * LangSmith's list parameters (`splits`) expect repeated keys, which
	 * `http_build_query()`'s indexed-array form does not produce.
	 *
	 * @param array<string,mixed> $query Query values.
	 * @return string
	 */
	private function build_query( array $query ) {
		$pairs = array();

		foreach ( $query as $key => $value ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $item ) {
					$pairs[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $item );
				}

				continue;
			}

			$pairs[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
		}

		return implode( '&', $pairs );
	}
}
