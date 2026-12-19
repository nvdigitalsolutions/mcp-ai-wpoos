<?php
/**
 * NV oOS Docs Hub — Anthropic assistant provider adapter.
 *
 * Uses the Messages API (`POST https://api.anthropic.com/v1/messages`) with
 * the key in the `x-api-key` header and `anthropic-version: 2023-06-01`.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anthropic provider adapter.
 *
 * @since 0.11.0
 */
class NV_oOS_Docs_Hub_Assistant_Provider_Anthropic extends NV_oOS_Docs_Hub_Assistant_Provider_Base {

	/**
	 * Messages API endpoint.
	 *
	 * @var string
	 */
	const ENDPOINT = 'https://api.anthropic.com/v1/messages';

	/**
	 * Anthropic API version header value.
	 *
	 * @var string
	 */
	const API_VERSION = '2023-06-01';

	/**
	 * Provider identifier.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_id() {
		return 'anthropic';
	}

	/**
	 * Build the Messages API request.
	 *
	 * @since 0.11.0
	 *
	 * @param array $messages Messages.
	 * @param array $options  Options.
	 * @return array|WP_Error
	 */
	protected function build_request( array $messages, array $options ) {
		if ( '' === $this->api_key ) {
			return new WP_Error(
				'assistant_missing_key',
				__( 'No API key has been configured for the documentation assistant.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}

		$system  = array();
		$payload = array();
		foreach ( $messages as $message ) {
			if ( ! is_array( $message ) || ! isset( $message['content'] ) ) {
				continue;
			}
			$role    = isset( $message['role'] ) ? sanitize_key( (string) $message['role'] ) : 'user';
			$content = (string) $message['content'];
			if ( 'system' === $role ) {
				$system[] = $content;
				continue;
			}
			$payload[] = array(
				'role'    => 'assistant' === $role ? 'assistant' : 'user',
				'content' => $content,
			);
		}

		$max_tokens  = isset( $options['max_tokens'] ) ? (int) $options['max_tokens'] : $this->max_tokens;
		$temperature = isset( $options['temperature'] ) ? (float) $options['temperature'] : 0.2;

		$body = array(
			'model'       => $this->get_model(),
			'max_tokens'  => max( 1, $max_tokens ),
			'temperature' => $temperature,
			'messages'    => $payload,
		);
		if ( ! empty( $system ) ) {
			$body['system'] = implode( "\n\n", $system );
		}

		return array(
			'url'     => self::ENDPOINT,
			'headers' => array(
				'x-api-key'         => $this->api_key,
				'anthropic-version' => self::API_VERSION,
				'Content-Type'      => 'application/json',
				'Accept'            => 'application/json',
			),
			'body'    => $body,
		);
	}

	/**
	 * Parse the Messages API response.
	 *
	 * @since 0.11.0
	 *
	 * @param array $decoded Decoded JSON.
	 * @return array|WP_Error
	 */
	protected function parse_response( array $decoded ) {
		$pieces = array();
		if ( isset( $decoded['content'] ) && is_array( $decoded['content'] ) ) {
			foreach ( $decoded['content'] as $block ) {
				if ( is_array( $block ) && isset( $block['type'], $block['text'] ) && 'text' === $block['type'] && is_string( $block['text'] ) ) {
					$pieces[] = $block['text'];
				}
			}
		}
		$text       = implode( "\n\n", $pieces );
		$model      = isset( $decoded['model'] ) && is_string( $decoded['model'] ) && '' !== $decoded['model'] ? sanitize_text_field( $decoded['model'] ) : $this->get_model();
		$prompt     = isset( $decoded['usage']['input_tokens'] ) ? (int) $decoded['usage']['input_tokens'] : null;
		$completion = isset( $decoded['usage']['output_tokens'] ) ? (int) $decoded['usage']['output_tokens'] : null;
		return $this->normalize_result( $text, $model, $prompt, $completion );
	}
}
