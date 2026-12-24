<?php
/**
 * Cost Calculator for AI Token Usage
 *
 * Calculates costs based on provider-specific pricing models.
 *
 * @package WP_MCP_AI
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
 * Cost Calculator class.
 */
class WP_MCP_AI_Cost_Calculator {

	/**
	 * Provider pricing models (USD per 1M tokens).
	 *
	 * Prices updated as of September 2026.
	 * Source: Official provider pricing pages and Hugging Face Inference API.
	 *
	 * Retired ids (e.g., gpt-4, gpt-4-turbo, gpt-3.5-turbo, o1*, gemini-1.5-*,
	 * gemini-pro, claude-3-opus-20240229) have been removed; the prefix-matching
	 * fallback below covers any stored snapshot ids (e.g., gpt-5-2025-08-07).
	 */
	const PRICING = array(
		'openai'       => array(
			// GPT-6 Astra (September 2026 flagship, limited preview).
			'gpt-6-astra'                  => array(
				'input'  => 10.00, // $10 per 1M input tokens.
				'output' => 50.00, // $50 per 1M output tokens.
			),
			// GPT-6 Sol / Luna (September 22, 2026).
			'gpt-6-sol'                    => array(
				'input'  => 2.00,  // $2 per 1M input tokens.
				'output' => 10.00, // $10 per 1M output tokens.
			),
			'gpt-6-luna'                   => array(
				'input'  => 0.10,  // $0.10 per 1M input tokens.
				'output' => 0.50,  // $0.50 per 1M output tokens.
			),
			// GPT-6.2 Astra / Sol (December 2026 refresh — OpenAI pricing page, fetched 2026-12-07).
			'gpt-6.2-astra'                => array(
				'input'        => 8.00,  // $8 per 1M input tokens.
				'output'       => 40.00, // $40 per 1M output tokens.
				'cached_input' => 0.40,  // $0.40 per 1M cached input tokens.
			),
			'gpt-6.2-sol'                  => array(
				'input'        => 2.00,  // $2 per 1M input tokens.
				'output'       => 10.00, // $10 per 1M output tokens.
				'cached_input' => 0.10,  // $0.10 per 1M cached input tokens.
			),
			// GPT-6.1 Sol / Terra (November 2026 refresh — OpenAI models page, fetched 2026-11-03).
			'gpt-6.1-sol'                  => array(
				'input'  => 2.00,  // $2 per 1M input tokens.
				'output' => 10.00, // $10 per 1M output tokens.
			),
			'gpt-6.1-terra'                => array(
				'input'  => 1.00,  // $1 per 1M input tokens.
				'output' => 5.00,  // $5 per 1M output tokens.
			),
			// GPT-5.6 series (July 2026). Sol/Terra/Luna tiers.
			'gpt-5.6-sol'                  => array(
				'input'  => 5.00,  // $5 per 1M input tokens (standard rate; promo ended 2026-11-21).
				'output' => 30.00, // $30 per 1M output tokens (standard rate).
			),
			'gpt-5.6-terra'                => array(
				'input'  => 2.00,  // $2 per 1M input tokens.
				'output' => 12.00, // $12 per 1M output tokens.
			),
			'gpt-5.6-luna'                 => array(
				'input'  => 0.20,  // $0.20 per 1M input tokens.
				'output' => 1.20,  // $1.20 per 1M output tokens.
			),
			'gpt-5.6'                      => array(
				'input'  => 5.00,  // $5 per 1M input tokens (standard Sol rate).
				'output' => 30.00, // $30 per 1M output tokens (standard Sol rate).
			),
			// GPT-5.5 series (July 2026 flagship).
			'gpt-5.5'                      => array(
				'input'        => 5.00,  // $5 per 1M input tokens.
				'output'       => 30.00, // $30 per 1M output tokens.
				'cached_input' => 0.50,  // $0.50 per 1M cached input tokens (90% off).
			),
			// GPT-5.4 series (July 2026).
			'gpt-5.4'                      => array(
				'input'        => 2.50,  // $2.50 per 1M input tokens.
				'output'       => 15.00, // $15 per 1M output tokens.
				'cached_input' => 0.25,  // $0.25 per 1M cached input tokens (90% off).
			),
			'gpt-5.4-mini'                 => array(
				'input'        => 0.75,  // $0.75 per 1M input tokens.
				'output'       => 4.50,  // $4.50 per 1M output tokens.
				'cached_input' => 0.075, // $0.075 per 1M cached input tokens (90% off).
			),
			'gpt-5.4-nano'                 => array(
				'input'        => 0.20,  // $0.20 per 1M input tokens.
				'output'       => 1.25,  // $1.25 per 1M output tokens.
				'cached_input' => 0.02,  // $0.02 per 1M cached input tokens (90% off).
			),
			'gpt-5.4-pro'                  => array(
				'input'        => 30.00,  // $30 per 1M input tokens.
				'output'       => 180.00, // $180 per 1M output tokens.
				'cached_input' => 3.00,   // $3 per 1M cached input tokens (90% off).
			),
			'gpt-5.4-codex'                => array(
				'input'        => 2.50,  // $2.50 per 1M input tokens.
				'output'       => 12.00, // $12 per 1M output tokens.
				'cached_input' => 0.25,  // $0.25 per 1M cached input tokens (90% off).
			),
			// GPT-5.3 Codex (updated July 2026).
			'gpt-5.3-codex'                => array(
				'input'        => 3.00,  // $3 per 1M input tokens.
				'output'       => 15.00, // $15 per 1M output tokens.
				'cached_input' => 0.30,  // $0.30 per 1M cached input tokens (90% off).
			),
			'gpt-6.3-astra'                => array(
				'input'        => 8.00,   // $8 per 1M input tokens.
				'output'       => 40.00,  // $40 per 1M output tokens.
				'cached_input' => 0.40,   // $0.40 per 1M cached input tokens.
			),
			'gpt-4.1'                      => array(
				'input'  => 2.00,
				'output' => 8.00,
			),
			'gpt-4.1-mini'                 => array(
				'input'  => 0.40,
				'output' => 1.60,
			),
			'gpt-4o'                       => array(
				'input'  => 2.50,
				'output' => 10.00,
			),
			'gpt-4o-mini'                  => array(
				'input'  => 0.15,
				'output' => 0.60,
			),
			// o-series reasoning models (December 2025 - updated pricing).
			'o3'                           => array(
				'input'        => 2.00, // $2 per 1M tokens.
				'output'       => 8.00, // $8 per 1M tokens.
				'cached_input' => 0.50, // $0.50 per 1M tokens.
			),
			'o3-pro'                       => array(
				'input'  => 20.00, // $20 per 1M tokens.
				'output' => 80.00, // $80 per 1M tokens.
			),
			'o3-mini'                      => array(
				'input'        => 1.10, // $1.10 per 1M tokens.
				'output'       => 4.40, // $4.40 per 1M tokens.
				'cached_input' => 0.55, // $0.55 per 1M tokens.
			),          // GPT-4o Realtime models (audio/speech).
			// December 2024 update: 60% cheaper pricing, WebRTC support.
			'gpt-4o-realtime-preview'      => array(
				'input'        => 100.00, // Audio input: $100 per 1M tokens.
				'output'       => 200.00, // Audio output: $200 per 1M tokens.
				'cached_input' => 20.00,  // Cached audio input: $20 per 1M tokens.
			),
			'gpt-4o-mini-realtime-preview' => array(
				'input'        => 10.00, // Audio input: ~$10 per 1M tokens (10x cheaper).
				'output'       => 20.00, // Audio output: ~$20 per 1M tokens.
				'cached_input' => 2.00,  // Cached audio input: ~$2 per 1M tokens.
			),
			'gpt-4o-audio-preview'         => array(
				'input'        => 100.00, // Audio input: $100 per 1M tokens.
				'output'       => 200.00, // Audio output: $200 per 1M tokens.
				'cached_input' => 20.00,  // Cached audio input: $20 per 1M tokens.
			),
			// GPT Realtime 2.1 family (December 2026 — OpenAI pricing page).
			'gpt-realtime-2.1'             => array(
				'input'        => 32.00, // Audio input: $32 per 1M tokens.
				'output'       => 64.00, // Audio output: $64 per 1M tokens.
				'cached_input' => 0.40,  // Cached audio input: $0.40 per 1M tokens.
			),
			'gpt-realtime-2.1-mini'        => array(
				'input'        => 10.00, // Audio input: $10 per 1M tokens.
				'output'       => 20.00, // Audio output: $20 per 1M tokens.
				'cached_input' => 0.30,  // Cached audio input: $0.30 per 1M tokens.
			),
			// GPT Realtime Mini (December 2025 - new naming convention).
			'gpt-realtime-mini'            => array(
				'input'        => 10.00, // Audio input: $10 per 1M tokens.
				'output'       => 20.00, // Audio output: $20 per 1M tokens.
				'cached_input' => 0.30,  // Cached audio input: $0.30 per 1M tokens.
			),
			// Sora video generation models.
			// Pricing is per second of generated video.
			'sora-2'                       => array(
				'per_second' => 0.10, // $0.10 per second of generated video (estimated).
			),
			'sora-2-pro'                   => array(
				'per_second' => 0.20, // $0.20 per second of generated video (estimated).
			),
		),
		'gemini'       => array(
			// Gemini 3.8/3.7/3.6 Flash (July-September 2026). Intro pricing through Dec 31, 2026.
			'gemini-3.8-flash'              => array(
				'input'        => 0.75,   // $0.75 per 1M (intro; standard $1.50 from Jan 1, 2027).
				'output'       => 3.75,   // $3.75 per 1M (intro; standard $7.50 from Jan 1, 2027).
				'cached_input' => 0.075,  // $0.075 per 1M cached input.
			),
			// Gemini 4 Carbon / Neon / Hydrogen (November-December 2026).
			'gemini-4-carbon'               => array(
				'input'        => 4.00,   // $4.00 per 1M.
				'output'       => 20.00,  // $20.00 per 1M (including thinking tokens).
				'cached_input' => 0.20,   // $0.20 per 1M cached input (implicit caching only).
			),
			'gemini-4-neon'                 => array(
				'input'        => 3.00,   // $3.00 per 1M.
				'output'       => 15.00,  // $15.00 per 1M.
				'cached_input' => 0.15,   // $0.15 per 1M cached input.
			),
			'gemini-4-hydrogen'             => array(
				'input'        => 1.50,   // $1.50 per 1M.
				'output'       => 7.50,   // $7.50 per 1M.
				'cached_input' => 0.075,  // $0.075 per 1M cached input.
			),
			'gemini-helium'                 => array(
				'input'        => 1.50,   // $1.50 per 1M.
				'output'       => 7.50,   // $7.50 per 1M.
				'cached_input' => 0.075,  // $0.075 per 1M cached input (implicit caching only).
			),
			'gemini-nano-banana-3'          => array(
				'input'        => 1.50,   // $1.50 per 1M text/image/video input.
				'output'       => 30.00,  // $30 per 1M image output.
				'cached_input' => 0.075,
			),
			'gemini-live-1'                 => array(
				'input'        => 0.75,   // $0.75 per 1M text input.
				'output'       => 4.50,   // $4.50 per 1M text output.
				'cached_input' => 0.0375,
			),
			'gemini-decision-2'             => array(
				'input'  => 0.10,  // $0.10 per 1M input tokens; zero output tokens.
				'output' => 0.00,
			),
			'gemini-decision-1'             => array(
				'input'  => 0.10,  // $0.10 per 1M input tokens; zero output tokens.
				'output' => 0.00,
			),
			'gemini-transcribe-1'           => array(
				'input'  => 1.25,   // $1.25 per 1M audio input.
				'output' => 7.50,   // $7.50 per 1M text output.
			),
			'gemini-transcribe-live-1'      => array(
				'input'  => 2.50,   // $2.50 per 1M audio input.
				'output' => 15.00,  // $15 per 1M text output.
			),
			'gemini-3.7-flash'              => array(
				'input'        => 0.75,   // $0.75 per 1M (intro; standard $1.50 from Jan 1, 2027).
				'output'       => 3.75,   // $3.75 per 1M (intro; standard $7.50 from Jan 1, 2027).
				'cached_input' => 0.075,
			),
			'gemini-3.6-flash'              => array(
				'input'        => 0.75,   // $0.75 per 1M (intro; standard $1.50 from Jan 1, 2027).
				'output'       => 3.75,   // $3.75 per 1M (intro; standard $7.50 from Jan 1, 2027).
				'cached_input' => 0.075,
			),
			'gemini-3.5-flash-lite'         => array(
				'input'        => 0.30,   // $0.30 per 1M.
				'output'       => 2.50,   // $2.50 per 1M.
				'cached_input' => 0.03,
			),
			// Gemini 3.5 series (May 2026).
			'gemini-3.5-flash'              => array(
				'input'        => 1.50,   // $1.50 per 1M.
				'output'       => 9.00,   // $9.00 per 1M.
				'cached_input' => 0.15,   // $0.15 per 1M cached input (90% off).
			),
			// Gemini 3.1 series (May 2026).
			'gemini-3.1-pro-preview'        => array(
				'input'  => 2.00,   // $2.00 per 1M (<=200K ctx).
				'output' => 12.00,  // $12.00 per 1M (<=200K ctx).
			),
			'gemini-3.1-flash-lite'         => array(
				'input'  => 0.25,   // $0.25 per 1M.
				'output' => 1.50,   // $1.50 per 1M.
			),
			// Gemini 3 Flash Preview.
			'gemini-3-flash-preview'        => array(
				'input'  => 0.50,   // $0.50 per 1M.
				'output' => 3.00,   // $3.00 per 1M.
			),
			'gemini-3.1-flash-live-preview' => array(
				'input'  => 0.75,   // $0.75 per 1M (text).
				'output' => 4.50,   // $4.50 per 1M (text).
			),
			'gemini-4-live'                 => array(
				'input'  => 0.75,   // $0.75 per 1M (text); $3.00 per 1M (audio).
				'output' => 4.50,   // $4.50 per 1M (text); $12.00 per 1M (audio).
			),
			'gemini-4-live-translate'       => array(
				'input'  => 3.50,   // $3.50 per 1M audio input.
				'output' => 21.00,  // $21.00 per 1M audio output.
			),
			'gemini-3.8-live'               => array(
				'input'  => 0.75,   // $0.75 per 1M (text); $3.00 per 1M (audio).
				'output' => 4.50,   // $4.50 per 1M (text); $12.00 per 1M (audio).
			),
			// Gemini 2.5 series (still supported, May 2026 pricing).
			'gemini-2.5-pro'                => array(
				'input'  => 1.25,   // $1.25 per 1M (<=200K ctx).
				'output' => 10.00,  // $10.00 per 1M (<=200K ctx).
			),
			'gemini-2.5-flash'              => array(
				'input'  => 0.30,   // $0.30 per 1M.
				'output' => 2.50,   // $2.50 per 1M.
			),
			'gemini-2.5-flash-lite'         => array(
				'input'  => 0.10,   // $0.10 per 1M.
				'output' => 0.40,   // $0.40 per 1M.
			),
			'gemini-3.1-flash-image'        => array(
				'input'  => 0.50,   // $0.50 per 1M (text/image).
				'output' => 60.00,  // $60 per 1M (images, ~$0.067/image at 1024x1024).
			),
			// Gemini Nano Banana 2.1 (October 6, 2026 GA).
			'gemini-nano-banana-2.1'        => array(
				'input'  => 1.50,   // $1.50 per 1M (text/image/video).
				'output' => 30.00,  // $30 per 1M (images, $0.0336 per 1K image).
			),
			// [RETIRED] Gemini 2.5 Flash Image shut down 2026-10-02 — use gemini-3.1-flash-image.
			// [DEPRECATED] Legacy entries.
			// Veo 3.1 video generation ($0.40/sec standard).
			'veo-3.1-generate-preview'      => array(
				'per_second' => 0.040,
			),
			'veo-3.1-generate-001'          => array(
				'per_second' => 0.025,
			),
			'veo-2.0-generate-001'          => array(
				'per_second' => 0.020,
			),
			// Gemini Omni 1.2 Flash video generation (GA November 5, 2026; replaces Omni 1.1).
			'gemini-omni-1.2-flash'         => array(
				'per_second' => 0.070, // ~$0.07 per second of 720p video ($12/1M video tokens).
			),
			// Legacy id — routes to Omni 1.2 and bills at 1.2 rates since December 3, 2026.
			'gemini-omni-1.1-flash'         => array(
				'per_second' => 0.070,
			),
		),
		'anthropic'    => array(
			// Claude Fable 5.2 / Mythos 5.2 (December 2026 — $8/$40).
			'claude-fable-5-2'           => array(
				'input'  => 8.00,   // $8 per 1M input tokens.
				'output' => 40.00,  // $40 per 1M output tokens.
			),
			'claude-mythos-5-2'          => array(
				'input'  => 8.00,   // $8 per 1M input tokens.
				'output' => 40.00,  // $40 per 1M output tokens.
			),
			// Claude Fable 5.1 (September 2026 - top tier, cache reads $0.25/1M).
			'claude-fable-5-1'           => array(
				'input'  => 10.00,  // $10 per 1M input tokens.
				'output' => 50.00,  // $50 per 1M output tokens.
			),
			// Claude Mythos 5.1 (September 2026 - invitation-gated top tier).
			'claude-mythos-5-1'          => array(
				'input'  => 10.00,  // $10 per 1M input tokens.
				'output' => 50.00,  // $50 per 1M output tokens.
			),
			// Claude Mythos 5 (July 2026 - invitation-gated top tier).
			'claude-mythos-5'            => array(
				'input'  => 10.00,  // $10 per 1M input tokens.
				'output' => 50.00,  // $50 per 1M output tokens.
			),
			// Claude Opus 5.5 (September 2026 - new default flagship, $4/$20).
			'claude-opus-5-5'            => array(
				'input'  => 4.00,   // $4 per 1M input tokens.
				'output' => 20.00,  // $20 per 1M output tokens.
			),
			// Claude Opus 5 (July 2026).
			'claude-opus-5'              => array(
				'input'  => 5.00,   // $5 per 1M input tokens.
				'output' => 25.00,  // $25 per 1M output tokens.
			),
			// Claude Fable 5 (June 2026 - top tier above Opus).
			'claude-fable-5'             => array(
				'input'  => 10.00,  // $10 per 1M input tokens.
				'output' => 50.00,  // $50 per 1M output tokens.
			),
			// Claude Sonnet 5.5 (September 2026 - current default).
			'claude-sonnet-5-5'          => array(
				'input'  => 2.00,   // $2 per 1M input tokens.
				'output' => 10.00,  // $10 per 1M output tokens.
			),
			// Claude Sonnet 5 (June 2026).
			'claude-sonnet-5'            => array(
				'input'  => 2.00,   // $2 per 1M input tokens.
				'output' => 10.00,  // $10 per 1M output tokens.
			),
			// Claude Opus 4.8 (May 2026).
			'claude-opus-4-8'            => array(
				'input'  => 5.00,   // $5 per 1M input tokens.
				'output' => 25.00,  // $25 per 1M output tokens.
			),
			// Claude Opus 4.7.
			'claude-opus-4-7'            => array(
				'input'  => 5.00,   // $5 per 1M input tokens.
				'output' => 25.00,  // $25 per 1M output tokens.
			),
			// Claude 4.6 series.
			'claude-sonnet-4-6'          => array(
				'input'  => 3.00,
				'output' => 15.00,
			),
			'claude-opus-4-6'            => array(
				'input'  => 5.00,   // $5 per 1M input tokens.
				'output' => 25.00,  // $25 per 1M output tokens.
			),
			// Claude 4.5 series (deprecated alias retained for backward compatibility).
			'claude-sonnet-4-5'          => array(
				'input'  => 3.00,
				'output' => 15.00,
			),
			'claude-sonnet-4-5-20250929' => array(
				'input'  => 3.00,
				'output' => 15.00,
			),
			'claude-opus-4-5'            => array(
				'input'  => 5.00,
				'output' => 25.00,
			),
			'claude-haiku-4-5'           => array(
				'input'  => 1.00,
				'output' => 5.00,
			),
			'claude-haiku-4-5-20251001'  => array(
				'input'  => 1.00,
				'output' => 5.00,
			),
			// Claude Haiku 5.5 (November 2026 refresh).
			'claude-haiku-5-5'           => array(
				'input'  => 0.10,   // From $0.10 per 1M input tokens.
				'output' => 0.50,   // From $0.50 per 1M output tokens.
			),
		),
		'ollama'       => array(
			'default' => array(
				'input'  => 0.00,
				'output' => 0.00,
			),
		),
		'lm_studio'    => array(
			'default' => array(
				'input'  => 0.00,
				'output' => 0.00,
			),
		),
		'unsloth'      => array(
			'default' => array(
				'input'  => 0.00,
				'output' => 0.00,
			),
		),
		'deepseek'     => array(
			// DeepSeek-V4.1-Flash — current flagship (cache-miss, off-peak pricing).
			// Off-peak: $0.15/$0.60 per 1M; peak 2× (window in PEAK_WINDOWS).
			// Cache hit: $0.003 off-peak / $0.006 peak.
			'deepseek-flash'               => array(
				'input'             => 0.15,  // $0.15 per 1M input tokens (cache miss, off-peak).
				'output'            => 0.60,  // $0.60 per 1M output tokens (off-peak).
				'peak_input'        => 0.30,  // $0.30 per 1M input tokens (peak).
				'peak_output'       => 1.20,  // $1.20 per 1M output tokens (peak).
				'cached_input'      => 0.003, // Cache hit, off-peak.
				'peak_cached_input' => 0.006, // Cache hit, peak.
			),
			// DeepSeek-V4-Pro — stays servable past 2026-09-14 (DeepSeek announced
			// continuation with unchanged billing on 2026-09-10; further notice
			// before any change). Off-peak: $0.66/$1.98 per 1M (cache miss).
			// Peak 2×. Cache hit: $0.022 off-peak / $0.044 peak.
			'deepseek-v4-pro'              => array(
				'input'             => 0.66,  // $0.66 per 1M input tokens (cache miss, off-peak).
				'output'            => 1.98,  // $1.98 per 1M output tokens (off-peak).
				'peak_input'        => 1.32,
				'peak_output'       => 3.96,
				'cached_input'      => 0.022,
				'peak_cached_input' => 0.044,
			),
			// Retired 2026-09-10 — the ids now serve V4.1 Flash and bill at Flash prices.
			'deepseek-v4-flash'            => array(
				'input'       => 0.15, // Billed at V4.1 Flash price (off-peak cache miss).
				'output'      => 0.60,
				'peak_input'  => 0.30,
				'peak_output' => 1.20,
			),
			'deepseek-v4-flash-vision-exp' => array(
				'input'       => 0.15, // Billed at V4.1 Flash price (off-peak cache miss).
				'output'      => 0.60,
				'peak_input'  => 0.30,
				'peak_output' => 1.20,
			),
		),
		'huggingface'  => array(
			// DeepSeek V3.2 (January 2026).
			'deepseek-ai/DeepSeek-V3.2'          => array(
				'input'  => 0.28, // $0.28 per 1M tokens (cache miss).
				'output' => 0.42, // $0.42 per 1M tokens.
			),
			// Llama 3.3 70B Instruct.
			'meta-llama/Llama-3.3-70B-Instruct'  => array(
				'input'  => 1.00, // $1.00 per 1M tokens ($0.001 per 1K).
				'output' => 1.00,
			),
			// Llama 3.1 8B Instruct.
			'meta-llama/Llama-3.1-8B-Instruct'   => array(
				'input'  => 0.30, // $0.30 per 1M tokens ($0.0003 per 1K).
				'output' => 0.30,
			),
			// Mistral 7B Instruct v0.3.
			'mistralai/Mistral-7B-Instruct-v0.3' => array(
				'input'  => 0.20, // $0.20 per 1M tokens ($0.0002 per 1K).
				'output' => 0.20,
			),
			// Phi-3 Mini 4K Instruct.
			'microsoft/Phi-3-mini-4k-instruct'   => array(
				'input'  => 0.10, // $0.10 per 1M tokens ($0.0001 per 1K).
				'output' => 0.10,
			),
			// Qwen 2.5 72B Instruct.
			'Qwen/Qwen2.5-72B-Instruct'          => array(
				'input'  => 1.00, // $1.00 per 1M tokens ($0.001 per 1K).
				'output' => 1.00,
			),
			// Qwen 2.5 7B Instruct.
			'Qwen/Qwen2.5-7B-Instruct'           => array(
				'input'  => 0.20, // $0.20 per 1M tokens ($0.0002 per 1K).
				'output' => 0.20,
			),
			// Default fallback for unknown Hugging Face models.
			// Uses average pricing for estimation when specific model is not listed.
			'default'                            => array(
				'input'  => 0.50, // $0.50 per 1M tokens (estimated average).
				'output' => 0.50, // $0.50 per 1M tokens (estimated average).
			),
		),
		'openrouter'   => array(
			// OpenRouter passes through provider pricing; use OpenRouter's
			// own pricing when known, otherwise fall back to estimated average.
			// Prices as of June 2026.
			'default' => array(
				'input'  => 1.00, // $1.00 per 1M tokens (blended average).
				'output' => 3.00, // $3.00 per 1M tokens (blended average).
			),
		),
		'typesafe'     => array(
			// TypeSafe Jev (System One decision model) — input-only billing.
			// Output tokens are free by design. Published rate: $0.042 per 1M
			// input tokens (September 2026).
			'jev-latest' => array(
				'input'  => 0.042,
				'output' => 0.0,
			),
			'jev-1.13.0' => array(
				'input'  => 0.042,
				'output' => 0.0,
			),
			'jev-1.14.0' => array(
				'input'  => 0.042,
				'output' => 0.0,
			),
			'default'    => array(
				'input'  => 0.042,
				'output' => 0.0,
			),
		),
		'nvidia'       => array(
			// NVIDIA NIM pricing varies by model. Default to estimated average.
			'default' => array(
				'input'  => 1.00, // $1.00 per 1M tokens (estimated).
				'output' => 3.00, // $3.00 per 1M tokens (estimated).
			),
		),
		'cloudflare'   => array(
			// Cloudflare Workers AI — free during beta, token-based pricing
			// after GA. Conservative estimates as of June 2026.
			// Model-specific rates from Workers AI docs.
			'@cf/meta/llama-3.2-1b-instruct' => array(
				'input'  => 0.027,  // $0.027 per 1M input tokens.
				'output' => 0.201,  // $0.201 per 1M output tokens.
			),
			'@cf/meta/llama-3.1-8b-instruct' => array(
				'input'  => 0.10,  // $0.10 per 1M tokens.
				'output' => 0.10,  // $0.10 per 1M tokens.
			),
			'default'                        => array(
				'input'  => 0.10,  // $0.10 per 1M tokens (estimated average).
				'output' => 0.10,  // $0.10 per 1M tokens (estimated average).
			),
		),
		'digitalocean' => array(
			// DigitalOcean GenAI Platform pricing (June 2026).
			'default' => array(
				'input'  => 1.00, // $1.00 per 1M tokens (estimated).
				'output' => 3.00, // $3.00 per 1M tokens (estimated).
			),
		),
		'baseten'      => array(
			// Baseten model-dependent pricing. Default to conservative estimate.
			'default' => array(
				'input'  => 1.00, // $1.00 per 1M tokens (estimated).
				'output' => 3.00, // $3.00 per 1M tokens (estimated).
			),
		),
		'nv_hosted'    => array(
			// NV oOS Cloud hosted models — wholesale cost plus 7 % service fee.
			// The billing observer derives the exact cost per request; this
			// fallback enables dashboard aggregation before the observer fires.
			'default' => array(
				'input'  => 0.50, // $0.50 per 1M tokens (wholesale estimate).
				'output' => 2.00, // $2.00 per 1M tokens (wholesale estimate).
			),
		),
	);

