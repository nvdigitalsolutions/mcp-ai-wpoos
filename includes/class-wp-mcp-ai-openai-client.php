<?php
/**
 * OpenAI API client wrapper.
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

if ( ! class_exists( 'WP_MCP_AI_OpenAI_Client' ) ) {
	/**
	 * Provides a small wrapper around OpenAI's Chat Completions HTTP endpoint.
	 */
	class WP_MCP_AI_OpenAI_Client {
		const CHAT_COMPLETIONS_ENDPOINT     = 'https://api.openai.com/v1/chat/completions';
		const RESPONSES_ENDPOINT            = 'https://api.openai.com/v1/responses';
		const FILES_ENDPOINT                = 'https://api.openai.com/v1/files';
		const AUDIO_SPEECH_ENDPOINT         = 'https://api.openai.com/v1/audio/speech';
		const AUDIO_TRANSCRIPTIONS_ENDPOINT = 'https://api.openai.com/v1/audio/transcriptions';
		const AUDIO_TRANSLATIONS_ENDPOINT   = 'https://api.openai.com/v1/audio/translations';
		const IMAGES_ENDPOINT               = 'https://api.openai.com/v1/images/generations';
		const IMAGES_EDITS_ENDPOINT         = 'https://api.openai.com/v1/images/edits';
		const IMAGES_VARIATIONS_ENDPOINT    = 'https://api.openai.com/v1/images/variations';
		const MODERATIONS_ENDPOINT          = 'https://api.openai.com/v1/moderations';
		const VECTOR_STORES_ENDPOINT        = 'https://api.openai.com/v1/vector_stores';
		const BATCHES_ENDPOINT              = 'https://api.openai.com/v1/batches';
		const CHAT_APPROX_CHARS_PER_TOKEN   = 4; // Heuristic for estimating tokens from character count.

		/**
		 * Determine whether a given image model accepts the response_format parameter.
		 *
		 * @param string $model Image model identifier.
		 * @return bool
		 */
		public static function image_model_supports_response_format( $model ) {
			$model = sanitize_text_field( $model );

			// As of mid-2026, the OpenAI Images API rejects the response_format parameter
			// for all models (both DALL·E and gpt-image families). gpt-image models never
			// supported it and always return base64; DALL·E models return "Unknown
			// parameter: response_format" when it is included. The API defaults to "url"
			// which the client already handles by downloading the image.
			//
			// Callers that still need this parameter can re-enable it via the
			// wp_mcp_ai_image_model_supports_response_format filter.
			$supported = false;
			/**
			 * Filter whether the supplied image model supports the response_format parameter.
			 *
			 * @param bool   $supported Whether the response_format parameter is supported.
			 * @param string $model     Model identifier.
			 */
			return (bool) apply_filters( 'wp_mcp_ai_image_model_supports_response_format', $supported, $model );
		}

		/**
		 * Determine whether a given image model accepts the style parameter.
		 *
		 * The style parameter (natural or vivid) is only supported by DALL-E 3.
		 * Other models (gpt-image-1, gpt-image-1.5, gpt-image-2, dall-e-2) do not support this parameter.
		 *
		 * @param string $model Image model identifier.
		 * @return bool
		 */
		public static function image_model_supports_style( $model ) {
			$model = sanitize_text_field( $model );

			// Only DALL-E 3 supports the style parameter.
			$model_lower = strtolower( $model );
			$supported   = ( 'dall-e-3' === $model_lower );

			/**
			 * Filter whether the supplied image model supports the style parameter.
			 *
			 * @param bool   $supported Whether the style parameter is supported.
			 * @param string $model     Model identifier.
			 */
			return (bool) apply_filters( 'wp_mcp_ai_image_model_supports_style', $supported, $model );
		}

		/**
		 * Determine whether a model identifier refers to a gpt-image family model.
		 *
		 * The gpt-image family (1, 1.5, 2, 2.5 and 2.6) uses the
		 * Responses API endpoint (/v1/responses) rather than the classic
		 * Images API (/v1/images/generations). This helper centralises that
		 * check so payload construction, endpoint selection, and response
		 * parsing can branch correctly.
		 *
		 * @param string $model Image model identifier.
		 * @return bool
		 */
		public static function is_gpt_image_model( $model ) {
						$model       = sanitize_text_field( $model );
						$model_lower = strtolower( $model );

						$is_gpt = ( 0 === strpos( $model_lower, 'gpt-image' ) );

			/**
			 * Filter whether the supplied model is a gpt-image family model.
			 *
			 * @param bool   $is_gpt Whether the model uses the Responses API.
			 * @param string $model  Model identifier.
			 */
			return (bool) apply_filters( 'wp_mcp_ai_is_gpt_image_model', $is_gpt, $model );
		}

		/**
		 * Determine whether the given gpt-image model is directly supported
		 * as a mainline model in the Responses API.
		 *
		 * As of mid-2026, only gpt-image-1 and gpt-image-1-mini are
		 * supported as mainline models. gpt-image-1.5 and gpt-image-2
		 * require using a chat model (e.g. gpt-5.4) with the
		 * image_generation tool instead.
		 *
		 * @param string $model Image model identifier.
		 * @return bool
		 */
		public static function is_directly_supported_gpt_image_model( $model ) {
				// As of mid-2026, gpt-image models (1, 1-mini, 1.5, 2) are not
				// reliably available as mainline Responses API models on all
				// accounts. Always fall back to chat models with the
				// image_generation tool.
				return false;
		}

		/**
		 * Get a suitable chat model to use as fallback for image generation
		 * when the requested gpt-image model is not directly supported.
		 *
		 * Prefers the site's configured default OpenAI model if it is a GPT
		 * family model; otherwise falls back to gpt-5.4.
		 *
		 * @return string
		 */
		public static function get_image_fallback_chat_model() {
				$settings      = WP_MCP_AI_Admin_Settings::get_settings();
				$default_model = isset( $settings['default_model'] ) ? sanitize_text_field( $settings['default_model'] ) : 'gpt-6.2-sol';

				// Use the site's configured default chat model if it is a GPT
				// family model that can use the image_generation tool.
				// GPT-4.x and GPT-5.x models both support this via the
				// Responses API.
			if ( self::is_chat_model_for_image_gen( $default_model ) ) {
				return $default_model;
			}

				return 'gpt-6.2-sol';
		}

				/**
				 * Determine whether a model is a GPT chat model that can use the
				 * image_generation tool via the Responses API.
				 *
				 * GPT-5 and newer chat models support the image_generation tool
				 * when sent to the Responses API endpoint.
				 *
				 * @param string $model Model identifier.
				 * @return bool
				 */
		public static function is_chat_model_for_image_gen( $model ) {
			$model = sanitize_text_field( $model );

			// GPT-4.x and GPT-5.x chat models support the image_generation
			// tool via the Responses API.
			if (
				0 === stripos( $model, 'gpt-4' ) ||
				0 === stripos( $model, 'gpt-5' )
			) {
				return true;
			}

			/**
			 * Filter whether a model can use the image_generation tool.
			 *
			 * @param bool   $is_chat_model Whether the model supports image_generation.
			 * @param string $model         Model identifier.
			 */
			return (bool) apply_filters( 'wp_mcp_ai_is_chat_model_for_image_gen', false, $model );
		}

				/**
				 * Extract the base64-encoded image from a Responses API response body.
				 *
				 * The Responses API nests image data inside
				 * output[0].content[0].image.b64_json. This helper walks that
				 * structure and returns the raw base64 string or a WP_Error.
				 *
				 * @param array $decoded JSON-decoded Responses API response body.
				 * @return string|WP_Error Base64 string or WP_Error on failure.
				 */
		private function extract_b64_from_responses_output( $decoded ) {
			if ( empty( $decoded['output'] ) || ! is_array( $decoded['output'] ) ) {
				WP_MCP_AI_Logger::log_error(
					'Responses API response missing output array.',
					array( 'response' => $decoded )
				);

				return new WP_Error(
					'wp_mcp_ai_image_empty',
					__( 'OpenAI returned an empty image response.', 'mcp-ai-wpoos' )
				);
			}

				// Walk each output item looking for image data.
			foreach ( $decoded['output'] as $output_item ) {
				// Format 1: image_generation_call type (used by chat models).
				// The result field contains the base64-encoded image.
				if ( ! empty( $output_item['type'] ) && 'image_generation_call' === $output_item['type'] ) {
					if ( ! empty( $output_item['result'] ) ) {
						return (string) $output_item['result'];
					}
					continue;
				}

				// Format 2: content[0].image.b64_json (used by gpt-image models).
				if ( empty( $output_item['content'] ) || ! is_array( $output_item['content'] ) ) {
					continue;
				}

				foreach ( $output_item['content'] as $content_part ) {
					if ( ! empty( $content_part['image']['b64_json'] ) ) {
						return (string) $content_part['image']['b64_json'];
					}
				}
			}

			WP_MCP_AI_Logger::log_error(
				'Responses API output contained no image payload.',
				array( 'response' => $decoded )
			);

			return new WP_Error(
				'wp_mcp_ai_image_empty',
				__( 'OpenAI returned an empty image response.', 'mcp-ai-wpoos' )
			);
		}

		/**
		 * Edit an image via the Responses API (gpt-image models).
		 *
		 * Sends the image as a base64 data URL inside the input array
		 * along with the text prompt. Returns the same envelope shape
		 * as the classic edit_image() path so callers don't need to
		 * branch on the model family.
		 *
		 * @param string $image_path Local path to the source image.
		 * @param string $prompt     Edit instruction.
		 * @param string $model      gpt-image model identifier.
		 * @param string $size       Requested output size.
		 * @param int    $n          Number of images to generate.
		 * @param string $api_key    OpenAI API key.
		 * @param int    $timeout    HTTP request timeout in seconds.
		 * @return array|WP_Error
		 */
		private function edit_image_via_responses_api( $image_path, $prompt, $model, $size, $n, $api_key, $timeout ) {
				// Use chat model fallback if the requested image model is not
				// directly supported as a mainline Responses API model.
			if ( self::is_gpt_image_model( $model ) && ! self::is_directly_supported_gpt_image_model( $model ) ) {
				$model = self::get_image_fallback_chat_model();
			}
			$image_binary = file_get_contents( $image_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local plugin or temp file; WP_Filesystem is not available in this REST/cron/tool execution context.
			if ( false === $image_binary || '' === $image_binary ) {
				return new WP_Error(
					'wp_mcp_ai_image_not_found',
					__( 'The image file to edit could not be read.', 'mcp-ai-wpoos' ),
					array( 'status' => 404 )
				);
			}

			$mime_type = mime_content_type( $image_path );
			if ( ! $mime_type || ! $this->is_image_content_type( $mime_type ) ) {
				$mime_type = 'image/png';
			}

			$b64_image = base64_encode( $image_binary ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding image payload for OpenAI Responses API.
			$data_url  = 'data:' . $mime_type . ';base64,' . $b64_image;

			$payload = array(
				'model' => $model,
				'input' => array(
					array(
						'type' => 'input_text',
						'text' => $prompt,
					),
					array(
						'type'      => 'input_image',
						'image_url' => array(
							'url' => $data_url,
						),
					),
				),
				'tools' => array(
					array(
						'type' => 'image_generation',
						'size' => $size,
					),
				),
			);

			$encoded_payload = wp_json_encode( $payload );
			if ( false === $encoded_payload ) {
				return new WP_Error( 'wp_mcp_ai_encoding_error', __( 'Failed to encode the OpenAI request payload.', 'mcp-ai-wpoos' ) );
			}

			$request_args = array(
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
				'body'    => $encoded_payload,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_image_edit_request',
				'Sending image edit request to OpenAI Responses API.',
				array(
					'model' => $model,
					'size'  => $size,
					'n'     => $n,
				)
			);

			$response = wp_remote_post( $this->resolve_endpoint( self::RESPONSES_ENDPOINT ), $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_event( 'openai_image_edit_error', 'Image edit request failed.', array( 'error' => $response->get_error_message() ) );
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI image edit request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				WP_MCP_AI_Logger::log_event(
					'openai_image_edit_error',
					'Image edit failed with HTTP code ' . $http_code,
					array( 'response' => $decoded )
				);

				return new WP_Error( 'wp_mcp_ai_openai_image_edit_error', $error_message, array( 'status' => $http_code ) );
			}

			$b64 = $this->extract_b64_from_responses_output( $decoded );
			if ( is_wp_error( $b64 ) ) {
				return $b64;
			}

			WP_MCP_AI_Logger::log_event( 'openai_image_edit_success', 'Image edit completed successfully via Responses API.' );

			// Return in the same envelope shape as the classic edit endpoint.
			return array(
				'success' => true,
				'data'    => array(
					array(
						'b64_json' => $b64,
					),
				),
				'created' => time(),
			);
		}

		/**
		 * Default OpenAI API base URL.
		 */
		const DEFAULT_BASE_URL = 'https://api.openai.com/v1';

		/**
		 * Retrieve the configured API key.
		 *
		 * @return string
		 */
		public function get_api_key() {
			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$key      = isset( $settings['openai_api_key'] ) ? $settings['openai_api_key'] : '';

			if ( empty( $key ) && class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
				$key = WP_MCP_AI_Credential_Resolver::get_api_key( 'openai' ) ?? '';
			}

			return $key;
		}

		/**
		 * Retrieve the configured base URL for the OpenAI API.
		 *
		 * When a custom base URL is configured (e.g. for ChatGPT Business/Enterprise
		 * or an OpenAI-compatible proxy), all requests are routed through it.
		 *
		 * @return string Base URL without trailing slash.
		 */
		public function get_base_url() {
			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$base_url = isset( $settings['openai_base_url'] ) ? trim( $settings['openai_base_url'] ) : '';

			if ( '' === $base_url ) {
				$base_url = self::DEFAULT_BASE_URL;
			}

			return untrailingslashit( $base_url );
		}

		/**
		 * Resolve a full endpoint URL respecting any custom base URL.
		 *
		 * Replaces the default https://api.openai.com/v1 prefix with the configured
		 * base URL so that all requests honour custom proxy / enterprise endpoints.
		 *
		 * @param string $default_url The default OpenAI endpoint URL.
		 * @return string Resolved endpoint URL.
		 */
		public function resolve_endpoint( $default_url ) {
			$base_url = $this->get_base_url();

			if ( self::DEFAULT_BASE_URL === $base_url ) {
				return $default_url;
			}

			// Replace the default base with the custom base.
			$path = str_replace( self::DEFAULT_BASE_URL, '', $default_url );

			return $base_url . $path;
		}

		/**
		 * Build the standard HTTP request headers for OpenAI API calls.
		 *
		 * Includes Authorization, Content-Type, and optional OpenAI-Organization
		 * and OpenAI-Project headers based on plugin settings. This follows
		 * OpenAI's current API authentication standards including project-scoped
		 * API keys and organization routing.
		 *
		 * @param string $api_key      API key for the Authorization header.
		 * @param string $content_type Content-Type header value. Default 'application/json'.
		 * @return array Associative array of HTTP headers.
		 */
		public function build_request_headers( $api_key, $content_type = 'application/json' ) {
			$headers = array(
				'Authorization' => 'Bearer ' . $api_key,
				'Content-Type'  => $content_type,
			);

			$settings = WP_MCP_AI_Admin_Settings::get_settings();

			// Add OpenAI-Organization header when an organization ID is configured.
			if ( ! empty( $settings['openai_organization_id'] ) ) {
				$headers['OpenAI-Organization'] = sanitize_text_field( $settings['openai_organization_id'] );
			}

			// Add OpenAI-Project header when a project ID is configured.
			// This scopes API usage, billing, and access to a specific project.
			if ( ! empty( $settings['openai_project_id'] ) ) {
				$headers['OpenAI-Project'] = sanitize_text_field( $settings['openai_project_id'] );
			}

			/**
			 * Filter the OpenAI request headers before sending.
			 *
			 * Allows third-party plugins to inject or modify headers for all
			 * OpenAI API requests (e.g. adding custom tracking or proxy headers).
			 *
			 * @since 2.6.0
			 *
			 * @param array  $headers  Associative array of HTTP headers.
			 * @param string $api_key  The API key being used.
			 * @param array  $settings Current plugin settings.
			 */
			$headers = apply_filters( 'wp_mcp_ai_openai_request_headers', $headers, $api_key, $settings );

			return $headers;
		}

		/**
		 * Upload a file to the OpenAI Files API.
		 *
		 * @param string $file_path Absolute file path on disk.
		 * @param array  $args      Optional arguments (purpose, filename, mime_type, timeout).
		 * @return array|WP_Error
		 */
		public function upload_file( $file_path, array $args = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$file_path = (string) $file_path;

			if ( '' === $file_path || ! file_exists( $file_path ) ) {
				return new WP_Error(
					'wp_mcp_ai_file_upload_missing_file',
					__( 'The file to upload could not be located.', 'mcp-ai-wpoos' ),
					array( 'status' => 404 )
				);
			}

			$purpose   = isset( $args['purpose'] ) ? sanitize_key( $args['purpose'] ) : '';
			$filename  = isset( $args['filename'] ) ? sanitize_file_name( $args['filename'] ) : '';
			$mime_type = isset( $args['mime_type'] ) ? sanitize_mime_type( $args['mime_type'] ) : '';

			if ( '' === $purpose ) {
				$purpose = 'assistants';
			}

			if ( '' === $filename ) {
				$filename = wp_basename( $file_path );
			}

			if ( '' === $mime_type ) {
				$mime_type = 'application/octet-stream';
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $args['timeout'] ) && '' !== $args['timeout'] ? absint( $args['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$file_contents = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local file for upload; no remote URL involved.

			if ( false === $file_contents ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI file upload failed to read file.',
					array(
						'file_path' => $file_path,
					)
				);

				return new WP_Error(
					'wp_mcp_ai_file_upload_read_failed',
					__( 'The file to upload could not be read.', 'mcp-ai-wpoos' )
				);
			}

			$boundary = 'wp-mcp-ai-' . wp_generate_password( 24, false, false );

			$request_headers = $this->build_request_headers( $api_key, 'multipart/form-data; boundary=' . $boundary );

			$request_body = $this->build_multipart_body(
				array( 'purpose' => $purpose ),
				array(
					'name'         => 'file',
					'filename'     => $filename,
					'content_type' => $mime_type,
					'contents'     => $file_contents,
				),
				$boundary
			);

			WP_MCP_AI_Logger::log_event(
				'openai_file_upload',
				'Uploading file to OpenAI.',
				array(
					'purpose'  => $purpose,
					'filename' => $filename,
				)
			);

			$request_args = array(
				'method'  => 'POST',
				'headers' => $request_headers,
				'body'    => $request_body,
				'timeout' => $timeout,
			);

			$response = $this->dispatch_http_request( $this->resolve_endpoint( self::FILES_ENDPOINT ), $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'OpenAI file upload failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_file_upload_http_error',
					__( 'The OpenAI file upload failed to complete.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code     = wp_remote_retrieve_response_code( $response );
			$body     = wp_remote_retrieve_body( $response );
			$decoded  = json_decode( $body, true );
			$json_err = json_last_error();

			if ( JSON_ERROR_NONE !== $json_err ) {
				WP_MCP_AI_Logger::log_error( 'Failed to decode OpenAI file upload response.', array( 'body' => $body ) );

				return new WP_Error( 'wp_mcp_ai_file_upload_invalid_response', __( 'OpenAI returned malformed JSON for the file upload.', 'mcp-ai-wpoos' ) );
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI file upload returned an error.',
					array(
						'code' => $code,
						'body' => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI file upload failed.', 'mcp-ai-wpoos' );

				// Enhance error message with actionable guidance.
				$enhanced_message = $message;
				$error_type       = isset( $decoded['error']['type'] ) ? $decoded['error']['type'] : '';

				// Check for common error patterns and provide helpful guidance.
				$is_invalid_file    = stripos( $message, 'invalid file' ) !== false;
				$is_unsupported     = stripos( $message, 'unsupported' ) !== false;
				$is_invalid_request = stripos( $error_type, 'invalid_request' ) !== false;

				if ( $is_invalid_file || $is_unsupported || $is_invalid_request ) {
					$file_ext = wp_check_filetype( $file_path );
					if ( in_array( strtolower( $file_ext['ext'] ), array( 'csv', 'xlsx', 'xls', 'pptx', 'ppt' ), true ) ) {
						$enhanced_message .= ' ' . sprintf(
							/* translators: %s: file extension */
							__( 'Note: %s files are unreliable for vector stores. Convert to PDF or TXT format first for best results.', 'mcp-ai-wpoos' ),
							strtoupper( $file_ext['ext'] )
						);
					} else {
						$enhanced_message .= ' ' . __( 'Ensure file is in a supported format (PDF, TXT, DOCX, MD, JSON, HTML) and is properly formatted.', 'mcp-ai-wpoos' );
					}
				} elseif ( stripos( $message, 'size' ) !== false || stripos( $message, 'too large' ) !== false ) {
					$enhanced_message .= ' ' . __( 'Try reducing file size by removing images, compressing content, or splitting into smaller files.', 'mcp-ai-wpoos' );
				} elseif ( stripos( $message, 'parse' ) !== false || stripos( $message, 'encoding' ) !== false ) {
					$enhanced_message .= ' ' . __( 'Check file encoding (should be UTF-8) and ensure text is properly formatted.', 'mcp-ai-wpoos' );
				}

				return new WP_Error(
					'wp_mcp_ai_file_upload_error',
					$enhanced_message,
					array(
						'status'           => $code,
						'response'         => $decoded,
						'original_message' => $message,
					)
				);
			}

			WP_MCP_AI_Logger::log_event(
				'openai_file_uploaded',
				'OpenAI file upload completed.',
				array(
					'file_id'  => isset( $decoded['id'] ) ? $decoded['id'] : '',
					'purpose'  => $purpose,
					'filename' => $filename,
				)
			);

			return is_array( $decoded ) ? $decoded : array();
		}

		/**
		 * Delete a file from the OpenAI Files API.
		 *
		 * @param string $file_id OpenAI file identifier.
		 * @return array|WP_Error
		 */
		public function delete_file( $file_id ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$file_id = sanitize_text_field( (string) $file_id );

			if ( '' === $file_id ) {
				return new WP_Error( 'wp_mcp_ai_missing_file_id', __( 'A file identifier must be supplied.', 'mcp-ai-wpoos' ) );
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $settings['request_timeout'] ) ? absint( $settings['request_timeout'] ) : 0;
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( trailingslashit( self::FILES_ENDPOINT ) . rawurlencode( $file_id ) );

			WP_MCP_AI_Logger::log_event(
				'openai_file_delete',
				'Deleting OpenAI file.',
				array( 'file_id' => $file_id )
			);

			$request_args = array(
				'method'  => 'DELETE',
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI file deletion failed.',
					array(
						'file_id' => $file_id,
						'error'   => $response->get_error_message(),
					)
				);

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_file_delete_http_error',
					__( 'The OpenAI file deletion request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code    = wp_remote_retrieve_response_code( $response );
			$body    = wp_remote_retrieve_body( $response );
			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_MCP_AI_Logger::log_error(
					'Failed to decode OpenAI file deletion response.',
					array(
						'file_id' => $file_id,
						'body'    => $body,
					)
				);

				return new WP_Error( 'wp_mcp_ai_file_delete_invalid_response', __( 'OpenAI returned malformed JSON for the file deletion.', 'mcp-ai-wpoos' ) );
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI file deletion returned an error.',
					array(
						'file_id' => $file_id,
						'code'    => $code,
						'body'    => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI file deletion failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_file_delete_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			WP_MCP_AI_Logger::log_event(
				'openai_file_deleted',
				'OpenAI file deletion completed.',
				array( 'file_id' => $file_id )
			);

			return is_array( $decoded ) ? $decoded : array();
		}

		/**
		 * Download a stored file from the OpenAI Files API.
		 *
		 * @param string $file_id OpenAI file identifier.
		 * @param array  $args    Optional arguments (timeout).
		 * @return array|WP_Error Array containing body, headers, and metadata or WP_Error on failure.
		 */
		public function download_file( $file_id, array $args = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$file_id = sanitize_text_field( (string) $file_id );

			if ( '' === $file_id ) {
				return new WP_Error( 'wp_mcp_ai_missing_file_id', __( 'A file identifier must be supplied.', 'mcp-ai-wpoos' ) );
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $args['timeout'] ) && '' !== $args['timeout'] ? absint( $args['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( trailingslashit( self::FILES_ENDPOINT ) . rawurlencode( $file_id ) . '/content' );

			$request_args = array(
				'method'  => 'GET',
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_file_download',
				'Downloading file from OpenAI.',
				array( 'file_id' => $file_id )
			);

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI file download request failed.',
					array(
						'file_id' => $file_id,
						'error'   => $response->get_error_message(),
					)
				);

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_http_error',
					__( 'The OpenAI file could not be downloaded.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$status_code = wp_remote_retrieve_response_code( $response );
			$body        = wp_remote_retrieve_body( $response );

			if ( $status_code < 200 || $status_code >= 300 ) {
				$decoded = json_decode( $body, true );
				$message = __( 'OpenAI returned an unexpected response while downloading the file.', 'mcp-ai-wpoos' );

				if ( isset( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] ) && '' !== $decoded['error']['message'] ) {
					$message = $decoded['error']['message'];
				}

				WP_MCP_AI_Logger::log_error(
					'OpenAI file download returned an error.',
					array(
						'file_id' => $file_id,
						'status'  => $status_code,
						'body'    => is_array( $decoded ) ? $decoded : $body,
					)
				);

				return new WP_Error(
					'wp_mcp_ai_file_download_failed',
					$message,
					array(
						'status'  => $status_code,
						'file_id' => $file_id,
						'body'    => $decoded,
					)
				);
			}

			if ( '' === $body ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI file download returned an empty body.',
					array( 'file_id' => $file_id )
				);

				return new WP_Error( 'wp_mcp_ai_file_download_empty', __( 'The downloaded OpenAI file was empty.', 'mcp-ai-wpoos' ) );
			}

			$headers = wp_remote_retrieve_headers( $response );
			if ( $headers instanceof WP_HTTP_Headers ) {
				$headers = $headers->getAll();
			}

			$normalised_headers = array();
			if ( is_array( $headers ) ) {
				foreach ( $headers as $key => $value ) {
					$key                        = strtolower( (string) $key );
					$value                      = is_array( $value ) ? implode( ',', $value ) : (string) $value;
					$normalised_headers[ $key ] = $value;
				}
			}

			$content_type = isset( $normalised_headers['content-type'] ) ? $normalised_headers['content-type'] : 'application/octet-stream';
			$filename     = '';

			if ( isset( $normalised_headers['content-disposition'] ) ) {
				$filename = $this->parse_content_disposition_filename( $normalised_headers['content-disposition'] );
			}

			return array(
				'body'         => $body,
				'headers'      => $normalised_headers,
				'content_type' => $content_type,
				'filename'     => $filename,
				'status_code'  => $status_code,
				'file_id'      => $file_id,
			);
		}

		/**
		 * List files from the OpenAI Files API.
		 *
		 * @param array $args Optional arguments (purpose, limit, order, after, timeout).
		 * @return array|WP_Error Array containing files list or WP_Error on failure.
		 */
		public function list_files( array $args = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $args['timeout'] ) && '' !== $args['timeout'] ? absint( $args['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			// Build query parameters.
			$query_params = array();

			if ( isset( $args['purpose'] ) && '' !== $args['purpose'] ) {
				$query_params['purpose'] = sanitize_key( $args['purpose'] );
			}

			if ( isset( $args['limit'] ) && '' !== $args['limit'] ) {
				$query_params['limit'] = absint( $args['limit'] );
			}

			if ( isset( $args['order'] ) && '' !== $args['order'] ) {
				$query_params['order'] = in_array( $args['order'], array( 'asc', 'desc' ), true ) ? $args['order'] : 'desc';
			}

			if ( isset( $args['after'] ) && '' !== $args['after'] ) {
				$query_params['after'] = sanitize_text_field( $args['after'] );
			}

			$endpoint = $this->resolve_endpoint( self::FILES_ENDPOINT );
			if ( ! empty( $query_params ) ) {
				$endpoint = add_query_arg( $query_params, $endpoint );
			}

			$request_args = array(
				'method'  => 'GET',
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_list_files',
				'Listing files from OpenAI.',
				$query_params
			);

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'OpenAI list files request failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_list_files_http_error',
					__( 'The OpenAI files list request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code     = wp_remote_retrieve_response_code( $response );
			$body     = wp_remote_retrieve_body( $response );
			$decoded  = json_decode( $body, true );
			$json_err = json_last_error();

			if ( JSON_ERROR_NONE !== $json_err ) {
				WP_MCP_AI_Logger::log_error( 'Failed to decode OpenAI list files response.', array( 'body' => $body ) );

				return new WP_Error( 'wp_mcp_ai_list_files_invalid_response', __( 'OpenAI returned malformed JSON for the files list.', 'mcp-ai-wpoos' ) );
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI list files returned an error.',
					array(
						'code' => $code,
						'body' => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI files list request failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_list_files_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			WP_MCP_AI_Logger::log_event(
				'openai_files_listed',
				'OpenAI files list retrieved successfully.',
				array(
					'count' => isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? count( $decoded['data'] ) : 0,
				)
			);

			return is_array( $decoded ) ? $decoded : array();
		}

		/**
		 * Retrieve metadata for a file from the OpenAI Files API.
		 *
		 * @param string $file_id OpenAI file identifier.
		 * @param array  $args    Optional arguments (timeout).
		 * @return array|WP_Error Array containing file metadata or WP_Error on failure.
		 */
		public function retrieve_file( $file_id, array $args = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$file_id = sanitize_text_field( (string) $file_id );

			if ( '' === $file_id ) {
				return new WP_Error( 'wp_mcp_ai_missing_file_id', __( 'A file identifier must be supplied.', 'mcp-ai-wpoos' ) );
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $args['timeout'] ) && '' !== $args['timeout'] ? absint( $args['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( trailingslashit( self::FILES_ENDPOINT ) . rawurlencode( $file_id ) );

			$request_args = array(
				'method'  => 'GET',
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_retrieve_file',
				'Retrieving file metadata from OpenAI.',
				array( 'file_id' => $file_id )
			);

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI retrieve file request failed.',
					array(
						'file_id' => $file_id,
						'error'   => $response->get_error_message(),
					)
				);

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_retrieve_file_http_error',
					__( 'The OpenAI file metadata request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code    = wp_remote_retrieve_response_code( $response );
			$body    = wp_remote_retrieve_body( $response );
			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_MCP_AI_Logger::log_error(
					'Failed to decode OpenAI retrieve file response.',
					array(
						'file_id' => $file_id,
						'body'    => $body,
					)
				);

				return new WP_Error( 'wp_mcp_ai_retrieve_file_invalid_response', __( 'OpenAI returned malformed JSON for the file metadata.', 'mcp-ai-wpoos' ) );
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI retrieve file returned an error.',
					array(
						'file_id' => $file_id,
						'code'    => $code,
						'body'    => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI file metadata request failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_retrieve_file_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			WP_MCP_AI_Logger::log_event(
				'openai_file_retrieved',
				'OpenAI file metadata retrieved successfully.',
				array( 'file_id' => $file_id )
			);

			return is_array( $decoded ) ? $decoded : array();
		}

		/**
		 * List available models from OpenAI.
		 *
		 * @param array $args Optional arguments (timeout, bypass_cache).
		 * @return array|WP_Error Array containing models list or WP_Error on failure.
		 */
		public function list_models( array $args = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			// Check if caching is enabled.
			$settings     = WP_MCP_AI_Admin_Settings::get_settings();
			$use_cache    = ! empty( $settings['enable_openai_api_caching'] );
			$bypass_cache = isset( $args['bypass_cache'] ) && $args['bypass_cache'];

			// Allow disabling via constant.
			if ( defined( 'WP_MCP_AI_DISABLE_API_CACHE' ) && WP_MCP_AI_DISABLE_API_CACHE ) {
				$use_cache = false;
			}

			/**
			* Filter whether to cache OpenAI model list requests.
			*
			* @param bool  $use_cache Whether to use caching.
			* @param array $args      Request arguments.
			*/
			$use_cache = apply_filters( 'wp_mcp_ai_cache_openai_models', $use_cache, $args );

			if ( $use_cache && ! $bypass_cache ) {
				$cache_key = 'openai_models_list';

				// Get cache TTL from settings or use default (12 hours).
				$cache_ttl = isset( $settings['openai_model_list_cache_ttl'] ) ? absint( $settings['openai_model_list_cache_ttl'] ) : 12 * HOUR_IN_SECONDS;

				/**
				* Filter the cache TTL for OpenAI model list.
				*
				* @param int $cache_ttl Cache TTL in seconds.
				*/
				$cache_ttl = apply_filters( 'wp_mcp_ai_openai_model_list_ttl', $cache_ttl );

				return WP_MCP_AI_Cache_Helper::remember(
					$cache_key,
					function () use ( $api_key, $args ) {
						return $this->fetch_models_from_api( $api_key, $args );
					},
					$cache_ttl
				);
			}

			return $this->fetch_models_from_api( $api_key, $args );
		}

		/**
		 * Fetch models from OpenAI API (internal method).
		 *
		 * @param string $api_key OpenAI API key.
		 * @param array  $args    Optional arguments.
		 * @return array|WP_Error Array of models or WP_Error on failure.
		 */
		private function fetch_models_from_api( $api_key, $args ) {
			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $args['timeout'] ) && '' !== $args['timeout'] ? absint( $args['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( 'https://api.openai.com/v1/models' );

			$request_args = array(
				'method'  => 'GET',
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event( 'openai_list_models', 'Listing models from OpenAI.' );

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'OpenAI list models request failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_list_models_http_error',
					__( 'The OpenAI models list request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code    = wp_remote_retrieve_response_code( $response );
			$body    = wp_remote_retrieve_body( $response );
			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_MCP_AI_Logger::log_error( 'Failed to decode OpenAI list models response.', array( 'body' => $body ) );

				return new WP_Error( 'wp_mcp_ai_list_models_invalid_response', __( 'OpenAI returned malformed JSON for the models list.', 'mcp-ai-wpoos' ) );
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI list models returned an error.',
					array(
						'code' => $code,
						'body' => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI models list request failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_list_models_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			WP_MCP_AI_Logger::log_event(
				'openai_models_listed',
				'OpenAI models list retrieved successfully.',
				array(
					'count' => isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? count( $decoded['data'] ) : 0,
				)
			);

			return is_array( $decoded ) ? $decoded : array();
		}


		/**
		 * Retrieve information about a specific model.
		 *
		 * @param string $model_id Model identifier (e.g., 'gpt-4').
		 * @param array  $args     Optional arguments (timeout).
		 * @return array|WP_Error Array containing model information or WP_Error on failure.
		 */
		public function get_model( $model_id, array $args = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$model_id = sanitize_text_field( (string) $model_id );

			if ( '' === $model_id ) {
				return new WP_Error( 'wp_mcp_ai_missing_model_id', __( 'A model identifier must be supplied.', 'mcp-ai-wpoos' ) );
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $args['timeout'] ) && '' !== $args['timeout'] ? absint( $args['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( 'https://api.openai.com/v1/models/' . rawurlencode( $model_id ) );

			$request_args = array(
				'method'  => 'GET',
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_get_model',
				'Retrieving model information from OpenAI.',
				array( 'model_id' => $model_id )
			);

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI get model request failed.',
					array(
						'model_id' => $model_id,
						'error'    => $response->get_error_message(),
					)
				);

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_get_model_http_error',
					__( 'The OpenAI model information request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code    = wp_remote_retrieve_response_code( $response );
			$body    = wp_remote_retrieve_body( $response );
			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_MCP_AI_Logger::log_error(
					'Failed to decode OpenAI get model response.',
					array(
						'model_id' => $model_id,
						'body'     => $body,
					)
				);

				return new WP_Error( 'wp_mcp_ai_get_model_invalid_response', __( 'OpenAI returned malformed JSON for the model information.', 'mcp-ai-wpoos' ) );
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI get model returned an error.',
					array(
						'model_id' => $model_id,
						'code'     => $code,
						'body'     => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI model information request failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_get_model_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			WP_MCP_AI_Logger::log_event(
				'openai_model_retrieved',
				'OpenAI model information retrieved successfully.',
				array( 'model_id' => $model_id )
			);

			return is_array( $decoded ) ? $decoded : array();
		}

		/**
		 * Generate embeddings for text input.
		 *
		 * @param string|array $input   Text string or array of strings to embed.
		 * @param array        $options Optional parameters (model, encoding_format, dimensions, user, timeout, bypass_cache).
		 * @return array|WP_Error Array containing embeddings or WP_Error on failure.
		 */
		public function create_embeddings( $input, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			if ( empty( $input ) || ( is_string( $input ) && '' === trim( $input ) ) ) {
				return new WP_Error( 'wp_mcp_ai_missing_input', __( 'Input text must be provided for embeddings.', 'mcp-ai-wpoos' ) );
			}

			// Check if caching is enabled.
			$settings     = WP_MCP_AI_Admin_Settings::get_settings();
			$use_cache    = ! empty( $settings['enable_openai_api_caching'] );
			$bypass_cache = isset( $options['bypass_cache'] ) && $options['bypass_cache'];

			// Allow disabling via constant.
			if ( defined( 'WP_MCP_AI_DISABLE_API_CACHE' ) && WP_MCP_AI_DISABLE_API_CACHE ) {
				$use_cache = false;
			}

			/**
			 * Filter whether to cache OpenAI embeddings requests.
			 *
			 * @param bool         $use_cache Whether to use caching.
			 * @param string|array $input     Input text.
			 * @param array        $options   Request options.
			 */
			$use_cache = apply_filters( 'wp_mcp_ai_cache_openai_embeddings', $use_cache, $input, $options );

			if ( $use_cache && ! $bypass_cache ) {
				// Build cache key from input and relevant options.
				$model           = isset( $options['model'] ) && '' !== $options['model'] ? sanitize_text_field( $options['model'] ) : 'text-embedding-3-small';
				$encoding_format = isset( $options['encoding_format'] ) && '' !== $options['encoding_format'] ? sanitize_text_field( $options['encoding_format'] ) : '';
				$dimensions      = isset( $options['dimensions'] ) && '' !== $options['dimensions'] ? absint( $options['dimensions'] ) : 0;

				$cache_key_data = array(
					'input'           => $input,
					'model'           => $model,
					'encoding_format' => $encoding_format,
					'dimensions'      => $dimensions,
				);

				$cache_key = 'openai_embedding_' . md5( wp_json_encode( $cache_key_data ) );

				// Get cache TTL from settings or use default (24 hours).
				$cache_ttl = isset( $settings['openai_embedding_cache_ttl'] ) ? absint( $settings['openai_embedding_cache_ttl'] ) : 24 * HOUR_IN_SECONDS;

				/**
				 * Filter the cache TTL for OpenAI embeddings.
				 *
				 * @param int   $cache_ttl Cache TTL in seconds.
				 * @param array $options   Request options.
				 */
				$cache_ttl = apply_filters( 'wp_mcp_ai_openai_embedding_ttl', $cache_ttl, $options );

				return WP_MCP_AI_Cache_Helper::remember(
					$cache_key,
					function () use ( $api_key, $input, $options ) {
						return $this->fetch_embeddings_from_api( $api_key, $input, $options );
					},
					$cache_ttl
				);
			}

			return $this->fetch_embeddings_from_api( $api_key, $input, $options );
		}

		/**
		 * Fetch embeddings from OpenAI API (internal method).
		 *
		 * @param string       $api_key OpenAI API key.
		 * @param string|array $input   Text input.
		 * @param array        $options Optional parameters.
		 * @return array|WP_Error Array of embeddings or WP_Error on failure.
		 */
		private function fetch_embeddings_from_api( $api_key, $input, $options ) {
			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) && '' !== $options['timeout'] ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			// Default model.
			$model = isset( $options['model'] ) && '' !== $options['model'] ? sanitize_text_field( $options['model'] ) : 'text-embedding-3-small';

			$payload = array(
				'model' => $model,
				'input' => $input,
			);

			// Optional parameters.
			if ( isset( $options['encoding_format'] ) && '' !== $options['encoding_format'] ) {
				$payload['encoding_format'] = sanitize_text_field( $options['encoding_format'] );
			}

			if ( isset( $options['dimensions'] ) && '' !== $options['dimensions'] ) {
				$payload['dimensions'] = absint( $options['dimensions'] );
			}

			if ( isset( $options['user'] ) && '' !== $options['user'] ) {
				$payload['user'] = sanitize_text_field( $options['user'] );
			}

			$endpoint = $this->resolve_endpoint( 'https://api.openai.com/v1/embeddings' );

			$request_args = array(
				'method'  => 'POST',
				'headers' => $this->build_request_headers( $api_key ),
				'body'    => wp_json_encode( $payload ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_create_embeddings',
				'Creating embeddings with OpenAI.',
				array(
					'model'        => $model,
					'input_type'   => is_array( $input ) ? 'array' : 'string',
					'input_length' => is_array( $input ) ? count( $input ) : strlen( $input ),
				)
			);

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'OpenAI embeddings request failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_embeddings_http_error',
					__( 'The OpenAI embeddings request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code    = wp_remote_retrieve_response_code( $response );
			$body    = wp_remote_retrieve_body( $response );
			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_MCP_AI_Logger::log_error( 'Failed to decode OpenAI embeddings response.', array( 'body' => $body ) );

				return new WP_Error( 'wp_mcp_ai_embeddings_invalid_response', __( 'OpenAI returned malformed JSON for the embeddings.', 'mcp-ai-wpoos' ) );
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI embeddings returned an error.',
					array(
						'code' => $code,
						'body' => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI embeddings request failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_embeddings_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			WP_MCP_AI_Logger::log_event(
				'openai_embeddings_created',
				'OpenAI embeddings created successfully.',
				array(
					'model'            => $model,
					'embeddings_count' => isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? count( $decoded['data'] ) : 0,
				)
			);

			return is_array( $decoded ) ? $decoded : array();
		}


		/**
		 * Create a batch embeddings job using the OpenAI Batch API (async, 50% cost reduction).
		 *
		 * Takes an array of texts, builds a JSONL input, uploads it via the Files API, then
		 * submits a batch job targeting `/v1/embeddings`. The batch runs asynchronously;
		 * call `retrieve_batch()` with the returned batch ID to poll the status, then
		 * `download_file()` with `output_file_id` to retrieve results.
		 *
		 * @param array $texts   Non-empty array of text strings to embed.
		 * @param array $options Optional parameters:
		 *                       - model (string): Embedding model. Default 'text-embedding-3-small'.
		 *                       - dimensions (int): Output vector dimensions (text-embedding-3 only).
		 *                       - encoding_format (string): 'float' (default) or 'base64'.
		 *                       - completion_window (string): '24h' (only supported value). Default '24h'.
		 *                       - metadata (array): Up to 16 key-value pairs attached to the batch.
		 *                       - timeout (int): HTTP timeout for the file-upload step.
		 * @return array|WP_Error Batch job details array (id, status, input_file_id, …) or WP_Error.
		 */
		public function create_batch_embeddings( array $texts, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			// Validate and filter texts.
			$clean_texts = array();
			foreach ( $texts as $text ) {
				if ( is_string( $text ) && '' !== trim( $text ) ) {
					$clean_texts[] = $text;
				}
			}

			if ( empty( $clean_texts ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_batch_texts',
					__( 'At least one non-empty text must be provided for batch embeddings.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$model           = isset( $options['model'] ) && '' !== $options['model'] ? sanitize_text_field( $options['model'] ) : 'text-embedding-3-small';
			$encoding_format = isset( $options['encoding_format'] ) && '' !== $options['encoding_format'] ? sanitize_text_field( $options['encoding_format'] ) : 'float';

			// Build JSONL content — one embedding request per line.
			$lines = array();
			foreach ( $clean_texts as $index => $text ) {
				$body = array(
					'model' => $model,
					'input' => $text,
				);

				if ( 'float' !== $encoding_format ) {
					$body['encoding_format'] = $encoding_format;
				}

				if ( isset( $options['dimensions'] ) && is_numeric( $options['dimensions'] ) ) {
					$body['dimensions'] = absint( $options['dimensions'] );
				}

				$lines[] = wp_json_encode(
					array(
						'custom_id' => 'embed-' . $index,
						'method'    => 'POST',
						'url'       => '/v1/embeddings',
						'body'      => $body,
					)
				);
			}

			$jsonl_content = implode( "\n", $lines );

			// Write JSONL to a temporary file for upload.
			$tmp_file = wp_tempnam( 'wp-mcp-ai-batch-embed' );
			if ( ! $tmp_file ) {
				return new WP_Error(
					'wp_mcp_ai_batch_embeddings_tmpfile',
					__( 'Could not create a temporary file for batch embeddings upload.', 'mcp-ai-wpoos' ),
					array( 'status' => 500 )
				);
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writing to a temp file, not a user-accessible path.
			file_put_contents( $tmp_file, $jsonl_content );

			WP_MCP_AI_Logger::log_event(
				'openai_batch_embeddings_upload',
				'Uploading JSONL file for OpenAI batch embeddings.',
				array(
					'text_count' => count( $clean_texts ),
					'model'      => $model,
				)
			);

			// Upload the JSONL file.
			$upload_result = $this->upload_file(
				$tmp_file,
				array(
					'purpose'   => 'batch',
					'filename'  => 'batch-embeddings.jsonl',
					'mime_type' => 'application/jsonl',
					'timeout'   => isset( $options['timeout'] ) ? absint( $options['timeout'] ) : 60,
				)
			);

			// Clean up temp file regardless of upload success.
			@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- best-effort cleanup of temp file.

			if ( is_wp_error( $upload_result ) ) {
				return $upload_result;
			}

			if ( ! isset( $upload_result['id'] ) || '' === $upload_result['id'] ) {
				return new WP_Error(
					'wp_mcp_ai_batch_embeddings_upload_missing_id',
					__( 'OpenAI file upload response did not include a file ID.', 'mcp-ai-wpoos' ),
					array( 'status' => 500 )
				);
			}

			$file_id = sanitize_text_field( $upload_result['id'] );

			// Create the batch job targeting /v1/embeddings.
			$batch_options = array(
				'completion_window' => isset( $options['completion_window'] ) && '' !== $options['completion_window'] ? sanitize_text_field( $options['completion_window'] ) : '24h',
			);

			if ( isset( $options['metadata'] ) && is_array( $options['metadata'] ) ) {
				$batch_options['metadata'] = $options['metadata'];
			}

			$batch_result = $this->create_batch( $file_id, '/v1/embeddings', $batch_options );

			if ( is_wp_error( $batch_result ) ) {
				return $batch_result;
			}

			WP_MCP_AI_Logger::log_event(
				'openai_batch_embeddings_created',
				'OpenAI batch embeddings job created.',
				array(
					'batch_id'   => isset( $batch_result['id'] ) ? $batch_result['id'] : '',
					'status'     => isset( $batch_result['status'] ) ? $batch_result['status'] : '',
					'text_count' => count( $clean_texts ),
				)
			);

			return $batch_result;
		}

		/**
		 * Moderate content using OpenAI's Moderation API.
		 *
		 * Analyzes text and/or image inputs for potentially harmful content across multiple
		 * violation categories including sexual, hate, harassment, self-harm, and violence.
		 *
		 * @since 1.0.0
		 *
		 * @param string|array $input   Content to moderate. Can be a string, array of strings,
		 *                               or for multimodal: array of input objects with text/image.
		 * @param array        $options Optional configuration:
		 *                               - model: 'omni-moderation-latest' (default) or 'text-moderation-latest'
		 *                               - timeout: Request timeout in seconds (default: from settings).
		 * @return array|WP_Error Array containing moderation results or WP_Error on failure.
		 *                        Result structure:
		 *                        - id: Unique moderation request ID
		 *                        - model: Model used
		 *                        - results: Array of result objects, each containing:
		 *                          - flagged: Boolean indicating if content was flagged
		 *                          - categories: Object mapping category names to booleans
		 *                          - category_scores: Object mapping category names to confidence scores (0-1)
		 *                          - category_applied_input_types: Which input types triggered each category
		 */
		public function moderate_content( $input, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			// Validate input.
			if ( empty( $input ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_input',
					__( 'Input content must be provided for moderation.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			// Validate string input is not empty.
			if ( is_string( $input ) && '' === trim( $input ) ) {
				return new WP_Error(
					'wp_mcp_ai_empty_input',
					__( 'Input text cannot be empty.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) && '' !== $options['timeout'] ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			// Default to latest omni-moderation model (supports text + images).
			$model = isset( $options['model'] ) && '' !== $options['model'] ? sanitize_text_field( $options['model'] ) : 'omni-moderation-latest';

			$payload = array(
				'model' => $model,
				'input' => $input,
			);

			$request_args = array(
				'method'  => 'POST',
				'headers' => $this->build_request_headers( $api_key ),
				'body'    => wp_json_encode( $payload ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_moderate_content',
				'Moderating content with OpenAI.',
				array(
					'model'        => $model,
					'input_type'   => is_array( $input ) ? 'array' : 'string',
					'input_length' => is_array( $input ) ? count( $input ) : strlen( $input ),
				)
			);

			$response = $this->dispatch_http_request( $this->resolve_endpoint( self::MODERATIONS_ENDPOINT ), $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI moderation request failed.',
					array( 'error' => $response->get_error_message() )
				);

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_moderation_http_error',
					__( 'The OpenAI moderation request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code    = wp_remote_retrieve_response_code( $response );
			$body    = wp_remote_retrieve_body( $response );
			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_MCP_AI_Logger::log_error(
					'Failed to decode OpenAI moderation response.',
					array( 'body' => $body )
				);

				return new WP_Error(
					'wp_mcp_ai_moderation_invalid_response',
					__( 'OpenAI returned malformed JSON for the moderation.', 'mcp-ai-wpoos' ),
					array( 'status' => 500 )
				);
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI moderation returned an error.',
					array(
						'code' => $code,
						'body' => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI moderation request failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_moderation_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			// Extract violation summary for logging.
			$flagged_count = 0;
			$flagged_cats  = array();
			$results       = isset( $decoded['results'] ) && is_array( $decoded['results'] ) ? $decoded['results'] : array();

			foreach ( $results as $result ) {
				if ( isset( $result['flagged'] ) && $result['flagged'] ) {
					++$flagged_count;

					if ( isset( $result['categories'] ) && is_array( $result['categories'] ) ) {
						foreach ( $result['categories'] as $category => $is_flagged ) {
							if ( $is_flagged && ! in_array( $category, $flagged_cats, true ) ) {
								$flagged_cats[] = $category;
							}
						}
					}
				}
			}

			WP_MCP_AI_Logger::log_event(
				'openai_moderation_completed',
				'OpenAI moderation completed successfully.',
				array(
					'model'              => $model,
					'results_count'      => count( $results ),
					'flagged_count'      => $flagged_count,
					'flagged_categories' => $flagged_cats,
				)
			);

			return is_array( $decoded ) ? $decoded : array();
		}

		/**
		 * Dispatch an HTTP request while honouring preemptive short-circuit filters
		 * and provider circuit breaker protection (1.2.0).
		 *
		 * @param string $url  Target URL.
		 * @param array  $args Request arguments.
		 * @return array|WP_Error
		 */
		protected function dispatch_http_request( $url, array $args ) {
			$url  = esc_url_raw( $url );
			$args = apply_filters( 'http_request_args', $args, $url );

			$preempt = $this->maybe_preempt_http_request( $url, $args );
			if ( null !== $preempt ) {
				return $preempt;
			}

			// Provider circuit breaker (1.2.0): skip HTTP when circuit is open.
			if ( class_exists( 'WP_MCP_AI_Provider_Circuit_Breaker' ) ) {
				if ( ! WP_MCP_AI_Provider_Circuit_Breaker::is_allowed( 'openai' ) ) {
					return new WP_Error(
						'provider_circuit_open',
						__( 'OpenAI API is temporarily unavailable due to repeated failures. Please try again shortly.', 'mcp-ai-wpoos' ),
						array(
							'status'      => 503,
							'retry_after' => 60,
						)
					);
				}
			}

			$method = isset( $args['method'] ) ? strtoupper( $args['method'] ) : 'POST';

			if ( 'POST' === $method ) {
				$response = wp_remote_post( $url, $args );
			} else {
				$response = wp_remote_request( $url, $args );
			}

			// Provider circuit breaker: track success/failure.
			if ( class_exists( 'WP_MCP_AI_Provider_Circuit_Breaker' ) ) {
				if ( is_wp_error( $response ) ) {
					WP_MCP_AI_Provider_Circuit_Breaker::record_failure( 'openai' );
				} else {
					$status = wp_remote_retrieve_response_code( $response );
					if ( $status >= 500 ) {
						WP_MCP_AI_Provider_Circuit_Breaker::record_failure( 'openai' );
					} else {
						WP_MCP_AI_Provider_Circuit_Breaker::record_success( 'openai' );
					}
				}
			}

			return $response;
		}

		/**
		 * Build a multipart/form-data request body for a file upload.
		 *
		 * @param array  $fields   Associative array of scalar form fields.
		 * @param array  $file     File payload arguments (name, filename, content_type, contents).
		 * @param string $boundary Multipart boundary token.
		 * @return string
		 */
		protected function build_multipart_body( array $fields, array $file, $boundary ) {
			$eol      = "\r\n";
			$boundary = (string) $boundary;
			$body     = '';

			foreach ( $fields as $name => $value ) {
				$name = (string) $name;

				// Handle array values by JSON-encoding them for OpenAI API compatibility.
				if ( is_array( $value ) ) {
					$value = wp_json_encode( $value );
				} else {
					$value = (string) $value;
				}

				$body .= '--' . $boundary . $eol;
				$body .= 'Content-Disposition: form-data; name="' . $name . '"' . $eol . $eol;
				$body .= $value . $eol;
			}

			if ( isset( $file['contents'] ) && '' !== $file['contents'] ) {
				$field_name   = isset( $file['name'] ) ? (string) $file['name'] : 'file';
				$filename     = isset( $file['filename'] ) ? (string) $file['filename'] : 'file';
				$content_type = isset( $file['content_type'] ) && '' !== $file['content_type'] ? (string) $file['content_type'] : 'application/octet-stream';
				$contents     = (string) $file['contents'];

				$body .= '--' . $boundary . $eol;
				$body .= 'Content-Disposition: form-data; name="' . $field_name . '"; filename="' . $filename . '"' . $eol;
				$body .= 'Content-Type: ' . $content_type . $eol . $eol;
				$body .= $contents . $eol;
			}

			$body .= '--' . $boundary . '--' . $eol;

			return $body;
		}

		/**
		 * Execute the `pre_http_request` filters and return the first short-circuit response.
		 *
		 * @param string $url  Target URL.
		 * @param array  $args Prepared request arguments.
		 * @return array|WP_Error|null
		 */
		protected function maybe_preempt_http_request( $url, array $args ) {
			if ( ! isset( $GLOBALS['wp_filter']['pre_http_request'] ) ) {
				return null;
			}

			$hook = $GLOBALS['wp_filter']['pre_http_request'];
			if ( ! $hook instanceof WP_Hook ) {
				return null;
			}

			$pre = false;

			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$accepted_args = isset( $callback['accepted_args'] ) ? (int) $callback['accepted_args'] : 1;
					$params        = array();

					if ( $accepted_args >= 1 ) {
						$params[] = $pre;
					}

					if ( $accepted_args >= 2 ) {
						$params[] = $args;
					}

					if ( $accepted_args >= 3 ) {
						$params[] = $url;
					}

					$result = call_user_func_array( $callback['function'], $params );

					if ( false !== $result ) {
						return $result;
					}

					$pre = $result;
				}
			}

			return null;
		}

		/**
		 * Generate an image using the OpenAI Images API.
		 *
		 * @param string $prompt  Text prompt describing the desired image.
		 * @param array  $options Optional overrides (model, size, quality, format, timeout).
		 * @return array|WP_Error Array containing the image payload and metadata or WP_Error on failure.
		 */
		public function generate_image( $prompt, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$prompt = sanitize_textarea_field( $prompt );

			if ( '' === $prompt ) {
				return new WP_Error(
					'wp_mcp_ai_missing_image_prompt',
					__( 'A text prompt must be supplied to generate an image.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();

			$default_model                       = isset( $settings['openai_image_model'] ) && '' !== $settings['openai_image_model'] ? sanitize_text_field( $settings['openai_image_model'] ) : 'gpt-image-2';
						$default_size            = isset( $settings['openai_image_size'] ) && '' !== $settings['openai_image_size'] ? sanitize_text_field( $settings['openai_image_size'] ) : '1024x1024';
						$default_response_format = isset( $settings['openai_image_response_format'] ) && '' !== $settings['openai_image_response_format'] ? sanitize_key( $settings['openai_image_response_format'] ) : 'url';

			// Determine model-specific default quality.
			// gpt-image-1/1.5/2 models default to 'medium', DALL-E models default to 'standard'.
			$model_for_quality = isset( $options['model'] ) && '' !== $options['model'] ? sanitize_text_field( $options['model'] ) : $default_model;
			$default_quality   = self::is_gpt_image_model( $model_for_quality ) ? 'medium' : 'standard';

			// Allow settings to override if a valid quality is configured.
			if ( isset( $settings['openai_image_quality'] ) && '' !== $settings['openai_image_quality'] ) {
				$default_quality = sanitize_key( $settings['openai_image_quality'] );
			}

			if ( ! in_array( $default_response_format, array( 'b64_json', 'url' ), true ) ) {
				$default_response_format = 'b64_json';
			}

			$model   = isset( $options['model'] ) && '' !== $options['model'] ? sanitize_text_field( $options['model'] ) : $default_model;
			$size    = isset( $options['size'] ) && '' !== $options['size'] ? sanitize_text_field( $options['size'] ) : $default_size;
			$quality = isset( $options['quality'] ) && '' !== $options['quality'] ? sanitize_key( $options['quality'] ) : $default_quality;

			// Normalize quality values based on the model being used.
			// Different OpenAI image models accept different quality parameter values:
			// - gpt-image-1/1.5/2 accept: 'low', 'medium', 'high', 'auto'
			// - DALL-E 2/3 accept: 'standard', 'hd'.
			$is_gpt_image_model            = self::is_gpt_image_model( $model );
							$is_chat_model = self::is_chat_model_for_image_gen( $model );

			if ( $is_gpt_image_model || $is_chat_model ) {
				// For gpt-image / chat models, validate and use quality values directly.
				$valid_gpt_qualities = array( 'low', 'medium', 'high', 'auto' );

				// If quality is a DALL-E value, map it to gpt-image values.
				if ( 'standard' === $quality ) {
					$quality = 'medium';
				} elseif ( 'hd' === $quality ) {
					$quality = 'high';
				} elseif ( ! in_array( $quality, $valid_gpt_qualities, true ) ) {
					// Default to 'medium' if not a valid gpt-image quality value.
					$quality = 'medium';
				}
			} else {
				// For DALL-E models, map quality values to 'standard' or 'hd'.
				$quality_map = array(
					'low'    => 'standard',
					'medium' => 'standard',
					'auto'   => 'standard',
					'high'   => 'hd',
				);

				if ( isset( $quality_map[ $quality ] ) ) {
					$quality = $quality_map[ $quality ];
				} elseif ( ! in_array( $quality, array( 'standard', 'hd' ), true ) ) {
					// Default to 'standard' if not a valid DALL-E quality value.
					$quality = 'standard';
				}
			}

			$requested_format = isset( $options['format'] ) && '' !== $options['format'] ? sanitize_key( $options['format'] ) : 'png';
			$response_format  = isset( $options['response_format'] ) && '' !== $options['response_format'] ? sanitize_key( $options['response_format'] ) : $default_response_format;

			$model_supports_response_format = self::image_model_supports_response_format( $model );

			if ( ! in_array( $response_format, array( 'b64_json', 'url' ), true ) ) {
				$response_format = $default_response_format;
			}

			if ( ! $model_supports_response_format ) {
				$response_format = 'b64_json';
			}

			$timeout             = isset( $options['timeout'] ) && '' !== $options['timeout'] ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
						$timeout = max( 5, $timeout );

			if ( $is_chat_model ) {
				// Chat models use the Responses API endpoint with the
				// image_generation tool.
				$endpoint = self::RESPONSES_ENDPOINT;

				$payload = array(
					'model' => $model,
					'input' => $prompt,
					'tools' => array(
						array(
							'type'    => 'image_generation',
							'size'    => $size,
							'quality' => $quality,
						),
					),
				);
			} else {
				// DALL-E models use the classic Images API endpoint.
				$endpoint = self::IMAGES_ENDPOINT;

				$payload = array(
					'model'   => $model,
					'prompt'  => $prompt,
					'size'    => $size,
					'quality' => $quality,
					'n'       => 1,
				);

				// Add style parameter only for models that support it (DALL-E 3).
				if ( isset( $options['style'] ) && '' !== $options['style'] ) {
					$style = sanitize_key( $options['style'] );
					if ( in_array( $style, array( 'natural', 'vivid' ), true ) && self::image_model_supports_style( $model ) ) {
						$payload['style'] = $style;
					}
				}

				if ( $model_supports_response_format && '' !== $response_format ) {
					$payload['response_format'] = $response_format;
				}
			}

			/**
			 * Allow third parties to filter the OpenAI image payload prior to dispatch.
			 *
			 * @param array $payload Prepared request payload.
			 * @param array $options Original method options.
			 */
			$payload = apply_filters( 'wp_mcp_ai_openai_image_payload', $payload, $options );

			$encoded_payload = wp_json_encode( $payload );
			if ( false === $encoded_payload ) {
				return new WP_Error( 'wp_mcp_ai_encoding_error', __( 'Failed to encode the OpenAI request payload.', 'mcp-ai-wpoos' ) );
			}

			$request_args = array(
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
				'body'    => $encoded_payload,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_image_request',
				'Sending image generation request to OpenAI.',
				array(
					'model'            => $model,
					'size'             => $size,
					'quality'          => $quality,
					'requested_format' => $requested_format,
					'response_format'  => $response_format,
					'endpoint'         => $endpoint,
				)
			);

			$response = wp_remote_post( $this->resolve_endpoint( $endpoint ), $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'OpenAI image request failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_http_error',
					__( 'The OpenAI API request failed to complete.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$status_code  = wp_remote_retrieve_response_code( $response );
			$body         = wp_remote_retrieve_body( $response );
			$headers      = wp_remote_retrieve_headers( $response );
			$content_type = $this->extract_content_type( $headers );

			if ( $status_code < 200 || $status_code >= 300 ) {
				$decoded    = json_decode( $body, true );
				$json_error = json_last_error();

				if ( JSON_ERROR_NONE === $json_error && isset( $decoded['error']['message'] ) ) {
					$message = $decoded['error']['message'];
				} else {
					/* translators: %d: HTTP status code */
					$message = sprintf( __( 'The OpenAI image request failed with status %d.', 'mcp-ai-wpoos' ), $status_code );
				}

				WP_MCP_AI_Logger::log_error(
					'OpenAI image request returned an error.',
					array(
						'code'        => $status_code,
						'message'     => $message,
						'body'        => JSON_ERROR_NONE === $json_error ? $decoded : $body,
						'contentType' => $content_type,
					)
				);

				return new WP_Error(
					'wp_mcp_ai_image_error',
					$message,
					array(
						'status'   => $status_code,
						'response' => JSON_ERROR_NONE === $json_error ? $decoded : array( 'body' => $body ),
					)
				);
			}

			$is_json_response  = $this->is_json_content_type( $content_type );
			$decoded           = array();
			$image_data        = '';
			$response_mime     = '';
			$response_format   = '';
			$response_created  = 0;
			$response_model    = $model;
			$response_revision = '';

			if ( $is_json_response || '' === $content_type ) {
				$decoded    = json_decode( $body, true );
				$json_error = json_last_error();

				if ( JSON_ERROR_NONE !== $json_error ) {
					// Not JSON, fall through to binary detection below.
					$decoded = array();
				}
			}

			if ( ! empty( $decoded ) ) {
				if ( $is_chat_model ) {
					// Responses API format: output[0].content[0].image.b64_json.
					$b64 = $this->extract_b64_from_responses_output( $decoded );
					if ( is_wp_error( $b64 ) ) {
						return $b64;
					}

					$image_data = base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a base64 image payload returned by the OpenAI API.

					if ( false === $image_data ) {
						WP_MCP_AI_Logger::log_error( 'Failed to decode OpenAI Responses API image payload.', array( 'response' => $decoded ) );

						return new WP_Error( 'wp_mcp_ai_image_decode_error', __( 'OpenAI returned an invalid image payload.', 'mcp-ai-wpoos' ) );
					}

					$response_format = $this->detect_format_from_binary( $image_data );
					if ( '' === $response_format ) {
						$response_format = 'png';
					}
					$response_mime    = $this->normalise_image_mime_type( $response_format );
					$response_model   = isset( $decoded['model'] ) ? sanitize_text_field( $decoded['model'] ) : $model;
					$response_created = 0;
				} else {
					// Classic Images API format: data[0].b64_json or data[0].url.
					if ( empty( $decoded['data'] ) || empty( $decoded['data'][0] ) || ! is_array( $decoded['data'][0] ) ) {
						WP_MCP_AI_Logger::log_error( 'OpenAI image response missing payload data.', array( 'response' => $decoded ) );

						return new WP_Error( 'wp_mcp_ai_image_empty', __( 'OpenAI returned an empty image response.', 'mcp-ai-wpoos' ) );
					}

					$image_response = $decoded['data'][0];

					if ( isset( $image_response['b64_json'] ) && '' !== $image_response['b64_json'] ) {
						$image_data = base64_decode( $image_response['b64_json'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a base64 image payload returned by the OpenAI API.

						if ( false === $image_data ) {
							WP_MCP_AI_Logger::log_error( 'Failed to decode OpenAI image payload.', array( 'response' => $decoded ) );

							return new WP_Error( 'wp_mcp_ai_image_decode_error', __( 'OpenAI returned an invalid image payload.', 'mcp-ai-wpoos' ) );
						}

						$response_format = $this->detect_format_from_binary( $image_data );
						if ( '' === $response_format ) {
							$response_format = 'png';
						}
						$response_mime = $this->normalise_image_mime_type( $response_format );
					} elseif ( isset( $image_response['url'] ) && '' !== $image_response['url'] ) {
						$image_url = esc_url_raw( $image_response['url'] );

						if ( '' === $image_url ) {
							WP_MCP_AI_Logger::log_error( 'OpenAI image response returned an invalid URL.', array( 'url' => $image_response['url'] ) );

							return new WP_Error( 'wp_mcp_ai_image_invalid_url', __( 'OpenAI returned an invalid image URL.', 'mcp-ai-wpoos' ) );
						}

						$downloaded_image = $this->download_image_from_url( $image_url, $timeout );

						if ( is_wp_error( $downloaded_image ) ) {
							return $downloaded_image;
						}

						$image_data      = $downloaded_image['body'];
						$content_type    = $downloaded_image['content_type'];
						$response_format = $this->detect_format_from_mime_type( $content_type );

						if ( '' === $response_format ) {
							$response_format = $this->detect_format_from_binary( $image_data );
						}

						if ( '' === $response_format ) {
							$response_format = 'png';
						}

						$response_mime = '' !== $content_type ? $content_type : $this->normalise_image_mime_type( $response_format );
					} else {
						WP_MCP_AI_Logger::log_error( 'OpenAI image response missing supported payload keys.', array( 'response' => $decoded ) );

						return new WP_Error( 'wp_mcp_ai_image_empty', __( 'OpenAI returned an empty image response.', 'mcp-ai-wpoos' ) );
					}

					if ( '' === $image_data ) {
						WP_MCP_AI_Logger::log_error( 'OpenAI image response contained no data.', array( 'response' => $decoded ) );

						return new WP_Error( 'wp_mcp_ai_image_empty', __( 'OpenAI returned an empty image response.', 'mcp-ai-wpoos' ) );
					}

					$response_created  = isset( $decoded['created'] ) ? intval( $decoded['created'] ) : 0;
					$response_model    = isset( $decoded['model'] ) ? sanitize_text_field( $decoded['model'] ) : $model;
					$response_revision = isset( $image_response['revised_prompt'] ) ? (string) $image_response['revised_prompt'] : '';
				}
			} elseif ( $this->is_image_content_type( $content_type ) || 'application/octet-stream' === $content_type ) {
				$image_data = $body;

				if ( '' === $image_data ) {
					WP_MCP_AI_Logger::log_error( 'OpenAI image response contained no data.', array( 'contentType' => $content_type ) );

					return new WP_Error( 'wp_mcp_ai_image_empty', __( 'OpenAI returned an empty image response.', 'mcp-ai-wpoos' ) );
				}

				$response_format = $this->detect_format_from_mime_type( $content_type );

				if ( '' === $response_format ) {
					$response_format = $this->detect_format_from_binary( $image_data );
				}

				if ( '' === $response_format ) {
					$response_format = 'png';
				}

				$response_mime = '' !== $content_type ? $content_type : $this->normalise_image_mime_type( $response_format );
			} else {
				WP_MCP_AI_Logger::log_error(
					'Failed to decode OpenAI image response.',
					array(
						'body'        => $body,
						'contentType' => $content_type,
					)
				);

				return new WP_Error( 'wp_mcp_ai_image_invalid_response', __( 'OpenAI returned an unexpected image response format.', 'mcp-ai-wpoos' ) );
			}

			$result = array(
				'image'          => $image_data,
				'format'         => $response_format,
				'mime_type'      => $response_mime,
				'model'          => $response_model,
				'prompt'         => $prompt,
				'size'           => $size,
				'quality'        => $quality,
				'created'        => $response_created,
				'revised_prompt' => $response_revision,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_image_response',
				'OpenAI image generation completed.',
				array(
					'model'   => $response_model,
					'size'    => $size,
					'quality' => $quality,
					'format'  => $response_format,
				)
			);

			return $result;
		}

		/**
		 * Download an image from a remote URL.
		 *
		 * @param string $url     Image URL.
		 * @param int    $timeout Request timeout.
		 * @return array|WP_Error Array containing body and content_type on success.
		 */
		protected function download_image_from_url( $url, $timeout ) {
			$request_args = array(
				'timeout' => max( 5, absint( $timeout ) ),
			);

			$response = wp_remote_get( $url, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error(
					'Failed to download image from OpenAI URL.',
					array(
						'url'   => $url,
						'error' => $response->get_error_message(),
					)
				);

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_image_download_http_error',
					__( 'The generated image could not be downloaded from OpenAI.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$status_code = wp_remote_retrieve_response_code( $response );
			$body        = wp_remote_retrieve_body( $response );
			$headers     = wp_remote_retrieve_headers( $response );

			if ( $status_code < 200 || $status_code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI image download returned an error.',
					array(
						'url'    => $url,
						'code'   => $status_code,
						'body'   => $body,
						'header' => $headers,
					)
				);

				return new WP_Error(
					'wp_mcp_ai_image_download_error',
					/* translators: %d: HTTP status code */
					sprintf( __( 'OpenAI returned an HTTP %d while downloading the generated image.', 'mcp-ai-wpoos' ), $status_code ),
					array(
						'status'   => $status_code,
						'response' => $body,
					)
				);
			}

			if ( '' === $body ) {
				WP_MCP_AI_Logger::log_error( 'OpenAI image download returned empty content.', array( 'url' => $url ) );

				return new WP_Error( 'wp_mcp_ai_image_empty', __( 'OpenAI returned an empty image response.', 'mcp-ai-wpoos' ) );
			}

			return array(
				'body'         => $body,
				'content_type' => $this->extract_content_type( $headers ),
			);
		}

		/**
		 * Extract a filename from a Content-Disposition header when available.
		 *
		 * @param string $header Raw Content-Disposition header value.
		 * @return string Sanitised filename or empty string when unavailable.
		 */
		protected function parse_content_disposition_filename( $header ) {
			$header = (string) $header;

			if ( '' === $header ) {
				return '';
			}

			$filename = '';

			if ( preg_match( "/filename\\*=([^\\s]+)''([^;]+)/i", $header, $matches ) ) {
				$filename = rawurldecode( $matches[2] );
			} elseif ( preg_match( '/filename="?([^";]+)"?/i', $header, $matches ) ) {
				$filename = $matches[1];
			}

			$filename = trim( wp_strip_all_tags( (string) $filename ) );

			if ( '' === $filename ) {
				return '';
			}

			return sanitize_file_name( $filename );
		}

		/**
		 * Normalise the image MIME type based on the requested format.
		 *
		 * @param string $format Requested format.
		 * @return string
		 */
		protected function normalise_image_mime_type( $format ) {
			$format = sanitize_key( $format );

			switch ( $format ) {
				case 'jpeg':
				case 'jpg':
					return 'image/jpeg';
				case 'webp':
					return 'image/webp';
				case 'png':
				default:
					return 'image/png';
			}
		}

		/**
		 * Extract the content type header from an HTTP response.
		 *
		 * @param array|ArrayAccess $headers Response headers.
		 * @return string
		 */
		protected function extract_content_type( $headers ) {
			if ( empty( $headers ) ) {
				return '';
			}

			$content_type = '';

			if ( is_array( $headers ) ) {
				$content_type = isset( $headers['content-type'] ) ? $headers['content-type'] : '';
			} elseif ( is_object( $headers ) && $headers instanceof ArrayAccess ) {
				if ( $headers->offsetExists( 'content-type' ) ) {
					$content_type = $headers->offsetGet( 'content-type' );
				}
			} elseif ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
				$all_headers = $headers->getAll();
				if ( isset( $all_headers['content-type'] ) ) {
					$content_type = $all_headers['content-type'];
				}
			}

			if ( is_array( $content_type ) ) {
				$content_type = reset( $content_type );
			}

			$content_type = explode( ';', (string) $content_type );
			$content_type = trim( strtolower( $content_type[0] ) );

			return $content_type;
		}

		/**
		 * Determine whether the provided content type represents JSON.
		 *
		 * @param string $content_type Header value.
		 * @return bool
		 */
		protected function is_json_content_type( $content_type ) {
			if ( '' === $content_type ) {
				return false;
			}

			return false !== strpos( $content_type, 'application/json' ) || false !== strpos( $content_type, 'text/json' );
		}

		/**
		 * Determine whether the provided content type represents an image payload.
		 *
		 * @param string $content_type Header value.
		 * @return bool
		 */
		protected function is_image_content_type( $content_type ) {
			if ( '' === $content_type ) {
				return false;
			}

			return 0 === strpos( $content_type, 'image/' );
		}

		/**
		 * Attempt to detect an image format from a MIME type.
		 *
		 * @param string $mime_type MIME type string.
		 * @return string
		 */
		protected function detect_format_from_mime_type( $mime_type ) {
			$mime_type = strtolower( (string) $mime_type );

			switch ( $mime_type ) {
				case 'image/jpeg':
				case 'image/jpg':
					return 'jpeg';
				case 'image/webp':
					return 'webp';
				case 'image/png':
					return 'png';
				default:
					return '';
			}
		}

		/**
		 * Attempt to detect an image format from raw binary data.
		 *
		 * @param string $image_data Raw image bytes.
		 * @return string
		 */
		protected function detect_format_from_binary( $image_data ) {
			if ( '' === $image_data ) {
				return '';
			}

			if ( function_exists( 'getimagesizefromstring' ) ) {
				$details = @getimagesizefromstring( $image_data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Silenced intentionally: getimagesizefromstring() may emit a warning for invalid binary data; return value is always validated.

				if ( is_array( $details ) && ! empty( $details['mime'] ) ) {
					$format = $this->detect_format_from_mime_type( $details['mime'] );

					if ( '' !== $format ) {
						return $format;
					}
				}
			}

			if ( function_exists( 'finfo_buffer' ) && defined( 'FILEINFO_MIME_TYPE' ) && class_exists( 'finfo' ) ) {
				$finfo = new finfo( FILEINFO_MIME_TYPE );
				$mime  = $finfo->buffer( $image_data );

				if ( $mime ) {
					$format = $this->detect_format_from_mime_type( $mime );

					if ( '' !== $format ) {
						return $format;
					}
				}
			}

			$signature = substr( $image_data, 0, 12 );

			if ( 0 === strncmp( $signature, "\x89PNG", 4 ) ) {
				return 'png';
			}

			if ( 0 === strncmp( $signature, "\xFF\xD8\xFF", 3 ) ) {
				return 'jpeg';
			}

			if ( 0 === strncmp( $signature, 'RIFF', 4 ) && 0 === strncmp( substr( $signature, 8, 4 ), 'WEBP', 4 ) ) {
				return 'webp';
			}

			return '';
		}

		/**
		 * Edit an image using OpenAI's image editing API (DALL-E).
		 *
		 * @param string $image_path Path to the image file to edit.
		 * @param string $prompt     Description of desired edits.
		 * @param array  $options    Optional parameters (mask_path, model, n, size, response_format, timeout).
		 * @return array|WP_Error    Array containing the edited image data or WP_Error on failure.
		 */
		public function edit_image( $image_path, $prompt, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$image_path = (string) $image_path;
			if ( '' === $image_path || ! file_exists( $image_path ) ) {
				return new WP_Error(
					'wp_mcp_ai_image_not_found',
					__( 'The image file to edit could not be located.', 'mcp-ai-wpoos' ),
					array( 'status' => 404 )
				);
			}

			$prompt = sanitize_textarea_field( $prompt );
			if ( '' === $prompt ) {
				return new WP_Error(
					'wp_mcp_ai_missing_image_prompt',
					__( 'A text prompt must be supplied to edit the image.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 30, $timeout ); // Image editing needs more time.

			$model           = isset( $options['model'] ) && '' !== $options['model'] ? sanitize_text_field( $options['model'] ) : 'dall-e-2';
			$n               = isset( $options['n'] ) ? absint( $options['n'] ) : 1;
			$n               = max( 1, min( 10, $n ) );
			$size            = isset( $options['size'] ) && '' !== $options['size'] ? sanitize_text_field( $options['size'] ) : '1024x1024';
			$response_format = isset( $options['response_format'] ) && '' !== $options['response_format'] ? sanitize_key( $options['response_format'] ) : 'b64_json';

			if ( ! in_array( $response_format, array( 'b64_json', 'url' ), true ) ) {
				$response_format = 'b64_json';
			}

			// gpt-image models use the Responses API; DALL-E models use the classic edits endpoint.
			if ( self::is_gpt_image_model( $model ) ) {
				return $this->edit_image_via_responses_api( $image_path, $prompt, $model, $size, $n, $api_key, $timeout );
			}

			// gpt-image-1, gpt-image-1.5, and gpt-image-2 do not accept the response_format parameter.
			$model_supports_response_format = self::image_model_supports_response_format( $model );

			// Prepare multipart form data.
			$boundary = wp_generate_password( 24, false );
			$body     = '';

			// Add image file.
			$image_filename  = basename( $image_path );
			$image_mime_type = mime_content_type( $image_path );
			$image_data      = file_get_contents( $image_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local plugin or temp file; WP_Filesystem is not available in this REST/cron/tool execution context.

			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"image\"; filename=\"{$image_filename}\"\r\n";
			$body .= "Content-Type: {$image_mime_type}\r\n\r\n";
			$body .= $image_data . "\r\n";

			// Add mask file if provided.
			if ( isset( $options['mask_path'] ) && '' !== $options['mask_path'] && file_exists( $options['mask_path'] ) ) {
				$mask_filename  = basename( $options['mask_path'] );
				$mask_mime_type = mime_content_type( $options['mask_path'] );
				$mask_data      = file_get_contents( $options['mask_path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local plugin or temp file; WP_Filesystem is not available in this REST/cron/tool execution context.

				$body .= "--{$boundary}\r\n";
				$body .= "Content-Disposition: form-data; name=\"mask\"; filename=\"{$mask_filename}\"\r\n";
				$body .= "Content-Type: {$mask_mime_type}\r\n\r\n";
				$body .= $mask_data . "\r\n";
			}

			// Add other parameters.
			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"prompt\"\r\n\r\n";
			$body .= $prompt . "\r\n";

			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"model\"\r\n\r\n";
			$body .= $model . "\r\n";

			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"n\"\r\n\r\n";
			$body .= $n . "\r\n";

			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"size\"\r\n\r\n";
			$body .= $size . "\r\n";

			if ( $model_supports_response_format ) {
				$body .= "--{$boundary}\r\n";
				$body .= "Content-Disposition: form-data; name=\"response_format\"\r\n\r\n";
				$body .= $response_format . "\r\n";
			}

			$body .= "--{$boundary}--\r\n";

			$request_args = array(
				'headers' => $this->build_request_headers( $api_key, 'multipart/form-data; boundary=' . $boundary ),
				'timeout' => $timeout,
				'body'    => $body,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_image_edit_request',
				'Sending image edit request to OpenAI.',
				array(
					'model'           => $model,
					'size'            => $size,
					'n'               => $n,
					'response_format' => $model_supports_response_format ? $response_format : 'b64_json (default)',
				)
			);

			$response = wp_remote_post( $this->resolve_endpoint( self::IMAGES_EDITS_ENDPOINT ), $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_event( 'openai_image_edit_error', 'Image edit request failed.', array( 'error' => $response->get_error_message() ) );
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI image edit request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				WP_MCP_AI_Logger::log_event(
					'openai_image_edit_error',
					'Image edit failed with HTTP code ' . $http_code,
					array( 'response' => $decoded )
				);

				return new WP_Error( 'wp_mcp_ai_openai_image_edit_error', $error_message, array( 'status' => $http_code ) );
			}

			if ( ! isset( $decoded['data'] ) || ! is_array( $decoded['data'] ) ) {
				return new WP_Error( 'wp_mcp_ai_invalid_response', __( 'Invalid response from OpenAI image edit API.', 'mcp-ai-wpoos' ) );
			}

			WP_MCP_AI_Logger::log_event( 'openai_image_edit_success', 'Image edit completed successfully.' );

			return array(
				'success' => true,
				'data'    => $decoded['data'],
				'created' => isset( $decoded['created'] ) ? $decoded['created'] : time(),
			);
		}

		/**
		 * Create variations of an existing image using OpenAI's API (DALL-E).
		 *
		 * @param string $image_path Path to the image file.
		 * @param array  $options    Optional parameters (model, n, size, response_format, timeout).
		 * @return array|WP_Error    Array containing the image variations or WP_Error on failure.
		 */
		public function create_image_variation( $image_path, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$image_path = (string) $image_path;
			if ( '' === $image_path || ! file_exists( $image_path ) ) {
				return new WP_Error(
					'wp_mcp_ai_image_not_found',
					__( 'The image file could not be located.', 'mcp-ai-wpoos' ),
					array( 'status' => 404 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 30, $timeout ); // Image generation needs more time.

			$model           = isset( $options['model'] ) && '' !== $options['model'] ? sanitize_text_field( $options['model'] ) : 'dall-e-2';
			$n               = isset( $options['n'] ) ? absint( $options['n'] ) : 1;
			$n               = max( 1, min( 10, $n ) );
			$size            = isset( $options['size'] ) && '' !== $options['size'] ? sanitize_text_field( $options['size'] ) : '1024x1024';
			$response_format = isset( $options['response_format'] ) && '' !== $options['response_format'] ? sanitize_key( $options['response_format'] ) : 'b64_json';

			if ( ! in_array( $response_format, array( 'b64_json', 'url' ), true ) ) {
				$response_format = 'b64_json';
			}

			// Prepare multipart form data.
			$boundary = wp_generate_password( 24, false );
			$body     = '';

			// Add image file.
			$image_filename  = basename( $image_path );
			$image_mime_type = mime_content_type( $image_path );
			$image_data      = file_get_contents( $image_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local plugin or temp file; WP_Filesystem is not available in this REST/cron/tool execution context.

			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"image\"; filename=\"{$image_filename}\"\r\n";
			$body .= "Content-Type: {$image_mime_type}\r\n\r\n";
			$body .= $image_data . "\r\n";

			// Add other parameters.
			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"model\"\r\n\r\n";
			$body .= $model . "\r\n";

			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"n\"\r\n\r\n";
			$body .= $n . "\r\n";

			$body .= "--{$boundary}\r\n";
			$body .= "Content-Disposition: form-data; name=\"size\"\r\n\r\n";
			$body .= $size . "\r\n";

			// Only include response_format when the model supports it.
			// As of mid-2026, the OpenAI API rejects response_format for all models.
			if ( self::image_model_supports_response_format( $model ) ) {
				$body .= "--{$boundary}\r\n";
				$body .= "Content-Disposition: form-data; name=\"response_format\"\r\n\r\n";
				$body .= $response_format . "\r\n";
			}

			$body .= "--{$boundary}--\r\n";

			$request_args = array(
				'headers' => $this->build_request_headers( $api_key, 'multipart/form-data; boundary=' . $boundary ),
				'timeout' => $timeout,
				'body'    => $body,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_image_variation_request',
				'Sending image variation request to OpenAI.',
				array(
					'model' => $model,
					'size'  => $size,
					'n'     => $n,
				)
			);

			$response = wp_remote_post( $this->resolve_endpoint( self::IMAGES_VARIATIONS_ENDPOINT ), $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_event( 'openai_image_variation_error', 'Image variation request failed.', array( 'error' => $response->get_error_message() ) );
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI image variation request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				WP_MCP_AI_Logger::log_event(
					'openai_image_variation_error',
					'Image variation failed with HTTP code ' . $http_code,
					array( 'response' => $decoded )
				);

				return new WP_Error( 'wp_mcp_ai_openai_image_variation_error', $error_message, array( 'status' => $http_code ) );
			}

			if ( ! isset( $decoded['data'] ) || ! is_array( $decoded['data'] ) ) {
				return new WP_Error( 'wp_mcp_ai_invalid_response', __( 'Invalid response from OpenAI image variation API.', 'mcp-ai-wpoos' ) );
			}

			WP_MCP_AI_Logger::log_event( 'openai_image_variation_success', 'Image variation completed successfully.' );

			return array(
				'success' => true,
				'data'    => $decoded['data'],
				'created' => isset( $decoded['created'] ) ? $decoded['created'] : time(),
			);
		}

		/**
		 * Generate speech audio from text using the OpenAI Text-to-Speech API.
		 *
		 * @param string $input   Text that should be converted to speech.
		 * @param array  $options Optional overrides (model, voice, format, speed, timeout).
		 * @return array|WP_Error Array containing the audio payload and metadata or WP_Error on failure.
		 */
		public function generate_speech( $input, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$input = sanitize_textarea_field( $input );

			if ( '' === $input ) {
				return new WP_Error(
					'wp_mcp_ai_missing_speech_input',
					__( 'A text prompt must be supplied to generate speech.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();

			$default_model  = ! empty( $settings['openai_speech_model'] ) ? sanitize_text_field( $settings['openai_speech_model'] ) : 'tts-1';
			$default_voice  = isset( $settings['openai_speech_voice'] ) ? sanitize_key( $settings['openai_speech_voice'] ) : 'alloy';
			$default_format = isset( $settings['openai_speech_format'] ) ? sanitize_key( $settings['openai_speech_format'] ) : 'mp3';

			if ( '' === $default_voice ) {
				$default_voice = 'alloy';
			}

			if ( '' === $default_format ) {
				$default_format = 'mp3';
			}

			if ( '' === $default_model ) {
				$default_model = 'tts-1';
			}

			$model   = isset( $options['model'] ) && '' !== $options['model'] ? sanitize_text_field( $options['model'] ) : $default_model;
			$voice   = isset( $options['voice'] ) && '' !== $options['voice'] ? sanitize_key( $options['voice'] ) : $default_voice;
			$format  = isset( $options['format'] ) && '' !== $options['format'] ? sanitize_key( $options['format'] ) : $default_format;
			$timeout = isset( $options['timeout'] ) && '' !== $options['timeout'] ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout = max( 5, $timeout );

			$payload = array(
				'model'  => $model,
				'input'  => $input,
				'voice'  => $voice,
				'format' => $format,
			);

			if ( isset( $options['speed'] ) && '' !== $options['speed'] ) {
				$speed            = floatval( $options['speed'] );
				$speed            = max( 0.25, min( 4, $speed ) );
				$payload['speed'] = $speed;
			} else {
				$speed = null;
			}

			/**
			 * Allow third parties to filter the OpenAI speech payload prior to dispatch.
			 *
			 * @param array $payload Prepared request payload.
			 * @param array $options Original method options.
			 */
			$payload = apply_filters( 'wp_mcp_ai_openai_speech_payload', $payload, $options );

			$encoded_payload = wp_json_encode( $payload );
			if ( false === $encoded_payload ) {
				return new WP_Error( 'wp_mcp_ai_encoding_error', __( 'Failed to encode the OpenAI request payload.', 'mcp-ai-wpoos' ) );
			}

			$request_args = array(
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
				'body'    => $encoded_payload,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_tts_request',
				'Sending text-to-speech request to OpenAI.',
				array(
					'model'  => $model,
					'voice'  => $voice,
					'format' => $format,
					'speed'  => $speed,
				)
			);

			$response = wp_remote_post( $this->resolve_endpoint( self::AUDIO_SPEECH_ENDPOINT ), $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'OpenAI text-to-speech request failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_http_error',
					__( 'The OpenAI API request failed to complete.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$status_code = wp_remote_retrieve_response_code( $response );
			$body        = wp_remote_retrieve_body( $response );

			if ( $status_code < 200 || $status_code >= 300 ) {
				$decoded = json_decode( $body, true );
				$error   = json_last_error();

				if ( JSON_ERROR_NONE === $error && isset( $decoded['error']['message'] ) ) {
					$message = $decoded['error']['message'];
				} else {
					$message = __( 'Unexpected response from OpenAI.', 'mcp-ai-wpoos' );
				}

				WP_MCP_AI_Logger::log_error(
					'OpenAI text-to-speech request returned an error.',
					array(
						'status'   => $status_code,
						'response' => JSON_ERROR_NONE === $error ? $decoded : $body,
					)
				);

				return new WP_Error( 'wp_mcp_ai_api_error', $message, array( 'status' => $status_code ) );
			}

			if ( '' === $body ) {
				return new WP_Error( 'wp_mcp_ai_empty_audio', __( 'OpenAI returned an empty audio response.', 'mcp-ai-wpoos' ) );
			}

			$headers = wp_remote_retrieve_headers( $response );
			$type    = isset( $headers['content-type'] ) ? sanitize_text_field( $headers['content-type'] ) : '';

			return array(
				'audio'        => $body,
				'format'       => $format,
				'model'        => $model,
				'voice'        => $voice,
				'speed'        => $speed,
				'content_type' => $type,
			);
		}

		/**
		 * Transcribe or translate an audio file using the OpenAI Audio API.
		 *
		 * @param string $file_path Absolute path to the audio file on disk.
		 * @param array  $options   Optional overrides (model, translate, prompt, temperature, response_format, timeout, language, filename, mime_type).
		 * @return array|WP_Error   Array containing the transcription payload or WP_Error on failure.
		 */
		public function transcribe_audio( $file_path, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$file_path = (string) $file_path;

			if ( '' === $file_path || ! file_exists( $file_path ) ) {
				return new WP_Error(
					'wp_mcp_ai_transcription_missing_file',
					__( 'The audio file to transcribe could not be located.', 'mcp-ai-wpoos' ),
					array( 'status' => 404 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();

			$model = isset( $options['model'] ) && '' !== $options['model'] ? sanitize_text_field( $options['model'] ) : 'whisper-1';
			if ( '' === $model ) {
				$model = 'whisper-1';
			}

			$translate = false;

			if ( isset( $options['translate'] ) ) {
				$translate = (bool) $options['translate'];
			}

			if ( isset( $options['task'] ) ) {
				$task = strtolower( sanitize_text_field( $options['task'] ) );

				if ( 'translate' === $task ) {
					$translate = true;
				} elseif ( 'transcribe' === $task ) {
					$translate = false;
				}
			}

			$timeout = isset( $options['timeout'] ) && '' !== $options['timeout'] ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout = max( 5, $timeout );

			$response_format = isset( $options['response_format'] ) && '' !== $options['response_format'] ? strtolower( sanitize_key( $options['response_format'] ) ) : 'verbose_json';
			$allowed_formats = array( 'json', 'verbose_json', 'text', 'srt', 'vtt' );

			if ( ! in_array( $response_format, $allowed_formats, true ) ) {
				$response_format = 'verbose_json';
			}

			$fields = array(
				'model'           => $model,
				'response_format' => $response_format,
			);

			if ( isset( $options['prompt'] ) && '' !== $options['prompt'] ) {
				$fields['prompt'] = sanitize_textarea_field( $options['prompt'] );
			}

			if ( isset( $options['temperature'] ) && '' !== $options['temperature'] ) {
				$temperature           = floatval( $options['temperature'] );
				$temperature           = max( 0, min( 1, $temperature ) );
				$fields['temperature'] = $temperature;
			}

			if ( ! $translate && isset( $options['language'] ) && '' !== $options['language'] ) {
				$fields['language'] = sanitize_text_field( $options['language'] );
			}

			// Add timestamp_granularities parameter for word or segment level timestamps.
			if ( isset( $options['timestamp_granularities'] ) ) {
				$granularities = $options['timestamp_granularities'];
				if ( is_string( $granularities ) ) {
					$granularities = array( $granularities );
				}
				if ( is_array( $granularities ) && ! empty( $granularities ) ) {
					$valid_granularities = array();
					foreach ( $granularities as $granularity ) {
						$granularity = strtolower( sanitize_key( $granularity ) );
						if ( in_array( $granularity, array( 'word', 'segment' ), true ) ) {
							$valid_granularities[] = $granularity;
						}
					}
					if ( ! empty( $valid_granularities ) ) {
						$fields['timestamp_granularities'] = array_values( array_unique( $valid_granularities ) );
					}
				}
			}

			$filename = isset( $options['filename'] ) && '' !== $options['filename'] ? sanitize_file_name( $options['filename'] ) : wp_basename( $file_path );

			$mime_type = isset( $options['mime_type'] ) && '' !== $options['mime_type'] ? sanitize_mime_type( $options['mime_type'] ) : '';

			if ( '' === $mime_type ) {
				$filetype = wp_check_filetype( $filename );
				if ( $filetype && ! empty( $filetype['type'] ) ) {
					$mime_type = $filetype['type'];
				}
			}

			if ( '' === $mime_type ) {
				$mime_type = 'application/octet-stream';
			}

			$file_contents = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local file for upload; no remote URL involved.

			if ( false === $file_contents ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI audio transcription failed to read file.',
					array( 'file_path' => $file_path )
				);

				return new WP_Error(
					'wp_mcp_ai_transcription_read_failed',
					__( 'The audio file could not be read from disk.', 'mcp-ai-wpoos' )
				);
			}

			$boundary = 'wp-mcp-ai-' . wp_generate_password( 24, false, false );

			$request_body = $this->build_multipart_body(
				$fields,
				array(
					'name'         => 'file',
					'filename'     => $filename,
					'content_type' => $mime_type,
					'contents'     => $file_contents,
				),
				$boundary
			);

			$request_args = array(
				'method'  => 'POST',
				'headers' => $this->build_request_headers( $api_key, 'multipart/form-data; boundary=' . $boundary ),
				'timeout' => $timeout,
				'body'    => $request_body,
			);

			$endpoint = $this->resolve_endpoint( $translate ? self::AUDIO_TRANSLATIONS_ENDPOINT : self::AUDIO_TRANSCRIPTIONS_ENDPOINT );

			WP_MCP_AI_Logger::log_event(
				'openai_audio_transcription_request',
				'Sending audio transcription request to OpenAI.',
				array(
					'model'           => $model,
					'translate'       => $translate,
					'response_format' => $response_format,
					'filename'        => $filename,
				)
			);

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'OpenAI audio transcription request failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_http_error',
					__( 'The OpenAI API request failed to complete.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$status_code = wp_remote_retrieve_response_code( $response );
			$body        = wp_remote_retrieve_body( $response );

			if ( $status_code < 200 || $status_code >= 300 ) {
				$decoded = json_decode( $body, true );
				$error   = json_last_error();

				if ( JSON_ERROR_NONE === $error && isset( $decoded['error']['message'] ) ) {
					$message = $decoded['error']['message'];
				} else {
					$message = __( 'Unexpected response from OpenAI.', 'mcp-ai-wpoos' );
				}

				WP_MCP_AI_Logger::log_error(
					'OpenAI audio transcription request returned an error.',
					array(
						'status'   => $status_code,
						'response' => JSON_ERROR_NONE === $error ? $decoded : $body,
					)
				);

				return new WP_Error( 'wp_mcp_ai_api_error', $message, array( 'status' => $status_code ) );
			}

			$decoded = json_decode( $body, true );
			$error   = json_last_error();

			if ( JSON_ERROR_NONE !== $error || ! is_array( $decoded ) ) {
				WP_MCP_AI_Logger::log_error( 'Failed to decode OpenAI audio transcription response.', array( 'body' => $body ) );

				return new WP_Error( 'wp_mcp_ai_transcription_invalid_response', __( 'OpenAI returned malformed JSON for the audio transcription.', 'mcp-ai-wpoos' ) );
			}

			$text = isset( $decoded['text'] ) ? (string) $decoded['text'] : '';

			if ( '' === $text ) {
				WP_MCP_AI_Logger::log_error( 'OpenAI audio transcription response did not include text.', array( 'response' => $decoded ) );

				return new WP_Error( 'wp_mcp_ai_transcription_empty_text', __( 'OpenAI did not return any transcription text.', 'mcp-ai-wpoos' ) );
			}

			$result = array(
				'text'       => $text,
				'model'      => $model,
				'translated' => $translate,
				'format'     => $response_format,
			);

			if ( isset( $decoded['language'] ) ) {
				$result['language'] = (string) $decoded['language'];
			}

			if ( isset( $decoded['duration'] ) && '' !== $decoded['duration'] ) {
				$result['duration'] = floatval( $decoded['duration'] );
			}

			if ( isset( $decoded['segments'] ) && is_array( $decoded['segments'] ) ) {
				$result['segments'] = $decoded['segments'];
			}

			return $result;
		}

		/**
		 * Perform a chat completion request.
		 *
		 * @param array $messages Message payload to send to OpenAI.
		 * @param array $options  Additional options (model, temperature, tools, timeout).
		 * @return array|WP_Error
		 */
		public function create_chat_completion( array $messages, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$settings        = WP_MCP_AI_Admin_Settings::get_settings();
			$model           = ! empty( $options['model'] ) ? $options['model'] : $settings['default_model'];
			$resource_mgr    = WP_MCP_AI_Resource_Manager::instance();
			$default_timeout = ! empty( $settings['request_timeout'] ) ? absint( $settings['request_timeout'] ) : $resource_mgr->get_request_timeout();
			$timeout         = ! empty( $options['timeout'] ) ? absint( $options['timeout'] ) : $default_timeout;
			$timeout         = max( 5, $timeout );
			$attachments     = $this->extract_attachments_from_options( $options );
			$payload         = array(
				'model' => $model,
			);

			if ( ! empty( $attachments ) ) {
				$options['attachments'] = $attachments;
			}

			$messages = $this->filter_tool_messages_for_payload( $messages );

			$should_use_responses_api = $this->should_use_responses_api( $messages, $options );

			// Use Responses API as a backup when conversation is clean (no tool calls).
			// This allows non-image attachments to work when the conversation doesn't require tool support.
			// If there are tool calls in the conversation, stick with Chat Completions API.

			// which supports tool_calls/tool_call_id mechanism.
			if ( ! empty( $attachments ) && ! $should_use_responses_api && ! $this->has_tool_calls_in_messages( $messages ) ) {
				// For non-image documents without tool calls, use Responses API.

				if ( ! $this->are_all_attachments_images( $attachments ) ) {
					$should_use_responses_api = true;
				}
				// For images without tool calls, we can use either API.

				// Prefer Chat Completions API to maintain consistency and allow tools to work.

			}

			$chat_messages     = $this->normalise_messages_for_payload( $messages );
			$attachment_lookup = array();

			if ( $should_use_responses_api ) {
				$attachment_lookup = $this->index_attachments_by_id( $attachments );
				$payload['input']  = $this->prepare_responses_input( $messages, $chat_messages, $attachments );
			} else {
				// When using Chat Completions API, convert input_image segments to image_url format
				// and input_file segments to the 'file' content type (supported by GPT-4.1 and newer models).
				// This is necessary because Chat Completions API doesn't support input_image/input_file types natively.
				// Always build the attachment lookup so that input_file segments can also be resolved.

				if ( ! empty( $attachments ) ) {
					$attachment_lookup = $this->index_attachments_by_id( $attachments );
				}
				// Always run conversion to handle segments from conversation history.

				$chat_messages       = $this->convert_image_files_to_image_url( $chat_messages, $attachment_lookup );
				$payload['messages'] = $chat_messages;
			}

			$message_key = $should_use_responses_api ? 'input' : 'messages';

			if ( empty( $payload[ $message_key ] ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_messages',
					__( 'No chat messages were provided for the request.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'review_request_payload' => __( 'Provide at least one user or system message before calling the API.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			if ( isset( $options['temperature'] ) && null !== $options['temperature'] && '' !== $options['temperature'] ) {
				$temperature            = floatval( $options['temperature'] );
				$payload['temperature'] = max( 0, min( 2, $temperature ) );
			}

			$system_messages = array();

			if ( ! empty( $options['system_prompt'] ) ) {
				$system_messages[] = array(
					'role'    => 'system',
					'content' => array(
						array(
							'type' => 'text',
							'text' => (string) $options['system_prompt'],
						),
					),
				);
			}

			$memory_messages = $this->build_memory_messages_from_options( $options );

			if ( ! empty( $memory_messages ) ) {
				$system_messages = array_merge( $system_messages, $memory_messages );
			}

			if ( ! empty( $system_messages ) ) {
				if ( $should_use_responses_api ) {
					foreach ( $system_messages as &$system_message ) {
						if ( ! isset( $system_message['content'] ) ) {
							continue;
						}

						if ( is_array( $system_message['content'] ) ) {
							$system_message['content'] = $this->normalise_responses_content_segments( $system_message['content'], $attachment_lookup, isset( $system_message['role'] ) ? $system_message['role'] : 'system' );
						} else {
							$system_message['content'] = $this->normalise_responses_content_segments(
								array(
									array(
										'type' => 'text',
										'text' => (string) $system_message['content'],
									),
								),
								$attachment_lookup,
								isset( $system_message['role'] ) ? $system_message['role'] : 'system'
							);
						}
					}
					unset( $system_message );
				}

				$payload[ $message_key ] = array_merge( $system_messages, $payload[ $message_key ] );
			}

			if ( ! empty( $options['tools'] ) ) {
				$payload['tools'] = $this->normalise_tools_for_payload( $options['tools'] );

				// Allow running multiple tool calls concurrently (Chat Completions API only).
				if ( ! $should_use_responses_api && isset( $options['parallel_tool_calls'] ) ) {
					$payload['parallel_tool_calls'] = (bool) $options['parallel_tool_calls'];
				}
			}

			if ( ! empty( $options['response_format'] ) && is_array( $options['response_format'] ) ) {
				$payload['response_format'] = $options['response_format'];
			}

			// Reasoning model support (o1, o3, o4, o-mini variants, etc.).
			// These models use reasoning_effort instead of temperature and may require
			// the Responses API 'reasoning' object.
			if ( ! empty( $options['reasoning_effort'] ) ) {
				$effort = sanitize_text_field( $options['reasoning_effort'] );
				if ( in_array( $effort, array( 'low', 'medium', 'high' ), true ) ) {
					if ( $should_use_responses_api ) {
						// Responses API uses a 'reasoning' object with 'effort'.
						$payload['reasoning'] = array( 'effort' => $effort );
					} else {
						// Chat Completions API uses top-level 'reasoning_effort'.
						$payload['reasoning_effort'] = $effort;
					}
					// Reasoning models do not accept temperature — remove it.
					unset( $payload['temperature'] );
				}
			}

			// Seed for deterministic/reproducible outputs.
			if ( isset( $options['seed'] ) && is_numeric( $options['seed'] ) ) {
				$payload['seed'] = (int) $options['seed'];
			}

			// Service tier controls cost/latency: 'auto', 'default', 'flex', 'priority', or 'scale'.
			if ( ! empty( $options['service_tier'] ) ) {
				$tier = sanitize_text_field( $options['service_tier'] );
				if ( in_array( $tier, array( 'auto', 'default', 'flex', 'priority', 'scale' ), true ) ) {
					$payload['service_tier'] = $tier;
				}
			}

			// Prompt caching: route similar requests to the same server.
			if ( ! empty( $options['prompt_cache_key'] ) ) {
				$payload['prompt_cache_key'] = sanitize_text_field( $options['prompt_cache_key'] );
			}

			// Prompt cache retention: "in_memory" (default) or "24h" for extended retention.
			if ( ! empty( $options['prompt_cache_retention'] ) && in_array( $options['prompt_cache_retention'], array( 'in_memory', '24h' ), true ) ) {
				$payload['prompt_cache_retention'] = $options['prompt_cache_retention'];
			}

			// Streaming flag — must be set before the real-time cURL guard below.
			if ( ! empty( $options['stream'] ) ) {
				$payload['stream'] = true;

				// Include stream_options so the final chunk carries usage data.
				// OpenAI requires stream_options.include_usage=true to emit
				// prompt_tokens/completion_tokens/total_tokens in the last
				// streaming delta. Without this the frontend cost/usage badges
				// never render for the OpenAI provider.
				if ( ! $should_use_responses_api ) {
					$payload['stream_options'] = isset( $options['stream_options'] ) && is_array( $options['stream_options'] )
						? $options['stream_options']
						: array( 'include_usage' => true );
				}
			}

			// Apply resource-aware max_tokens if not explicitly set.
			if ( ! isset( $options['max_tokens'] ) && ! isset( $options['max_completion_tokens'] ) && ! isset( $options['max_output_tokens'] ) ) {
				$max_tokens = $resource_mgr->get_max_tokens();

				/**
				 * Filter the maximum tokens for OpenAI requests.
				 *
				 * @param int   $max_tokens The maximum tokens to use.
				 * @param array $options    Request options.
				 */
				$max_tokens = apply_filters( 'wp_mcp_ai_openai_max_tokens', $max_tokens, $options );

				if ( $max_tokens > 0 ) {
					// Cap the resource-aware default against the model's own limits
					// so the pre-flight guard does not hard-reject requests to
					// small-window models (a high-tier default of 32k can exceed
					// an 8k model window) and the provider API does not reject
					// max_completion_tokens above the model's max output.
					if ( class_exists( 'WP_MCP_AI_Token_Budget_Manager' ) ) {
						$model_window     = WP_MCP_AI_Token_Budget_Manager::get_model_limit( $model );
						$model_max_output = WP_MCP_AI_Token_Budget_Manager::get_model_max_output_tokens( $model );

						if ( $model_max_output > 0 ) {
							$max_tokens = min( $max_tokens, $model_max_output );
						}
						if ( $model_window > 0 && $max_tokens >= $model_window ) {
							// Leave headroom for the prompt inside the window.
							$max_tokens = max( 256, $model_window - 1024 );
						}
					}

					// Use max_output_tokens for Responses API, max_completion_tokens for Chat Completions.
					if ( $should_use_responses_api ) {
						$payload['max_output_tokens'] = $max_tokens;
					} else {
						$payload['max_completion_tokens'] = $max_tokens;
					}
				}
			} elseif ( isset( $options['max_tokens'] ) ) {
				$payload['max_tokens'] = absint( $options['max_tokens'] );
			} elseif ( isset( $options['max_output_tokens'] ) ) {
				// Responses API uses max_output_tokens.
				$payload['max_output_tokens'] = absint( $options['max_output_tokens'] );
			} elseif ( isset( $options['max_completion_tokens'] ) ) {
				// Chat Completions API uses max_completion_tokens.
				// When using Responses API, convert to max_output_tokens.
				if ( $should_use_responses_api ) {
					$payload['max_output_tokens'] = absint( $options['max_completion_tokens'] );
				} else {
					$payload['max_completion_tokens'] = absint( $options['max_completion_tokens'] );
				}
			}

			// Pre-flight context-window validation (shared with all providers).
			if ( class_exists( 'WP_MCP_AI_Token_Budget_Manager' ) ) {
				$preflight = WP_MCP_AI_Token_Budget_Manager::validate_context_window( $payload, $model, 'openai', $options, $messages );
				if ( is_wp_error( $preflight ) ) {
					return $preflight;
				}
			}

			$request_headers = $this->build_request_headers( $api_key );

			if ( $should_use_responses_api ) {
				$request_headers['OpenAI-Beta'] = 'responses=v1';
			}

			$request_args = array(
				'headers' => $request_headers,
				'body'    => wp_json_encode( $payload ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event( 'openai_request', 'Sending request to OpenAI.', array( 'payload' => $this->obfuscate_request_for_log( $payload ) ) );

			$endpoint = $this->resolve_endpoint( $should_use_responses_api ? self::RESPONSES_ENDPOINT : self::CHAT_COMPLETIONS_ENDPOINT );
			// Real-time SSE: bypass wp_remote_post when streaming with a callback.
			$is_streaming = ! empty( $payload['stream'] );
			if ( $is_streaming && function_exists( 'curl_init' ) ) {
				$realtime_cb = isset( $options['stream_callback'] ) && is_callable( $options['stream_callback'] ) ? $options['stream_callback'] : null;
				if ( null !== $realtime_cb ) {
					return $this->do_realtime_curl_stream( $endpoint, $payload, $model, $timeout, $realtime_cb );
				}
			}

			$response = wp_remote_post( $endpoint, $request_args );

			// Model-parameter self-correction (once). OpenAI answers a
			// model-incompatible key with a 400 that names the offending
			// parameter ("Unsupported parameter: 'max_tokens' is not supported with
			// this model. Use 'max_completion_tokens' instead."): the token-limit
			// key differs across the model families and callers still pass the
			// legacy name, so retry the corrected payload instead of failing the
			// caller's tool with an otherwise actionable error.
			if ( ! is_wp_error( $response ) ) {
				$code      = wp_remote_retrieve_response_code( $response );
				$body      = wp_remote_retrieve_body( $response );
				$decoded   = json_decode( $body, true );
				$corrected = JSON_ERROR_NONE === json_last_error() && is_array( $decoded )
					? $this->correct_unsupported_parameter( $code, $decoded, $payload )
					: null;

				if ( null !== $corrected ) {
					$payload              = $corrected;
					$request_args['body'] = wp_json_encode( $payload );

					if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
						WP_MCP_AI_Logger::log_event(
							'openai_parameter_correction',
							'Retrying the OpenAI request with a corrected model parameter.',
							array(
								'model'  => $model,
								'status' => $code,
							)
						);
					}

					$response = wp_remote_post( $endpoint, $request_args );
				}
			}

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'OpenAI request failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_http_error',
					__( 'The OpenAI API request failed to complete.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code     = wp_remote_retrieve_response_code( $response );
			$body     = wp_remote_retrieve_body( $response );
			$decoded  = json_decode( $body, true );
			$json_err = json_last_error();

			if ( JSON_ERROR_NONE !== $json_err ) {
				WP_MCP_AI_Logger::log_error( 'Failed to decode OpenAI response.', array( 'body' => $body ) );

				return new WP_Error( 'wp_mcp_ai_invalid_response', __( 'The OpenAI API returned malformed JSON.', 'mcp-ai-wpoos' ) );
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI returned an error response.',
					array(
						'code' => $code,
						'body' => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'Unexpected response from OpenAI.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_api_error',
					$message,
					array(
						'status' => $code,
						'body'   => $decoded,
					)
				);
			}

			if ( $should_use_responses_api ) {
				$decoded = $this->convert_responses_result_to_chat_completion( $decoded );
			}

			if ( is_array( $decoded ) ) {
				if ( ! isset( $decoded['provider'] ) ) {
					$decoded['provider'] = 'openai';
				}

				if ( ! isset( $decoded['model'] ) && ! empty( $model ) ) {
					$decoded['model'] = $model;
				}

				// Extract cached tokens from OpenAI's prompt_tokens_details.
				if ( isset( $decoded['usage']['prompt_tokens_details']['cached_tokens'] ) ) {
					if ( ! isset( $decoded['usage'] ) || ! is_array( $decoded['usage'] ) ) {
						$decoded['usage'] = array();
					}
					$decoded['usage']['cached_tokens'] = (int) $decoded['usage']['prompt_tokens_details']['cached_tokens'];
				}
			}

			WP_MCP_AI_Logger::log_event( 'openai_response', 'OpenAI request completed.', array( 'response' => $decoded ) );

			return $decoded;
		}

		/**
		 * Parse an "Unsupported parameter" 400 into a corrected payload.
		 *
		 * OpenAI answers a model-incompatible key with a 400 that names the
		 * offending parameter: "Unsupported parameter: 'max_tokens' is not
		 * supported with this model. Use 'max_completion_tokens' instead." The
		 * token-limit key differs across the model families (legacy GPT models
		 * take `max_tokens`; o-series and the gpt-5+ line take
		 * `max_completion_tokens`), so one correction attempt is enough: flip the
		 * token-limit key, or drop any other parameter the model does not
		 * implement.
		 *
		 * @since 1.2.41
		 *
		 * @param int   $code    HTTP status code.
		 * @param array $decoded Decoded error body.
		 * @param array $payload Rejected payload.
		 * @return array|null Corrected payload, or null when no correction applies.
		 */
		protected function correct_unsupported_parameter( $code, array $decoded, array $payload ) {
			if ( 400 !== (int) $code ) {
				return null;
			}

			$message = isset( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] )
				? $decoded['error']['message']
				: '';

			if ( '' === $message || false === strpos( $message, 'Unsupported parameter' ) ) {
				return null;
			}

			if ( ! preg_match( "/Unsupported parameter: '([^']+)'/", $message, $matches ) ) {
				return null;
			}

			$bad = $matches[1];

			switch ( $bad ) {
				case 'max_tokens':
					if ( ! isset( $payload['max_tokens'] ) ) {
						return null;
					}
					$payload['max_completion_tokens'] = $payload['max_tokens'];
					unset( $payload['max_tokens'] );
					return $payload;

				case 'max_completion_tokens':
					if ( ! isset( $payload['max_completion_tokens'] ) ) {
						return null;
					}
					$payload['max_tokens'] = $payload['max_completion_tokens'];
					unset( $payload['max_completion_tokens'] );
					return $payload;

				case 'max_output_tokens':
					if ( ! isset( $payload['max_output_tokens'] ) ) {
						return null;
					}
					$payload['max_completion_tokens'] = $payload['max_output_tokens'];
					unset( $payload['max_output_tokens'] );
					return $payload;
			}

			// Any other unsupported parameter is dropped for the single retry.
			if ( isset( $payload[ $bad ] ) ) {
				unset( $payload[ $bad ] );
				return $payload;
			}

			return null;
		}

		/**
		 * Perform a real-time SSE stream request to OpenAI using direct cURL.
		 *
		 * Uses CURLOPT_WRITEFUNCTION to process each network chunk as it arrives.
		 *
		 * @param string   $url      Full endpoint URL.
		 * @param array    $payload  Request payload (stream: true already set).
		 * @param string   $model    Resolved model identifier.
		 * @param int      $timeout  Request timeout in seconds.
		 * @param callable $stream_callback Invoked with each content chunk array.
		 * @return array|WP_Error
		 */
		protected function do_realtime_curl_stream( $url, array $payload, $model, $timeout, $stream_callback ) {
			$api_key      = $this->get_api_key();
			$raw_headers  = $this->build_request_headers( $api_key );
			$curl_headers = array();
			foreach ( $raw_headers as $header_name => $header_value ) {
				$curl_headers[] = $header_name . ': ' . $header_value;
			}

			$sse_buffer          = '';
			$http_status         = 0;
			$accumulated_content = '';
			$accumulated_reason  = '';
			$tool_calls_by_idx   = array();
			$response_id         = '';
			$finish_reason       = null;
			$usage               = null;
			$found_done          = false;

			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_init
			$ch = curl_init();
			curl_setopt_array(
				$ch,
				array(
					CURLOPT_URL            => $url,
					CURLOPT_POST           => true,
					CURLOPT_POSTFIELDS     => wp_json_encode( $payload ),
					CURLOPT_HTTPHEADER     => $curl_headers,
					CURLOPT_TIMEOUT        => max( 120, $timeout ),
					CURLOPT_RETURNTRANSFER => false,
					CURLOPT_SSL_VERIFYPEER => true,
					CURLOPT_SSL_VERIFYHOST => 2,
					CURLOPT_HEADERFUNCTION => function ( $_ch, $header ) use ( &$http_status ) {
						if ( preg_match( '/^HTTP\/[\d.]+ (\d+)/', $header, $m ) ) {
							$http_status = (int) $m[1];
						}
						return strlen( $header );
					},
					CURLOPT_WRITEFUNCTION  => function ( $_ch, $data ) use ( &$sse_buffer, &$accumulated_content, &$accumulated_reason, &$tool_calls_by_idx, &$response_id, &$finish_reason, &$usage, &$found_done, $stream_callback ) {
						$sse_buffer .= $data;
						while ( false !== ( $pos = strpos(
							$sse_buffer,
							'
'
						) ) ) {
							$line = trim( substr( $sse_buffer, 0, $pos ) );
							$sse_buffer = substr( $sse_buffer, $pos + 1 );
							if ( '' === $line || ':' === $line[0] ) {
								continue;
							}
							if ( 'data: [DONE]' === $line ) {
								$found_done = true;
								continue; }
							if ( 0 !== strpos( $line, 'data: ' ) ) {
								continue;
							}
							$chunk = json_decode( substr( $line, 6 ), true );
							if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $chunk ) ) {
								continue;
							}
							if ( '' === $response_id && isset( $chunk['id'] ) ) {
								$response_id = (string) $chunk['id'];
							}
							$choice = isset( $chunk['choices'][0] ) ? $chunk['choices'][0] : array();
							$delta = isset( $choice['delta'] ) ? $choice['delta'] : array();
							if ( ! empty( $delta['content'] ) ) {
								$accumulated_content .= $delta['content'];
								call_user_func( $stream_callback, array( 'choices' => array( array( 'delta' => array( 'content' => $delta['content'] ) ) ) ) );
							}
							if ( isset( $delta['reasoning_content'] ) && is_string( $delta['reasoning_content'] ) && '' !== $delta['reasoning_content'] ) {
								$accumulated_reason .= $delta['reasoning_content'];
								call_user_func(
									$stream_callback,
									array(
										'choices' => array(
											array( 'delta' => array( 'reasoning_content' => $delta['reasoning_content'] ) ),
										),
									)
								);
							}
							if ( ! empty( $delta['tool_calls'] ) ) {
								foreach ( $delta['tool_calls'] as $tc ) {
									if ( ! isset( $tc['index'] ) ) {
										continue;
									}
									$idx = (int) $tc['index'];
									if ( ! isset( $tool_calls_by_idx[ $idx ] ) ) {
										$tool_calls_by_idx[ $idx ] = array(
											'index'    => $idx,
											'id'       => '',
											'type'     => 'function',
											'function' => array(
												'name' => '',
												'arguments' => '',
											),
										);
									}
									if ( isset( $tc['id'] ) ) {
										$tool_calls_by_idx[ $idx ]['id'] = (string) $tc['id'];
									}
									if ( isset( $tc['function']['name'] ) ) {
										$tool_calls_by_idx[ $idx ]['function']['name'] .= $tc['function']['name'];
									}
									if ( isset( $tc['function']['arguments'] ) ) {
										$tool_calls_by_idx[ $idx ]['function']['arguments'] .= $tc['function']['arguments'];
									}
								}
							}
							if ( isset( $choice['finish_reason'] ) && null !== $choice['finish_reason'] ) {
								$finish_reason = $choice['finish_reason'];
							}
							if ( ! empty( $chunk['usage'] ) ) {
								$usage = $chunk['usage'];
							}
						}
						return strlen( $data );
					},
				)
			);
			curl_exec( $ch );
			$curl_errno = curl_errno( $ch );
			$curl_error = curl_error( $ch );
			curl_close( $ch );
			// phpcs:enable

			if ( $curl_errno ) {
				if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
					WP_MCP_AI_Logger::log_error(
						'OpenAI real-time streaming failed.',
						array(
							'error' => $curl_error,
							'errno' => $curl_errno,
						)
					);
				}
				return new WP_Error( 'wp_mcp_ai_http_error', $curl_error ? $curl_error : __( 'cURL streaming request failed.', 'mcp-ai-wpoos' ) );
			}
			if ( $http_status >= 400 ) {
				if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
					WP_MCP_AI_Logger::log_error(
						'OpenAI real-time streaming returned HTTP error.',
						array( 'code' => $http_status )
					);
				}
				return new WP_Error( 'wp_mcp_ai_api_error', __( 'OpenAI returned an error during streaming.', 'mcp-ai-wpoos' ), array( 'status' => $http_status ) );
			}

			if ( ! $found_done ) {
				if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
					WP_MCP_AI_Logger::log_event(
						'openai_realtime_stream',
						'Real-time SSE stream ended without [DONE] sentinel (model may have been interrupted).',
						array( 'model' => $model )
					);
				}
			}

			$message = array(
				'role'    => 'assistant',
				'content' => $accumulated_content,
			);
			if ( '' !== $accumulated_reason ) {
				$message['reasoning_content'] = $accumulated_reason;
			}
			if ( ! empty( $tool_calls_by_idx ) ) {
				ksort( $tool_calls_by_idx );
				// Ensure every tool call has a non-empty id.
				// Streaming deltas may not include the id in every chunk;
				// a missing id causes downstream tool-result messages to
				// lack tool_call_id, which the REST validator rejects
				// on the next turn. Generate a stable fallback.
				foreach ( $tool_calls_by_idx as $idx => &$tc ) {
					if ( '' === $tc['id'] ) {
						$tc['id'] = uniqid( 'call_openai_', true );
					}
				}
				unset( $tc );
				$message['tool_calls'] = array_values( $tool_calls_by_idx );
			}
			$assembled = array(
				'id'      => $response_id,
				'object'  => 'chat.completion',
				'choices' => array(
					array(
						'index'         => 0,
						'message'       => $message,
						'finish_reason' => $finish_reason,
					),
				),
			);
			if ( null !== $usage ) {
				$assembled['usage'] = $usage;
			}
			if ( ! empty( $model ) ) {
				$assembled['model'] = $model;
			}

			// Normalise the response to match the non-streaming path shape.
			$assembled['provider'] = 'openai';
			if ( ! empty( $message['content'] ) ) {
				$assembled['content'] = $message['content'];
			}
			if ( null !== $finish_reason ) {
				$assembled['finish_reason'] = $finish_reason;
			}
			if ( ! empty( $message['tool_calls'] ) ) {
				$assembled['tool_calls'] = $message['tool_calls'];
			}
			if ( ! empty( $message['reasoning_content'] ) ) {
				$assembled['reasoning_content'] = $message['reasoning_content'];
			}
			// Extract cached tokens from prompt_tokens_details.
			if ( isset( $assembled['usage']['prompt_tokens_details']['cached_tokens'] ) ) {
				if ( ! isset( $assembled['usage'] ) || ! is_array( $assembled['usage'] ) ) {
					$assembled['usage'] = array();
				}
				$assembled['usage']['cached_tokens'] = (int) $assembled['usage']['prompt_tokens_details']['cached_tokens'];
			}

			if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
				WP_MCP_AI_Logger::log_event( 'openai_realtime_stream', 'Real-time streaming response assembled.', array( 'model' => $model ) );
			}

			return $assembled;
		}


		/**
		 * Prepare chat messages for the OpenAI Chat Completions payload.
		 *
		 * The REST layer represents text-only messages as arrays of segments so
		 * attachments and tool calls can be normalised consistently. Older OpenAI
		 * models (for example, gpt-3.5-turbo) only accept plain strings for the
		 * `content` field which causes those requests to fail. To remain compatible
		 * we collapse text-only segment arrays back into strings while preserving
		 * multimodal payloads that rely on structured segments.
		 *
		 * @param array $messages Sanitised chat messages.
		 * @return array
		 */
		protected function normalise_messages_for_payload( array $messages ) {
			$normalised = array();

			foreach ( $messages as $message ) {
				if ( ! isset( $message['content'] ) || ! is_array( $message['content'] ) ) {
					$normalised[] = $message;
					continue;
				}

				$segments = array_values( $message['content'] );

				if ( empty( $segments ) ) {
					$message['content'] = '';
					$normalised[]       = $message;
					continue;
				}

				$all_text   = true;
				$text_parts = array();

				foreach ( $segments as $segment ) {
					if ( ! is_array( $segment ) ) {
						$all_text = false;
						break;
					}

					$type = isset( $segment['type'] ) ? sanitize_key( $segment['type'] ) : '';

					if ( 'text' !== $type ) {
						$all_text = false;
						break;
					}

					$text_parts[] = isset( $segment['text'] ) ? (string) $segment['text'] : '';
				}

				if ( $all_text ) {
					$text_parts         = array_filter(
						$text_parts,
						static function ( $part ) {
							return '' !== trim( $part );
						}
					);
					$message['content'] = implode( "\n\n", $text_parts );
				} else {
					$message['content'] = $segments;
				}

				$normalised[] = $message;
			}

			return $normalised;
		}

		/**
		 * Drop tool role messages that are not associated with the most recent assistant tool call.
		 *
		 * OpenAI requires tool responses to immediately follow the assistant message that emitted the
		 * corresponding tool call. When intervening messages appear between those entries the request
		 * is rejected with an "Invalid parameter" error. This normaliser filters out any tool messages
		 * that no longer have a matching pending call so the payload remains valid.
		 *
		 * @param array $messages Chat history supplied by the caller.
		 * @return array
		 */
		protected function filter_tool_messages_for_payload( array $messages ) {
			if ( empty( $messages ) ) {
				return $messages;
			}

			$filtered                = array();
			$pending_calls           = array();
			$awaiting_tool_responses = false;

			// Index in $filtered where the current incomplete tool-call group starts.
			// When we later encounter a user/system message while pending_calls is still
			// non-empty, we know the assistant message (and any partial tool responses)
			// at this index were never properly answered and must be removed to keep the
			// conversation valid for the OpenAI API.
			$incomplete_group_start = null;

			foreach ( $messages as $message ) {
				if ( ! is_array( $message ) ) {
					continue;
				}

				$role = isset( $message['role'] ) ? sanitize_key( $message['role'] ) : '';

				if ( '' === $role ) {
					continue;
				}

				if ( in_array( $role, array( 'system', 'user' ), true ) ) {
					// If the previous assistant message had tool_calls that were never fully
					// answered (awaiting_tool_responses is still true), drop the entire incomplete
					// group from $filtered to prevent sending an invalid conversation to OpenAI.
					if ( $awaiting_tool_responses && null !== $incomplete_group_start ) {
						$filtered = array_slice( $filtered, 0, $incomplete_group_start );
						WP_MCP_AI_Logger::log_event(
							'dropped_incomplete_tool_group',
							'Dropped assistant message with unresolved tool_calls before user/system message.',
							array(
								'pending_call_ids' => array_keys( $pending_calls ),
							)
						);
					}

					$pending_calls           = array();
					$awaiting_tool_responses = false;
					$incomplete_group_start  = null;
					$filtered[]              = $message;
					continue;
				}

				if ( 'assistant' === $role ) {
					// If the PREVIOUS assistant had unresolved tool_calls, drop that group
					// before starting a new one.
					if ( $awaiting_tool_responses && null !== $incomplete_group_start ) {
						$filtered = array_slice( $filtered, 0, $incomplete_group_start );
						WP_MCP_AI_Logger::log_event(
							'dropped_incomplete_tool_group',
							'Dropped assistant message with unresolved tool_calls before next assistant message.',
							array(
								'pending_call_ids' => array_keys( $pending_calls ),
							)
						);
					}

					$pending_calls           = array();
					$awaiting_tool_responses = false;
					$incomplete_group_start  = null;

					if ( isset( $message['tool_calls'] ) && is_array( $message['tool_calls'] ) ) {
						foreach ( $message['tool_calls'] as $tool_call ) {
							if ( ! is_array( $tool_call ) ) {
								continue;
							}

							$call_id = isset( $tool_call['id'] ) ? sanitize_text_field( (string) $tool_call['id'] ) : '';

							if ( '' === $call_id ) {
								continue;
							}

							$pending_calls[ $call_id ] = true;
						}
					}

					if ( ! empty( $pending_calls ) ) {
						$awaiting_tool_responses = true;
						// Remember the position in $filtered where this group begins so we
						// can truncate back to it if the group turns out to be incomplete.
						$incomplete_group_start = count( $filtered );
					}

					$filtered[] = $message;
					continue;
				}

				if ( 'tool' === $role ) {
					$tool_call_id = isset( $message['tool_call_id'] ) ? sanitize_text_field( (string) $message['tool_call_id'] ) : '';

					if ( '' === $tool_call_id || ! $awaiting_tool_responses || ! isset( $pending_calls[ $tool_call_id ] ) ) {
						WP_MCP_AI_Logger::log_event(
							'dropped_tool_message',
							'Dropping tool message without matching tool call before OpenAI request.',
							array(
								'tool_call_id' => $tool_call_id,
								'reason'       => '' === $tool_call_id ? 'missing_tool_call_id' : ( $awaiting_tool_responses ? 'tool_call_not_found' : 'no_pending_tool_calls' ),
							)
						);

						continue;
					}

					unset( $pending_calls[ $tool_call_id ] );

					if ( empty( $pending_calls ) ) {
						$awaiting_tool_responses = false;
						// All tool_calls for this assistant message are now answered;
						// the group is complete so we no longer need to guard its start.
						$incomplete_group_start = null;
					}

					$filtered[] = $message;
					continue;
				}

				$pending_calls           = array();
				$awaiting_tool_responses = false;
				$incomplete_group_start  = null;
				$filtered[]              = $message;
			}

			return array_values( $filtered );
		}

		/**
		 * Build additional system messages from memory documents.
		 *
		 * @param array $options Chat request options.
		 * @return array
		 */
		protected function build_memory_messages_from_options( array $options ) {
			if ( empty( $options['memory_documents'] ) || ! is_array( $options['memory_documents'] ) ) {
				return array();
			}

			$messages = array();

			foreach ( $options['memory_documents'] as $document ) {
				if ( empty( $document['chunks'] ) || ! is_array( $document['chunks'] ) ) {
					continue;
				}

				$title      = isset( $document['title'] ) && '' !== $document['title'] ? $document['title'] : __( 'Document', 'mcp-ai-wpoos' );
				$chunks     = array_values( array_filter( array_map( 'strval', $document['chunks'] ) ) );
				$parts      = count( $chunks );
				$part_index = 0;

				foreach ( $chunks as $chunk ) {
					++$part_index;

					$label = $title;

					if ( $parts > 1 ) {
						/* translators: %1$s: document title, %2$d: chunk number. */
						$label = sprintf( __( '%1$s (Part %2$d)', 'mcp-ai-wpoos' ), $title, $part_index );
					}

					$messages[] = array(
						'role'    => 'system',
						'content' => array(
							array(
								'type' => 'text',
								/* translators: %1$s: document title, %2$s: extracted text snippet. */
								'text' => sprintf( __( 'Reference document "%1$s": %2$s', 'mcp-ai-wpoos' ), $label, $chunk ),
							),
						),
					);
				}
			}

			return $messages;
		}

		/**
		 * Normalise tool definitions to satisfy the OpenAI payload schema.
		 *
		 * @param array $tools Tool definitions sourced from the REST layer.
		 * @return array
		 */
		protected function normalise_tools_for_payload( $tools ) {
			if ( $tools instanceof \Traversable ) {
				$tools = iterator_to_array( $tools );
			}

			if ( is_object( $tools ) ) {
				$tools = (array) $tools;
			}

			if ( ! is_array( $tools ) ) {
				return array();
			}

			$normalised = array();

			foreach ( $tools as $tool ) {
				if ( $tool instanceof \Traversable ) {
					$tool = iterator_to_array( $tool );
				}

				if ( is_object( $tool ) ) {
					$tool = (array) $tool;
				}

				if ( ! is_array( $tool ) || empty( $tool ) ) {
					continue;
				}

				$type = isset( $tool['type'] ) ? sanitize_key( $tool['type'] ) : '';

				if ( 'function' === $type ) {
					if ( isset( $tool['function'] ) && is_array( $tool['function'] ) ) {
						if ( isset( $tool['function']['name'] ) && '' !== $tool['function']['name'] ) {
							$tool['name'] = (string) $tool['function']['name'];
						}
					}
				}

				if ( ! isset( $tool['name'] ) || '' === $tool['name'] ) {
					if ( isset( $tool['function'] ) && is_array( $tool['function'] ) && isset( $tool['function']['name'] ) && '' !== $tool['function']['name'] ) {
						$tool['name'] = (string) $tool['function']['name'];
					} elseif ( isset( $tool['slug'] ) && '' !== $tool['slug'] ) {
						$tool['name'] = (string) $tool['slug'];
					} elseif ( isset( $tool['id'] ) && '' !== $tool['id'] ) {
						$tool['name'] = (string) $tool['id'];
					}
				}

				if ( ! isset( $tool['name'] ) || '' === trim( (string) $tool['name'] ) ) {
					continue;
				}

				$tool['name'] = (string) $tool['name'];

				// Sanitize the parameters schema to ensure OpenAI compatibility.
				if ( isset( $tool['function'] ) && is_array( $tool['function'] ) && isset( $tool['function']['parameters'] ) && is_array( $tool['function']['parameters'] ) ) {
					$tool['function']['parameters'] = $this->sanitize_parameters_for_openai( $tool['function']['parameters'] );
				} elseif ( isset( $tool['parameters'] ) && is_array( $tool['parameters'] ) ) {
					$tool['parameters'] = $this->sanitize_parameters_for_openai( $tool['parameters'] );
				}

				$normalised[] = $tool;
			}

			return array_values( $normalised );
		}

		/**
		 * Sanitize parameter schema to satisfy OpenAI function calling requirements.
		 *
		 * OpenAI requires that function parameters schema:
		 * - Must have type 'object' at the root level
		 * - Cannot use 'oneOf', 'anyOf', 'allOf', or 'not' at the root level
		 * - However, these composition keywords ARE allowed in nested property definitions
		 *
		 * This method removes unsupported composition keywords at the root level only,
		 * while preserving all property definitions and nested composition keywords.
		 * Validation logic should be handled in the tool's execute() method.
		 *
		 * @param array  $schema     JSON Schema object to sanitize.
		 * @param string $parent_key The parent key to determine context (internal use).
		 * @return array Sanitized schema compatible with OpenAI API.
		 */
		protected function sanitize_parameters_for_openai( array $schema, $parent_key = '' ) {
			$sanitized = array();

			// At the root level (empty parent_key), remove composition keywords.
			// These are not allowed at the top level of OpenAI function parameters.
			// Note: Composition keywords ARE allowed in nested property schemas.
			// For example: "field": {"anyOf": [{"type": "string"}, {"type": "number"}]} is valid.
			if ( '' === $parent_key ) {
				$root_unsupported = array( 'oneOf', 'anyOf', 'allOf', 'not' );
				foreach ( $root_unsupported as $keyword ) {
					if ( isset( $schema[ $keyword ] ) ) {
						// Log the removal for debugging.
						WP_MCP_AI_Logger::log_event(
							'openai_schema_sanitization',
							"Removed unsupported top-level keyword: {$keyword}",
							array(
								'keyword' => $keyword,
								'context' => 'root_level',
							)
						);
						unset( $schema[ $keyword ] );
					}
				}

				// Ensure type is 'object' at the root level.
				if ( ! isset( $schema['type'] ) ) {
					$schema['type'] = 'object';
				}
			}

			// Recursively process the schema.
			// When we recurse into nested structures (properties, items, etc.),
			// the parent_key becomes non-empty, so composition keywords are preserved.
			foreach ( $schema as $key => $value ) {
				if ( is_array( $value ) ) {
					// Recursively sanitize nested structures.
					$sanitized[ $key ] = $this->sanitize_parameters_for_openai( $value, $key );
				} else {
					$sanitized[ $key ] = $value;
				}
			}

			return $sanitized;
		}

		/**
		 * Remove large message payloads when logging requests.
		 *
		 * @param array $payload The payload that will be logged.
		 * @return array
		 */
		protected function obfuscate_request_for_log( array $payload ) {
			$message_key = null;

			if ( isset( $payload['messages'] ) && is_array( $payload['messages'] ) ) {
				$message_key = 'messages';
			} elseif ( isset( $payload['input'] ) && is_array( $payload['input'] ) ) {
				$message_key = 'input';
			}

			if ( null !== $message_key ) {
				$trimmed_messages = array();
				foreach ( $payload[ $message_key ] as $message ) {
					if ( isset( $message['content'] ) && is_array( $message['content'] ) ) {
						$trimmed_segments = array();

						foreach ( $message['content'] as $segment ) {
							if ( ! is_array( $segment ) ) {
								continue;
							}

							$segment_copy = $segment;
							$type         = isset( $segment['type'] ) ? $segment['type'] : '';

							if ( in_array( $type, array( 'text', 'input_text', 'output_text' ), true ) && isset( $segment['text'] ) ) {
								$content              = (string) $segment['text'];
								$length               = function_exists( 'mb_strlen' ) ? mb_strlen( $content ) : strlen( $content );
								$slice                = function_exists( 'mb_substr' ) ? mb_substr( $content, 0, 200 ) : substr( $content, 0, 200 );
								$segment_copy['text'] = $slice . ( $length > 200 ? '…' : '' );
							}

							if ( 'input_image' === $type ) {
								if ( isset( $segment['image_url']['url'] ) ) {
									$raw_url = (string) $segment['image_url']['url'];
									// esc_url_raw drops data: URLs entirely; truncate them instead
									// so payload logs still show what was sent without the bytes.
									$segment_copy['image_url']['url'] = 0 === stripos( $raw_url, 'data:' )
										? substr( $raw_url, 0, 80 ) . '…'
										: esc_url_raw( $raw_url );
								} elseif ( isset( $segment['image_url'] ) && is_string( $segment['image_url'] ) ) {
									$raw_url                   = (string) $segment['image_url'];
									$segment_copy['image_url'] = 0 === stripos( $raw_url, 'data:' )
										? substr( $raw_url, 0, 80 ) . '…'
										: esc_url_raw( $raw_url );
								}

								if ( isset( $segment['file_id'] ) ) {
									$segment_copy['file_id'] = (string) $segment['file_id'];
								} elseif ( isset( $segment['image_file']['file_id'] ) ) {
									$segment_copy['file_id'] = (string) $segment['image_file']['file_id'];
								} elseif ( isset( $segment['image']['file_id'] ) ) {
									$segment_copy['file_id'] = (string) $segment['image']['file_id'];
								}
							}

							if ( 'input_file' === $type ) {
								$segment_copy = array( 'type' => 'input_file' );

								if ( isset( $segment['file_id'] ) ) {
									$segment_copy['file_id'] = $segment['file_id'];
								}

								if ( isset( $segment['file'] ) && is_array( $segment['file'] ) ) {
									$file_entry = array();

									if ( isset( $segment['file']['id'] ) ) {
										$file_entry['id'] = $segment['file']['id'];
									} elseif ( isset( $segment['file']['file_id'] ) ) {
										$file_entry['id'] = $segment['file']['file_id'];
									}

									if ( ! empty( $file_entry ) ) {
										$segment_copy['file'] = $file_entry;
									}
								}

								if ( isset( $segment['display_name'] ) ) {
									$segment_copy['display_name'] = $segment['display_name'];
								}

								if ( isset( $segment['filename'] ) ) {
									$segment_copy['filename'] = $segment['filename'];
								}

								if ( isset( $segment['file_data'] ) ) {
									$segment_copy['file_data'] = '[redacted]';
								}
							}

							$trimmed_segments[] = $segment_copy;
						}

						$message['content'] = $trimmed_segments;
					} elseif ( isset( $message['content'] ) ) {
						$content            = (string) $message['content'];
						$length             = function_exists( 'mb_strlen' ) ? mb_strlen( $content ) : strlen( $content );
						$slice              = function_exists( 'mb_substr' ) ? mb_substr( $content, 0, 200 ) : substr( $content, 0, 200 );
						$message['content'] = $slice . ( $length > 200 ? '…' : '' );
					}

					$trimmed_messages[] = $message;
				}
				$payload[ $message_key ] = $trimmed_messages;
			}

			if ( isset( $payload['attachments'] ) && is_array( $payload['attachments'] ) ) {
				$scrubbed = array();

				foreach ( $payload['attachments'] as $attachment ) {
					if ( ! is_array( $attachment ) ) {
						continue;
					}

					if ( isset( $attachment['data'] ) ) {
						$attachment['data'] = '[redacted]';
					}

					$scrubbed[] = $attachment;
				}

				$payload['attachments'] = $scrubbed;
			}

			return $payload;
		}

		/**
		 * Extract attachments from the options payload in a consistent array format.
		 *
		 * @param array $options Prepared request options.
		 * @return array
		 */
		protected function extract_attachments_from_options( array $options ) {
			if ( empty( $options['attachments'] ) ) {
				return array();
			}

			$attachments = $options['attachments'];

			if ( $attachments instanceof \Traversable ) {
				$attachments = iterator_to_array( $attachments );
			}

			if ( is_object( $attachments ) ) {
				$attachments = (array) $attachments;
			}

			if ( ! is_array( $attachments ) ) {
				return array();
			}

			$normalised = array();

			foreach ( $attachments as $attachment ) {
				if ( $attachment instanceof \Traversable ) {
					$attachment = iterator_to_array( $attachment );
				}

				if ( is_object( $attachment ) ) {
					$attachment = (array) $attachment;
				}

				if ( ! is_array( $attachment ) || empty( $attachment ) ) {
					continue;
				}

				$normalised[] = $attachment;
			}

			return array_values( $normalised );
		}

		/**
		 * Check if messages contain tool calls or tool role messages.
		 *
		 * @param array $messages Sanitized chat messages.
		 * @return bool True if tool calls or tool messages are present.
		 */
		protected function has_tool_calls_in_messages( array $messages ) {
			foreach ( $messages as $message ) {
				if ( ! is_array( $message ) ) {
					continue;
				}

				$role = isset( $message['role'] ) ? sanitize_key( $message['role'] ) : '';

				// Check for tool role messages or assistant messages with tool_calls.
				if ( 'tool' === $role ) {
					return true;
				}

				if ( 'assistant' === $role && ! empty( $message['tool_calls'] ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Check whether a model identifier refers to an OpenAI Codex model.
		 *
		 * Codex models (e.g. gpt-5.3-codex, gpt-5.3-codex-spark) require the
		 * Responses API endpoint; the Chat Completions endpoint is deprecated
		 * for these models and may return "model does not exist" errors.
		 *
		 * @param string $model Model identifier.
		 * @return bool
		 */
		public static function is_codex_model( $model ) {
			return (bool) preg_match( '/\bcodex\b/', $model );
		}

		/**
		 * Determine whether a model identifier is an OpenAI reasoning (o-series) model.
		 *
		 * Reasoning models (o1, o1-mini, o3, o3-mini, o4-mini, etc.) use reasoning_effort
		 * instead of temperature and have different parameter requirements from standard GPT models.
		 * All current o-series models include a version number immediately after 'o' (e.g. o1, o3, o4).
		 *
		 * @param string $model Model identifier.
		 * @return bool
		 */
		public static function is_reasoning_model( $model ) {
			// Matches o1, o1-mini, o3, o3-mini, o4-mini, o10+, and dated variants like o3-2025-04-16.
			// All shipped o-series models have at least one digit after the 'o' prefix.
			return (bool) preg_match( '/^o[0-9]+(-|$)/i', $model );
		}

		/**
		 * Determine whether the OpenAI Responses API should be used for the request.
		 *
		 * @param array $messages Sanitized chat messages.
		 * @param array $options  Prepared request options.
		 * @return bool
		 */
		protected function should_use_responses_api( array $messages, array $options ) {
			// Codex models require the Responses API — Chat Completions is deprecated for them.
			if ( ! empty( $options['model'] ) && self::is_codex_model( $options['model'] ) ) {
				return true;
			}

			// Don't use Responses API when there are tool calls or tool messages in the conversation.
			// The Responses API doesn't support the tool_calls/tool_call_id mechanism used by Chat Completions.
			if ( $this->has_tool_calls_in_messages( $messages ) ) {
				return false;
			}

			// Check if attachments are present in options.

			if ( ! empty( $options['attachments'] ) && is_array( $options['attachments'] ) ) {
				// If all attachments are images, use Chat Completions API with image_url.

				// This allows tool calling to work with images.

				if ( $this->are_all_attachments_images( $options['attachments'] ) ) {
					return false;
				}
				// Otherwise, use Responses API for non-image documents.

				return true;
			}

			// Check for file references in message content.

			$has_file_reference = false;

			foreach ( $messages as $message ) {
				// Check for file_id / file_ids at the message level.

				if ( isset( $message['file_id'] ) && ! empty( $message['file_id'] ) ) {
					$has_file_reference = true;
				}

				if ( isset( $message['file_ids'] ) && is_array( $message['file_ids'] ) && ! empty( $message['file_ids'] ) ) {
					$has_file_reference = true;
				}

				if ( empty( $message['content'] ) || ! is_array( $message['content'] ) ) {
					continue;
				}

				foreach ( $message['content'] as $segment ) {
					if ( ! is_array( $segment ) ) {
						continue;
					}

					$type = isset( $segment['type'] ) ? sanitize_key( $segment['type'] ) : '';

					// Check for input_file type (non-image documents).

					if ( 'input_file' === $type ) {
						$has_file_reference = true;
					}

					// Check for file_id in various locations.

					// Only count as file reference if it's not an input_image type.

					if ( isset( $segment['file_id'] ) && 'input_image' !== $type ) {
						$has_file_reference = true;
					}

					// Image-related file references don't require Responses API.

					// Skip checking isset for image/image_file as those are handled by type check above.

					if ( strpos( $type, 'input_' ) === 0 && 'input_file' === $type && isset( $segment['file_id'] ) ) {
						$has_file_reference = true;
					}
				}
			}

			// Check for files in options (alternative to attachments).

			if ( ! $has_file_reference && ! empty( $options['files'] ) && is_array( $options['files'] ) ) {
				$has_file_reference = true;
			}

			// Only use Responses API if there are non-image file references.

			return $has_file_reference;
		}

		/**
		 * Prepare the payload used when calling the Responses API.
		 *
		 * @param array $original_messages   Original chat messages.
		 * @param array $normalised_messages Messages after normalisation.
		 * @param array $attachments         Attachment data (optional).
		 * @return array
		 */
		protected function prepare_responses_input( array $original_messages, array $normalised_messages, array $attachments = array() ) {
			$prepared          = array();
			$attachment_lookup = $this->index_attachments_by_id( $attachments );

			foreach ( $normalised_messages as $index => $message ) {
				$entry = $message;
				$role  = isset( $entry['role'] ) ? $entry['role'] : '';

				$original_content = isset( $original_messages[ $index ]['content'] ) ? $original_messages[ $index ]['content'] : null;

				if ( isset( $entry['content'] ) && ! is_array( $entry['content'] ) ) {
					$content_string   = (string) $entry['content'];
					$entry['content'] = array(
						array(
							'type' => 'text',
							'text' => $content_string,
						),
					);
				} elseif ( isset( $entry['content'] ) && is_array( $entry['content'] ) ) {
					$entry['content'] = array_values( $entry['content'] );
				} elseif ( is_array( $original_content ) ) {
					$entry['content'] = array_values( $original_content );
				} else {
					$entry['content'] = array();
				}

				if ( isset( $entry['content'] ) && is_array( $entry['content'] ) ) {
					$entry['content'] = $this->normalise_responses_content_segments( $entry['content'], $attachment_lookup, $role );
				}

				// The Responses API doesn't support tool_calls or tool_call_id in the input array.
				// Remove them if present to ensure compliance with the API specification.
				if ( isset( $entry['tool_calls'] ) ) {
					unset( $entry['tool_calls'] );
				}
				if ( isset( $entry['tool_call_id'] ) ) {
					unset( $entry['tool_call_id'] );
				}

				$prepared[] = $entry;
			}

			return $prepared;
		}

		/**
		 * Normalise content segments for the Responses API payload.
		 *
		 * The REST layer stores text-only segments using the generic `text` type so
		 * they remain compatible with the Chat Completions API. The Responses API
		 * expects those entries to be labelled as `input_text`, so we convert them
		 * here while preserving multimodal payloads (input_file, input_image, etc.).
		 *
		 * @param array  $segments    Content segments for a single message.
		 * @param array  $attachments Attachment lookup keyed by file identifier.
		 * @param string $role        Message role used to determine the text segment mode.
		 * @return array
		 */
		protected function normalise_responses_content_segments( array $segments, array $attachments = array(), $role = '' ) {
			$normalised   = array();
			$role_key     = sanitize_key( $role );
			$output_roles = array( 'assistant', 'tool', 'function' );

			foreach ( $segments as $segment ) {
				if ( $segment instanceof \Traversable ) {
					$segment = iterator_to_array( $segment );
				}

				if ( is_object( $segment ) ) {
					$segment = (array) $segment;
				}

				if ( ! is_array( $segment ) ) {
					$segment = array(
						'type' => 'text',
						'text' => is_scalar( $segment ) ? (string) $segment : '',
					);
				}

				$type = isset( $segment['type'] ) ? sanitize_key( $segment['type'] ) : '';

				if ( isset( $segment['display_name'] ) ) {
					unset( $segment['display_name'] );
				}

				$is_output_role = in_array( $role_key, $output_roles, true );

				if ( '' === $type || 'text' === $type || 'input_text' === $type || 'output_text' === $type ) {
					$segment['type'] = $is_output_role ? 'output_text' : 'input_text';

					if ( isset( $segment['content'] ) && ! isset( $segment['text'] ) ) {
						$segment['text'] = is_scalar( $segment['content'] ) ? (string) $segment['content'] : '';
						unset( $segment['content'] );
					}

					if ( ! isset( $segment['text'] ) ) {
						$segment['text'] = '';
					}

					if ( isset( $segment['mode'] ) ) {
						unset( $segment['mode'] );
					}

					$normalised[] = $segment;
					continue;
				} elseif ( 'input_image' === $type ) {
					$caption_text = $this->extract_responses_image_caption( $segment, $attachments );
					$segment      = $this->populate_responses_image_segment( $segment, $attachments );

					if ( isset( $segment['mode'] ) ) {
						unset( $segment['mode'] );
					}

					if ( '' !== $caption_text ) {
						$normalised[] = array(
							'type' => $is_output_role ? 'output_text' : 'input_text',
							'text' => $caption_text,
						);
					}

					$normalised[] = $segment;
					continue;
				} elseif ( 'input_file' === $type ) {
					$segment = $this->populate_responses_file_segment( $segment, $attachments );

					// Skip segments that have no file_id or file_data — the Responses API requires one
					// of these fields and would reject a bare input_file entry (e.g. a video attached
					// via URL that has not been uploaded to OpenAI).
					if ( ! isset( $segment['file_id'] ) && ! isset( $segment['file_data'] ) ) {
						WP_MCP_AI_Logger::log_error(
							'Skipping input_file segment without file_id or file_data for Responses API.',
							array( 'segment_type' => $type )
						);
						continue;
					}
				}

				if ( isset( $segment['mode'] ) ) {
					unset( $segment['mode'] );
				}

				$normalised[] = $segment;
			}

			return $normalised;
		}

		/**
		 * Extract a caption value for an image segment.
		 *
		 * @param array $segment     Original segment definition.
		 * @param array $attachments Attachment lookup keyed by file identifier.
		 * @return string
		 */
		protected function extract_responses_image_caption( array $segment, array $attachments ) {
			$caption = '';

			if ( isset( $segment['caption'] ) ) {
				$caption = $this->normalise_responses_segment_caption( $segment['caption'] );
			}

			if ( '' !== $caption ) {
				return $caption;
			}

			$file_id = '';

			if ( isset( $segment['file_id'] ) ) {
				$file_id = (string) $segment['file_id'];
			} elseif ( isset( $segment['image']['file_id'] ) ) {
				$file_id = (string) $segment['image']['file_id'];
			} elseif ( isset( $segment['image_file']['file_id'] ) ) {
				$file_id = (string) $segment['image_file']['file_id'];
			}

			if ( '' === $file_id || ! isset( $attachments[ $file_id ] ) ) {
				return '';
			}

			$attachment = $attachments[ $file_id ];

			if ( isset( $attachment['caption'] ) ) {
				$caption = $this->normalise_responses_segment_caption( $attachment['caption'] );
			}

			if ( '' === $caption && isset( $attachment['title'] ) ) {
				$caption = $this->normalise_responses_segment_caption( $attachment['title'] );
			}

			return $caption;
		}

		/**
		 * Build a lookup of attachments keyed by their generated identifier.
		 *
		 * @param array $attachments Attachment payloads.
		 * @return array
		 */
		protected function index_attachments_by_id( array $attachments ) {
			$indexed = array();

			foreach ( $attachments as $attachment ) {
				if ( ! is_array( $attachment ) ) {
					continue;
				}

				$id = '';

				if ( isset( $attachment['id'] ) ) {
					$id = (string) $attachment['id'];
				} elseif ( isset( $attachment['file_id'] ) ) {
					$id = (string) $attachment['file_id'];
				}

				if ( '' === $id ) {
					continue;
				}

				$indexed[ $id ] = $attachment;
			}

			return $indexed;
		}

		/**
		 * Prefer a base64 data URL for an image segment, falling back to the URL.
		 *
		 * The provider receives inline bytes (fetched by the WordPress server)
		 * instead of a remote URL its own servers must download, which fails
		 * for hotlink-protected, staged, or freshly uploaded media.
		 *
		 * @since 1.1.92
		 *
		 * @param array  $segment Image segment (may carry attachment_id / url metadata).
		 * @param string $url     Sanitized fallback URL (may be empty).
		 * @return string Data URL or the original URL.
		 */
		protected function resolve_image_url_with_inline_data( array $segment, $url ) {
			if ( 0 === stripos( $url, 'data:' ) ) {
				return $url;
			}

			if ( ! class_exists( 'WP_MCP_AI_Image_Data_Url' ) && defined( 'WP_MCP_AI_PATH' ) ) {
				require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-image-data-url.php';
			}

			if ( ! class_exists( 'WP_MCP_AI_Image_Data_Url' ) ) {
				return $url;
			}

			$data_url = WP_MCP_AI_Image_Data_Url::from_segment( $segment );

			return '' !== $data_url ? $data_url : $url;
		}

		/**
		 * Hydrate an image segment with inline attachment data when available.
		 *
		 * @param array $segment     Segment definition.
		 * @param array $attachments Attachment lookup keyed by file identifier.
		 * @return array
		 */
		protected function populate_responses_image_segment( array $segment, array $attachments ) {
			$file_id = '';

			if ( isset( $segment['file_id'] ) ) {
				$file_id = (string) $segment['file_id'];
			} elseif ( isset( $segment['image']['file_id'] ) ) {
				$file_id = (string) $segment['image']['file_id'];
			} elseif ( isset( $segment['image_file']['file_id'] ) ) {
				$file_id = (string) $segment['image_file']['file_id'];
			}

			if ( $file_id && isset( $attachments[ $file_id ] ) ) {
				$attachment = $attachments[ $file_id ];

				$openai_file_id = $file_id;

				if ( isset( $attachment['openai_file'] ) ) {
					if ( is_array( $attachment['openai_file'] ) && isset( $attachment['openai_file']['id'] ) ) {
						$openai_file_id = (string) $attachment['openai_file']['id'];
					} elseif ( is_string( $attachment['openai_file'] ) && '' !== $attachment['openai_file'] ) {
						$openai_file_id = (string) $attachment['openai_file'];
					}
				} elseif ( isset( $attachment['file_id'] ) && '' !== $attachment['file_id'] ) {
					$openai_file_id = (string) $attachment['file_id'];
				}

				$segment['file_id'] = $openai_file_id;
				$file_id            = $openai_file_id;

				if ( isset( $segment['image'] ) ) {
					unset( $segment['image'] );
				}

				if ( isset( $segment['image_url'] ) ) {
					unset( $segment['image_url'] );
				}
			} elseif ( isset( $segment['image_url']['url'] ) ) {
				// For Responses API, image_url should be a string URL, not an object.

				// Preserve detail if present in the nested object before extracting URL.

				if ( isset( $segment['image_url']['detail'] ) && ! isset( $segment['detail'] ) ) {
					$segment['detail'] = sanitize_key( $segment['image_url']['detail'] );
				}

				// Prefer inline bytes so OpenAI never has to download our URL.
				$segment['image_url'] = $this->resolve_image_url_with_inline_data( $segment, esc_url_raw( (string) $segment['image_url']['url'] ) );
			} elseif ( isset( $segment['image_url'] ) && is_string( $segment['image_url'] ) ) {
				$segment['image_url'] = $this->resolve_image_url_with_inline_data( $segment, esc_url_raw( $segment['image_url'] ) );
			}

			if ( isset( $segment['image'] ) && is_array( $segment['image'] ) ) {
				if ( isset( $segment['image']['file_id'] ) && '' === $file_id ) {
					$segment['file_id'] = (string) $segment['image']['file_id'];
				}

				unset( $segment['image'] );
			}

			if ( isset( $segment['image_file'] ) && is_array( $segment['image_file'] ) ) {
				if ( isset( $segment['image_file']['file_id'] ) && '' === $file_id ) {
					$segment['file_id'] = (string) $segment['image_file']['file_id'];
				}

				unset( $segment['image_file'] );
			}

			if ( empty( $segment['detail'] ) ) {
				$segment['detail'] = 'auto';
			}

			if ( isset( $segment['caption'] ) ) {
				unset( $segment['caption'] );
			}

			// Remove agentic workflow metadata fields that are not part of the OpenAI Responses API spec.
			// These fields (url, attachment_id, file_name, mime_type, bytes) are added by
			// WP_MCP_AI_Message_Attachments for internal use but should not be sent to the API.
			$metadata_fields = array( 'url', 'attachment_id', 'file_name', 'mime_type', 'bytes' );
			foreach ( $metadata_fields as $field ) {
				if ( isset( $segment[ $field ] ) ) {
					unset( $segment[ $field ] );
				}
			}

			return $segment;
		}

		/**
		 * Normalise a caption payload for safe inclusion alongside Responses segments.
		 *
		 * @param mixed $caption Raw caption payload.
		 * @return string
		 */
		protected function normalise_responses_segment_caption( $caption ) {
			if ( is_string( $caption ) || is_numeric( $caption ) ) {
				$caption_text = (string) $caption;
			} elseif ( is_array( $caption ) || is_object( $caption ) ) {
				$caption_text = $this->normalise_responses_text_value( $caption );
			} else {
				$caption_text = '';
			}

			if ( '' === $caption_text ) {
				return '';
			}

			return trim( wp_strip_all_tags( $caption_text ) );
		}

		/**
		 * Ensure a file segment references an uploaded OpenAI file identifier.
		 *
		 * @param array $segment     Segment definition.
		 * @param array $attachments Attachment lookup keyed by file identifier.
		 * @return array
		 */
		protected function populate_responses_file_segment( array $segment, array $attachments ) {
			$file_id = isset( $segment['file_id'] ) ? (string) $segment['file_id'] : '';

			if ( '' === $file_id && isset( $segment['file']['id'] ) ) {
				$file_id            = (string) $segment['file']['id'];
				$segment['file_id'] = $file_id;
			}

			if ( isset( $segment['file_data'] ) ) {
				unset( $segment['file_data'] );
			}

			if ( '' === $file_id ) {
				// Remove internal metadata fields that are not part of the OpenAI Responses API spec.
				// Fields like url, attachment_id, file_name, mime_type, bytes are used internally but
				// cause "unknown parameter" errors when sent to the API without a matching file_id.
				$metadata_fields = array( 'url', 'attachment_id', 'name', 'file_name', 'mime_type', 'bytes', 'display_name' );
				foreach ( $metadata_fields as $field ) {
					if ( isset( $segment[ $field ] ) ) {
						unset( $segment[ $field ] );
					}
				}
				return $segment;
			}

			if ( isset( $attachments[ $file_id ] ) ) {
				$attachment = $attachments[ $file_id ];

				$openai_file_id = $file_id;

				if ( isset( $attachment['openai_file'] ) ) {
					if ( is_array( $attachment['openai_file'] ) && isset( $attachment['openai_file']['id'] ) ) {
						$openai_file_id = (string) $attachment['openai_file']['id'];
					} elseif ( is_string( $attachment['openai_file'] ) ) {
						$openai_file_id = (string) $attachment['openai_file'];
					}
				} elseif ( isset( $attachment['file_id'] ) ) {
					$openai_file_id = (string) $attachment['file_id'];
				}

				$segment['file_id'] = $openai_file_id;

				if ( empty( $segment['filename'] ) && ! empty( $attachment['filename'] ) ) {
					$segment['filename'] = $attachment['filename'];
				}
			}

			if ( isset( $segment['file'] ) ) {
				unset( $segment['file'] );
			}

			if ( isset( $segment['file_id'] ) && '' !== $segment['file_id'] && isset( $segment['filename'] ) ) {
				unset( $segment['filename'] );
			}

			// Remove agentic workflow metadata fields that are not part of the OpenAI Responses API spec.
			// These fields (url, attachment_id, file_name, name, mime_type, bytes, display_name) are added by
			// WP_MCP_AI_Message_Attachments for internal use but should not be sent to the API.
			// PDFs (and other files) rely on this cleanup to avoid "unknown parameter" errors.
			$metadata_fields = array( 'url', 'attachment_id', 'file_name', 'name', 'mime_type', 'bytes', 'display_name' );
			foreach ( $metadata_fields as $field ) {
				if ( isset( $segment[ $field ] ) ) {
					unset( $segment[ $field ] );
				}
			}

			return $segment;
		}

		/**
		 * Convert a Responses API result into a shape that matches chat completions.
		 *
		 * @param array $response Raw Responses API payload.
		 * @return array
		 */
		protected function convert_responses_result_to_chat_completion( array $response ) {
			if ( isset( $response['response'] ) && is_array( $response['response'] ) ) {
				$nested_response = $this->convert_responses_result_to_chat_completion( $response['response'] );

				$response['response'] = $nested_response;

				if ( ! isset( $response['choices'] ) && isset( $nested_response['choices'] ) ) {
					$response['choices'] = $nested_response['choices'];
				}
			}

			if ( isset( $response['choices'] ) && is_array( $response['choices'] ) ) {
				$normalised = array();

				foreach ( $response['choices'] as $index => $choice ) {
					if ( isset( $choice['message'] ) && is_array( $choice['message'] ) ) {
						if ( isset( $choice['message']['content'] ) && is_array( $choice['message']['content'] ) ) {
							$content_text = $this->extract_text_from_response_content( $choice['message']['content'] );

							if ( '' !== $content_text ) {
								$choice['message']['content'] = $content_text;
							} else {
								$choice['message']['content'] = array_values( $choice['message']['content'] );
							}
						}

						if ( ! isset( $choice['index'] ) ) {
							$choice['index'] = $index;
						}

						$normalised[] = $choice;
						continue;
					}

					$content = isset( $choice['content'] ) ? $choice['content'] : array();
					$role    = isset( $choice['role'] ) ? sanitize_key( $choice['role'] ) : 'assistant';

					$normalised_choice            = $choice;
					$content_text                 = $this->extract_text_from_response_content( $content );
					$content_fallback             = is_array( $content ) ? array_values( $content ) : $content;
					$normalised_choice['message'] = array(
						'role'    => $role,
						'content' => '' !== $content_text ? $content_text : $content_fallback,
					);

					if ( isset( $normalised_choice['role'] ) ) {
						unset( $normalised_choice['role'] );
					}

					if ( isset( $normalised_choice['content'] ) ) {
						unset( $normalised_choice['content'] );
					}

					if ( ! isset( $normalised_choice['index'] ) ) {
						$normalised_choice['index'] = $index;
					}

					$normalised[] = $normalised_choice;
				}

				$response['choices'] = $normalised;

				return $response;
			}

			$choices = array();

			if ( isset( $response['output'] ) && is_array( $response['output'] ) ) {
				foreach ( $response['output'] as $index => $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}

					$content_payload = array();

					if ( isset( $item['content'] ) ) {
						$content_payload = $item['content'];
					} elseif ( isset( $item['text'] ) ) {
						$content_payload = $item['text'];
					}

					$content_text     = $this->extract_text_from_response_content( $content_payload );
					$content_fallback = is_array( $content_payload ) ? array_values( $content_payload ) : $content_payload;

					$choices[] = array(
						'index'         => $index,
						'message'       => array(
							'role'    => isset( $item['role'] ) ? sanitize_key( $item['role'] ) : 'assistant',
							'content' => '' !== $content_text ? $content_text : $content_fallback,
						),
						'finish_reason' => isset( $item['finish_reason'] ) ? $item['finish_reason'] : 'stop',
					);
				}
			}

			if ( empty( $choices ) && isset( $response['output_text'] ) ) {
				$output_text = $response['output_text'];

				if ( is_array( $output_text ) ) {
					$output_text = array_filter(
						array_map(
							static function ( $item ) {
								if ( is_string( $item ) || is_numeric( $item ) ) {
									return (string) $item;
								}

								return '';
							},
							$output_text
						),
						static function ( $part ) {
							return '' !== trim( $part );
						}
					);

					$output_text = implode( "\n\n", $output_text );
				}

				$output_text = is_string( $output_text ) || is_numeric( $output_text ) ? (string) $output_text : '';

				if ( '' !== $output_text ) {
					$choices[] = array(
						'index'         => 0,
						'message'       => array(
							'role'    => 'assistant',
							'content' => $output_text,
						),
						'finish_reason' => 'stop',
					);
				}
			}

			if ( empty( $choices ) ) {
				return $response;
			}

			$response['choices'] = $choices;

			return $response;
		}

		/**
		 * Extract a plain text representation from a Responses API content payload.
		 *
		 * @param mixed $content Content payload from the Responses API.
		 * @return string
		 */
		protected function extract_text_from_response_content( $content ) {
			if ( is_string( $content ) ) {
				return $content;
			}

			if ( ! is_array( $content ) ) {
				return '';
			}

			$text_segments = array();

			foreach ( $content as $segment ) {
				if ( is_string( $segment ) ) {
					$text_segments[] = $segment;
					continue;
				}

				if ( ! is_array( $segment ) ) {
					continue;
				}

				$type = isset( $segment['type'] ) ? sanitize_key( $segment['type'] ) : '';

				if ( isset( $segment['text'] ) && in_array( $type, array( 'output_text', 'text', 'input_text' ), true ) ) {
					$text_segments[] = $this->normalise_responses_text_value( $segment['text'] );
					continue;
				}

				if ( isset( $segment['content'] ) && is_string( $segment['content'] ) ) {
					$text_segments[] = $segment['content'];
				}
			}

			$text_segments = array_filter(
				$text_segments,
				static function ( $part ) {
					return '' !== trim( $part );
				}
			);

			return implode( "\n\n", $text_segments );
		}

		/**
		 * Normalise a Responses API text value into a scalar string.
		 *
		 * @param mixed $value Raw text payload from the Responses API.
		 * @return string
		 */
		protected function normalise_responses_text_value( $value ) {
			if ( is_string( $value ) || is_numeric( $value ) ) {
				return (string) $value;
			}

			if ( is_array( $value ) ) {
				if ( isset( $value['value'] ) && is_string( $value['value'] ) ) {
					return $value['value'];
				}

				if ( isset( $value['text'] ) && is_string( $value['text'] ) ) {
					return $value['text'];
				}

				$scalars = array();

				foreach ( $value as $key => $item ) {
					if ( is_string( $key ) && in_array( $key, array( 'type', 'annotations', 'mode', 'status', 'finish_reason', 'id' ), true ) ) {
						continue;
					}

					$normalised_item = $this->normalise_responses_text_value( $item );

					if ( '' !== $normalised_item ) {
						$scalars[] = $normalised_item;
					}
				}

				if ( ! empty( $scalars ) ) {
					return implode( "\n\n", $scalars );
				}
			}

			return '';
		}

		/**
		 * Check if all attachments in the provided array are images.
		 *
		 * @param array $attachments Array of attachment payloads.
		 * @return bool True if all attachments are images, false otherwise.
		 */
		protected function are_all_attachments_images( array $attachments ) {
			if ( empty( $attachments ) ) {
				return false;
			}

			foreach ( $attachments as $attachment ) {
				if ( ! is_array( $attachment ) ) {
					continue;
				}

				$mime_type = '';

				// Check for mime_type in the attachment metadata.

				if ( isset( $attachment['mime_type'] ) && '' !== $attachment['mime_type'] ) {
					$mime_type = $attachment['mime_type'];
				} elseif ( isset( $attachment['metadata']['mime_type'] ) && '' !== $attachment['metadata']['mime_type'] ) {
					$mime_type = $attachment['metadata']['mime_type'];
				} elseif ( isset( $attachment['attachment_id'] ) ) {
					// Try to get mime type from WordPress attachment.

					$mime_type = get_post_mime_type( absint( $attachment['attachment_id'] ) );
				} elseif ( isset( $attachment['id'] ) && is_numeric( $attachment['id'] ) ) {
					// Try to get mime type from WordPress attachment using id field.

					$mime_type = get_post_mime_type( absint( $attachment['id'] ) );
				}

				if ( '' === $mime_type ) {
					// If we can't determine mime type, assume it's not an image (safer default).

					return false;
				}

				if ( ! WP_MCP_AI_Message_Attachments::is_image_mime_type( $mime_type ) ) {
					return false;
				}
			}

			return true;
		}

		/**
		 * Convert image file segments to image_url format for Chat Completions API.
		 *
		 * This allows images to work with tool calling by using the Chat Completions API
		 * with image_url content type instead of the Responses API.
		 *
		 * @param array $messages          Array of chat messages.
		 * @param array $attachment_lookup Indexed attachments by file_id.
		 * @return array Modified messages with image_url format for images.
		 */
		protected function convert_image_files_to_image_url( array $messages, array $attachment_lookup ) {
			$converted = array();

			foreach ( $messages as $message ) {
				if ( ! isset( $message['content'] ) || ! is_array( $message['content'] ) ) {
					$converted[] = $message;
					continue;
				}

				$converted_segments = array();

				foreach ( $message['content'] as $segment ) {
					if ( ! is_array( $segment ) ) {
						$converted_segments[] = $segment;
						continue;
					}

					$type = isset( $segment['type'] ) ? sanitize_key( $segment['type'] ) : '';

					// Convert input_image segments to image_url format for Chat Completions API.

					if ( 'input_image' === $type ) {
						// Check if the segment already has an image_url (from external URLs).

						if ( isset( $segment['image_url'] ) ) {
							// Extract URL from image_url structure.

							$image_url = '';
							if ( is_array( $segment['image_url'] ) && isset( $segment['image_url']['url'] ) ) {
								$image_url = esc_url_raw( (string) $segment['image_url']['url'] );
							} elseif ( is_string( $segment['image_url'] ) ) {
								$image_url = esc_url_raw( $segment['image_url'] );
							}

							if ( '' !== $image_url ) {
								// Prefer inline bytes so the provider never has to download our URL.
								$image_url = $this->resolve_image_url_with_inline_data( $segment, $image_url );

								// Convert to image_url type with proper structure.

								$converted_segment = array(
									'type'      => 'image_url',
									'image_url' => array( 'url' => $image_url ),
								);

								// Preserve detail level if present.

								if ( isset( $segment['detail'] ) && '' !== $segment['detail'] ) {
									$converted_segment['image_url']['detail'] = sanitize_key( $segment['detail'] );
								} elseif ( is_array( $segment['image_url'] ) && isset( $segment['image_url']['detail'] ) ) {
									$converted_segment['image_url']['detail'] = sanitize_key( $segment['image_url']['detail'] );
								}

								// Note: OpenAI's Chat Completions API only accepts 'type' and 'image_url' fields
								// in image_url content parts. Additional metadata fields (attachment_id, url,
								// file_name, mime_type, bytes) cause "Unexpected keys in a message content image dict" errors.
								// Tools can receive these fields directly as tool arguments instead.

								$converted_segments[] = $converted_segment;
								continue;
							}
						}

						// Handle input_image segments with file_id.

						if ( ! isset( $segment['file_id'] ) ) {
							// input_image without file_id or image_url cannot be converted - skip it.

							WP_MCP_AI_Logger::log_error(
								'Skipping input_image segment without file_id or image_url for Chat Completions API.',
								array(
									'segment' => $segment,
								)
							);
							continue;
						}

						$file_id = (string) $segment['file_id'];

						// Try to get the attachment data.

						$attachment_id = 0;
						if ( isset( $attachment_lookup[ $file_id ] ) && isset( $attachment_lookup[ $file_id ]['attachment_id'] ) ) {
							$attachment_id = absint( $attachment_lookup[ $file_id ]['attachment_id'] );
						}

						// If we can get a URL for the image, use image_url format.

						if ( $attachment_id > 0 ) {
							// Expose the attachment on the segment so the inline-data
							// helper can read the file straight off disk. Inlining
							// also works for non-public attachments (the user
							// attached the image to this conversation), so try the
							// data URL before falling back to the public URL.
							$segment['attachment_id'] = $attachment_id;
							$image_url                = $this->resolve_image_url_with_inline_data( $segment, '' );

							if ( '' === $image_url ) {
								// Verify attachment exists and get its post status.

								$attachment_post = get_post( $attachment_id );
								$can_use_url     = false;

								if ( $attachment_post && 'attachment' === $attachment_post->post_type ) {
									$public_statuses = get_post_stati( array( 'public' => true ) );
									if ( ! is_array( $public_statuses ) ) {
										$public_statuses = array( 'publish' );
									}

									// Check if attachment or its parent is publicly accessible.

									if ( in_array( $attachment_post->post_status, $public_statuses, true ) || 'inherit' === $attachment_post->post_status ) {
										$can_use_url = true;
									}
								}

								if ( $can_use_url ) {
									$image_url = esc_url_raw( (string) wp_get_attachment_url( $attachment_id ) );
								}
							}

							if ( '' !== $image_url ) {
								$converted_segment = array(
									'type'      => 'image_url',
									'image_url' => array( 'url' => $image_url ),
								);

								// Preserve detail level if present.

								if ( isset( $segment['detail'] ) && '' !== $segment['detail'] ) {
									$converted_segment['image_url']['detail'] = sanitize_key( $segment['detail'] );
								}

								// Note: OpenAI's Chat Completions API only accepts 'type' and 'image_url' fields
								// in image_url content parts. Additional metadata fields (attachment_id, url,
								// file_name, mime_type, bytes) cause "Unexpected keys in a message content image dict" errors.
								// Tools can receive these fields directly as tool arguments instead.

								$converted_segments[] = $converted_segment;
								continue;
							}
						}

						// If we reach here, the input_image could not be converted to image_url.
						// Skip it since Chat Completions API doesn't support input_image type.
						WP_MCP_AI_Logger::log_error(
							'Skipping input_image segment that could not be converted to image_url for Chat Completions API.',
							array(
								'file_id'       => $file_id,
								'attachment_id' => $attachment_id,
							)
						);
						continue;
					}

					// Convert input_file segments to the Chat Completions 'file' content type.
					// The Chat Completions API does not support the 'input_file' type natively, so we convert
					// it to {"type":"file","file":{"file_id":"file-xxx"}} when an OpenAI file_id is available.
					// This ensures file context is passed to the model even when Responses API cannot be used
					// (e.g., because the conversation history contains tool_calls/tool messages).

					if ( 'input_file' === $type ) {
						$file_id = isset( $segment['file_id'] ) ? (string) $segment['file_id'] : '';

						// Resolve the OpenAI file_id from the attachment lookup when available.

						if ( '' !== $file_id && isset( $attachment_lookup[ $file_id ] ) ) {
							$lookup_entry = $attachment_lookup[ $file_id ];

							if ( isset( $lookup_entry['file_id'] ) && '' !== (string) $lookup_entry['file_id'] ) {
								$file_id = (string) $lookup_entry['file_id'];
							}
						}

						// If we have a genuine OpenAI file ID, emit the 'file' content type.
						// OpenAI file IDs always start with 'file-'.

						if ( '' !== $file_id && 0 === strpos( $file_id, 'file-' ) ) {
							$converted_segments[] = array(
								'type' => 'file',
								'file' => array( 'file_id' => $file_id ),
							);
							continue;
						}

						// No usable file_id — include a plain-text reference so the model at least knows
						// a file was part of the prompt (graceful fallback for local-only or non-OpenAI IDs).

						$fallback_name = '';
						if ( isset( $segment['file_name'] ) && '' !== (string) $segment['file_name'] ) {
							$fallback_name = sanitize_text_field( (string) $segment['file_name'] );
						} elseif ( isset( $segment['display_name'] ) && '' !== (string) $segment['display_name'] ) {
							$fallback_name = sanitize_text_field( (string) $segment['display_name'] );
						}

						if ( '' !== $fallback_name ) {
							$converted_segments[] = array(
								'type' => 'text',
								'text' => sprintf(
									/* translators: %s: filename of the attached document */
									__( '[Attached file: %s]', 'mcp-ai-wpoos' ),
									$fallback_name
								),
							);
						} else {
							WP_MCP_AI_Logger::log_error(
								'Skipping input_file segment without a usable OpenAI file_id for Chat Completions API.',
								array(
									'file_id' => isset( $segment['file_id'] ) ? $segment['file_id'] : '',
								)
							);
						}

						continue;
					}

					// Keep all other segments as-is.

					$converted_segments[] = $segment;
				}

				// Handle messages that have no content after filtering.

				if ( empty( $converted_segments ) ) {
					// Add a fallback text segment to preserve the message in chat UI.

					// This prevents empty content errors and maintains conversation continuity.

					$converted_segments[] = array(
						'type' => 'text',
						'text' => '[Image could not be loaded]',
					);
					WP_MCP_AI_Logger::log_error(
						'Replaced empty message content with fallback text after input_image conversion for Chat Completions API.',
						array(
							'role' => isset( $message['role'] ) ? $message['role'] : 'unknown',
						)
					);
				}

				$message['content'] = $converted_segments;
				$converted[]        = $message;
			}

			return $converted;
		}

		/**
		 * Count tokens for a given message payload using OpenAI's API or estimation.
		 *
		 * This provides pre-flight token counting to validate requests before sending.
		 *
		 * @param array $messages Message payload to count tokens for.
		 * @param array $options  Additional options (model).
		 * @return int|WP_Error Token count or WP_Error on failure.
		 */
		public function count_tokens( array $messages, array $options = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $options is reserved for future model-specific token counting.
			// For OpenAI, we don't have a direct token counting API endpoint.
			// We use estimation based on character count (~4 characters per token for English text).

			$total_chars = 0;

			foreach ( $messages as $message ) {
				if ( ! is_array( $message ) ) {
					continue;
				}

				// Count role.

				if ( isset( $message['role'] ) ) {
					$total_chars += strlen( (string) $message['role'] );
				}

				// Count content.

				if ( isset( $message['content'] ) ) {
					if ( is_string( $message['content'] ) ) {
						$total_chars += strlen( $message['content'] );
					} elseif ( is_array( $message['content'] ) ) {
						foreach ( $message['content'] as $segment ) {
							if ( is_string( $segment ) ) {
								$total_chars += strlen( $segment );
							} elseif ( is_array( $segment ) && isset( $segment['text'] ) ) {
								$total_chars += strlen( (string) $segment['text'] );
							}
						}
					}
				}

				// Count tool calls.

				if ( isset( $message['tool_calls'] ) && is_array( $message['tool_calls'] ) ) {
					$encoded = wp_json_encode( $message['tool_calls'] );
					if ( false !== $encoded ) {
						$total_chars += strlen( $encoded );
					}
				}

				// Count tool responses.

				if ( isset( $message['tool_call_id'] ) ) {
					$total_chars += strlen( (string) $message['tool_call_id'] );
				}
				if ( isset( $message['name'] ) ) {
					$total_chars += strlen( (string) $message['name'] );
				}
			}

			// Apply the ~4 characters per token heuristic.

			$estimated_tokens = (int) ceil( $total_chars / self::CHAT_APPROX_CHARS_PER_TOKEN );

			WP_MCP_AI_Logger::log_event(
				'openai_token_count_estimated',
				'Estimated token count for OpenAI request.',
				array(
					'total_chars'      => $total_chars,
					'estimated_tokens' => $estimated_tokens,
					'message_count'    => count( $messages ),
				)
			);

			return $estimated_tokens;
		}

		/**
		 * Create a new vector store.
		 *
		 * @param string $name Vector store name.
		 * @param array  $options Optional parameters (file_ids, expires_after, metadata).
		 * @return array|WP_Error Vector store data or error.
		 */
		public function create_vector_store( $name, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$name = sanitize_text_field( $name );
			if ( empty( $name ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_name',
					__( 'A name is required to create a vector store.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$payload = array(
				'name' => $name,
			);

			if ( ! empty( $options['file_ids'] ) && is_array( $options['file_ids'] ) ) {
				$payload['file_ids'] = array_map( 'sanitize_text_field', $options['file_ids'] );
			}

			if ( ! empty( $options['expires_after'] ) && is_array( $options['expires_after'] ) ) {
				$payload['expires_after'] = $options['expires_after'];
			}

			if ( ! empty( $options['metadata'] ) && is_array( $options['metadata'] ) ) {
				$payload['metadata'] = $options['metadata'];
			}

			$encoded_payload = wp_json_encode( $payload );
			if ( false === $encoded_payload ) {
				return new WP_Error( 'wp_mcp_ai_encoding_error', __( 'Failed to encode the request payload.', 'mcp-ai-wpoos' ) );
			}

			$request_headers = $this->build_request_headers( $api_key );

			$request_args = array(
				'headers' => $request_headers,
				'timeout' => $timeout,
				'body'    => $encoded_payload,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_vector_store_create',
				'Creating vector store.',
				array( 'name' => $name )
			);

			$response = wp_remote_post( $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT ), $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_event( 'openai_vector_store_create_error', 'Vector store creation failed.', array( 'error' => $response->get_error_message() ) );
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI vector store creation failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				WP_MCP_AI_Logger::log_event(
					'openai_vector_store_create_error',
					'Vector store creation failed with HTTP code ' . $http_code,
					array( 'response' => $decoded )
				);

				return new WP_Error( 'wp_mcp_ai_openai_vector_store_error', $error_message, array( 'status' => $http_code ) );
			}

			WP_MCP_AI_Logger::log_event( 'openai_vector_store_create_success', 'Vector store created successfully.' );

			return $decoded;
		}

		/**
		 * List vector stores.
		 *
		 * @param array $options Optional parameters (limit, order, after, before).
		 * @return array|WP_Error Vector stores list or error.
		 */
		public function list_vector_stores( array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$query_params = array();

			if ( isset( $options['limit'] ) ) {
				$query_params['limit'] = absint( $options['limit'] );
			}

			if ( isset( $options['order'] ) ) {
				$query_params['order'] = sanitize_key( $options['order'] );
			}

			if ( isset( $options['after'] ) ) {
				$query_params['after'] = sanitize_text_field( $options['after'] );
			}

			if ( isset( $options['before'] ) ) {
				$query_params['before'] = sanitize_text_field( $options['before'] );
			}

			$endpoint = $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT );
			if ( ! empty( $query_params ) ) {
				$endpoint .= '?' . http_build_query( $query_params );
			}

			$request_headers = $this->build_request_headers( $api_key );

			$request_args = array(
				'headers' => $request_headers,
				'timeout' => $timeout,
			);

			$response = wp_remote_get( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI list vector stores request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				return new WP_Error( 'wp_mcp_ai_openai_vector_store_error', $error_message, array( 'status' => $http_code ) );
			}

			return $decoded;
		}

		/**
		 * Retrieve a vector store.
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @return array|WP_Error Vector store data or error.
		 */
		public function retrieve_vector_store( $vector_store_id ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$vector_store_id = sanitize_text_field( $vector_store_id );
			if ( empty( $vector_store_id ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_id',
					__( 'A vector store ID is required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT . '/' . $vector_store_id );

			$request_headers = $this->build_request_headers( $api_key );

			$request_args = array(
				'headers' => $request_headers,
				'timeout' => $timeout,
			);

			$response = wp_remote_get( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI retrieve vector store request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				return new WP_Error( 'wp_mcp_ai_openai_vector_store_error', $error_message, array( 'status' => $http_code ) );
			}

			return $decoded;
		}

		/**
		 * Delete a vector store.
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @return array|WP_Error Deletion confirmation or error.
		 */
		public function delete_vector_store( $vector_store_id ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$vector_store_id = sanitize_text_field( $vector_store_id );
			if ( empty( $vector_store_id ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_id',
					__( 'A vector store ID is required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT . '/' . $vector_store_id );

			$request_headers = $this->build_request_headers( $api_key );

			$request_args = array(
				'headers' => $request_headers,
				'timeout' => $timeout,
				'method'  => 'DELETE',
			);

			$response = wp_remote_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI delete vector store request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				return new WP_Error( 'wp_mcp_ai_openai_vector_store_error', $error_message, array( 'status' => $http_code ) );
			}

			return $decoded;
		}

		/**
		 * Add files to a vector store.
		 *
		 * Uses the Responses API file_batches endpoint (one call for all file IDs,
		 * no beta header). Falls back to headerless single-file adds when the
		 * batch endpoint is unavailable (404).
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @param array  $file_ids Array of file IDs to add.
		 * @param array  $options Optional parameters:
		 *                        - poll: Whether to wait for the batch to finish. Default true.
		 *                        - poll_max_seconds: Max seconds to poll. Default 10 (1-60).
		 *                        - chunking_strategy: Chunking strategy applied to the batch.
		 *                        - attributes: File attributes applied to the batch.
		 *                        - timeout: Request timeout in seconds.
		 * @return array|WP_Error Normalized result: batch_id, status, file_counts, results.
		 */
		public function add_vector_store_files( $vector_store_id, array $file_ids, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$vector_store_id = sanitize_text_field( $vector_store_id );
			if ( empty( $vector_store_id ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_id',
					__( 'A vector store ID is required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$file_ids = array_map( 'sanitize_text_field', $file_ids );
			$file_ids = array_values( array_filter( $file_ids ) );

			if ( empty( $file_ids ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_file_ids',
					__( 'File IDs are required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$batch = $this->create_vector_store_file_batch( $vector_store_id, $file_ids, $options );

			if ( is_wp_error( $batch ) ) {
				$error_data = $batch->get_error_data();
				$http_code  = is_array( $error_data ) && isset( $error_data['status'] ) ? (int) $error_data['status'] : 0;

				// Only fall back when the batch endpoint itself is missing; real
				// API errors (invalid files, auth, rate limits) must surface.
				if ( 404 === $http_code ) {
					return $this->add_vector_store_files_individually( $vector_store_id, $file_ids, $timeout );
				}

				return $batch;
			}

			$batch_id = isset( $batch['id'] ) ? sanitize_text_field( $batch['id'] ) : '';

			// Optionally wait for the batch to reach a terminal state.
			$should_poll = ! array_key_exists( 'poll', $options ) || (bool) $options['poll'];
			if ( $should_poll && '' !== $batch_id && isset( $batch['status'] ) ) {
				$batch = $this->poll_vector_store_file_batch( $vector_store_id, $batch_id, $batch, $options );
			}

			$status = isset( $batch['status'] ) ? sanitize_key( $batch['status'] ) : 'in_progress';

			// Map batch status onto per-file results for the tool contract.
			$results  = array();
			$statuses = array();

			if ( in_array( $status, array( 'completed', 'failed', 'cancelled' ), true ) && '' !== $batch_id ) {
				$per_file = $this->list_vector_store_file_batch_files( $vector_store_id, $batch_id, array( 'limit' => 100 ) );

				if ( ! is_wp_error( $per_file ) && isset( $per_file['data'] ) && is_array( $per_file['data'] ) ) {
					foreach ( $per_file['data'] as $item ) {
						if ( isset( $item['id'], $item['status'] ) ) {
							$statuses[ sanitize_text_field( $item['id'] ) ] = sanitize_key( $item['status'] );
						}
					}
				}
			}

			foreach ( $file_ids as $file_id ) {
				if ( isset( $statuses[ $file_id ] ) ) {
					$file_status = $statuses[ $file_id ];
				} elseif ( in_array( $status, array( 'completed', 'failed', 'cancelled' ), true ) ) {
					$file_status = 'completed' === $status ? 'completed' : 'failed';
				} else {
					$file_status = 'in_progress';
				}

				$results[] = array(
					'file_id' => $file_id,
					'status'  => $file_status,
				);
			}

			return array(
				'batch_id'    => $batch_id,
				'id'          => $batch_id,
				'object'      => isset( $batch['object'] ) ? sanitize_text_field( $batch['object'] ) : 'vector_store.files_batch',
				'status'      => $status,
				'file_counts' => isset( $batch['file_counts'] ) ? $batch['file_counts'] : array(),
				'results'     => $results,
			);
		}

		/**
		 * Create a vector store file batch (Responses API file ingestion).
		 *
		 * One call attaches up to 2000 files to a vector store. No beta header
		 * is required — this is the Responses API surface, not the deprecated
		 * Assistants API.
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @param array  $file_ids Array of file IDs (max 2000).
		 * @param array  $options Optional parameters (chunking_strategy, attributes, timeout).
		 * @return array|WP_Error Decoded batch object or error.
		 */
		public function create_vector_store_file_batch( $vector_store_id, array $file_ids, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$vector_store_id = sanitize_text_field( $vector_store_id );
			if ( empty( $vector_store_id ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_id',
					__( 'A vector store ID is required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$file_ids = array_map( 'sanitize_text_field', $file_ids );
			$file_ids = array_values( array_filter( $file_ids ) );

			if ( empty( $file_ids ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_file_ids',
					__( 'File IDs are required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			if ( count( $file_ids ) > 2000 ) {
				return new WP_Error(
					'wp_mcp_ai_too_many_file_ids',
					__( 'A file batch accepts at most 2000 files.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$payload = array( 'file_ids' => $file_ids );

			if ( ! empty( $options['chunking_strategy'] ) && is_array( $options['chunking_strategy'] ) ) {
				$payload['chunking_strategy'] = $options['chunking_strategy'];
			}

			if ( ! empty( $options['attributes'] ) && is_array( $options['attributes'] ) ) {
				$payload['attributes'] = $options['attributes'];
			}

			$encoded_payload = wp_json_encode( $payload );
			if ( false === $encoded_payload ) {
				return new WP_Error( 'wp_mcp_ai_encoding_error', __( 'Failed to encode the request payload.', 'mcp-ai-wpoos' ) );
			}

			$endpoint = $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT . '/' . $vector_store_id . '/file_batches' );

			$request_args = array(
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
				'body'    => $encoded_payload,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_vector_store_file_batch_create',
				'Creating vector store file batch.',
				array(
					'vector_store_id' => $vector_store_id,
					'file_count'      => count( $file_ids ),
				)
			);

			$response = wp_remote_post( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_event( 'openai_vector_store_file_batch_create_error', 'Vector store file batch creation failed.', array( 'error' => $response->get_error_message() ) );
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI vector store file batch creation failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				return new WP_Error( 'wp_mcp_ai_openai_vector_store_error', $error_message, array( 'status' => $http_code ) );
			}

			return $decoded;
		}

		/**
		 * Retrieve a vector store file batch.
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @param string $batch_id File batch ID.
		 * @return array|WP_Error Decoded batch object or error.
		 */
		public function retrieve_vector_store_file_batch( $vector_store_id, $batch_id ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$vector_store_id = sanitize_text_field( $vector_store_id );
			$batch_id        = sanitize_text_field( $batch_id );

			if ( empty( $vector_store_id ) || empty( $batch_id ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_id',
					__( 'Vector store ID and batch ID are required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT . '/' . $vector_store_id . '/file_batches/' . $batch_id );

			$request_args = array(
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			$response = wp_remote_get( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI retrieve vector store file batch request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				return new WP_Error( 'wp_mcp_ai_openai_vector_store_error', $error_message, array( 'status' => $http_code ) );
			}

			return $decoded;
		}

		/**
		 * List files belonging to a vector store file batch.
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @param string $batch_id File batch ID.
		 * @param array  $options Optional parameters (limit, order, after, before).
		 * @return array|WP_Error Files list or error.
		 */
		public function list_vector_store_file_batch_files( $vector_store_id, $batch_id, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$vector_store_id = sanitize_text_field( $vector_store_id );
			$batch_id        = sanitize_text_field( $batch_id );

			if ( empty( $vector_store_id ) || empty( $batch_id ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_id',
					__( 'Vector store ID and batch ID are required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$query_params = array();

			if ( isset( $options['limit'] ) ) {
				$query_params['limit'] = absint( $options['limit'] );
			}

			if ( isset( $options['order'] ) ) {
				$query_params['order'] = sanitize_key( $options['order'] );
			}

			if ( isset( $options['after'] ) ) {
				$query_params['after'] = sanitize_text_field( $options['after'] );
			}

			if ( isset( $options['before'] ) ) {
				$query_params['before'] = sanitize_text_field( $options['before'] );
			}

			$endpoint = $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT . '/' . $vector_store_id . '/file_batches/' . $batch_id . '/files' );
			if ( ! empty( $query_params ) ) {
				$endpoint .= '?' . http_build_query( $query_params );
			}

			$request_args = array(
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			$response = wp_remote_get( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI list vector store file batch files request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				return new WP_Error( 'wp_mcp_ai_openai_vector_store_error', $error_message, array( 'status' => $http_code ) );
			}

			return $decoded;
		}

		/**
		 * Poll a vector store file batch until it reaches a terminal state or
		 * the configured time cap expires.
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @param string $batch_id File batch ID.
		 * @param array  $batch Decoded batch object from the creation call.
		 * @param array  $options Optional parameters (poll_max_seconds).
		 * @return array Decoded batch object (possibly still in_progress at the cap).
		 */
		private function poll_vector_store_file_batch( $vector_store_id, $batch_id, array $batch, array $options ) {
			$poll_max_seconds = isset( $options['poll_max_seconds'] ) ? max( 1, min( 60, absint( $options['poll_max_seconds'] ) ) ) : 10;

			/**
			 * Filter the max number of seconds to wait for a vector store file
			 * batch to reach a terminal state.
			 *
			 * @param int $poll_max_seconds Poll cap in seconds (1-60).
			 */
			$poll_max_seconds = apply_filters( 'wp_mcp_ai_vector_store_batch_poll_max_seconds', $poll_max_seconds );

			$status = isset( $batch['status'] ) ? $batch['status'] : 'in_progress';
			$start  = microtime( true );

			while ( 'in_progress' === $status && ( microtime( true ) - $start ) < $poll_max_seconds ) {
				usleep( 500000 );

				$fetched = $this->retrieve_vector_store_file_batch( $vector_store_id, $batch_id );

				if ( ! is_wp_error( $fetched ) && is_array( $fetched ) ) {
					$batch  = $fetched;
					$status = isset( $fetched['status'] ) ? $fetched['status'] : $status;
				}
			}

			return $batch;
		}

		/**
		 * Headerless single-file adds — fallback for gateways without file_batches.
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @param array  $file_ids Array of file IDs to add.
		 * @param int    $timeout Request timeout in seconds.
		 * @return array Normalized result: status, results, errors.
		 */
		private function add_vector_store_files_individually( $vector_store_id, array $file_ids, $timeout ) {
			$api_key = $this->get_api_key();
			$results = array();
			$errors  = array();

			foreach ( $file_ids as $file_id ) {
				$endpoint = $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT . '/' . $vector_store_id . '/files' );

				$payload         = array( 'file_id' => $file_id );
				$encoded_payload = wp_json_encode( $payload );
				if ( false === $encoded_payload ) {
					$errors[] = array(
						'file_id' => $file_id,
						'error'   => __( 'Failed to encode the request payload.', 'mcp-ai-wpoos' ),
					);
					continue;
				}

				$request_args = array(
					'headers' => $this->build_request_headers( $api_key ),
					'timeout' => $timeout,
					'body'    => $encoded_payload,
				);

				$response = wp_remote_post( $endpoint, $request_args );

				if ( is_wp_error( $response ) ) {
					$errors[] = array(
						'file_id' => $file_id,
						'error'   => $response->get_error_message(),
					);
					continue;
				}

				$http_code = wp_remote_retrieve_response_code( $response );
				$decoded   = json_decode( wp_remote_retrieve_body( $response ), true );

				if ( 200 !== $http_code ) {
					$error_message = __( 'OpenAI add vector store files request failed.', 'mcp-ai-wpoos' );
					if ( isset( $decoded['error']['message'] ) ) {
						$error_message = sanitize_text_field( $decoded['error']['message'] );
					}
					$errors[] = array(
						'file_id' => $file_id,
						'error'   => $error_message,
					);
					continue;
				}

				$results[] = array(
					'file_id' => $file_id,
					'status'  => isset( $decoded['status'] ) ? sanitize_key( $decoded['status'] ) : 'added',
				);
			}

			return array(
				'status'  => empty( $errors ) ? 'completed' : 'failed',
				'results' => $results,
				'errors'  => $errors,
			);
		}

		/**
		 * List files in a vector store.
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @param array  $options Optional parameters (limit, order, after, before, filter).
		 * @return array|WP_Error Files list or error.
		 */
		public function list_vector_store_files( $vector_store_id, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$vector_store_id = sanitize_text_field( $vector_store_id );
			if ( empty( $vector_store_id ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_id',
					__( 'A vector store ID is required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$query_params = array();

			if ( isset( $options['limit'] ) ) {
				$query_params['limit'] = absint( $options['limit'] );
			}

			if ( isset( $options['order'] ) ) {
				$query_params['order'] = sanitize_key( $options['order'] );
			}

			if ( isset( $options['after'] ) ) {
				$query_params['after'] = sanitize_text_field( $options['after'] );
			}

			if ( isset( $options['before'] ) ) {
				$query_params['before'] = sanitize_text_field( $options['before'] );
			}

			// Optional status filter (Responses API): in_progress, completed, failed, cancelled.
			if ( isset( $options['filter'] ) && in_array( $options['filter'], array( 'in_progress', 'completed', 'failed', 'cancelled' ), true ) ) {
				$query_params['filter'] = sanitize_key( $options['filter'] );
			}

			$endpoint = $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT . '/' . $vector_store_id . '/files' );
			if ( ! empty( $query_params ) ) {
				$endpoint .= '?' . http_build_query( $query_params );
			}

			$request_headers = $this->build_request_headers( $api_key );

			$request_args = array(
				'headers' => $request_headers,
				'timeout' => $timeout,
			);

			$response = wp_remote_get( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI list vector store files request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				return new WP_Error( 'wp_mcp_ai_openai_vector_store_error', $error_message, array( 'status' => $http_code ) );
			}

			return $decoded;
		}

		/**
		 * Remove a file from a vector store.
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @param string $file_id File ID to remove.
		 * @return array|WP_Error Operation result or error.
		 */
		public function remove_vector_store_file( $vector_store_id, $file_id ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$vector_store_id = sanitize_text_field( $vector_store_id );
			$file_id         = sanitize_text_field( $file_id );

			if ( empty( $vector_store_id ) || empty( $file_id ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_id',
					__( 'Vector store ID and file ID are required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT . '/' . $vector_store_id . '/files/' . $file_id );

			$request_headers = $this->build_request_headers( $api_key );

			$request_args = array(
				'headers' => $request_headers,
				'timeout' => $timeout,
				'method'  => 'DELETE',
			);

			$response = wp_remote_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI remove vector store file request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				return new WP_Error( 'wp_mcp_ai_openai_vector_store_error', $error_message, array( 'status' => $http_code ) );
			}

			return $decoded;
		}

		/**
		 * Search a vector store for matching content using OpenAI's vector store search API.
		 *
		 * Sends a semantic query to the OpenAI vector store and returns ranked chunks from
		 * the indexed files. Requires the vector store to be in "completed" status.
		 *
		 * @param string $vector_store_id Vector store ID.
		 * @param string $query           Natural-language search query.
		 * @param array  $options         Optional parameters:
		 *                                - max_num_results (int, 1-50): Maximum results to return. Default 10.
		 *                                - filters (array): Attribute filters to narrow results.
		 *                                  Note: under the Responses API these are *attribute*
		 *                                  filters (ComparisonFilter/CompoundFilter), not the
		 *                                  deprecated Assistants metadata filters.
		 *                                - ranking_options (array): ranker and score_threshold.
		 * @return array|WP_Error Search results array or WP_Error on failure.
		 *                        Success structure:
		 *                        - data: array of result objects, each with file_id, filename, score, content
		 *                        - has_more: bool
		 *                        - first_id: string|null
		 *                        - last_id: string|null
		 */
		public function search_vector_store( $vector_store_id, $query, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$vector_store_id = sanitize_text_field( $vector_store_id );
			$query           = sanitize_text_field( $query );

			if ( empty( $vector_store_id ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_id',
					__( 'A vector store ID is required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			if ( empty( $query ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_query',
					__( 'A search query is required.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$body = array(
				'query' => $query,
			);

			if ( ! empty( $options['max_num_results'] ) ) {
				$body['max_num_results'] = max( 1, min( 50, absint( $options['max_num_results'] ) ) );
			}

			if ( ! empty( $options['filters'] ) && is_array( $options['filters'] ) ) {
				$body['filters'] = $options['filters'];
			}

			if ( ! empty( $options['ranking_options'] ) && is_array( $options['ranking_options'] ) ) {
				$body['ranking_options'] = $options['ranking_options'];
			}

			$endpoint = $this->resolve_endpoint( self::VECTOR_STORES_ENDPOINT . '/' . $vector_store_id . '/search' );

			$request_headers = $this->build_request_headers( $api_key );

			$request_args = array(
				'headers' => $request_headers,
				'body'    => wp_json_encode( $body ),
				'timeout' => $timeout,
				'method'  => 'POST',
			);

			$response = wp_remote_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$http_code     = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			$decoded       = json_decode( $response_body, true );

			if ( 200 !== $http_code ) {
				$error_message = __( 'OpenAI vector store search request failed.', 'mcp-ai-wpoos' );
				if ( isset( $decoded['error']['message'] ) ) {
					$error_message = sanitize_text_field( $decoded['error']['message'] );
				}

				return new WP_Error( 'wp_mcp_ai_openai_vector_store_error', $error_message, array( 'status' => $http_code ) );
			}

			return $decoded;
		}

		/**
		 * Create a batch processing job for asynchronous operations.
		 *
		 * The Batch API allows you to process large jobs asynchronously with 50% cost reduction
		 * compared to synchronous calls. Supported endpoints: /v1/chat/completions, /v1/embeddings,
		 * /v1/moderations.
		 *
		 * @param string $input_file_id  The ID of the uploaded input file containing batch requests (JSONL format).
		 * @param string $endpoint       The OpenAI endpoint to use for the batch (e.g., '/v1/chat/completions').
		 * @param array  $options        Optional parameters:
		 *                               - completion_window: Time frame within which the batch should be processed.
		 *                                 Default: "24h" (currently only "24h" is supported by OpenAI).
		 *                               - metadata: Custom metadata as key-value pairs (up to 16 pairs).
		 *                               - timeout: Request timeout in seconds.
		 * @return array|WP_Error Array containing batch job details or WP_Error on failure.
		 *                        Success structure:
		 *                        - id: Unique batch job ID
		 *                        - object: "batch"
		 *                        - endpoint: The endpoint used
		 *                        - input_file_id: Input file ID
		 *                        - completion_window: Completion window
		 *                        - status: Current status (validating, in_progress, completed, failed, etc.)
		 *                        - output_file_id: Output file ID (available when completed)
		 *                        - error_file_id: Error file ID (available if errors occurred)
		 *                        - created_at: Creation timestamp
		 *                        - metadata: Custom metadata
		 */
		public function create_batch( $input_file_id, $endpoint, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			// Validate input_file_id.
			$input_file_id = sanitize_text_field( (string) $input_file_id );
			if ( '' === $input_file_id ) {
				return new WP_Error(
					'wp_mcp_ai_missing_input_file_id',
					__( 'Input file ID must be provided.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			// Validate endpoint.
			$endpoint          = sanitize_text_field( (string) $endpoint );
			$allowed_endpoints = array( '/v1/chat/completions', '/v1/embeddings', '/v1/moderations' );
			if ( ! in_array( $endpoint, $allowed_endpoints, true ) ) {
				return new WP_Error(
					'wp_mcp_ai_invalid_batch_endpoint',
					sprintf(
						/* translators: %s: comma-separated list of allowed endpoints */
						__( 'Invalid batch endpoint. Allowed endpoints: %s', 'mcp-ai-wpoos' ),
						implode( ', ', $allowed_endpoints )
					),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) && '' !== $options['timeout'] ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			// Build payload.
			$payload = array(
				'input_file_id'     => $input_file_id,
				'endpoint'          => $endpoint,
				'completion_window' => isset( $options['completion_window'] ) && '' !== $options['completion_window'] ? sanitize_text_field( $options['completion_window'] ) : '24h',
			);

			// Add optional metadata.
			if ( isset( $options['metadata'] ) && is_array( $options['metadata'] ) && ! empty( $options['metadata'] ) ) {
				$metadata = array();
				foreach ( $options['metadata'] as $key => $value ) {
					$sanitized_key   = sanitize_text_field( $key );
					$sanitized_value = sanitize_text_field( $value );
					if ( '' !== $sanitized_key && '' !== $sanitized_value ) {
						$metadata[ $sanitized_key ] = $sanitized_value;
					}
				}
				if ( ! empty( $metadata ) ) {
					$payload['metadata'] = $metadata;
				}
			}

			$request_args = array(
				'method'  => 'POST',
				'headers' => $this->build_request_headers( $api_key ),
				'body'    => wp_json_encode( $payload ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_create_batch',
				'Creating batch job with OpenAI.',
				array(
					'endpoint'      => $endpoint,
					'input_file_id' => $input_file_id,
				)
			);

			$response = $this->dispatch_http_request( $this->resolve_endpoint( self::BATCHES_ENDPOINT ), $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI create batch request failed.',
					array( 'error' => $response->get_error_message() )
				);

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_create_batch_http_error',
					__( 'The OpenAI create batch request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code    = wp_remote_retrieve_response_code( $response );
			$body    = wp_remote_retrieve_body( $response );
			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_MCP_AI_Logger::log_error(
					'Failed to decode OpenAI create batch response.',
					array( 'body' => $body )
				);

				return new WP_Error(
					'wp_mcp_ai_create_batch_invalid_response',
					__( 'OpenAI returned malformed JSON for the batch creation.', 'mcp-ai-wpoos' ),
					array( 'status' => 500 )
				);
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI create batch returned an error.',
					array(
						'code' => $code,
						'body' => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI create batch request failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_create_batch_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			WP_MCP_AI_Logger::log_event(
				'openai_batch_created',
				'Batch job created successfully.',
				array(
					'batch_id' => isset( $decoded['id'] ) ? $decoded['id'] : '',
					'status'   => isset( $decoded['status'] ) ? $decoded['status'] : '',
				)
			);

			return is_array( $decoded ) ? $decoded : array();
		}

		/**
		 * Retrieve information about a specific batch job.
		 *
		 * @param string $batch_id The ID of the batch to retrieve.
		 * @param array  $options  Optional parameters (timeout).
		 * @return array|WP_Error Array containing batch job details or WP_Error on failure.
		 */
		public function retrieve_batch( $batch_id, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$batch_id = sanitize_text_field( (string) $batch_id );
			if ( '' === $batch_id ) {
				return new WP_Error(
					'wp_mcp_ai_missing_batch_id',
					__( 'Batch ID must be provided.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) && '' !== $options['timeout'] ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( self::BATCHES_ENDPOINT . '/' . rawurlencode( $batch_id ) );

			$request_args = array(
				'method'  => 'GET',
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_retrieve_batch',
				'Retrieving batch job from OpenAI.',
				array( 'batch_id' => $batch_id )
			);

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI retrieve batch request failed.',
					array( 'error' => $response->get_error_message() )
				);

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_retrieve_batch_http_error',
					__( 'The OpenAI retrieve batch request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code    = wp_remote_retrieve_response_code( $response );
			$body    = wp_remote_retrieve_body( $response );
			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_MCP_AI_Logger::log_error(
					'Failed to decode OpenAI retrieve batch response.',
					array( 'body' => $body )
				);

				return new WP_Error(
					'wp_mcp_ai_retrieve_batch_invalid_response',
					__( 'OpenAI returned malformed JSON for the batch retrieval.', 'mcp-ai-wpoos' ),
					array( 'status' => 500 )
				);
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI retrieve batch returned an error.',
					array(
						'code' => $code,
						'body' => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI retrieve batch request failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_retrieve_batch_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			return is_array( $decoded ) ? $decoded : array();
		}

		/**
		 * Cancel a batch processing job.
		 *
		 * @param string $batch_id The ID of the batch to cancel.
		 * @param array  $options  Optional parameters (timeout).
		 * @return array|WP_Error Array containing updated batch details or WP_Error on failure.
		 */
		public function cancel_batch( $batch_id, array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$batch_id = sanitize_text_field( (string) $batch_id );
			if ( '' === $batch_id ) {
				return new WP_Error(
					'wp_mcp_ai_missing_batch_id',
					__( 'Batch ID must be provided.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) && '' !== $options['timeout'] ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			$endpoint = $this->resolve_endpoint( self::BATCHES_ENDPOINT . '/' . rawurlencode( $batch_id ) . '/cancel' );

			$request_args = array(
				'method'  => 'POST',
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_cancel_batch',
				'Cancelling batch job with OpenAI.',
				array( 'batch_id' => $batch_id )
			);

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI cancel batch request failed.',
					array( 'error' => $response->get_error_message() )
				);

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_cancel_batch_http_error',
					__( 'The OpenAI cancel batch request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code    = wp_remote_retrieve_response_code( $response );
			$body    = wp_remote_retrieve_body( $response );
			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_MCP_AI_Logger::log_error(
					'Failed to decode OpenAI cancel batch response.',
					array( 'body' => $body )
				);

				return new WP_Error(
					'wp_mcp_ai_cancel_batch_invalid_response',
					__( 'OpenAI returned malformed JSON for the batch cancellation.', 'mcp-ai-wpoos' ),
					array( 'status' => 500 )
				);
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI cancel batch returned an error.',
					array(
						'code' => $code,
						'body' => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI cancel batch request failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_cancel_batch_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			WP_MCP_AI_Logger::log_event(
				'openai_batch_cancelled',
				'Batch job cancelled successfully.',
				array( 'batch_id' => $batch_id )
			);

			return is_array( $decoded ) ? $decoded : array();
		}

		/**
		 * List batch processing jobs with optional filtering.
		 *
		 * @param array $options Optional parameters:
		 *                       - after: Batch ID cursor for pagination (retrieve batches after this ID).
		 *                       - limit: Maximum number of batches to return (1-100, default 20).
		 *                       - timeout: Request timeout in seconds.
		 * @return array|WP_Error Array containing list of batch jobs or WP_Error on failure.
		 *                        Success structure:
		 *                        - object: "list"
		 *                        - data: Array of batch job objects
		 *                        - first_id: ID of the first batch in the list
		 *                        - last_id: ID of the last batch in the list
		 *                        - has_more: Whether there are more batches available
		 */
		public function list_batches( array $options = array() ) {
			$api_key = $this->get_api_key();

			if ( empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_api_key',
					__( 'No OpenAI API key has been configured.', 'mcp-ai-wpoos' ),
					array(
						'status'  => 400,
						'actions' => array(
							'configure_openai_api_key' => __( 'Add an OpenAI API key in the NV oOS settings.', 'mcp-ai-wpoos' ),
						),
					)
				);
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$timeout  = isset( $options['timeout'] ) && '' !== $options['timeout'] ? absint( $options['timeout'] ) : absint( $settings['request_timeout'] );
			$timeout  = max( 5, $timeout );

			// Build query parameters.
			$query_params = array();

			if ( isset( $options['after'] ) && '' !== $options['after'] ) {
				$query_params['after'] = sanitize_text_field( $options['after'] );
			}

			if ( isset( $options['limit'] ) && '' !== $options['limit'] ) {
				$limit                 = absint( $options['limit'] );
				$limit                 = max( 1, min( 100, $limit ) ); // Clamp between 1 and 100.
				$query_params['limit'] = $limit;
			}

			$endpoint = $this->resolve_endpoint( self::BATCHES_ENDPOINT );
			if ( ! empty( $query_params ) ) {
				$endpoint .= '?' . http_build_query( $query_params );
			}

			$request_args = array(
				'method'  => 'GET',
				'headers' => $this->build_request_headers( $api_key ),
				'timeout' => $timeout,
			);

			WP_MCP_AI_Logger::log_event(
				'openai_list_batches',
				'Listing batch jobs from OpenAI.',
				array( 'params' => $query_params )
			);

			$response = $this->dispatch_http_request( $endpoint, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI list batches request failed.',
					array( 'error' => $response->get_error_message() )
				);

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_list_batches_http_error',
					__( 'The OpenAI list batches request failed.', 'mcp-ai-wpoos' ),
					__( 'OpenAI', 'mcp-ai-wpoos' )
				);
			}

			$code    = wp_remote_retrieve_response_code( $response );
			$body    = wp_remote_retrieve_body( $response );
			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_MCP_AI_Logger::log_error(
					'Failed to decode OpenAI list batches response.',
					array( 'body' => $body )
				);

				return new WP_Error(
					'wp_mcp_ai_list_batches_invalid_response',
					__( 'OpenAI returned malformed JSON for the batches list.', 'mcp-ai-wpoos' ),
					array( 'status' => 500 )
				);
			}

			if ( $code < 200 || $code >= 300 ) {
				WP_MCP_AI_Logger::log_error(
					'OpenAI list batches returned an error.',
					array(
						'code' => $code,
						'body' => $decoded,
					)
				);

				$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : __( 'The OpenAI list batches request failed.', 'mcp-ai-wpoos' );

				return new WP_Error(
					'wp_mcp_ai_list_batches_error',
					$message,
					array(
						'status'   => $code,
						'response' => $decoded,
					)
				);
			}

			WP_MCP_AI_Logger::log_event(
				'openai_batches_listed',
				'Batch jobs list retrieved successfully.',
				array( 'count' => isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? count( $decoded['data'] ) : 0 )
			);

			return is_array( $decoded ) ? $decoded : array();
		}

		/**
		 * Execute a chat completion with tools and recursive tool execution.
		 *
		 * This method provides automatic tool execution in a loop, similar to the Cloudflare
		 * implementation. It will:
		 * 1. Send messages with tool definitions to OpenAI
		 * 2. If tools are called, execute them and add results to conversation
		 * 3. Repeat until no more tools are needed or max recursion is reached
		 *
		 * @since 1.0.0
		 *
		 * @param array $messages Array of conversation messages.
		 * @param array $tools    Array of tool definitions with executable functions.
		 * @param array $options  Optional configuration:
		 *                        - strictValidation (bool): Validate arguments before execution. Default: true.
		 *                        - maxRecursiveToolRuns (int): Maximum recursion depth. Default: 5.
		 *                        - streamFinalResponse (bool): Enable streaming (not implemented for PHP). Default: false.
		 *                        - verbose (bool): Detailed logging. Default: false.
		 *                        - autoTrimTools (bool): Context-based tool selection. Default: false.
		 *                        - maxTools (int): Max tools when trimming. Default: 10.
		 *                        - model, temperature, timeout, etc.
		 * @return array|WP_Error Final response or error.
		 * @throws Exception When tool function is not callable.
		 */
		public function run_with_tools( array $messages, array $tools = array(), array $options = array() ) {
			// Configuration options with defaults.
			$strict_validation     = isset( $options['strictValidation'] ) ? (bool) $options['strictValidation'] : true;
			$max_recursive_runs    = isset( $options['maxRecursiveToolRuns'] ) ? absint( $options['maxRecursiveToolRuns'] ) : 5;
			$stream_final_response = isset( $options['streamFinalResponse'] ) ? (bool) $options['streamFinalResponse'] : false;
			$verbose               = isset( $options['verbose'] ) ? (bool) $options['verbose'] : false;
			$auto_trim_tools       = isset( $options['autoTrimTools'] ) ? (bool) $options['autoTrimTools'] : false;

			if ( $verbose ) {
				WP_MCP_AI_Logger::log_event(
					'openai_run_with_tools_start',
					'Starting OpenAI embedded function calling.',
					array(
						'message_count'      => count( $messages ),
						'tool_count'         => count( $tools ),
						'strict_validation'  => $strict_validation,
						'max_recursive_runs' => $max_recursive_runs,
						'auto_trim_tools'    => $auto_trim_tools,
					)
				);
			}

			// Validate tools array.
			if ( empty( $tools ) ) {
				return new WP_Error(
					'wp_mcp_ai_no_tools',
					__( 'At least one tool must be provided for embedded function calling.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			// Auto-trim tools if enabled.
			if ( $auto_trim_tools ) {
				$tools = $this->auto_trim_tools( $messages, $tools, $options );
				if ( $verbose ) {
					WP_MCP_AI_Logger::log_event(
						'openai_auto_trim_tools',
						'Automatically trimmed tools based on context.',
						array( 'remaining_tool_count' => count( $tools ) )
					);
				}
			}

			// Convert tools to OpenAI format and create tool lookup.
			$tool_definitions = array();
			$tool_functions   = array();

			foreach ( $tools as $tool ) {
				if ( ! isset( $tool['name'] ) || ! isset( $tool['function'] ) ) {
					continue;
				}

				$tool_name = sanitize_text_field( $tool['name'] );

				// Build tool definition for API.
				$definition = array(
					'name'        => $tool_name,
					'description' => isset( $tool['description'] ) ? sanitize_text_field( $tool['description'] ) : '',
				);

				if ( isset( $tool['parameters'] ) && is_array( $tool['parameters'] ) ) {
					$definition['parameters'] = $tool['parameters'];
				}

				$tool_definitions[] = array(
					'type'     => 'function',
					'function' => $definition,
				);

				// Store executable function.
				$tool_functions[ $tool_name ] = $tool['function'];
			}

			// Prepare options with tools.
			$request_options          = $options;
			$request_options['tools'] = $tool_definitions;

			// Execute recursive tool calling loop.
			$conversation_messages = $messages;
			$recursion_count       = 0;

			while ( $recursion_count < $max_recursive_runs ) {
				++$recursion_count;

				if ( $verbose ) {
					WP_MCP_AI_Logger::log_event(
						'openai_tool_run_iteration',
						sprintf( 'Tool execution iteration %d/%d', $recursion_count, $max_recursive_runs ),
						array( 'message_count' => count( $conversation_messages ) )
					);
				}

				// Make API request.
				$response = $this->create_chat_completion( $conversation_messages, $request_options );

				if ( is_wp_error( $response ) ) {
					return $response;
				}

				// Check if model wants to call any tools.
				$tool_calls = array();
				if ( isset( $response['choices'][0]['message']['tool_calls'] ) ) {
					$tool_calls = $response['choices'][0]['message']['tool_calls'];
				}

				// If no tool calls, we're done.
				if ( empty( $tool_calls ) ) {
					if ( $verbose ) {
						WP_MCP_AI_Logger::log_event(
							'openai_run_with_tools_complete',
							'Completed without tool calls.',
							array( 'iterations' => $recursion_count )
						);
					}

					// Return final response (streaming not implemented for PHP).
					return $response;
				}

				// Add assistant's tool call message to conversation.
				$conversation_messages[] = $response['choices'][0]['message'];

				// Execute each tool call.
				foreach ( $tool_calls as $tool_call ) {
					if ( ! isset( $tool_call['function']['name'] ) ) {
						continue;
					}

					$function_name = $tool_call['function']['name'];
					$tool_call_id  = isset( $tool_call['id'] ) ? $tool_call['id'] : uniqid( 'tool-', true );

					// Check if function exists.
					if ( ! isset( $tool_functions[ $function_name ] ) ) {
						$error_message = sprintf(
							/* translators: %s: function name */
							__( 'Tool function "%s" not found.', 'mcp-ai-wpoos' ),
							$function_name
						);

						$conversation_messages[] = array(
							'role'         => 'tool',
							'tool_call_id' => $tool_call_id,
							'name'         => $function_name,
							'content'      => wp_json_encode( array( 'error' => $error_message ) ),
						);

						WP_MCP_AI_Logger::log_error(
							'OpenAI tool function not found.',
							array(
								'function_name' => $function_name,
								'tool_call_id'  => $tool_call_id,
							)
						);
						continue;
					}

					// Parse arguments.
					$arguments = array();
					if ( isset( $tool_call['function']['arguments'] ) ) {
						$args_json = $tool_call['function']['arguments'];
						if ( is_string( $args_json ) ) {
							$arguments = json_decode( $args_json, true );
							if ( JSON_ERROR_NONE !== json_last_error() ) {
								$arguments = array();
							}
						} elseif ( is_array( $args_json ) ) {
							$arguments = $args_json;
						}
					}

					// Validate arguments if strict validation is enabled.
					if ( $strict_validation ) {
						$validation_error = $this->validate_tool_arguments( $function_name, $arguments, $tool_definitions );
						if ( is_wp_error( $validation_error ) ) {
							$conversation_messages[] = array(
								'role'         => 'tool',
								'tool_call_id' => $tool_call_id,
								'name'         => $function_name,
								'content'      => wp_json_encode( array( 'error' => $validation_error->get_error_message() ) ),
							);

							WP_MCP_AI_Logger::log_error(
								'OpenAI tool argument validation failed.',
								array(
									'function_name' => $function_name,
									'error'         => $validation_error->get_error_message(),
								)
							);
							continue;
						}
					}

					// Execute the tool function.
					try {
						$function_callable = $tool_functions[ $function_name ];

						if ( ! is_callable( $function_callable ) ) {
							throw new Exception( 'Tool function is not callable.' );
						}

						$result = call_user_func( $function_callable, $arguments );

						// Convert result to JSON string.
						$result_content = is_string( $result ) ? $result : wp_json_encode( $result );

						$conversation_messages[] = array(
							'role'         => 'tool',
							'tool_call_id' => $tool_call_id,
							'name'         => $function_name,
							'content'      => $result_content,
						);

						if ( $verbose ) {
							WP_MCP_AI_Logger::log_event(
								'openai_tool_executed',
								sprintf( 'Executed tool: %s', $function_name ),
								array(
									'function_name' => $function_name,
									'tool_call_id'  => $tool_call_id,
									'result_length' => strlen( $result_content ),
								)
							);
						}
					} catch ( Exception $e ) {
						$error_message = $e->getMessage();

						$conversation_messages[] = array(
							'role'         => 'tool',
							'tool_call_id' => $tool_call_id,
							'name'         => $function_name,
							'content'      => wp_json_encode( array( 'error' => $error_message ) ),
						);

						WP_MCP_AI_Logger::log_error(
							'OpenAI tool execution failed.',
							array(
								'function_name' => $function_name,
								'error'         => $error_message,
							)
						);
					}
				}
			}

			// Max recursion reached.
			if ( $verbose ) {
				WP_MCP_AI_Logger::log_event(
					'openai_max_recursion_reached',
					'Maximum recursive tool runs reached.',
					array( 'max_runs' => $max_recursive_runs )
				);
			}

			return new WP_Error(
				'wp_mcp_ai_max_tool_recursion',
				__( 'Maximum recursive tool runs reached without completion.', 'mcp-ai-wpoos' ),
				array(
					'status'         => 500,
					'max_runs'       => $max_recursive_runs,
					'final_messages' => $conversation_messages,
				)
			);
		}

		/**
		 * Validate tool arguments against the tool definition schema.
		 *
		 * @since 1.0.0
		 *
		 * @param string $function_name    Name of the function being called.
		 * @param array  $arguments        Arguments provided by the model.
		 * @param array  $tool_definitions Array of tool definitions.
		 * @return true|WP_Error True if valid, WP_Error otherwise.
		 */
		protected function validate_tool_arguments( $function_name, $arguments, $tool_definitions ) {
			// Find the tool definition.
			$tool_schema = null;
			foreach ( $tool_definitions as $tool_def ) {
				if ( isset( $tool_def['function']['name'] ) && $tool_def['function']['name'] === $function_name ) {
					$tool_schema = isset( $tool_def['function']['parameters'] ) ? $tool_def['function']['parameters'] : null;
					break;
				}
			}

			if ( null === $tool_schema ) {
				return true; // No schema to validate against.
			}

			// Check required parameters.
			if ( isset( $tool_schema['required'] ) && is_array( $tool_schema['required'] ) ) {
				foreach ( $tool_schema['required'] as $required_param ) {
					if ( ! isset( $arguments[ $required_param ] ) ) {
						return new WP_Error(
							'wp_mcp_ai_missing_required_param',
							sprintf(
								/* translators: %1$s: parameter name, %2$s: function name */
								__( 'Required parameter "%1$s" missing for tool "%2$s".', 'mcp-ai-wpoos' ),
								$required_param,
								$function_name
							),
							array( 'parameter' => $required_param )
						);
					}
				}
			}

			// Validate parameter types if schema includes type definitions.
			if ( isset( $tool_schema['properties'] ) && is_array( $tool_schema['properties'] ) ) {
				foreach ( $arguments as $param_name => $param_value ) {
					if ( ! isset( $tool_schema['properties'][ $param_name ] ) ) {
						// Ignore extra parameters (non-strict mode).
						continue;
					}

					$param_schema = $tool_schema['properties'][ $param_name ];
					if ( ! isset( $param_schema['type'] ) ) {
						continue;
					}

					$expected_type = $param_schema['type'];
					$actual_type   = gettype( $param_value );

					// Map PHP types to JSON Schema types.
					$type_map = array(
						'boolean' => 'boolean',
						'integer' => 'number',
						'double'  => 'number',
						'string'  => 'string',
						'array'   => 'array',
						'object'  => 'object',
						'NULL'    => 'null',
					);

					$mapped_type = isset( $type_map[ $actual_type ] ) ? $type_map[ $actual_type ] : $actual_type;

					// Allow integer for number type.
					if ( 'number' === $expected_type && in_array( $mapped_type, array( 'number', 'integer' ), true ) ) {
						continue;
					}

					if ( $expected_type !== $mapped_type ) {
						return new WP_Error(
							'wp_mcp_ai_invalid_param_type',
							sprintf(
								/* translators: %1$s: parameter name, %2$s: expected type, %3$s: actual type */
								__( 'Parameter "%1$s" expected type "%2$s" but got "%3$s".', 'mcp-ai-wpoos' ),
								$param_name,
								$expected_type,
								$mapped_type
							),
							array(
								'parameter'     => $param_name,
								'expected_type' => $expected_type,
								'actual_type'   => $mapped_type,
							)
						);
					}
				}
			}

			return true;
		}

		/**
		 * Automatically trim tools based on context to reduce token usage.
		 *
		 * This is a simplified implementation that keeps tools relevant to the conversation.
		 * Uses keyword matching to score tool relevance based on name and description.
		 *
		 * @since 1.0.0
		 *
		 * @param array $messages Message history.
		 * @param array $tools    Array of tool definitions.
		 * @param array $options  Request options.
		 * @return array Trimmed tools array.
		 */
		protected function auto_trim_tools( $messages, $tools, $options = array() ) {
			// Get the last user message to determine relevance.
			$last_user_message = '';
			for ( $i = count( $messages ) - 1; $i >= 0; $i-- ) {
				if ( isset( $messages[ $i ]['role'] ) && 'user' === $messages[ $i ]['role'] ) {
					$last_user_message = isset( $messages[ $i ]['content'] ) ? strtolower( (string) $messages[ $i ]['content'] ) : '';
					break;
				}
			}

			if ( empty( $last_user_message ) || empty( $tools ) ) {
				return $tools;
			}

			// Score each tool based on relevance.
			$scored_tools = array();
			foreach ( $tools as $tool ) {
				$score = 0;

				// Check name relevance.
				if ( isset( $tool['name'] ) ) {
					$tool_name  = strtolower( str_replace( array( '-', '_' ), ' ', $tool['name'] ) );
					$name_words = explode( ' ', $tool_name );
					foreach ( $name_words as $word ) {
						if ( ! empty( $word ) && false !== strpos( $last_user_message, $word ) ) {
							$score += 3; // Higher weight for name match.
						}
					}
				}

				// Check description relevance.
				if ( isset( $tool['description'] ) ) {
					$tool_desc  = strtolower( $tool['description'] );
					$desc_words = explode( ' ', $tool_desc );
					foreach ( $desc_words as $word ) {
						if ( strlen( $word ) > 3 && false !== strpos( $last_user_message, $word ) ) {
							++$score;
						}
					}
				}

				$scored_tools[] = array(
					'tool'  => $tool,
					'score' => $score,
				);
			}

			// Sort by score (descending).
			usort(
				$scored_tools,
				function ( $a, $b ) {
					return $b['score'] - $a['score'];
				}
			);

			// Keep top tools (limit to maxTools option).
			$max_tools     = isset( $options['maxTools'] ) ? absint( $options['maxTools'] ) : 10;
			$trimmed_tools = array();

			foreach ( array_slice( $scored_tools, 0, $max_tools ) as $scored ) {
				// Only include tools with a relevance score.
				if ( $scored['score'] > 0 || count( $trimmed_tools ) < 3 ) {
					// Always keep at least 3 tools even if score is 0.
					$trimmed_tools[] = $scored['tool'];
				}
			}

			// If no tools passed the relevance test, keep all original tools.
			if ( empty( $trimmed_tools ) ) {
				return $tools;
			}

			return $trimmed_tools;
		}
	}
}
