<?php
/**
 * REST — the media-library inventory for forged frontends.
 *
 * A forged storefront reuses the CMS's real photography: editorial shots,
 * collection heroes and product detail strips. Reading that library used to
 * require WP-CLI (parent/product relationships, dimensions, alt text), which
 * no build agent can assume on a managed host. This route publishes ONE
 * bounded, cacheable inventory in the shape the forge's media-manifest stage
 * consumes, so every forged site can curate the same library without shell
 * access.
 *
 * Read-only by default. The companion POST route writes alt text only, is
 * capability-gated (`upload_files`), and is bounded — a build may fix missing
 * alt text, never rewrite files.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Rest;

use NvoosForgeBridge\Settings;

/**
 * Media inventory + alt-text write-back.
 */
class Media extends \WP_REST_Controller {

	/**
	 * Namespace.
	 */
	private const NS = 'nvoos-forge/v1';

	/**
	 * Hard cap on the inventory. A media library larger than this is reported
	 * as truncated rather than silently paged forever.
	 *
	 * The inventory is ordered by ID ascending, so the cap keeps the *oldest*
	 * attachments. At 2000 a working store passes the limit quietly and every
	 * later upload — the mockups and lifestyle shots a forge actually needs —
	 * falls off the end without an error. 5000 leaves headroom over a typical
	 * catalogue; a library past that needs real pagination, not a bigger cap.
	 */
	private const MAX_ITEMS = 5000;

	/**
	 * Hard cap on alt-text updates in one request.
	 */
	private const MAX_ALT_UPDATES = 200;

	/**
	 * Transient key for the cached inventory.
	 */
	private const CACHE_KEY = 'nvoos_forge_bridge_media_inventory';

	/**
	 * Cache lifetime in seconds.
	 */
	private const CACHE_TTL = 600;

	/**
	 * Whether the invalidation hooks are registered.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Register the cache-invalidation hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( self::$hooked ) {
			return;
		}
		self::$hooked = true;

		add_action( 'add_attachment', array( __CLASS__, 'flush' ) );
		add_action( 'edit_attachment', array( __CLASS__, 'flush' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'flush' ) );
		// A product re-categorised changes `parentCategories`, which the
		// curated manifest uses to pick collection imagery.
		add_action( 'set_object_terms', array( __CLASS__, 'flush_on_terms' ), 10, 4 );
	}

	/**
	 * Drop the cached inventory.
	 *
	 * @return void
	 */
	public static function flush(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Flush when a product's categories change.
	 *
	 * @param int    $object_id Object id (unused).
	 * @param mixed  $terms     Terms (unused).
	 * @param mixed  $tt_ids    Term taxonomy ids (unused).
	 * @param string $taxonomy  Taxonomy name.
	 * @return void
	 */
	public static function flush_on_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( 'product_cat' === $taxonomy ) {
			self::flush();
		}
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NS,
			'/media',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_media' ),
				'permission_callback' => array( $this, 'check_read_access' ),
				'args'                => array(
					'per_page'  => array(
						'type'        => 'integer',
						'default'     => 200,
						'minimum'     => 1,
						'maximum'     => 500,
						'description' => __( 'Items per page.', 'nvoos-forge-bridge' ),
					),
					'page'      => array(
						'type'        => 'integer',
						'default'     => 1,
						'minimum'     => 1,
						'description' => __( 'Page number.', 'nvoos-forge-bridge' ),
					),
					'attached'  => array(
						'type'        => 'string',
						'default'     => 'any',
						'enum'        => array( 'any', 'only', 'none' ),
						'description' => __( 'Filter by whether the image has a parent post.', 'nvoos-forge-bridge' ),
					),
					'min_width' => array(
						'type'        => 'integer',
						'default'     => 0,
						'minimum'     => 0,
						'description' => __( 'Only images at least this wide.', 'nvoos-forge-bridge' ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/media/alt',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_alt' ),
				'permission_callback' => array( $this, 'check_write_access' ),
			)
		);
	}

