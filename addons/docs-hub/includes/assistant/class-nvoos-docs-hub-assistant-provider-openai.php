<?php
/**
 * NV oOS Docs Hub — OpenAI-compatible assistant provider adapter.
 *
 * Works with OpenAI and any OpenAI-compatible endpoint (LM Studio, vLLM,
 * self-hosted gateways) via the configurable base URL.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAI-compatible provider adapter.
 *
 * @since 0.11.0
 */
class NV_oOS_Docs_Hub_Assistant_Provider_OpenAI extends NV_oOS_Docs_Hub_Assistant_Provider_Base {

	/**
	 * Provider identifier.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_id() {
		return 'openai_compat';
	}

	/**
	 * Build the chat completions request.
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
		$base = '' !== $this->base_url ? $this->base_url : NV_oOS_Docs_Hub_Assistant_Settings::default_base_url( 'openai_compat' );
		$url  = untrailingslashit( $base ) . '/chat/completions';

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
			'url'     => $url,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->api_key,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
			'body'    => array(
				'model'       => $this->get_model(),
				'messages'    => $payload,
				'max_tokens'  => max( 1, $max_tokens ),
				'temperature' => $temperature,
			),
		);
	}

	/**
	 * Parse the chat completions response.
	 *
	 * @since 0.11.0
	 *
	 * @param array $decoded Decoded JSON.
	 * @return array|WP_Error
	 */
	protected function parse_response( array $decoded ) {
		$text = '';
		if ( isset( $decoded['choices'][0]['message']['content'] ) ) {
			$content = $decoded['choices'][0]['message']['content'];
			if ( is_string( $content ) ) {
				$text = $content;
			} elseif ( is_array( $content ) ) {
				$pieces = array();
				foreach ( $content as $part ) {
					if ( is_array( $part ) && isset( $part['text'] ) && is_string( $part['text'] ) ) {
						$pieces[] = $part['text'];
					}
				}
				$text = implode( "\n", $pieces );
			}
		}
		$model      = isset( $decoded['model'] ) && is_string( $decoded['model'] ) && '' !== $decoded['model'] ? sanitize_text_field( $decoded['model'] ) : $this->get_model();
		$prompt     = isset( $decoded['usage']['prompt_tokens'] ) ? (int) $decoded['usage']['prompt_tokens'] : null;
		$completion = isset( $decoded['usage']['completion_tokens'] ) ? (int) $decoded['usage']['completion_tokens'] : null;
		return $this->normalize_result( $text, $model, $prompt, $completion );
	}
}
