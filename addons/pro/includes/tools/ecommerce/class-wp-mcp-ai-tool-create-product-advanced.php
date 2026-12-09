<?php
/**
 * Advanced Product Creation Tool
 *
 * Creates WooCommerce products with comprehensive meta data including
 * variations, attributes, galleries, and all product settings.
 *
 * @package WP_MCP_AI_Pro
 * @since 1.1.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tool for creating advanced WooCommerce products.
 *
 * Supports:
 * - Simple and variable products
 * - Product attributes and variations
 * - Image galleries
 * - Stock management
 * - Pricing (regular, sale)
 * - Categories and tags
 * - Product meta data
 *
 * @since 1.1.0
 */
class WP_MCP_AI_Tool_Create_Product_Advanced implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Result of the last variation build.
	 *
	 * @var array
	 */
	protected $variation_result = array(
		'created' => 0,
		'errors'  => array(),
	);

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * Check if this tool is available.
	 *
	 * @since 1.1.0
	 *
	 * @return bool True if WooCommerce is active and toolkit is enabled.
	 */
	public static function is_available() {
		// Check if WooCommerce is active.
		if ( ! class_exists( 'WooCommerce' ) ) {
			return false;
		}

		// Check if base version.
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return false;
		}

		// Check if e-commerce toolkit is enabled.
		return function_exists( 'wp_mcp_ai_is_ecommerce_toolkit_enabled' ) && wp_mcp_ai_is_ecommerce_toolkit_enabled();
	}

	/**
	 * Get the reason why this tool is unavailable.
	 *
	 * @since 1.1.0
	 *
	 * @return string Reason message.
	 */
	public static function get_unavailable_reason() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return __( 'Advanced product creation requires WooCommerce to be installed and activated.', 'mcp-ai-wpoos-pro' );
		}

		if ( function_exists( 'wp_mcp_ai_is_ecommerce_toolkit_enabled' ) && ! wp_mcp_ai_is_ecommerce_toolkit_enabled() ) {
			return __( 'E-commerce toolkit is not enabled. Please enable it in plugin settings.', 'mcp-ai-wpoos-pro' );
		}

		return __( 'Advanced product creation tool is not available.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'create_product_advanced';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Create Advanced WooCommerce Product', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Create a WooCommerce product with comprehensive settings including variations, attributes, galleries, stock management, and all product meta data. Supports simple and variable products.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Creating a WooCommerce product with variations, attributes, galleries, stock, and full meta in one call.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Editing existing products or bulk imports; use woo_products to update and import_products_csv for CSV files.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'woo_products', 'import_products_csv', 'bulk_update_products' ),
			'notes'           => __( 'Supports simple and variable products; variation data requires the product type to be variable.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Get the parameters schema.
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'name'              => array(
					'type'        => 'string',
					'description' => __( 'Product name (required)', 'mcp-ai-wpoos-pro' ),
					'minLength'   => 1,
					'maxLength'   => 200,
				),
				'type'              => array(
					'type'        => 'string',
					'description' => __( 'Product type: simple, variable, grouped, external', 'mcp-ai-wpoos-pro' ),
					'enum'        => array( 'simple', 'variable', 'grouped', 'external' ),
					'default'     => 'simple',
				),
				'status'            => array(
					'type'        => 'string',
					'description' => __( 'Product status: publish, draft, private', 'mcp-ai-wpoos-pro' ),
					'enum'        => array( 'publish', 'draft', 'private' ),
					'default'     => 'draft',
				),
				'description'       => array(
					'type'        => 'string',
					'description' => __( 'Full product description (supports HTML)', 'mcp-ai-wpoos-pro' ),
				),
				'short_description' => array(
					'type'        => 'string',
					'description' => __( 'Short product description', 'mcp-ai-wpoos-pro' ),
					'maxLength'   => 500,
				),
				'sku'               => array(
					'type'        => 'string',
					'description' => __( 'Product SKU/reference code', 'mcp-ai-wpoos-pro' ),
					'maxLength'   => 100,
				),
				'regular_price'     => array(
					'type'        => 'number',
					'description' => __( 'Regular price (numeric value)', 'mcp-ai-wpoos-pro' ),
					'minimum'     => 0,
				),
				'sale_price'        => array(
					'type'        => 'number',
					'description' => __( 'Sale price (numeric value, must be less than regular price)', 'mcp-ai-wpoos-pro' ),
					'minimum'     => 0,
				),
				'manage_stock'      => array(
					'type'        => 'boolean',
					'description' => __( 'Whether to manage stock for this product', 'mcp-ai-wpoos-pro' ),
					'default'     => false,
				),
				'stock_quantity'    => array(
					'type'        => 'integer',
					'description' => __( 'Stock quantity (required if manage_stock is true)', 'mcp-ai-wpoos-pro' ),
					'minimum'     => 0,
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'stock_status'      => array(
					'type'        => 'string',
					'description' => __( 'Stock status', 'mcp-ai-wpoos-pro' ),
					'enum'        => array( 'instock', 'outofstock', 'onbackorder' ),
					'default'     => 'instock',
				),
				'categories'        => array(
					'type'        => 'array',
					'description' => __( 'Array of category names or IDs', 'mcp-ai-wpoos-pro' ),
					'items'       => array(
						'oneOf' => array(
							array( 'type' => 'string' ),
							array( 'type' => 'integer' ),
						),
					),
				),
				'tags'              => array(
					'type'        => 'array',
					'description' => __( 'Array of tag names', 'mcp-ai-wpoos-pro' ),
					'items'       => array(
						'type' => 'string',
					),
				),
				'images'            => array(
					'type'        => 'array',
					'description' => __( 'Array of image URLs or attachment IDs. First image becomes featured image.', 'mcp-ai-wpoos-pro' ),
					'items'       => array(
						'oneOf' => array(
							array( 'type' => 'string' ),
							array( 'type' => 'integer' ),
						),
					),
				),
				'attributes'        => array(
					'type'        => 'array',
					'description' => __( 'Product attributes for variable products', 'mcp-ai-wpoos-pro' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'name'      => array( 'type' => 'string' ),
							'options'   => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'visible'   => array(
								'type'    => 'boolean',
								'default' => true,
							),
							'variation' => array(
								'type'    => 'boolean',
								'default' => false,
							),
						),
						'required'   => array( 'name', 'options' ),
					),
				),
				'variations'        => array(
					'type'        => 'array',
					'description' => __( 'Variation rows for a variable product. Each row sets one combination of the parent attributes, with its own price, SKU, image and meta.', 'mcp-ai-wpoos-pro' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'attributes'    => array(
								'type'                 => 'object',
								'description'          => __( 'Attribute values keyed by attribute name or taxonomy, e.g. { "pa_color": "ash", "pa_size": "m" }.', 'mcp-ai-wpoos-pro' ),
								'additionalProperties' => array( 'type' => 'string' ),
							),
							'regular_price' => array(
								'type'    => 'number',
								'minimum' => 0,
							),
							'sale_price'    => array(
								'type'    => 'number',
								'minimum' => 0,
							),
							'sku'           => array( 'type' => 'string' ),
							'image_id'      => array(
								'type'    => 'integer',
								'minimum' => 0,
							),
							'stock_status'  => array(
								'type' => 'string',
								'enum' => array( 'instock', 'outofstock', 'onbackorder' ),
							),
							'meta'          => array(
								'type'                 => 'object',
								'additionalProperties' => true,
							),
						),
						'required'   => array( 'attributes' ),
					),
				),
				'meta'              => array(
					'type'                 => 'object',
					'description'          => __( 'Product meta key/value pairs, for example the drop quota fields _dapper_drop_quota, _dapper_drop_sold and _dapper_drop_week.', 'mcp-ai-wpoos-pro' ),
					'additionalProperties' => true,
				),
				'weight'            => array(
					'type'        => 'number',
					'description' => __( 'Product weight', 'mcp-ai-wpoos-pro' ),
					'minimum'     => 0,
				),
				'dimensions'        => array(
					'type'        => 'object',
					'description' => __( 'Product dimensions', 'mcp-ai-wpoos-pro' ),
					'properties'  => array(
						'length' => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'width'  => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'height' => array(
							'type'    => 'number',
							'minimum' => 0,
						),
					),
				),
				'downloadable'      => array(
					'type'        => 'boolean',
					'description' => __( 'Whether the product is downloadable', 'mcp-ai-wpoos-pro' ),
					'default'     => false,
				),
				'virtual'           => array(
					'type'        => 'boolean',
					'description' => __( 'Whether the product is virtual (no shipping)', 'mcp-ai-wpoos-pro' ),
					'default'     => false,
				),
				'tax_status'        => array(
					'type'        => 'string',
					'description' => __( 'Tax status', 'mcp-ai-wpoos-pro' ),
					'enum'        => array( 'taxable', 'shipping', 'none' ),
					'default'     => 'taxable',
				),
				'featured'          => array(
					'type'        => 'boolean',
					'description' => __( 'Whether to mark product as featured', 'mcp-ai-wpoos-pro' ),
					'default'     => false,
				),
			),
			'required'   => array( 'name' ),
		);
	}

	/**
	 * Get capability flags.
	 *
	 * @return array<string>
	 */
	public function get_capability_flags() {
		return array(
			'pro',
			'database-write',
			'requires-plugin',
		);
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		// Check permissions.
		$current_user_id = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();

		if ( ! $current_user_id || ! user_can( $current_user_id, 'manage_woocommerce' ) ) {
			return new WP_Error(
				'wp_mcp_ai_forbidden',
				__( 'You do not have permission to create products.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Check if WooCommerce is active.
		if ( ! self::is_available() ) {
			return new WP_Error(
				'woocommerce_not_active',
				self::get_unavailable_reason()
			);
		}

		// Validate required fields.
		if ( empty( $arguments['name'] ) ) {
			return new WP_Error(
				'missing_name',
				__( 'Product name is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Sanitize inputs.
		$product_data = $this->sanitize_product_data( $arguments );

		// Create the product.
		$product_id = $this->create_woocommerce_product( $product_data, $current_user_id );

		if ( is_wp_error( $product_id ) ) {
			return $product_id;
		}

		// Get the created product for response.
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return new WP_Error(
				'product_creation_failed',
				__( 'Product was created but could not be retrieved.', 'mcp-ai-wpoos-pro' )
			);
		}

		return array(
			'success'    => true,
			'product_id' => $product_id,
			'product'    => array(
				'id'        => $product->get_id(),
				'name'      => $product->get_name(),
				'type'      => $product->get_type(),
				'status'    => $product->get_status(),
				'sku'       => $product->get_sku(),
				'price'     => $product->get_price(),
				'permalink' => $product->get_permalink(),
				'edit_url'  => admin_url( 'post.php?post=' . $product_id . '&action=edit' ),
			),
			'variations' => array(
				'created' => (int) $this->variation_result['created'],
				'errors'  => $this->variation_result['errors'],
			),
			'message'    => sprintf(
				/* translators: %s: Product name */
				__( 'Product "%s" created successfully.', 'mcp-ai-wpoos-pro' ),
				$product->get_name()
			),
		);
	}

	/**
	 * Sanitize product data.
	 *
	 * @param array $arguments Raw arguments.
	 * @return array Sanitized data.
	 */
	protected function sanitize_product_data( $arguments ) {
		$data = array();

		// Basic fields.
		$data['name']              = sanitize_text_field( $arguments['name'] );
		$data['type']              = isset( $arguments['type'] ) ? sanitize_text_field( $arguments['type'] ) : 'simple';
		$data['status']            = isset( $arguments['status'] ) ? sanitize_text_field( $arguments['status'] ) : 'draft';
		$data['description']       = isset( $arguments['description'] ) ? wp_kses_post( $arguments['description'] ) : '';
		$data['short_description'] = isset( $arguments['short_description'] ) ? wp_kses_post( $arguments['short_description'] ) : '';
		$data['sku']               = isset( $arguments['sku'] ) ? sanitize_text_field( $arguments['sku'] ) : '';

		// Pricing.
		$data['regular_price'] = isset( $arguments['regular_price'] ) ? floatval( $arguments['regular_price'] ) : 0;
		$data['sale_price']    = isset( $arguments['sale_price'] ) ? floatval( $arguments['sale_price'] ) : 0;

		// Stock.
		$data['manage_stock']   = isset( $arguments['manage_stock'] ) ? (bool) $arguments['manage_stock'] : false;
		$data['stock_quantity'] = isset( $arguments['stock_quantity'] ) ? absint( $arguments['stock_quantity'] ) : 0;
		$data['stock_status']   = isset( $arguments['stock_status'] ) ? sanitize_text_field( $arguments['stock_status'] ) : 'instock';

		// Taxonomy.
		$data['categories'] = isset( $arguments['categories'] ) ? (array) $arguments['categories'] : array();
		$data['tags']       = isset( $arguments['tags'] ) ? array_map( 'sanitize_text_field', (array) $arguments['tags'] ) : array();

		// Images.
		$data['images'] = isset( $arguments['images'] ) ? (array) $arguments['images'] : array();

		// Attributes.
		$data['attributes'] = isset( $arguments['attributes'] ) ? (array) $arguments['attributes'] : array();

		// Variations.
		$data['variations'] = isset( $arguments['variations'] ) ? (array) $arguments['variations'] : array();

		// Product meta.
		$data['meta'] = isset( $arguments['meta'] ) && is_array( $arguments['meta'] ) ? $arguments['meta'] : array();

		// Physical properties.
		$data['weight']     = isset( $arguments['weight'] ) ? floatval( $arguments['weight'] ) : 0;
		$data['dimensions'] = isset( $arguments['dimensions'] ) ? (array) $arguments['dimensions'] : array();

		// Product properties.
		$data['downloadable'] = isset( $arguments['downloadable'] ) ? (bool) $arguments['downloadable'] : false;
		$data['virtual']      = isset( $arguments['virtual'] ) ? (bool) $arguments['virtual'] : false;
		$data['tax_status']   = isset( $arguments['tax_status'] ) ? sanitize_text_field( $arguments['tax_status'] ) : 'taxable';
		$data['featured']     = isset( $arguments['featured'] ) ? (bool) $arguments['featured'] : false;

		return $data;
	}

	/**
	 * Create WooCommerce product.
	 *
	 * @param array $data Product data.
	 * @param int   $user_id User ID.
	 * @return int|WP_Error Product ID or error.
	 */
	protected function create_woocommerce_product( $data, $user_id ) {
		$this->variation_result = array(
			'created' => 0,
			'errors'  => array(),
		);

		// Create product object based on type.
		$product_class = 'WC_Product_' . ucfirst( $data['type'] );

		if ( ! class_exists( $product_class ) ) {
			return new WP_Error(
				'invalid_product_type',
				sprintf(
					/* translators: %s: Product type */
					__( 'Invalid product type: %s', 'mcp-ai-wpoos-pro' ),
					$data['type']
				)
			);
		}

		$product = new $product_class();

		// Set basic data.
		$product->set_name( $data['name'] );
		$product->set_status( $data['status'] );
		$product->set_description( $data['description'] );
		$product->set_short_description( $data['short_description'] );

		if ( ! empty( $data['sku'] ) ) {
			$product->set_sku( $data['sku'] );
		}

		// Set pricing.
		if ( $data['regular_price'] > 0 ) {
			$product->set_regular_price( $data['regular_price'] );
		}

		if ( $data['sale_price'] > 0 && $data['sale_price'] < $data['regular_price'] ) {
			$product->set_sale_price( $data['sale_price'] );
		}

		// Set stock.
		$product->set_manage_stock( $data['manage_stock'] );
		if ( $data['manage_stock'] ) {
			$product->set_stock_quantity( $data['stock_quantity'] );
		}
		$product->set_stock_status( $data['stock_status'] );

		// Set properties.
		$product->set_downloadable( $data['downloadable'] );
		$product->set_virtual( $data['virtual'] );
		$product->set_tax_status( $data['tax_status'] );
		$product->set_featured( $data['featured'] );

		// Set weight and dimensions.
		if ( $data['weight'] > 0 ) {
			$product->set_weight( $data['weight'] );
		}

		if ( ! empty( $data['dimensions'] ) ) {
			if ( isset( $data['dimensions']['length'] ) ) {
				$product->set_length( $data['dimensions']['length'] );
			}
			if ( isset( $data['dimensions']['width'] ) ) {
				$product->set_width( $data['dimensions']['width'] );
			}
			if ( isset( $data['dimensions']['height'] ) ) {
				$product->set_height( $data['dimensions']['height'] );
			}
		}

		// Save the product.
		$product_id = $product->save();

		if ( ! $product_id ) {
			return new WP_Error(
				'product_save_failed',
				__( 'Failed to save product.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Set author.
		wp_update_post(
			array(
				'ID'          => $product_id,
				'post_author' => $user_id,
			)
		);

		// Set product meta (quota, drop markers, Printful blank).
		if ( ! empty( $data['meta'] ) ) {
			foreach ( $data['meta'] as $meta_key => $meta_value ) {
				if ( ! is_string( $meta_key ) || '' === $meta_key ) {
					continue;
				}

				update_post_meta(
					$product_id,
					sanitize_key( $meta_key ),
					is_scalar( $meta_value ) ? sanitize_text_field( (string) $meta_value ) : $meta_value
				);
			}
		}

		// Set categories.
		if ( ! empty( $data['categories'] ) ) {
			$category_ids = $this->process_categories( $data['categories'] );
			if ( ! empty( $category_ids ) ) {
				wp_set_object_terms( $product_id, $category_ids, 'product_cat' );
			}
		}

		// Set tags.
		if ( ! empty( $data['tags'] ) ) {
			wp_set_object_terms( $product_id, $data['tags'], 'product_tag' );
		}

		// Set images.
		if ( ! empty( $data['images'] ) ) {
			$this->process_images( $product_id, $data['images'] );
		}

		// Set attributes and variations for variable products.
		if ( 'variable' === $data['type'] ) {
			if ( ! empty( $data['attributes'] ) ) {
				$this->process_attributes( $product_id, $data['attributes'] );
			}

			if ( ! empty( $data['variations'] ) ) {
				$this->variation_result = $this->process_variations( $product_id, $data['variations'] );
			}
		}

		return $product_id;
	}

	/**
	 * Process category names/IDs.
	 *
	 * @param array $categories Category names or IDs.
	 * @return array Category IDs.
	 */
	protected function process_categories( $categories ) {
		$category_ids = array();

		foreach ( $categories as $category ) {
			if ( is_numeric( $category ) ) {
				// It's an ID.
				$category_ids[] = absint( $category );
			} else {
				// It's a name - find or create.
				$term = get_term_by( 'name', $category, 'product_cat' );

				if ( ! $term ) {
					// Create the category.
					$result = wp_insert_term( $category, 'product_cat' );
					if ( ! is_wp_error( $result ) ) {
						$category_ids[] = $result['term_id'];
					}
				} else {
					$category_ids[] = $term->term_id;
				}
			}
		}

		return $category_ids;
	}

	/**
	 * Process product images.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $images Image URLs or attachment IDs.
	 * @return void
	 */
	protected function process_images( $product_id, $images ) {
		$gallery_ids = array();

		foreach ( $images as $index => $image ) {
			$attachment_id = 0;

			if ( is_numeric( $image ) ) {
				// It's an attachment ID.
				$attachment_id = absint( $image );
			} elseif ( filter_var( $image, FILTER_VALIDATE_URL ) ) {
				// It's a URL - download it.
				$attachment_id = $this->download_image( $image, $product_id );
			}

			if ( $attachment_id ) {
				if ( 0 === $index ) {
					// First image is featured image.
					set_post_thumbnail( $product_id, $attachment_id );
				} else {
					// Rest go to gallery.
					$gallery_ids[] = $attachment_id;
				}
			}
		}

		// Set gallery images.
		if ( ! empty( $gallery_ids ) ) {
			update_post_meta( $product_id, '_product_image_gallery', implode( ',', $gallery_ids ) );
		}
	}

	/**
	 * Download image from URL.
	 *
	 * @param string $url Image URL.
	 * @param int    $product_id Product ID.
	 * @return int|false Attachment ID or false on failure.
	 */
	protected function download_image( $url, $product_id ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_sideload_image( $url, $product_id, null, 'id' );

		if ( is_wp_error( $attachment_id ) ) {
			return false;
		}

		return $attachment_id;
	}

	/**
	 * Process product attributes.
	 *
	 * Taxonomy attributes store term IDs; custom attributes store names. Names
	 * were previously passed for both, which leaves a variable product with no
	 * usable taxonomy options and therefore no variations.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $attributes Attributes data.
	 * @return void
	 */
	protected function process_attributes( $product_id, $attributes ) {
		$product_attributes = array();
		$position           = 0;

		foreach ( $attributes as $attribute_data ) {
			if ( empty( $attribute_data['name'] ) || empty( $attribute_data['options'] ) ) {
				continue;
			}

			$name        = sanitize_text_field( $attribute_data['name'] );
			$is_taxonomy = taxonomy_exists( $name );
			$options     = array_map( 'sanitize_text_field', (array) $attribute_data['options'] );

			if ( $is_taxonomy ) {
				$options = $this->ensure_attribute_terms( $name, $options );
			}

			$attribute = new WC_Product_Attribute();
			$attribute->set_name( $name );
			$attribute->set_options( $options );
			$attribute->set_visible( isset( $attribute_data['visible'] ) ? (bool) $attribute_data['visible'] : true );
			$attribute->set_variation( isset( $attribute_data['variation'] ) ? (bool) $attribute_data['variation'] : false );
			$attribute->set_position( $position++ );

			$product_attributes[] = $attribute;
		}

		$product = wc_get_product( $product_id );
		if ( $product ) {
			$product->set_attributes( $product_attributes );
			$product->save();
		}
	}

	/**
	 * Ensure every option exists as a term and return the term IDs.
	 *
	 * @param string $taxonomy Attribute taxonomy.
	 * @param array  $options  Option names.
	 * @return array Term IDs.
	 */
	protected function ensure_attribute_terms( $taxonomy, $options ) {
		$term_ids = array();

		foreach ( $options as $option ) {
			$term = get_term_by( 'slug', sanitize_title( $option ), $taxonomy );

			if ( ! $term ) {
				$term = get_term_by( 'name', $option, $taxonomy );
			}

			if ( ! $term ) {
				$created = wp_insert_term( $option, $taxonomy );

				if ( ! is_wp_error( $created ) ) {
					$term_ids[] = (int) $created['term_id'];
				}

				continue;
			}

			$term_ids[] = (int) $term->term_id;
		}

		return $term_ids;
	}

	/**
	 * Map colour slugs to attachment IDs using the product's own images.
	 *
	 * A POD mockup is named for the colour it shows
	 * (`unisex-staple-t-shirt-heather-clay-front-…`), so the parent product's
	 * featured and gallery images are enough to give every variation the image
	 * of its own colourway. Without this a variation carries no image and the
	 * storefront falls back to the featured image for every thumbnail.
	 *
	 * Matching is against the product's own `pa_color` slugs, longest first, so
	 * a short slug such as `black` cannot claim a `vintage-black` image.
	 *
	 * @since 1.2.33
	 *
	 * @param int $product_id Product ID.
	 * @return array<string,int> Colour slug => attachment ID.
	 */
	protected function derive_variation_images( $product_id ) {
		$terms = get_the_terms( $product_id, 'pa_color' );

		if ( ! is_array( $terms ) || empty( $terms ) ) {
			return array();
		}

		$slugs = array();

		foreach ( $terms as $term ) {
			if ( isset( $term->slug ) && '' !== $term->slug ) {
				$slugs[] = (string) $term->slug;
			}
		}

		if ( empty( $slugs ) ) {
			return array();
		}

		usort(
			$slugs,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);

		$ids = array( (int) get_post_meta( $product_id, '_thumbnail_id', true ) );

		foreach ( explode( ',', (string) get_post_meta( $product_id, '_product_image_gallery', true ) ) as $id ) {
			$ids[] = (int) $id;
		}

		$map = array();

		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			$url = wp_get_attachment_url( $id );

			if ( ! $url ) {
				continue;
			}

			$url = strtolower( $url );

			foreach ( $slugs as $slug ) {
				if ( false !== strpos( $url, '-' . $slug . '-' ) ) {
					$map[ $slug ] = $id;
					break;
				}
			}
		}

		return $map;
	}

	/**
	 * Create the variation rows for a variable product.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $variations Variation rows.
	 * @return array { created, errors }
	 */
	protected function process_variations( $product_id, $variations ) {
		$result = array(
			'created' => 0,
			'errors'  => array(),
		);

		$product = wc_get_product( $product_id );

		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			$result['errors'][] = __( 'Variations require a variable product.', 'mcp-ai-wpoos-pro' );
			return $result;
		}

		$colour_images = $this->derive_variation_images( $product_id );

		foreach ( $variations as $row ) {
			if ( ! is_array( $row ) || empty( $row['attributes'] ) || ! is_array( $row['attributes'] ) ) {
				$result['errors'][] = __( 'Skipped a variation without attributes.', 'mcp-ai-wpoos-pro' );
				continue;
			}

			$attributes = array();

			foreach ( $row['attributes'] as $key => $value ) {
				$resolved = $this->resolve_variation_attribute( $key, $value );

				if ( '' !== $resolved['key'] ) {
					$attributes[ $resolved['key'] ] = $resolved['value'];
				}
			}

			if ( empty( $attributes ) ) {
				$result['errors'][] = __( 'Skipped a variation with no resolvable attributes.', 'mcp-ai-wpoos-pro' );
				continue;
			}

			try {
				$variation = new WC_Product_Variation();
				$variation->set_parent_id( $product_id );
				$variation->set_attributes( $attributes );

				if ( isset( $row['regular_price'] ) && '' !== $row['regular_price'] ) {
					$variation->set_regular_price( wc_format_decimal( $row['regular_price'] ) );
				}

				if ( isset( $row['sale_price'] ) && '' !== $row['sale_price'] ) {
					$variation->set_sale_price( wc_format_decimal( $row['sale_price'] ) );
				}

				if ( ! empty( $row['sku'] ) ) {
					$variation->set_sku( sanitize_text_field( $row['sku'] ) );
				}

				$image_id = ! empty( $row['image_id'] ) ? absint( $row['image_id'] ) : 0;

				if ( ! $image_id && isset( $attributes['pa_color'], $colour_images[ $attributes['pa_color'] ] ) ) {
					$image_id = (int) $colour_images[ $attributes['pa_color'] ];
				}

				if ( $image_id ) {
					$variation->set_image_id( $image_id );
				}

				$status = isset( $row['stock_status'] ) ? sanitize_key( $row['stock_status'] ) : 'instock';

				if ( ! in_array( $status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
					$status = 'instock';
				}

				$variation->set_stock_status( $status );

				if ( ! empty( $row['meta'] ) && is_array( $row['meta'] ) ) {
					foreach ( $row['meta'] as $meta_key => $meta_value ) {
						$variation->update_meta_data(
							sanitize_key( $meta_key ),
							is_scalar( $meta_value ) ? sanitize_text_field( (string) $meta_value ) : $meta_value
						);
					}
				}

				$variation_id = $variation->save();

				if ( $variation_id ) {
					++$result['created'];
				}
			} catch ( Exception $e ) {
				$result['errors'][] = $e->getMessage();
			}
		}

		WC_Product_Variable::sync( $product_id );
		WC_Product_Variable::sync_stock_status( $product_id );
		wc_delete_product_transients( $product_id );

		return $result;
	}

	/**
	 * Normalise one variation attribute to Woo's meta key and value form.
	 *
	 * @param string $key   Attribute name or taxonomy.
	 * @param string $value Option name or slug.
	 * @return array { key, value }
	 */
	protected function resolve_variation_attribute( $key, $value ) {
		$name  = sanitize_text_field( preg_replace( '/^attribute_/', '', (string) $key ) );
		$value = sanitize_text_field( (string) $value );

		if ( taxonomy_exists( $name ) ) {
			$term = get_term_by( 'slug', sanitize_title( $value ), $name );

			if ( ! $term ) {
				$term = get_term_by( 'name', $value, $name );
			}

			if ( ! $term ) {
				$created = wp_insert_term( $value, $name );

				if ( is_wp_error( $created ) ) {
					return array( 'key' => '', 'value' => '' );
				}

				$term = get_term( (int) $created['term_id'], $name );
			}

			if ( ! $term || is_wp_error( $term ) ) {
				return array( 'key' => '', 'value' => '' );
			}

			return array(
				'key'   => 'attribute_' . $name,
				'value' => $term->slug,
			);
		}

		return array(
			'key'   => 'attribute_' . sanitize_title( $name ),
			'value' => sanitize_title( $value ),
		);
	}
}