	/**
	 * Read gate: the export must be enabled; a configured token must match.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function check_read_access( \WP_REST_Request $request ) {
		if ( ! Settings::media_enabled() ) {
			return new \WP_Error(
				'nvoos_forge_bridge_media_disabled',
				__( 'The media inventory is disabled in Settings → Forge Bridge.', 'nvoos-forge-bridge' ),
				array( 'status' => 403 )
			);
		}

		$expected = Settings::media_token();
		if ( '' === $expected ) {
			return true;
		}

		$provided = (string) $request->get_header( 'x-forge-media-token' );
		if ( '' === $provided ) {
			$authorization = (string) $request->get_header( 'authorization' );
			if ( 0 === stripos( $authorization, 'bearer ' ) ) {
				$provided = substr( $authorization, 7 );
			}
		}

		if ( '' !== trim( $provided ) && hash_equals( $expected, trim( $provided ) ) ) {
			return true;
		}

		return new \WP_Error(
			'nvoos_forge_bridge_media_forbidden',
			__( 'A valid media token is required.', 'nvoos-forge-bridge' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Write gate: alt text is an editorial edit, so it needs a real user.
	 *
	 * @return true|\WP_Error
	 */
	public function check_write_access() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error(
				'nvoos_forge_bridge_media_write_forbidden',
				__( 'You need the upload_files capability to update alt text.', 'nvoos-forge-bridge' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * The bounded, filtered inventory.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_media( \WP_REST_Request $request ) {
		$inventory = self::inventory();

		$attached = (string) $request->get_param( 'attached' );
		$min      = (int) $request->get_param( 'min_width' );

		$items = array_values(
			array_filter(
				$inventory['items'],
				static function ( $item ) use ( $attached, $min ) {
					if ( $min > 0 && (int) $item['width'] < $min ) {
						return false;
					}
					if ( 'only' === $attached ) {
						return (int) $item['parent'] > 0;
					}
					if ( 'none' === $attached ) {
						return 0 === (int) $item['parent'];
					}
					return true;
				}
			)
		);

		$total  = count( $items );
		$page   = max( 1, (int) $request->get_param( 'page' ) );
		$per    = (int) $request->get_param( 'per_page' );
		$offset = ( $page - 1 ) * $per;
		$slice  = array_slice( $items, $offset, $per );

		return new \WP_REST_Response(
			array(
				'available'   => true,
				'enabled'     => true,
				'count'       => count( $slice ),
				'total'       => $total,
				'page'        => $page,
				'perPage'     => $per,
				'truncated'   => (bool) $inventory['truncated'],
				'generatedAt' => $inventory['generatedAt'],
				'items'       => $slice,
			),
			200
		);
	}

	/**
	 * The cached full inventory. Bounded by MAX_ITEMS.
	 *
	 * @return array{items: array<int, array<string, mixed>>, truncated: bool, generatedAt: string}
	 */
	private static function inventory(): array {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && isset( $cached['items'] ) ) {
			return $cached;
		}

		$posts = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => self::MAX_ITEMS + 1,
				// Newest-first: when the library outgrows MAX_ITEMS the cap must
				// drop the OLDEST attachments, never the images an editor uploaded
				// today. A manifest that hides new work is worse than one that
				// omits a 2021 product shot.
				'orderby'                => 'ID',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => true,
			)
		);

		$truncated = count( $posts ) > self::MAX_ITEMS;
		if ( $truncated ) {
			$posts = array_slice( $posts, 0, self::MAX_ITEMS );
		}

		$uploads = wp_get_upload_dir();
		$base    = isset( $uploads['baseurl'] ) ? trailingslashit( (string) $uploads['baseurl'] ) : '';
		$items   = array();

