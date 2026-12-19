<?php
/**
 * NV oOS Docs Hub — Google Gemini assistant provider adapter.
 *
 * Calls `generateContent` with the key in the `x-goog-api-key` header so it
 * never appears in URLs or access logs. System messages become
 * `systemInstruction`; assistant messages map to the `model` role.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gemini provider adapter.
 *
 * @since 0.11.0
 */
class NV_oOS_Docs_Hub_Assistant_Provider_Gemini extends NV_oOS_Docs_Hub_Assistant_Provider_Base {

	/**
	 * Default API base.
	 *
	 * @var string
	 */
	const API_BASE = 'https://generativelanguage.googleapis.com/v1beta';

	/**
	 * Provider identifier.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_id() {
		return 'gemini';
	}

	/**
	 * Build the generateContent request.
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

		$system   = array();
		$contents = array();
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
			$contents[] = array(
				'role'  => 'assistant' === $role ? 'model' : 'user',
				'parts' => array( array( 'text' => $content ) ),
			);
		}

		$max_tokens  = isset( $options['max_tokens'] ) ? (int) $options['max_tokens'] : $this->max_tokens;
		$temperature = isset( $options['temperature'] ) ? (float) $options['temperature'] : 0.2;

		$body = array(
			'contents'         => $contents,
			'generationConfig' => array(
				'maxOutputTokens' => max( 1, $max_tokens ),
				'temperature'     => $temperature,
			),
		);
		if ( ! empty( $system ) ) {
			$body['systemInstruction'] = array(
				'parts' => array( array( 'text' => implode( "\n\n", $system ) ) ),
			);
		}

		$url = self::API_BASE . '/models/' . rawurlencode( $this->get_model() ) . ':generateContent';

		return array(
			'url'     => $url,
			'headers' => array(
				'x-goog-api-key' => $this->api_key,
				'Content-Type'   => 'application/json',
				'Accept'         => 'application/json',
			),
			'body'    => $body,
		);
	}

	/**
	 * Parse the generateContent response.
	 *
	 * @since 0.11.0
	 *
	 * @param array $decoded Decoded JSON.
	 * @return array|WP_Error
	 */
	protected function parse_response( array $decoded ) {
		$pieces = array();
		if ( isset( $decoded['candidates'][0]['content']['parts'] ) && is_array( $decoded['candidates'][0]['content']['parts'] ) ) {
			foreach ( $decoded['candidates'][0]['content']['parts'] as $part ) {
				if ( is_array( $part ) && isset( $part['text'] ) && is_string( $part['text'] ) ) {
					$pieces[] = $part['text'];
				}
			}
		}
		$text     = implode( '', $pieces );
		$model    = isset( $decoded['modelVersion'] ) && is_string( $decoded['modelVersion'] ) && '' !== $decoded['modelVersion'] ? sanitize_text_field( $decoded['modelVersion'] ) : $this->get_model();
		$prompt   = isset( $decoded['usageMetadata']['promptTokenCount'] ) ? (int) $decoded['usageMetadata']['promptTokenCount'] : null;
		$complete = isset( $decoded['usageMetadata']['candidatesTokenCount'] ) ? (int) $decoded['usageMetadata']['candidatesTokenCount'] : null;
		return $this->normalize_result( $text, $model, $prompt, $complete );
	}
}