	/**
	 * Provider peak-hour pricing windows (UTC).
	 *
	 * Providers that bill a peak and an off-peak rate per token (DeepSeek since
	 * 2026-08-16) declare their schedule here. Each hour range is
	 * `array( start, end )` with an inclusive start and exclusive end. Weekdays
	 * use ISO-8601 numbering (1 = Monday … 7 = Sunday). Only models listed in
	 * {@see PRICING} with `peak_input` / `peak_output` keys resolve against this
	 * schedule — every other model ignores it entirely.
	 *
	 * @since 1.1.76
	 *
	 * @var array
	 */
	const PEAK_WINDOWS = array(
		// DeepSeek: peak 01:00–04:00 and 06:00–10:00 UTC, Monday–Friday.
		// Source: https://api-docs.deepseek.com/quick_start/pricing/ (2026-09-10).
		'deepseek' => array(
			'days'  => array( 1, 2, 3, 4, 5 ),
			'hours' => array(
				array( 1, 4 ),
				array( 6, 10 ),
			),
		),
	);

	/**
	 * Calculate cost for a specific usage record.
	 *
	 * Time-independent legacy entry point: always uses the canonical
	 * (off-peak) rates. Use {@see calculate_cost_at()} for peak/off-peak
	 * resolution.
	 *
	 * @param string $provider      Provider name (e.g., 'openai', 'gemini').
	 * @param string $model         Model name (e.g., 'gpt-4o', 'gemini-1.5-pro').
	 * @param int    $input_tokens  Input token count.
	 * @param int    $output_tokens Output token count.
	 * @return float Cost in USD.
	 */
	public static function calculate_cost( $provider, $model, $input_tokens, $output_tokens ) {
		$pricing = self::get_model_pricing( $provider, $model );

		if ( ! $pricing ) {
			return 0.0;
		}

		$input_cost  = ( $input_tokens / 1000000 ) * $pricing['input'];
		$output_cost = ( $output_tokens / 1000000 ) * $pricing['output'];

		return $input_cost + $output_cost;
	}