		foreach ( $posts as $post ) {
			// Mime matching in WP_Query is exact-match per string, so filter
			// here: every registered image type is covered, whatever a site
			// uploaded (jpeg, png, webp, avif, svg).
			if ( 0 !== strpos( (string) $post->post_mime_type, 'image/' ) ) {
				continue;
			}

			$id     = (int) $post->ID;
			$meta   = wp_get_attachment_metadata( $id );
			$width  = is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0;
			$height = is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0;
			$url    = (string) wp_get_attachment_url( $id );
			$path   = '';
			if ( '' !== $url && '' !== $base && 0 === strpos( $url, $base ) ) {
				$path = substr( $url, strlen( $base ) );
			}

			$parent      = (int) $post->post_parent;
			$parent_type = $parent > 0 ? (string) get_post_type( $parent ) : '';
			$parent_name = $parent > 0 ? (string) get_the_title( $parent ) : '';
			$categories  = array();
			if ( $parent > 0 && taxonomy_exists( 'product_cat' ) ) {
				$terms = get_the_terms( $parent, 'product_cat' );
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						$categories[] = (string) $term->name;
					}
				}
			}

			$tags = array();
			foreach ( get_object_taxonomies( 'attachment' ) as $taxonomy ) {
				$terms = get_the_terms( $id, $taxonomy );
				if ( ! is_array( $terms ) ) {
					continue;
				}
				foreach ( $terms as $term ) {
					$tags[] = (string) $term->name;
				}
			}
			$tags = array_values( array_unique( $tags ) );

			$items[] = array(
				'id'               => $id,
				'url'              => $url,
				'path'             => $path,
				'width'            => $width,
				'height'           => $height,
				'mime'             => (string) $post->post_mime_type,
				'bytes'            => self::bytes( $id ),
				'alt'              => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'title'            => (string) get_the_title( $id ),
				'caption'          => (string) $post->post_excerpt,
				'parent'           => $parent,
				'parentTitle'      => $parent_name,
				'parentType'       => $parent_type,
				'parentCategories' => array_values( array_unique( $categories ) ),
				'orientation'      => self::orientation( $width, $height ),
				'tags'             => $tags,
				'modified'         => (string) get_post_modified_time( 'c', true, $id ),
			);
		}

		$payload = array(
			'items'       => $items,
			'truncated'   => $truncated,
			'generatedAt' => gmdate( 'c' ),
		);

		set_transient( self::CACHE_KEY, $payload, self::CACHE_TTL );

		return $payload;
	}

	/**
	 * On-disk size of an attachment, or 0 when the file is not readable
	 * (a CDN-backed library, or a restored database without its uploads).
	 *
	 * @param int $id Attachment id.
	 * @return int
	 */
	private static function bytes( int $id ): int {
		$file = (string) get_attached_file( $id );
		if ( '' === $file || ! is_readable( $file ) ) {
			return 0;
		}
		$size = filesize( $file );
		return false === $size ? 0 : (int) $size;
	}

	/**
	 * Portrait / landscape / square, from the stored dimensions.
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return string
	 */
	private static function orientation( int $width, int $height ): string {
		if ( $width < 1 || $height < 1 ) {
			return 'unknown';
		}
		if ( $width === $height ) {
			return 'square';
		}
		return $width > $height ? 'landscape' : 'portrait';
	}

	/**
	 * Write alt text for a bounded set of attachments.
	 *
	 * Body: `{ "items": [ { "id": 123, "alt": "Model wearing …" } ] }`.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_alt( \WP_REST_Request $request ) {
		$items = $request->get_param( 'items' );
		if ( ! is_array( $items ) || array() === $items ) {
			return new \WP_Error(
				'nvoos_forge_bridge_media_alt_invalid',
				__( 'Provide a non-empty "items" array of { id, alt }.', 'nvoos-forge-bridge' ),
				array( 'status' => 400 )
			);
		}

		$updated = 0;
		$skipped = 0;
		$errors  = array();

		foreach ( array_slice( $items, 0, self::MAX_ALT_UPDATES ) as $item ) {
			$id = is_array( $item ) && isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			if ( $id < 1 || 'attachment' !== get_post_type( $id ) ) {
				++$skipped;
				continue;
			}

			$alt = is_array( $item ) && isset( $item['alt'] ) ? sanitize_text_field( (string) $item['alt'] ) : '';
			if ( '' === $alt ) {
				++$skipped;
				continue;
			}

			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
			++$updated;
		}

		if ( $updated > 0 ) {
			self::flush();
		}

		return new \WP_REST_Response(
			array(
				'updated' => $updated,
				'skipped' => $skipped,
				'errors'  => $errors,
			),
			200
		);
	}
}
