<?php
/**
 * Core AI Client provider for canvas operations.
 *
 * Replaces the base plugin's Gemini tool classes for the single-output
 * operations the WordPress AI Client can perform on its own. The site owner
 * configures a provider under Settings → Connectors; this class stores no
 * credentials and contacts no host of its own.
 *
 * @package NV_oOS_Media_Studio
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Access' ) ) {
	require_once dirname( __DIR__ ) . '/class-nvoos-media-studio-access.php';
}

/**
 * Dispatches canvas edits through `wp_ai_client_prompt()`.
 */
class NV_oOS_Media_Studio_Core_AI_Provider {

	/**
	 * Fallback MIME when the provider result carries no type.
	 *
	 * @var string
	 */
	const MIME_FALLBACK = 'image/png';

	/**
	 * Maximum accepted provider payload (bytes).
	 *
	 * @var int
	 */
	const MAX_BYTES = 26214400; // 25 MB.

	/**
	 * Whether a configured provider can generate images.
	 *
	 * Deterministic and free: the support check performs no inference.
	 *
	 * @return bool
	 */
	public static function is_available() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}

		if ( function_exists( 'wp_supports_ai' ) && ! wp_supports_ai() ) {
			return false;
		}

		try {
			return (bool) wp_ai_client_prompt()
				->with_text( 'test' )
				->is_supported_for_image_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Whether mask-based editing is enabled for the core provider.
	 *
	 * Off by default until Proposal 196 R7-1 is verified against a live
	 * provider. A host can opt in once the spike confirms that two files are
	 * accepted; the `remove-object` recipe only becomes available then.
	 *
	 * @return bool
	 */
	public static function supports_mask_edit() {
		return (bool) apply_filters( 'nvoos_media_studio_core_ai_mask_edit', false );
	}

	/**
	 * Execute one canvas operation.
	 *
	 * @param array $args    Tool-shaped arguments (`attachment_id`, `prompt`, …).
	 * @param array $context Execution context (`user_id`).
	 * @return array|WP_Error
	 */
	public static function execute( array $args, array $context = array() ) {
		if ( ! self::is_available() ) {
			return new WP_Error(
				'nvoos_ms_no_backend',
				__( 'No image-capable AI provider is configured. Add one under Settings → Connectors, or connect the NV oOS plugin for advanced operations.', 'nvoos-media-studio' ),
				array( 'status' => 503 )
			);
		}

		$user_id       = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		$attachment_id = isset( $args['attachment_id'] ) ? absint( $args['attachment_id'] ) : 0;

		if ( $user_id > 0 && ! NV_oOS_Media_Studio_Access::can_read_attachment( $attachment_id, $user_id ) ) {
			return NV_oOS_Media_Studio_Access::attachment_forbidden( $attachment_id );
		}

		$source_file = $attachment_id ? get_attached_file( $attachment_id ) : '';
		$source_mime = $attachment_id ? (string) get_post_mime_type( $attachment_id ) : '';

		if ( ! $source_file || ! file_exists( $source_file ) ) {
			return new WP_Error( 'nvoos_ms_attachment_not_found', __( 'Source image not found.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
		}

		$prompt = isset( $args['prompt'] ) ? trim( (string) $args['prompt'] ) : '';

		if ( '' === $prompt ) {
			return new WP_Error( 'nvoos_ms_missing_prompt', __( 'This operation needs an instruction before it can run.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
		}

		$mask_applied = false;

		try {
			$builder = wp_ai_client_prompt()
				->with_text( $prompt )
				->with_file( $source_file, '' !== $source_mime ? $source_mime : self::MIME_FALLBACK );

			$file_type = self::inline_file_type();

			if ( null !== $file_type ) {
				$builder = $builder->as_output_file_type( $file_type );
			}

			if ( self::supports_mask_edit() && ! empty( $args['mask_attachment_id'] ) ) {
				$mask_id = absint( $args['mask_attachment_id'] );

				if ( $user_id > 0 && ! NV_oOS_Media_Studio_Access::can_read_attachment( $mask_id, $user_id ) ) {
					return NV_oOS_Media_Studio_Access::attachment_forbidden( $mask_id );
				}

				$mask_file = get_attached_file( $mask_id );

				if ( $mask_file && file_exists( $mask_file ) ) {
					$builder      = $builder->with_file( $mask_file, 'image/png' );
					$mask_applied = true;
				}
			}

			$result = $builder->generate_image_result();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'nvoos_ms_generation_failed', $e->getMessage(), array( 'status' => 502 ) );
		}

		if ( is_wp_error( $result ) ) {
			return self::normalise_error( $result );
		}

		$extracted = self::extract_image( $result );

		if ( is_wp_error( $extracted ) ) {
			return $extracted;
		}

		$saved = self::store( $extracted, $args );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array_merge(
			$saved,
			array(
				'mime_type'    => $extracted['mime'],
				'provider'     => 'core-ai',
				'model'        => isset( $extracted['model'] ) ? sanitize_text_field( (string) $extracted['model'] ) : '',
				'mask_applied' => $mask_applied,
			)
		);
	}

	/**
	 * Extract the first usable image from a GenerativeAiResult.
	 *
	 * The AI Client API surface for file access has varied across 7.x builds,
	 * so this walks the documented accessors first and falls back to the
	 * serialized payload. Every candidate is validated by magic bytes before
	 * it is accepted.
	 *
	 * @param mixed $result Provider result (object or array).
	 * @return array|WP_Error Array{bytes:string,mime:string,model?:string}.
	 */
	public static function extract_image( $result ) {
		// 1. File accessors.
		foreach ( array( 'getFiles', 'getImages' ) as $method ) {
			if ( ! is_object( $result ) || ! method_exists( $result, $method ) ) {
				continue;
			}

			try {
				$files = $result->$method();
			} catch ( \Throwable $e ) {
				continue;
			}

			if ( ! is_array( $files ) ) {
				continue;
			}

			foreach ( $files as $file ) {
				$bytes = self::file_bytes( $file );

				if ( null !== $bytes ) {
					return array(
						'bytes' => $bytes,
						'mime'  => self::file_mime( $file ),
					);
				}
			}
		}

		// 2. Candidates.
		if ( is_object( $result ) && method_exists( $result, 'getCandidates' ) ) {
			try {
				$candidates = $result->getCandidates();
			} catch ( \Throwable $e ) {
				$candidates = array();
			}

			foreach ( (array) $candidates as $candidate ) {
				$bytes = is_object( $candidate ) && method_exists( $candidate, 'getFile' )
					? self::file_bytes( $candidate->getFile() )
					: self::file_bytes( $candidate );

				if ( null !== $bytes ) {
					return array(
						'bytes' => $bytes,
						'mime'  => self::mime_from_bytes( $bytes ),
					);
				}
			}
		}

		// 3. Serialized payload.
		$data = null;

		if ( $result instanceof \JsonSerializable ) {
			try {
				$data = $result->jsonSerialize();
			} catch ( \Throwable $e ) {
				$data = null;
			}
		}

		if ( null === $data && is_object( $result ) && method_exists( $result, 'toArray' ) ) {
			try {
				$data = $result->toArray();
			} catch ( \Throwable $e ) {
				$data = null;
			}
		}

		if ( null === $data ) {
			$data = json_decode( (string) wp_json_encode( $result ), true );
		}

		$found = self::find_image_in_array( $data );

		if ( null !== $found ) {
			return $found;
		}

		return new WP_Error(
			'nvoos_ms_generation_failed',
			__( 'The AI provider returned no usable image.', 'nvoos-media-studio' ),
			array( 'status' => 502 )
		);
	}

	/**
	 * Read bytes from a file DTO, a base64 string, or an array.
	 *
	 * @param mixed $file Candidate.
	 * @return string|null
	 */
	protected static function file_bytes( $file ) {
		if ( is_string( $file ) ) {
			$decoded = base64_decode( $file, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Provider payload.

			return self::looks_like_image( $decoded ) ? $decoded : null;
		}

		if ( ! is_object( $file ) ) {
			return null;
		}

		foreach ( array( 'getBytes', 'getData', 'getContents', 'getBinaryData' ) as $method ) {
			if ( ! method_exists( $file, $method ) ) {
				continue;
			}

			try {
				$value = $file->$method();
			} catch ( \Throwable $e ) {
				continue;
			}

			if ( is_string( $value ) && self::looks_like_image( $value ) ) {
				return $value;
			}

			if ( is_string( $value ) ) {
				$decoded = base64_decode( $value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Provider payload.

				if ( self::looks_like_image( $decoded ) ) {
					return $decoded;
				}
			}
		}

		foreach ( array( 'getBase64Data', 'getBase64', 'getEncodedData' ) as $method ) {
			if ( ! method_exists( $file, $method ) ) {
				continue;
			}

			try {
				$value = $file->$method();
			} catch ( \Throwable $e ) {
				continue;
			}

			$decoded = is_string( $value ) ? base64_decode( $value, true ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Provider payload.

			if ( self::looks_like_image( $decoded ) ) {
				return $decoded;
			}
		}

		return null;
	}

	/**
	 * MIME for a file DTO.
	 *
	 * @param mixed $file Candidate.
	 * @return string
	 */
	protected static function file_mime( $file ) {
		if ( is_object( $file ) ) {
			foreach ( array( 'getMimeType', 'getMime', 'getContentType' ) as $method ) {
				if ( ! method_exists( $file, $method ) ) {
					continue;
				}

				try {
					$mime = (string) $file->$method();
				} catch ( \Throwable $e ) {
					continue;
				}

				if ( '' !== $mime ) {
					return sanitize_mime_type( $mime );
				}
			}
		}

		$bytes = self::file_bytes( $file );

		return null !== $bytes ? self::mime_from_bytes( $bytes ) : self::MIME_FALLBACK;
	}

	/**
	 * Find the largest valid image in a serialized payload.
	 *
	 * @param mixed $data Serialized data.
	 * @return array|null Array{bytes:string,mime:string,model?:string}.
	 */
	protected static function find_image_in_array( $data ) {
		$candidates = array();
		$model      = '';

		$walk = static function ( $value ) use ( &$walk, &$candidates, &$model ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $key => $item ) {
					if ( is_string( $item ) && in_array( $key, array( 'model', 'modelId', 'model_id' ), true ) && '' === $model ) {
						$model = substr( sanitize_text_field( $item ), 0, 120 );
					}

					$walk( $item );
				}

				return;
			}

			if ( is_string( $value ) && strlen( $value ) >= 256 ) {
				$candidates[] = $value;
			}
		};

		$walk( $data );

		usort(
			$candidates,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);

		foreach ( array_slice( $candidates, 0, 5 ) as $candidate ) {
			$decoded = base64_decode( $candidate, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Provider payload.

			if ( ! self::looks_like_image( $decoded ) ) {
				continue;
			}

			$mime = self::mime_from_bytes( $decoded );
			$out  = array(
				'bytes' => $decoded,
				'mime'  => $mime,
			);

			if ( '' !== $model ) {
				$out['model'] = $model;
			}

			return $out;
		}

		return null;
	}

	/**
	 * Whether bytes start with a supported image signature.
	 *
	 * @param string|false|null $bytes Bytes.
	 * @return bool
	 */
	protected static function looks_like_image( $bytes ) {
		if ( ! is_string( $bytes ) || strlen( $bytes ) < 12 ) {
			return false;
		}

		if ( strlen( $bytes ) > self::MAX_BYTES ) {
			return false;
		}

		return false !== self::detect_mime( $bytes );
	}

	/**
	 * MIME from magic bytes.
	 *
	 * @param string $bytes Bytes.
	 * @return string
	 */
	protected static function mime_from_bytes( $bytes ) {
		$mime = self::detect_mime( $bytes );

		return false === $mime ? self::MIME_FALLBACK : $mime;
	}

	/**
	 * Detect PNG/JPEG/GIF/WebP.
	 *
	 * @param string $bytes Bytes.
	 * @return string|false
	 */
	protected static function detect_mime( $bytes ) {
		if ( ! is_string( $bytes ) || strlen( $bytes ) < 12 ) {
			return false;
		}

		if ( "\x89PNG\r\n\x1a\n" === substr( $bytes, 0, 8 ) ) {
			return 'image/png';
		}

		if ( "\xFF\xD8\xFF" === substr( $bytes, 0, 3 ) ) {
			return 'image/jpeg';
		}

		if ( 'GIF87a' === substr( $bytes, 0, 6 ) || 'GIF89a' === substr( $bytes, 0, 6 ) ) {
			return 'image/gif';
		}

		if ( 'RIFF' === substr( $bytes, 0, 4 ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
			return 'image/webp';
		}

		return false;
	}

	/**
	 * Persist extracted bytes as a Media Library attachment.
	 *
	 * @param array $image Array{bytes:string,mime:string}.
	 * @param array $args  Operation arguments.
	 * @return array|WP_Error Array{attachment_id:int,url:string,width:int,height:int}.
	 */
	protected static function store( array $image, array $args ) {
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$slug     = isset( $args['recipe'] ) ? sanitize_key( (string) $args['recipe'] ) : 'canvas';
		$ext      = 'image/jpeg' === $image['mime'] ? 'jpg' : str_replace( 'image/', '', $image['mime'] );
		$filename = sanitize_file_name( 'canvas-' . $slug . '-' . gmdate( 'Ymd-His' ) . '.' . $ext );
		$upload   = wp_upload_bits( $filename, null, $image['bytes'] );

		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'nvoos_ms_upload_failed', $upload['error'], array( 'status' => 500 ) );
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $image['mime'],
				'post_title'     => __( 'Canvas edit', 'nvoos-media-studio' ),
				'post_status'    => 'inherit',
				'post_author'    => get_current_user_id(),
			),
			$upload['file']
		);

		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $upload['file'] );

			return $attachment_id;
		}

		$metadata = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
		wp_update_attachment_metadata( $attachment_id, $metadata );

		$size = @getimagesize( $upload['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best-effort metadata read.

		return array(
			'attachment_id' => (int) $attachment_id,
			'url'           => wp_get_attachment_url( $attachment_id ),
			'width'         => is_array( $size ) ? (int) $size[0] : 0,
			'height'        => is_array( $size ) ? (int) $size[1] : 0,
		);
	}

	/**
	 * Ensure a WP_Error carries an HTTP status.
	 *
	 * @param WP_Error $error Provider error.
	 * @return WP_Error
	 */
	protected static function normalise_error( WP_Error $error ) {
		$data = $error->get_error_data();

		if ( is_array( $data ) && isset( $data['status'] ) ) {
			return $error;
		}

		$error->add_data( array( 'status' => 502 ), $error->get_error_code() );

		return $error;
	}

	/**
	 * Resolve the inline file-type enum without hard-failing on older builds.
	 *
	 * @return object|null
	 */
	protected static function inline_file_type() {
		$class = '\WordPress\AiClient\Files\Enums\FileTypeEnum';

		if ( ! class_exists( $class ) || ! method_exists( $class, 'inline' ) ) {
			return null;
		}

		return $class::inline();
	}
}
