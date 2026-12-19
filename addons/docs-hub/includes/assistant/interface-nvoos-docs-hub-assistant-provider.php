<?php
/**
 * NV oOS Docs Hub — AI assistant provider interface.
 *
 * Every assistant provider adapter implements this contract so the
 * orchestrator can stay agnostic of the upstream transport.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contract for a docs assistant completion provider.
 *
 * @since 0.11.0
 */
interface NV_oOS_Docs_Hub_Assistant_Provider {

	/**
	 * Provider identifier (openai_compat, anthropic, gemini, ollama, nvoos).
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Resolved model identifier.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_model();

	/**
	 * Run a single non-streaming chat completion.
	 *
	 * @since 0.11.0
	 *
	 * @param array $messages Chat messages: list of `{ role, content }`.
	 * @param array $options  Optional overrides (`max_tokens`, `temperature`).
	 * @return array|WP_Error Normalized response `{ text, model, usage: { prompt_tokens, completion_tokens } }`
	 *                        or a WP_Error on failure.
	 */
	public function complete( array $messages, array $options = array() );
}