	/**
	 * Get pricing for a specific model.
	 *
	 * @param string $provider Provider name.
	 * @param string $model    Model name.
	 * @return array|null Pricing array with 'input' and 'output' keys, or null if not found.
	 */
	public static function get_model_pricing( $provider, $model ) {
		$provider = sanitize_key( $provider );
		$model    = sanitize_text_field( $model );

		// Normalize model name (remove version suffixes for matching).
		$model_normalized = self::normalize_model_name( $model );

		// Check if provider exists in pricing.
		if ( ! isset( self::PRICING[ $provider ] ) ) {
			return null;
		}

		$provider_pricing = self::PRICING[ $provider ];

		// Try exact match first.
		if ( isset( $provider_pricing[ $model ] ) ) {
			return $provider_pricing[ $model ];
		}

		// Try normalized model name.
		if ( isset( $provider_pricing[ $model_normalized ] ) ) {
			return $provider_pricing[ $model_normalized ];
		}

		// For ollama, lm_studio, huggingface, openrouter, nvidia, cloudflare,
		// digitalocean, baseten, and nv_hosted, return default pricing if available.
		if ( in_array( $provider, array( 'ollama', 'lm_studio', 'unsloth', 'huggingface', 'openrouter', 'nvidia', 'cloudflare', 'digitalocean', 'baseten', 'nv_hosted' ), true ) ) {
			if ( isset( $provider_pricing['default'] ) ) {
				return $provider_pricing['default'];
			}
		}

		// Try to find the longest matching prefix (e.g., 'gpt-5-2025-08-07' should match 'gpt-5').
		// This ensures we get the most specific match when multiple models share a prefix.
		$best_match        = null;
		$best_match_length = 0;

		foreach ( $provider_pricing as $known_model => $pricing ) {
			if ( 0 === strpos( $model, $known_model ) ) {
				$match_length = strlen( $known_model );

				// Keep the longest matching prefix.
				if ( $match_length > $best_match_length ) {
					$best_match        = $pricing;
					$best_match_length = $match_length;
				}
			}
		}

		if ( $best_match ) {
			return $best_match;
		}

		// No pricing found.
		return null;
	}

