<?php
/**
 * NV oOS Docs Hub — Ollama (local) assistant provider adapter.
 *
 * Talks to `{base}/api/chat` with `stream: false`. Defaults to
 * `http://127.0.0.1:11434`; loopback HTTP is allowed for this provider only
 * through the shared endpoint validator. No API key is required.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ollama provider adapter.
 *
 * @since 0.11.0
 */
class NV_oOS_Docs_Hub_Assistant_Provider_Ollama extends NV_oOS_Docs_Hub_Assistant_Provider_Base {

	/**
	 * Default local endpoint.
	 *
	 * @var string
	 */
	const DEFAULT_BASE = 'http://127.0.0.1:11434';

	/**
	 * Provider identifier.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_id() {
		return 'ollama';
	}

	/**
	 * Build the /api/chat request.
	 *
	 * @since 0.11.0
	 *
	 * @param array $messages Messages.
	 * @param array $options  Options.
	 * @return array|WP_Error
	 */
	protected function build_request( array $messages, array $options ) {
		$base = '' !== $this->base_url ? untrailingslashit( $this->base_url ) : self::DEFAULT_BASE;

		// Remote Ollama servers must be HTTPS; loopback may use HTTP.
		$parts = wp_parse_url( $base );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return new WP_Error(
				'assistant_invalid_endpoint',
				__( 'The Ollama base URL is invalid.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}
		if ( 'https' !== strtolower( (string) $parts['scheme'] ) && ! $this->is_loopback_host( (string) $parts['host'] ) ) {
			return new WP_Error(
				'assistant_insecure_endpoint',
				__( 'The Ollama endpoint must use HTTPS unless it runs on localhost.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}

		$payload = array();
		foreach ( $messages as $message ) {
			if ( ! is_array( $message ) || ! isset( $message['content'] ) ) {
				continue;
			}
			$role = isset( $message['role'] ) ? sanitize_key( (string) $message['role'] ) : 'user';
			if ( ! in_array( $role, array( 'system', 'user', 'assistant' ), true ) ) {
				$role = 'user';
			}
			$payload[] = array(
				'role'    => $role,
				'content' => (string) $message['content'],
			);
		}

		$max_tokens  = isset( $options['max_tokens'] ) ? (int) $options['max_tokens'] : $this->max_tokens;
		$temperature = isset( $options['temperature'] ) ? (float) $options['temperature'] : 0.2;

		return array(
			'url'     => $base . '/api/chat',
			'headers' => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
			'body'    => array(
				'model'    => $this->get_model(),
				'messages' => $payload,
				'stream'   => false,
				'options'  => array(
					'num_predict' => max( 1, $max_tokens ),
					'temperature' => $temperature,
				),
			),
		);
	}

	/**
	 * Parse the /api/chat response.
	 *
	 * @since 0.11.0
	 *
	 * @param array $decoded Decoded JSON.
	 * @return array|WP_Error
	 */
	protected function parse_response( array $decoded ) {
		$text  = isset( $decoded['message']['content'] ) && is_string( $decoded['message']['content'] ) ? $decoded['message']['content'] : '';
		$model = isset( $decoded['model'] ) && is_string( $decoded['model'] ) && '' !== $decoded['model'] ? sanitize_text_field( $decoded['model'] ) : $this->get_model();
		$p     = isset( $decoded['prompt_eval_count'] ) ? (int) $decoded['prompt_eval_count'] : null;
		$c     = isset( $decoded['eval_count'] ) ? (int) $decoded['eval_count'] : null;
		return $this->normalize_result( $text, $model, $p, $c );
	}
}