	/**
	 * Determine whether the given timestamp falls inside a provider's peak window.
	 *
	 * @since 1.1.76
	 *
	 * @param string   $provider  Provider name (e.g. 'deepseek').
	 * @param int|null $timestamp Unix timestamp in UTC. Defaults to the current time.
	 * @return bool True when the provider has a peak schedule and the timestamp is in-window.
	 */
	public static function is_peak_time( $provider, $timestamp = null ) {
		$provider = sanitize_key( $provider );

		if ( ! isset( self::PEAK_WINDOWS[ $provider ] ) ) {
			return false;
		}

		$timestamp = null === $timestamp ? time() : max( 0, (int) $timestamp );
		$window    = self::PEAK_WINDOWS[ $provider ];

		$weekday = (int) gmdate( 'N', $timestamp );
		$hour    = (int) gmdate( 'G', $timestamp );

		if ( ! in_array( $weekday, $window['days'], true ) ) {
			return false;
		}

		foreach ( $window['hours'] as $range ) {
			if ( $hour >= $range[0] && $hour < $range[1] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get pricing for a specific model resolved for a point in time.
	 *
	 * Returns the same shape as {@see get_model_pricing()} — `input`/`output`
	 * hold the standard (off-peak) rates. When the model declares
	 * `peak_input`/`peak_output` and the timestamp falls inside the provider's
	 * peak window, those rates are substituted and a `rate_class` key
	 * (`'peak'` or `'off-peak'`) is added. Models without peak keys are
	 * returned unchanged, so existing consumers see identical data.
	 *
	 * @since 1.1.76
	 *
	 * @param string   $provider  Provider name.
	 * @param string   $model     Model name.
	 * @param int|null $timestamp Unix timestamp in UTC. Defaults to the current time.
	 * @return array|null Pricing array, or null when the model is unknown.
	 */
	public static function get_model_pricing_at( $provider, $model, $timestamp = null ) {
		$pricing = self::get_model_pricing( $provider, $model );

		if ( ! $pricing || ! isset( $pricing['peak_input'], $pricing['peak_output'] ) ) {
			return $pricing;
		}

		$rate_class = self::is_peak_time( $provider, $timestamp ) ? 'peak' : 'off-peak';
		$resolved   = $pricing;

		if ( 'peak' === $rate_class ) {
			$resolved['input']  = $pricing['peak_input'];
			$resolved['output'] = $pricing['peak_output'];

			if ( isset( $pricing['cached_input'], $pricing['peak_cached_input'] ) ) {
				$resolved['cached_input'] = $pricing['peak_cached_input'];
			}
		}

		$resolved['rate_class'] = $rate_class;

		return $resolved;
	}

	/**
	 * Calculate cost for a specific usage record resolved for a point in time.
	 *
	 * Same math as {@see calculate_cost()}, but resolves peak/off-peak pricing
	 * via {@see get_model_pricing_at()}. The legacy {@see calculate_cost()}
	 * remains time-independent on the canonical (off-peak) rates, so existing
	 * callers and tests are unaffected.
	 *
	 * @since 1.1.76
	 *
	 * @param string   $provider      Provider name.
	 * @param string   $model         Model name.
	 * @param int      $input_tokens  Input token count.
	 * @param int      $output_tokens Output token count.
	 * @param int|null $timestamp     Unix timestamp in UTC. Defaults to the current time.
	 * @return float Cost in USD.
	 */
	public static function calculate_cost_at( $provider, $model, $input_tokens, $output_tokens, $timestamp = null ) {
		$pricing = self::get_model_pricing_at( $provider, $model, $timestamp );

		if ( ! $pricing ) {
			return 0.0;
		}

		$input_cost  = ( $input_tokens / 1000000 ) * $pricing['input'];
		$output_cost = ( $output_tokens / 1000000 ) * $pricing['output'];

		return $input_cost + $output_cost;
	}

	/**
	 * Normalize model name for matching.
	 *
	 * Removes version suffixes and dates from model names.
	 *
	 * @param string $model Model name.
	 * @return string Normalized model name.
	 */
	private static function normalize_model_name( $model ) {
		// Remove common version suffixes.
		$model = preg_replace( '/-\d{4}(-\d{2})?(-\d{2})?$/', '', $model );
		$model = preg_replace( '/-preview$/', '', $model );
		$model = preg_replace( '/-turbo-preview$/', '-turbo', $model );

		return $model;
	}

	/**
	 * Calculate cost breakdown from usage data.
	 *
	 * Pure calculation function - does not access database or other services.
	 *
	 * @param array  $usage_data Usage data structure (from token tracking).
	 * @param string $start_date Start date (YYYY-MM-DD).
	 * @param string $end_date   End date (YYYY-MM-DD).
	 * @return array Cost breakdown with totals by provider, model, and tool.
	 */
	public static function calculate_cost_breakdown( $usage_data, $start_date, $end_date ) {
		$breakdown = array(
			'total_cost'  => 0.0,
			'by_provider' => array(),
			'by_model'    => array(),
			'by_tool'     => array(),
			'by_date'     => array(),
		);

		// Parse date range.
		$start_timestamp = strtotime( $start_date );
		$end_timestamp   = strtotime( $end_date );

		if ( ! $start_timestamp || ! $end_timestamp || ! is_array( $usage_data ) ) {
			return $breakdown;
		}

		// Process each tool's usage.
		foreach ( $usage_data as $tool_slug => $tool_data ) {
			if ( ! isset( $tool_data['daily'] ) || ! is_array( $tool_data['daily'] ) ) {
				continue;
			}

			// Process daily usage within date range.
			foreach ( $tool_data['daily'] as $date_key => $tokens ) {
				$date_timestamp = strtotime( $date_key );

				if ( $date_timestamp < $start_timestamp || $date_timestamp > $end_timestamp ) {
					continue;
				}

				// Estimate cost based on tokens (we need provider/model info for accurate costs).
				// For now, use a default estimation. This will be enhanced when we track provider/model.
				$cost = self::estimate_cost_from_tokens( $tokens );

				$breakdown['total_cost'] += $cost;

				// Aggregate by date.
				if ( ! isset( $breakdown['by_date'][ $date_key ] ) ) {
					$breakdown['by_date'][ $date_key ] = 0.0;
				}
				$breakdown['by_date'][ $date_key ] += $cost;

				// Aggregate by tool.
				if ( ! isset( $breakdown['by_tool'][ $tool_slug ] ) ) {
					$breakdown['by_tool'][ $tool_slug ] = 0.0;
				}
				$breakdown['by_tool'][ $tool_slug ] += $cost;
			}
		}

		return $breakdown;
	}

	/**
	 * Estimate cost from total tokens (when provider/model is unknown).
	 *
	 * Uses an average cost based on common models.
	 *
	 * @param int $tokens Total token count.
	 * @return float Estimated cost in USD.
	 */
	private static function estimate_cost_from_tokens( $tokens ) {
		// July 2026: blended baseline anchored to GPT-5.4-mini (input $0.75 + output $4.50,
		// weighted toward input-heavy workloads). Yields a conservative ~$0.50 per 1M tokens.
		$avg_cost_per_million = 0.50;

		return ( $tokens / 1000000 ) * $avg_cost_per_million;
	}

	/**
	 * Get all providers with their models.
	 *
	 * @return array Provider => models array.
	 */
	public static function get_all_providers() {
		return self::PRICING;
	}

	/**
	 * Get models for a specific provider.
	 *
	 * @param string $provider Provider name.
	 * @return array Model names, or empty array if provider not found.
	 */
	public static function get_provider_models( $provider ) {
		$provider = sanitize_key( $provider );

		if ( ! isset( self::PRICING[ $provider ] ) ) {
			return array();
		}

		return array_keys( self::PRICING[ $provider ] );
	}

	/**
	 * Calculate ROI from cost and productivity metrics.
	 *
	 * Pure calculation function - does not access database or other services.
	 *
	 * @param float $total_cost Total cost in USD.
	 * @param array $metrics    Productivity metrics (time_saved_hours, tasks_automated, hourly_rate).
	 * @return array ROI data.
	 */
	public static function calculate_roi( $total_cost, $metrics ) {
		$roi = array(
			'total_cost'      => floatval( $total_cost ),
			'time_saved'      => isset( $metrics['time_saved_hours'] ) ? floatval( $metrics['time_saved_hours'] ) : 0,
			'tasks_automated' => isset( $metrics['tasks_automated'] ) ? intval( $metrics['tasks_automated'] ) : 0,
			'cost_per_task'   => 0.0,
			'hourly_rate'     => isset( $metrics['hourly_rate'] ) ? floatval( $metrics['hourly_rate'] ) : 50.0,
			'value_generated' => 0.0,
			'roi_percentage'  => 0.0,
		);

		if ( $roi['tasks_automated'] > 0 ) {
			$roi['cost_per_task'] = $roi['total_cost'] / $roi['tasks_automated'];
		}

		$roi['value_generated'] = $roi['time_saved'] * $roi['hourly_rate'];

		if ( $roi['total_cost'] > 0 ) {
			$roi['roi_percentage'] = ( ( $roi['value_generated'] - $roi['total_cost'] ) / $roi['total_cost'] ) * 100;
		}

		return $roi;
	}

	/**
	 * Format cost for display.
	 *
	 * @param float $cost Cost in USD.
	 * @return string Formatted cost string (e.g., "$1.23").
	 */
	public static function format_cost( $cost ) {
		return '$' . number_format( $cost, 4 );
	}
}
