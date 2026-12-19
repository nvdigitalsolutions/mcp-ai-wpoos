<?php
/**
 * Comprehensive Graphic Editor Plus tool with local and AI-powered operations.
 *
 * Combines the best of both worlds:
 * - Local operations using WordPress Image Editor (ImageMagick/GD)
 * - AI-powered operations using Gemini for intelligent transformations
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

require_once WP_MCP_AI_PATH . 'includes/interfaces/interface-wp-mcp-ai-tool.php';
require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-image-base.php';
require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-gemini-client.php';

/**
 * Graphic Editor Plus - Comprehensive graphic editing tool.
 *
 * Operations supported:
 *
 * LOCAL OPERATIONS (Fast, no API cost):
 * - add_logo: Overlay logo with content-aware placement, safe-zone insets and duplicate-logo detection
 * - resize_graphic: Smart resize with format conversion
 * - expand_scene: Canvas expansion with background color
 *
 * AI-POWERED OPERATIONS (Intelligent, using Gemini):
 * - ai_enhance: AI-powered photo enhancement
 * - ai_style: Change image style (watercolor, sketch, etc.)
 * - ai_background: Remove or change background
 * - ai_retouch: General AI-powered retouching and edits
 */
class WP_MCP_AI_Tool_Graphic_Editor_Plus extends WP_MCP_AI_Tool_Image_Base implements WP_MCP_AI_Tool_Usage_Guidance_Interface, WP_MCP_AI_Tool_Rules_Interface {

	/**
	 * Corner positions considered for automatic logo placement, in tie-break order.
	 *
	 * Lower-right and upper-left are the conventional attribution corners; ties
	 * follow this order so placement stays consistent across a batch.
	 */
	const LOGO_CORNERS = array( 'bottom-right', 'top-left', 'bottom-left', 'top-right' );

	/**
	 * Canonical anchor positions for dynamic logo placement, as fractions of the
	 * available travel inside the safe rectangle (x: 0 = flush with the left safe
	 * edge, 1 = flush with the right; y: 0 = top, 1 = bottom).
	 *
	 * Ordered so ties keep the legacy house-corner preference (bottom-right
	 * first), then the edge midpoints, then the canvas centre. Auto placement
	 * also samples a 5x5 grid (see get_logo_candidate_anchors()) so the logo can
	 * land at any calm, high-contrast spot rather than only at a preset corner.
	 */
	const LOGO_ANCHORS = array(
		'bottom-right'  => array( 1.0, 1.0 ),
		'top-left'      => array( 0.0, 0.0 ),
		'bottom-left'   => array( 0.0, 1.0 ),
		'top-right'     => array( 1.0, 0.0 ),
		'top-center'    => array( 0.5, 0.0 ),
		'bottom-center' => array( 0.5, 1.0 ),
		'middle-left'   => array( 0.0, 0.5 ),
		'middle-right'  => array( 1.0, 0.5 ),
		'center'        => array( 0.5, 0.5 ),
	);

	/**
	 * Multipliers for the busyness-driven logo size ladder (largest first).
	 *
	 * Applied to the requested logo_scale in auto placement: 0.20 on a 1080 px
	 * canvas gives 216 -> 180 -> 162 px. The logo steps down a rung when no
	 * candidate anchor can pass the legibility gates at the larger size, so
	 * busy or tight artwork gets a smaller mark instead of an unreadable one.
	 */
	const LOGO_SCALE_LADDER = array( 1.0, 0.8333, 0.75 );

	/**
	 * Largest share of the logo box that may depart from the box median before
	 * a size rung fails (a headline, product edge or wordmark crossing the logo).
	 */
	const LOGO_RUNG_MAX_CONFLICT = 0.10;

	/**
	 * Highest 0-10 clutter score a logo box may carry for a size rung to pass.
	 */
	const LOGO_RUNG_MAX_BUSYNESS = 4.5;

	/**
	 * Preferred WCAG contrast ratio for a passing logo box (AA text target;
	 * logos usually contain a wordmark).
	 */
	const LOGO_RUNG_TARGET_CONTRAST = 4.5;

	/**
	 * WCAG 2.1 SC 1.4.11 non-text contrast minimum accepted as the gate floor.
	 */
	const LOGO_RUNG_FLOOR_CONTRAST = 3.0;

	/**
	 * Brand-hierarchy roles accepted by add_logo.
	 *
	 * - primary:   the featured/vendor brand. Keeps the requested size and the
	 *              neutral content-aware placement.
	 * - secondary: a stockist, retailer or attribution signature. Starts one
	 *              step smaller (partner-logo guidance keeps secondary marks
	 *              25-40% smaller than the primary), prefers the quiet lower
	 *              perimeter and never receives the mirror-lockup bonus, so the
	 *              featured brand stays the visual highlight of the ad.
	 */
	const LOGO_ROLES = array( 'primary', 'secondary' );

	/**
	 * Size factor applied to a secondary logo's requested scale (25% smaller).
	 */
	const LOGO_SECONDARY_SCALE_RATIO = 0.75;

	/**
	 * Cost penalty for top-row anchors when logo_role is secondary, so the
	 * supporting mark settles on the lower perimeter unless the top is clearly
	 * cleaner (a headline or hero brand usually owns the top).
	 */
	const LOGO_SECONDARY_TOP_PENALTY = 0.35;

	/**
	 * Extra cost penalty for interior anchors when logo_role is secondary.
	 */
	const LOGO_SECONDARY_INTERIOR_PENALTY = 0.2;

	/**
	 * Lower-perimeter anchor priority for a secondary logo (footer corners first).
	 *
	 * A retailer/stockist signature belongs on the footer: the bottom-row anchors
	 * are tried at the preferred 4.5:1 target and then at the 3:1 floor before any
	 * top-row or interior anchor is considered, so the supporting mark stays on
	 * the quiet lower perimeter instead of jumping to the top of the artwork just
	 * because the top corner is brighter.
	 */
	const LOGO_SECONDARY_ANCHORS = array( 'bottom-right', 'bottom-left', 'bottom-center' );

	/**
	 * Maximum per-channel distance from the border-median background colour for
	 * a pixel to count as background (solid-background detection).
	 */
	const LOGO_BG_TOL = 12;

	/**
	 * Minimum share of near-background pixels on every edge strip for a
	 * whole-canvas solid background (with a flat border).
	 */
	const LOGO_BG_WHOLE_EDGE = 0.90;

	/**
	 * Maximum mean channel deviation of the border strips for a whole-canvas
	 * solid background — textured paper borders fail this flatness gate.
	 */
	const LOGO_BG_WHOLE_MAX_DEV = 1.5;

	/**
	 * Minimum share of near-background pixels across the canvas for a partial
	 * solid background (product/photo region on a solid frame).
	 */
	const LOGO_BG_PARTIAL_COVERAGE = 0.35;

	/**
	 * Near-background share for a single edge, corner or full row strip to count
	 * as solid background.
	 */
	const LOGO_BG_PARTIAL_EDGE = 0.90;

	/**
	 * Near-background share for a corner to count as a solid corner.
	 */
	const LOGO_BG_CORNER_SHARE = 0.90;

	/**
	 * Maximum logo-box collision share accepted inside a clean solid patch (the
	 * solid-patch rescue picks only boxes at or below this).
	 */
	const LOGO_BG_SOLID_CONFLICT = 0.02;

	/**
	 * Minimum vertical overlap share of the smaller logo box before two marks
	 * on the same row are treated as side-by-side co-brands.
	 */
	const LOGO_SEPARATION_ROW_OVERLAP = 0.35;

	/**
	 * Symmetric corner pairs allowed to share a row (equal-standing lockup
	 * corners); any other same-row side-by-side pair is rejected.
	 */
	const LOGO_SYMMETRIC_PAIRS = array(
		array( 'top-left', 'top-right' ),
		array( 'bottom-left', 'bottom-right' ),
	);

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'graphic_editor_plus';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Graphic Editor Plus', 'mcp-ai-wpoos' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Comprehensive graphic editing tool with both local operations (content-aware logo overlay with dynamic candidate-grid placement and safe-zone insets, smart resize, canvas expansion) and AI-powered features (style transfer, background removal, intelligent enhancement). Use local operations for speed and AI operations for intelligent transformations.', 'mcp-ai-wpoos' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Combined local and Gemini-powered edits: logo overlay, smart resize, canvas expansion, style transfer, and background removal.', 'mcp-ai-wpoos' ),
			'when_not_to_use' => __( 'Simple single-operation edits; use resize_image, crop_image, or convert_image_format for predictable local-only results.', 'mcp-ai-wpoos' ),
			'related_tools'   => array( 'resize_image', 'crop_image', 'convert_image_format', 'remove_image_background', 'analyze_image' ),
			'notes'           => __( 'For add_logo, leave logo_position=auto so the content-aware candidate search scores a 9-anchor + 5x5 grid of logo boxes (corner, edge-midpoint and interior spots) for clutter, logo-box collision and WCAG contrast — biased by AI vision (analyze_image, when a vision provider is configured) which also detects logos/wordmarks already baked into the image and skips duplicate overlays. The chosen anchor is returned in placement.anchor so placement can drift from a preset corner to the calmest spot. In auto placement a busyness-driven size ladder then evaluates the requested logo_scale and two smaller rungs (x0.83 and x0.75, for example 216 -> 180 -> 162 px on a 1080 px canvas) and keeps the largest rung whose best anchor passes the legibility gates: logo-box collision <= 10%, clutter <= 4.5/10, and WCAG contrast >= 4.5:1 preferred (3:1 non-text floor). The rungs tried and why one was chosen are returned in placement.scale_ladder and placement.scale_reason; logo_scale and placement.scale_used report the effective scale. Set logo_size_ladder=false to lock the requested size (explicit positions always keep it). Use logo_position=custom with logo_anchor {"x":0..1,"y":0..1} (fractions of the safe area) or a named anchor (top-left, top-center, top-right, middle-left, center, middle-right, bottom-left, bottom-center, bottom-right) to pin a spot. For co-branded artwork use logo_role: primary for the featured/vendor brand and secondary for a retailer/stockist signature — a secondary logo starts 25% smaller (0.75x the requested scale), tries the bottom-row anchors at the 4.5:1 contrast target and then at the 3:1 non-text floor before any top-row or interior anchor, and never takes the mirror-lockup bonus, so the featured brand stays the visual highlight; add the primary logo first and pass its anchor in logo_reserved_corners when adding the secondary mark. Pass logo_allowed_anchors (named anchors or fractional "x,y" keys such as "0.75,0.00") to restrict the auto search to a whitelist while the busyness size ladder still runs. Two logos of equal standing can both use the primary role with logo_reserved_corners so they form a balanced, symmetric lockup. A safe inset (about 10% of the shorter side; larger top/bottom margins on 9:16 formats) keeps logos off the canvas edge. Keep logo_scale within 0.05-0.10 (5-10% of image width) for watermarks. On artwork with a solid or flat background (packshots, solid-colour frames) add_logo detects the background (placement.background) and, when the default box collides with content, rescues placement to the cleanest low-collision patch (placement.solid_zone=true). When adding a second mark, pass the first logo box in logo_avoid_boxes so same-row side-by-side logos are rejected unless they are symmetric corners with at least one logo-height of clear space (placement.separation reports enforced or relaxed). AI operations require a Gemini model and may incur provider calls.', 'mcp-ai-wpoos' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_tool_rules() {
		return array(
			'parameter_constraints' => array(
				'required_fields' => array( 'operation' ),
				'optional_fields' => array(
					'attachment_id',
					'file_id',
					'url',
					'image_url',
					'image_data',
					'operation',
					'logo_attachment_id',
					'logo_url',
					'logo_position',
					'logo_anchor',
					'logo_role',
					'logo_scale',
					'logo_size_ladder',
					'logo_margin',
					'logo_safe_inset',
					'logo_brand_name',
					'logo_vision_analysis',
					'logo_duplicate_check',
					'logo_reserved_corners',
					'logo_allowed_anchors',
					'logo_avoid_boxes',
					'target_width',
					'target_height',
					'output_format',
					'maintain_ratio',
					'quality',
					'expand_direction',
					'expand_pixels',
					'background_color',
					'prompt',
					'model',
					'aspect_ratio',
				),
			),
			'timeout_constraints'   => array(
				'recommended_timeout' => 60,
				'max_execution_time'  => 120,
			),
			'dependencies'          => array(
				'required' => array(),
				'optional' => array( 'analyze_image' ),
			),
			'orchestration_hints'   => array(
				'can_run_parallel' => true,
				'requires_lock'    => false,
				'idempotent'       => true,
			),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array_merge(
				$this->get_source_parameters_schema(),
				array(
					'operation'             => array(
						'type'        => 'string',
						'description' => __( 'Operation to perform. LOCAL: add_logo, resize_graphic, expand_scene. AI-POWERED: ai_enhance, ai_style, ai_background, ai_retouch', 'mcp-ai-wpoos' ),
						'enum'        => array(
							'add_logo',
							'resize_graphic',
							'expand_scene',
							'ai_enhance',
							'ai_style',
							'ai_background',
							'ai_retouch',
						),
					),
					// Logo parameters (for add_logo operation).
					'logo_attachment_id'    => array(
						'type'        => 'integer',
						'description' => __( 'Attachment ID of logo image. Required for add_logo.', 'mcp-ai-wpoos' ),
						'minimum'     => 1,
						'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
					),
					'logo_url'              => array(
						'type'        => 'string',
						'description' => __( 'URL of logo image. Alternative to logo_attachment_id.', 'mcp-ai-wpoos' ),
						'format'      => 'uri',
					),
					'logo_position'         => array(
						'type'        => 'string',
						'description' => __( 'Logo position: auto (content-aware search over a 9-anchor + 5x5 candidate grid — scores every candidate logo box for clutter, logo-box collision and WCAG contrast, biased by AI vision when available — so the logo lands on the calmest, most legible spot instead of only a preset corner), top-left, top-center, top-right, middle-left, center, middle-right, bottom-left, bottom-center, bottom-right, or custom (use logo_anchor). Default: auto', 'mcp-ai-wpoos' ),
						'enum'        => array( 'auto', 'top-left', 'top-center', 'top-right', 'middle-left', 'center', 'middle-right', 'bottom-left', 'bottom-center', 'bottom-right', 'custom' ),
						'default'     => 'auto',
					),
					'logo_anchor'           => array(
						'type'        => 'object',
						'description' => __( 'Custom logo anchor used when logo_position is "custom": fractions of the available travel inside the safe area (0 = flush with the left/top safe edge, 1 = flush with the right/bottom safe edge). The safe inset is still honoured. Example: {"x":0,"y":1} is the bottom-left anchor.', 'mcp-ai-wpoos' ),
						'properties'  => array(
							'x' => array(
								'type'    => 'number',
								'minimum' => 0,
								'maximum' => 1,
							),
							'y' => array(
								'type'    => 'number',
								'minimum' => 0,
								'maximum' => 1,
							),
						),
						'required'    => array( 'x', 'y' ),
					),
					'logo_role'             => array(
						'type'        => 'string',
						'description' => __( 'Brand-hierarchy role of the logo. primary (default): the featured/vendor brand — keeps the requested size and neutral placement. secondary: a supporting stockist, retailer or attribution mark — starts 25% smaller (0.75x logo_scale; partner-logo guidance keeps secondary marks 25-40% smaller than the primary), prefers the quiet lower perimeter (bottom-row anchors are tried at the 4.5:1 contrast target and then at the 3:1 non-text floor before any top-row or interior anchor) and does not take the mirror-lockup bonus, so the featured brand stays the visual highlight. Add the primary logo first, then pass its anchor in logo_reserved_corners for the secondary mark.', 'mcp-ai-wpoos' ),
						'enum'        => array( 'primary', 'secondary' ),
						'default'     => 'primary',
					),
					'logo_scale'            => array(
						'type'        => 'number',
						'description' => __( 'Logo scale relative to image width (0.05-0.5). 0.05-0.10 matches common social-media watermark sizing (5-10% of the post width); larger display marks (0.15-0.20) are stepped down automatically by the busyness-driven size ladder in auto placement. Default: 0.10', 'mcp-ai-wpoos' ),
						'minimum'     => 0.05,
						'maximum'     => 0.5,
						'default'     => 0.10,
					),
					'logo_size_ladder'      => array(
						'type'        => 'boolean',
						'description' => __( 'Auto placement only: step the logo down a busyness-driven size ladder (100% -> 83% -> 75% of the role-adjusted logo_scale, for example 216 -> 180 -> 162 px on a 1080 px canvas) until the best anchor passes the legibility gates — logo-box collision <= 10% of the box, clutter <= 4.5/10 and WCAG contrast >= 4.5:1 preferred (3:1 non-text floor). The rungs tried, the chosen rung and the reason are reported in placement.scale_ladder and placement.scale_reason. Explicit positions keep the requested size. Default: true', 'mcp-ai-wpoos' ),
						'default'     => true,
					),
					'logo_margin'           => array(
						'type'        => 'integer',
						'description' => __( 'Extra margin in pixels from the edge. The effective margin is max(logo_margin, safe inset) so the logo never sits flush against the canvas edge. Default: 20', 'mcp-ai-wpoos' ),
						'minimum'     => 0,
						'maximum'     => 500,
						'default'     => 20,
					),
					'logo_safe_inset'       => array(
						'type'        => 'integer',
						'description' => __( 'Minimum clear distance in pixels from every canvas edge. When omitted, a safe zone is enforced automatically: 10% of the shorter side on standard formats, with larger top/bottom margins (12% of height) and a wider right margin on vertical 9:16 formats. Set to 0 to disable the safe zone and use logo_margin only.', 'mcp-ai-wpoos' ),
						'minimum'     => 0,
						'maximum'     => 500,
					),
					'logo_brand_name'       => array(
						'type'        => 'string',
						'description' => __( 'Optional brand name the logo represents (for example "Pepe Jeans"). Used by the duplicate-logo check to detect a matching logo or wordmark already embedded in the source image. Defaults to the logo attachment title, alt text, or filename.', 'mcp-ai-wpoos' ),
					),
					'logo_vision_analysis'  => array(
						'type'        => 'boolean',
						'description' => __( 'Use AI vision (analyze_image tool) when a vision provider is configured to pick the calmest logo placement and detect logos/wordmarks already present in the image. Falls back to local corner analysis when vision is unavailable. Default: true', 'mcp-ai-wpoos' ),
						'default'     => true,
					),
					'logo_duplicate_check'  => array(
						'type'        => 'boolean',
						'description' => __( 'Before overlaying, check (via AI vision when available) whether the source image already contains a matching brand logo or wordmark. When a match is found the overlay is skipped and the source attachment is returned with skipped=true. Default: true', 'mcp-ai-wpoos' ),
						'default'     => true,
					),
					'logo_reserved_corners' => array(
						'type'        => 'array',
						'description' => __( 'Positions already taken by another logo, for example the house logo added in a previous call. Auto placement skips them and, for a primary logo, prefers the mirror anchor so two logos of equal standing form a balanced, symmetric lockup (house mark top-left, brand mark top-right at the same height); a secondary logo ignores the mirror bonus and settles on the quiet lower perimeter instead.', 'mcp-ai-wpoos' ),
						'items'       => array(
							'type' => 'string',
							'enum' => array( 'top-left', 'top-center', 'top-right', 'middle-left', 'center', 'middle-right', 'bottom-left', 'bottom-center', 'bottom-right' ),
						),
						'maxItems'    => 9,
					),
					'logo_allowed_anchors'  => array(
						'type'        => 'array',
						'description' => __( 'Auto placement only: restrict the logo search to these anchors while keeping the busyness-driven size ladder and legibility gates. Each entry is a named anchor (top-left, top-center, top-right, middle-left, center, middle-right, bottom-left, bottom-center, bottom-right) or a fractional key "x,y" in 0..1 fractions of the safe travel, matching the 5x5 grid (for example "0.75,0.00" is the top-right grid point). Reserved corners are skipped; when no allowed anchor passes the gates the lowest-cost rung at the allowed anchors is used. Use it for art direction — for example ["top-right"] for the vendor brand lane or ["bottom-right","bottom-left"] for a retailer signature.', 'mcp-ai-wpoos' ),
						'items'       => array( 'type' => 'string' ),
						'maxItems'    => 25,
					),
					'logo_avoid_boxes'      => array(
						'type'        => 'array',
						'description' => __( 'Auto placement only: bounding boxes (in source-image pixels) of logos or wordmarks already on the artwork — typically the coordinates, logo_width and logo_height returned by the previous add_logo call for the primary brand logo. Each entry is {x, y, width, height, anchor_key?} where anchor_key is the anchor the mark was placed at (for example "top-center" or "bottom-right"). Candidates on the same row as an avoid box are rejected unless the two anchors form a symmetric corner pair (top-left/top-right or bottom-left/bottom-right) with at least one logo-height of clear space between them; same-row side-by-side co-brands are never placed ad hoc. Pass it with logo_role=secondary so the retailer signature settles on a separate row from the vendor brand; placement.separation reports enforced, relaxed or none.', 'mcp-ai-wpoos' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'x'          => array(
									'type'    => 'integer',
									'minimum' => 0,
									'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
								),
								'y'          => array(
									'type'    => 'integer',
									'minimum' => 0,
									'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
								),
								'width'      => array(
									'type'    => 'integer',
									'minimum' => 1,
									'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
								),
								'height'     => array(
									'type'    => 'integer',
									'minimum' => 1,
									'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
								),
								'anchor_key' => array( 'type' => 'string' ),
							),
							'required'   => array( 'x', 'y', 'width', 'height' ),
						),
						'maxItems'    => 10,
					),
					// Resize parameters (for resize_graphic operation).
					'target_width'          => array(
						'type'        => 'integer',
						'description' => __( 'Target width in pixels for resize_graphic.', 'mcp-ai-wpoos' ),
						'minimum'     => 1,
						'maximum'     => 10000,
					),
					'target_height'         => array(
						'type'        => 'integer',
						'description' => __( 'Target height in pixels for resize_graphic.', 'mcp-ai-wpoos' ),
						'minimum'     => 1,
						'maximum'     => 10000,
					),
					'output_format'         => array(
						'type'        => 'string',
						'description' => __( 'Output format: png, jpg, webp. Default: png', 'mcp-ai-wpoos' ),
						'enum'        => array( 'png', 'jpg', 'jpeg', 'webp' ),
						'default'     => 'png',
					),
					'maintain_ratio'        => array(
						'type'        => 'boolean',
						'description' => __( 'Maintain aspect ratio when resizing. Default: true', 'mcp-ai-wpoos' ),
						'default'     => true,
					),
					'quality'               => array(
						'type'        => 'integer',
						'description' => __( 'Output quality for JPG/WebP (1-100). Default: 90', 'mcp-ai-wpoos' ),
						'minimum'     => 1,
						'maximum'     => 100,
						'default'     => 90,
					),
					// Expand scene parameters (for expand_scene operation).
					'expand_direction'      => array(
						'type'        => 'string',
						'description' => __( 'Expansion direction: all, top, bottom, left, right, horizontal, vertical. Default: all', 'mcp-ai-wpoos' ),
						'enum'        => array( 'all', 'top', 'bottom', 'left', 'right', 'horizontal', 'vertical' ),
						'default'     => 'all',
					),
					'expand_pixels'         => array(
						'type'        => 'integer',
						'description' => __( 'Pixels to expand. Default: 50', 'mcp-ai-wpoos' ),
						'minimum'     => 1,
						'maximum'     => 2000,
						'default'     => 50,
					),
					'background_color'      => array(
						'type'        => 'string',
						'description' => __( 'Background color (hex like #FF0000 or "transparent"). Default: transparent', 'mcp-ai-wpoos' ),
						'default'     => 'transparent',
					),
					// AI operation parameters (for AI-powered operations).
					'prompt'                => array(
						'type'        => 'string',
						'description' => __( 'Instruction for AI operations (ai_enhance, ai_style, ai_background, ai_retouch). Examples: "remove background", "convert to watercolor", "enhance brightness"', 'mcp-ai-wpoos' ),
					),
					'model'                 => array(
						'type'        => 'string',
						'description' => __( 'Gemini model for AI operations. Default: gemini-nano-banana-2.1', 'mcp-ai-wpoos' ),
						'default'     => 'gemini-nano-banana-2.1',
					),
					'aspect_ratio'          => array(
						'type'        => 'string',
						'description' => __( 'Aspect ratio for AI operations: 1:1, 16:9, 4:3, 3:2, 9:16. Default: 1:1', 'mcp-ai-wpoos' ),
						'enum'        => array( '1:1', '16:9', '4:3', '3:2', '2:3', '9:16', '3:4' ),
						'default'     => '1:1',
					),
				)
			),
			'required'             => array( 'operation' ),
			'additionalProperties' => false,
		);
	}


	/**

	 * Get extended tool definition including toolkit metadata.
	 *
	 * @since 1.1.0
	 *
	 * @return array Tool definition with metadata.
	 */
	public function get_definition() {

		return array(

			'name'                  => $this->get_name(),

			'description'           => $this->get_description(),

			'toolkit'               => 'media_processing',

			'pattern_compatibility' => array( 'sequential' ),

			'profession_tags'       => array( 'graphic_designer', 'photographer' ),

			'risk_level'            => 'standard',

		);
	}


	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array(
			'requires-capability',  // Requires upload_files capability.
			'write',                // Creates new media files.
			'mixed-mode',           // Some operations local, some use external APIs.
			'idempotent',           // Can be called multiple times safely.
			'performance-impact',   // Large images may temporarily affect performance.
			'pro-tool',             // Available only in full/pro version.
		);
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context including user_id.
	 * @return array|WP_Error Tool results or error.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$user_id   = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : 0;
		$has_token = ! empty( $context['token_authenticated'] );

		if ( ! $user_id && ! $has_token ) {
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You must be authenticated to use Graphic Editor Plus.', 'mcp-ai-wpoos' ), array( 'status' => rest_authorization_required_code() ) );
		}

		if ( $user_id && ! user_can( $user_id, 'upload_files' ) ) {
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to edit images.', 'mcp-ai-wpoos' ) );
		}

		if ( $user_id && is_multisite() && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
			return new WP_Error( 'wp_mcp_ai_wrong_site', __( 'You do not have access to this site.', 'mcp-ai-wpoos' ) );
		}

		// Get operation type.
		$operation = isset( $arguments['operation'] ) ? sanitize_text_field( $arguments['operation'] ) : '';

		$valid_operations = array( 'add_logo', 'resize_graphic', 'expand_scene', 'ai_enhance', 'ai_style', 'ai_background', 'ai_retouch' );
		if ( ! in_array( $operation, $valid_operations, true ) ) {
			return new WP_Error( 'wp_mcp_ai_invalid_operation', __( 'Invalid operation. Must be: add_logo, resize_graphic, expand_scene, ai_enhance, ai_style, ai_background, or ai_retouch.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
		}

		// Enrich arguments with metadata from context messages if available.
		$arguments = $this->enrich_arguments_from_messages( $arguments, $context );

		// Route to appropriate handler.
		$local_operations = array( 'add_logo', 'resize_graphic', 'expand_scene' );
		$ai_operations    = array( 'ai_enhance', 'ai_style', 'ai_background', 'ai_retouch' );

		if ( in_array( $operation, $local_operations, true ) ) {
			return $this->execute_local_operation( $operation, $arguments, $user_id, $context );
		} elseif ( in_array( $operation, $ai_operations, true ) ) {
			return $this->execute_ai_operation( $operation, $arguments, $user_id, $context );
		}

		return new WP_Error( 'wp_mcp_ai_invalid_operation', __( 'Operation not implemented.', 'mcp-ai-wpoos' ), array( 'status' => 500 ) );
	}

	/**
	 * Execute local operation (no AI, uses WordPress Image Editor).
	 *
	 * @param string $operation Operation name.
	 * @param array  $arguments Tool arguments.
	 * @param int    $user_id   User ID.
	 * @param array  $context   Execution context.
	 * @return array|WP_Error Tool results or error.
	 */
	protected function execute_local_operation( $operation, $arguments, $user_id, $context = array() ) {
		switch ( $operation ) {
			case 'add_logo':
				return $this->execute_add_logo( $arguments, $user_id, $context );
			case 'resize_graphic':
				return $this->execute_resize_graphic( $arguments, $user_id );
			case 'expand_scene':
				return $this->execute_expand_scene( $arguments, $user_id );
			default:
				return new WP_Error( 'wp_mcp_ai_invalid_operation', __( 'Unknown local operation.', 'mcp-ai-wpoos' ) );
		}
	}

	/**
	 * Execute AI-powered operation (uses Gemini).
	 *
	 * @param string $operation Operation name.
	 * @param array  $arguments Tool arguments.
	 * @param int    $user_id   User ID.
	 * @param array  $context   Execution context.
	 * @return array|WP_Error Tool results or error.
	 */
	protected function execute_ai_operation( $operation, $arguments, $user_id, $context ) {
		// Validate that prompt is provided for AI operations.
		if ( empty( $arguments['prompt'] ) ) {
			return new WP_Error( 'wp_mcp_ai_missing_prompt', __( 'AI operations require a prompt parameter describing the desired transformation.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
		}

		// Build intelligent prompt based on operation type.
		$base_prompt = sanitize_textarea_field( $arguments['prompt'] );
		$prompt      = $this->build_ai_prompt( $operation, $base_prompt );

		// Get source image.
		$source_image = $this->get_source_image_for_ai( $arguments, $user_id );
		if ( is_wp_error( $source_image ) ) {
			return $source_image;
		}

		// Get AI parameters.
		$model        = isset( $arguments['model'] ) ? sanitize_text_field( $arguments['model'] ) : 'gemini-nano-banana-2.1';
		$aspect_ratio = isset( $arguments['aspect_ratio'] ) ? sanitize_text_field( $arguments['aspect_ratio'] ) : '1:1';
		$mime_type    = isset( $arguments['output_format'] ) ? 'image/' . sanitize_text_field( $arguments['output_format'] ) : 'image/png';

		// Call Gemini for image editing.
		$client  = new WP_MCP_AI_Gemini_Client();
		$options = array(
			'model'        => $model,
			'aspect_ratio' => $aspect_ratio,
			'mime_type'    => $mime_type,
			'source_image' => $source_image,
		);

		$image = $client->edit_image( $prompt, $options );

		if ( is_wp_error( $image ) ) {
			return $image;
		}

		if ( empty( $image['image'] ) ) {
			return new WP_Error( 'wp_mcp_ai_empty_response', __( 'AI returned an empty image response.', 'mcp-ai-wpoos' ) );
		}

		// Store the result as an attachment.
		$file_name = isset( $arguments['file_name'] ) ? sanitize_file_name( $arguments['file_name'] ) : '';
		$storage   = $this->store_ai_image_result( $image, $file_name, $prompt, $user_id, $operation );

		if ( is_wp_error( $storage ) ) {
			return $storage;
		}

		$message = sprintf(
			/* translators: 1: operation name, 2: prompt */
			__( 'Successfully applied %1$s using AI: "%2$s"', 'mcp-ai-wpoos' ),
			str_replace( '_', ' ', $operation ),
			$base_prompt
		);

		$result = array(
			'attachment_id' => $storage['attachment_id'],
			'url'           => $storage['url'],
			'file_name'     => $storage['file_name'],
			'mime_type'     => $storage['mime_type'],
			'bytes'         => $storage['bytes'],
			'title'         => $storage['title'],
			'operation'     => $operation,
			'prompt'        => $prompt,
			'model'         => $model,
			'text'          => $message,
			'message'       => $message,
		);

		/**
		 * Filter the AI operation result.
		 *
		 * @param array $result    Result array.
		 * @param array $arguments Tool arguments.
		 */
		return apply_filters( 'wp_mcp_ai_graphic_editor_plus_ai_result', $result, $arguments );
	}

	/**
	 * Build intelligent prompt for AI operations.
	 *
	 * @param string $operation Operation name.
	 * @param string $base_prompt User's prompt.
	 * @return string Enhanced prompt.
	 */
	protected function build_ai_prompt( $operation, $base_prompt ) {
		$prompts = array(
			'ai_enhance'    => sprintf( 'Enhance this image: %s. Improve quality, lighting, and details while maintaining the original subject.', $base_prompt ),
			'ai_style'      => sprintf( 'Transform this image style: %s. Apply the artistic style or effect described.', $base_prompt ),
			'ai_background' => sprintf( 'Modify the background: %s. Change or remove the background as instructed while keeping the main subject.', $base_prompt ),
			'ai_retouch'    => sprintf( 'Retouch and edit this image: %s. Make the modifications described.', $base_prompt ),
		);

		return isset( $prompts[ $operation ] ) ? $prompts[ $operation ] : $base_prompt;
	}

	/**
	 * Get source image for AI operations.
	 *
	 * @param array $arguments Tool arguments.
	 * @param int   $user_id   User ID.
	 * @return array|WP_Error Source image data or error.
	 */
	protected function get_source_image_for_ai( $arguments, $user_id ) {
		// This would use the same logic as the edit_gemini_image tool.
		// For now, return a placeholder structure.
		$image_editor = $this->load_source_image( $arguments, $user_id );
		if ( is_wp_error( $image_editor ) ) {
			return $image_editor;
		}

		// Get image as base64.
		$temp_file   = wp_tempnam();
		$save_result = $image_editor->save( $temp_file );

		if ( is_wp_error( $save_result ) ) {
			return $save_result;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local plugin or temp file; WP_Filesystem is not available in this REST/cron/tool execution context.
		$image_data = file_get_contents( $temp_file );
		wp_delete_file( $temp_file );

		if ( isset( $image_editor->temp_file ) ) {
			$this->delete_temp_file( $image_editor->temp_file );
		}

		if ( false === $image_data ) {
			return new WP_Error( 'wp_mcp_ai_read_failed', __( 'Failed to read image data.', 'mcp-ai-wpoos' ) );
		}

		return array(
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64_encode used to encode binary image data for API transmission, not for obfuscation.
			'data'      => base64_encode( $image_data ),
			// WP_Image_Editor::get_mime_type() is protected; use the MIME type returned
			// by save(), which provides the same value via the public 'mime-type' key.
			'mime_type' => isset( $save_result['mime-type'] ) ? $save_result['mime-type'] : '',
		);
	}

	/**
	 * Store AI-generated image as attachment.
	 *
	 * @param array  $image     Image data from Gemini.
	 * @param string $file_name Optional file name.
	 * @param string $prompt    Prompt used.
	 * @param int    $user_id   User ID.
	 * @param string $operation Operation name.
	 * @return array|WP_Error Storage result or error.
	 */
	protected function store_ai_image_result( $image, $file_name, $prompt, $user_id, $operation ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- base64_decode used to decode binary image/file data received from the API, not for code obfuscation.
		$image_data = base64_decode( $image['image'] );

		if ( false === $image_data ) {
			return new WP_Error( 'wp_mcp_ai_decode_failed', __( 'Failed to decode AI image data.', 'mcp-ai-wpoos' ) );
		}

		// Generate filename.
		if ( empty( $file_name ) ) {
			$file_name = sanitize_title( substr( $prompt, 0, 50 ) ) . '-' . $operation;
		}

		$mime_type = isset( $image['mime_type'] ) ? $image['mime_type'] : 'image/png';
		$extension = str_replace( 'image/', '', $mime_type );
		$file_name = $file_name . '.' . $extension;

		// Save to uploads directory.
		$upload_dir = wp_upload_dir();
		$file_path  = $upload_dir['path'] . '/' . wp_unique_filename( $upload_dir['path'], $file_name );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing to WordPress uploads directory (wp_upload_dir() path); never to plugin directory. WP_Filesystem is not available in this REST/cron/tool execution context.
		$saved = file_put_contents( $file_path, $image_data );

		if ( false === $saved ) {
			return new WP_Error( 'wp_mcp_ai_save_failed', __( 'Failed to save AI-generated image.', 'mcp-ai-wpoos' ) );
		}

		// Create attachment.
		$attachment = array(
			'guid'           => $upload_dir['url'] . '/' . basename( $file_path ),
			'post_mime_type' => $mime_type,
			'post_title'     => sanitize_text_field( $prompt ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attach_id = wp_insert_attachment( $attachment, $file_path, 0, true );

		if ( is_wp_error( $attach_id ) ) {
			wp_delete_file( $file_path );
			return $attach_id;
		}

		// Generate metadata.
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$attach_data = wp_generate_attachment_metadata( $attach_id, $file_path );
		wp_update_attachment_metadata( $attach_id, $attach_data );

		return array(
			'attachment_id' => $attach_id,
			'url'           => wp_get_attachment_url( $attach_id ),
			'file_name'     => basename( $file_path ),
			'mime_type'     => $mime_type,
			'bytes'         => filesize( $file_path ),
			'title'         => get_the_title( $attach_id ),
		);
	}

	/**
	 * Execute add logo operation (LOCAL, with optional AI-vision placement).
	 *
	 * @param array $arguments Tool arguments.
	 * @param int   $user_id   User ID.
	 * @param array $context   Execution context.
	 * @return array|WP_Error Tool results or error.
	 */
	protected function execute_add_logo( $arguments, $user_id, $context = array() ) {
		// Load source image.
		$image_editor = $this->load_source_image( $arguments, $user_id );
		if ( is_wp_error( $image_editor ) ) {
			return $image_editor;
		}

		// Load logo image.
		$logo_args = array();
		if ( isset( $arguments['logo_attachment_id'] ) ) {
			$logo_args['attachment_id'] = absint( $arguments['logo_attachment_id'] );
		} elseif ( isset( $arguments['logo_url'] ) ) {
			$logo_args['url'] = esc_url_raw( $arguments['logo_url'] );
		} else {
			if ( isset( $image_editor->temp_file ) ) {
				$this->delete_temp_file( $image_editor->temp_file );
			}
			return new WP_Error( 'wp_mcp_ai_missing_logo', __( 'Either logo_attachment_id or logo_url must be specified for add_logo operation.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
		}

		$logo_editor = $this->load_source_image( $logo_args, $user_id );
		if ( is_wp_error( $logo_editor ) ) {
			if ( isset( $image_editor->temp_file ) ) {
				$this->delete_temp_file( $image_editor->temp_file );
			}
			return $logo_editor;
		}

		// Get parameters.
		$raw_position       = isset( $arguments['logo_position'] ) ? strtolower( trim( sanitize_text_field( (string) $arguments['logo_position'] ) ) ) : 'auto';
		$anchor_fraction    = $this->normalise_anchor_fraction( isset( $arguments['logo_anchor'] ) ? $arguments['logo_anchor'] : null );
		$requested_position = 'auto';

		if ( 'auto' !== $raw_position ) {
			$anchor_name = $this->normalise_anchor_name( $raw_position );
			if ( '' !== $anchor_name ) {
				$requested_position = $anchor_name;
			} elseif ( 'custom' === $raw_position && null !== $anchor_fraction ) {
				$requested_position = 'custom';
			}
		}

		$logo_role = isset( $arguments['logo_role'] ) ? $this->normalise_logo_role( $arguments['logo_role'] ) : 'primary';
		$scale     = isset( $arguments['logo_scale'] ) ? floatval( $arguments['logo_scale'] ) : 0.10;
		$margin    = isset( $arguments['logo_margin'] ) ? absint( $arguments['logo_margin'] ) : 20;
		$scale     = max( 0.05, min( 0.5, $scale ) );

		// Supporting marks (retailer/stockist signatures) start smaller than the
		// featured brand — partner-logo guidance keeps secondary marks 25-40% smaller.
		$input_scale = $scale;
		$role_factor = ( 'secondary' === $logo_role ) ? self::LOGO_SECONDARY_SCALE_RATIO : 1.0;
		if ( $role_factor < 1.0 ) {
			$scale = round( max( 0.05, min( 0.5, $scale * $role_factor ) ), 4 );
		}

		$use_size_ladder = ! array_key_exists( 'logo_size_ladder', $arguments ) || (bool) $arguments['logo_size_ladder'];

		$safe_inset_override = null;
		if ( array_key_exists( 'logo_safe_inset', $arguments ) && null !== $arguments['logo_safe_inset'] && '' !== $arguments['logo_safe_inset'] ) {
			$safe_inset_override = absint( $arguments['logo_safe_inset'] );
		}

		$use_vision = ! array_key_exists( 'logo_vision_analysis', $arguments ) || (bool) $arguments['logo_vision_analysis'];
		$use_vision = (bool) apply_filters( 'wp_mcp_ai_graphic_editor_logo_vision_enabled', $use_vision, $arguments );

		$duplicate_check = ! array_key_exists( 'logo_duplicate_check', $arguments ) || (bool) $arguments['logo_duplicate_check'];

		// Corners already taken by another logo (e.g. the house mark) — auto skips them so the lockup stays balanced.
		$reserved_corners = array();
		if ( isset( $arguments['logo_reserved_corners'] ) && is_array( $arguments['logo_reserved_corners'] ) ) {
			foreach ( $arguments['logo_reserved_corners'] as $reserved_corner ) {
				$reserved_corner = $this->normalise_anchor_name( (string) $reserved_corner );
				if ( '' !== $reserved_corner ) {
					$reserved_corners[] = $reserved_corner;
				}
			}
			$reserved_corners = array_values( array_unique( $reserved_corners ) );
		}

		// Optional art-direction whitelist: auto placement only searches these
		// anchors (named anchors or fractional "x,y" grid keys) while the size
		// ladder and legibility gates still run.
		$allowed_anchors = array();
		if ( isset( $arguments['logo_allowed_anchors'] ) && is_array( $arguments['logo_allowed_anchors'] ) ) {
			$allowed_anchors = $this->normalise_allowed_anchor_list( $arguments['logo_allowed_anchors'] );
		}

		// Bounding boxes of marks already on the artwork (typically the vendor
		// brand logo added in a previous call). Auto placement rejects candidates
		// on the same row unless the pair is a spaced symmetric corner lockup.
		$avoid_boxes = array();
		if ( isset( $arguments['logo_avoid_boxes'] ) && is_array( $arguments['logo_avoid_boxes'] ) ) {
			$avoid_boxes = $this->normalise_avoid_boxes( $arguments['logo_avoid_boxes'] );
		}

		// Get image dimensions.
		$image_size = $image_editor->get_size();
		$logo_size  = $logo_editor->get_size();

		// Safe insets are needed before scoring candidate corners.
		$insets = $this->calculate_safe_insets( $image_size, $safe_inset_override );

		// Requested logo dimensions; explicit positions use these directly.
		$desired_logo    = $this->calculate_logo_dimensions( $image_size, $logo_size, $scale );
		$new_logo_width  = (int) $desired_logo['width'];
		$new_logo_height = (int) $desired_logo['height'];
		$effective_scale = $scale;

		$placement = array(
			'mode'                 => 'auto' === $requested_position ? 'auto' : 'fixed',
			'source'               => 'auto' === $requested_position ? 'heuristic' : 'explicit',
			'position'             => $requested_position,
			'anchor'               => null,
			'anchor_key'           => '',
			'reason'               => '',
			'vision_used'          => false,
			'existing_logos'       => array(),
			'corner_scores'        => null,
			'contrast_scores'      => null,
			'conflict_scores'      => null,
			'candidate_scores'     => null,
			'candidates_evaluated' => 0,
			'reserved_corners'     => $reserved_corners,
			'allowed_anchors'      => array_column( $allowed_anchors, 'key' ),
			'anchor_policy'        => 'grid',
			'role'                 => $logo_role,
			'scale_requested'      => $input_scale,
			'scale_role_factor'    => $role_factor,
			'scale_used'           => $scale,
			'scale_reason'         => null,
			'scale_ladder'         => null,
			'separation'           => 'none',
			'solid_zone'           => false,
			'background'           => null,
		);

		// Optional AI-vision analysis: detects existing logos/wordmarks and scores the corners.
		$vision = null;
		if ( $use_vision ) {
			$vision_result = $this->analyse_logo_placement_with_vision( $arguments, $logo_args, $context );
			if ( ! is_wp_error( $vision_result ) && is_array( $vision_result ) ) {
				$vision                      = $vision_result;
				$placement['vision_used']    = true;
				$placement['existing_logos'] = isset( $vision['existing_logos'] ) ? $vision['existing_logos'] : array();
				if ( ! empty( $vision['reason'] ) ) {
					$placement['reason'] = $vision['reason'];
				}
			}
		}

		// Duplicate-logo guard: skip when the source already carries a matching logo/wordmark.
		if ( $duplicate_check && is_array( $vision ) ) {
			$brand_terms = $this->get_logo_identity_terms( $arguments, $logo_args );
			$duplicate   = $this->find_matching_existing_logo( $vision['existing_logos'], $brand_terms );

			if ( null !== $duplicate ) {
				if ( isset( $logo_editor->temp_file ) ) {
					$this->delete_temp_file( $logo_editor->temp_file );
				}
				if ( isset( $image_editor->temp_file ) ) {
					$this->delete_temp_file( $image_editor->temp_file );
				}

				$source_ref = $this->get_source_reference( $arguments );
				$message    = sprintf(
					/* translators: %s: label of the logo already present in the image */
					__( 'Logo not added: the image already contains a matching logo or wordmark (%s). Pass logo_duplicate_check=false to overlay anyway.', 'mcp-ai-wpoos' ),
					$duplicate['label']
				);

				return array(
					'attachment_id'  => $source_ref['attachment_id'],
					'url'            => $source_ref['url'],
					'file_name'      => $source_ref['file_name'],
					'mime_type'      => $source_ref['mime_type'],
					'bytes'          => $source_ref['bytes'],
					'title'          => $source_ref['title'],
					'operation'      => 'add_logo',
					'logo_role'      => $logo_role,
					'skipped'        => true,
					'skip_reason'    => 'duplicate_logo',
					'logo_position'  => $requested_position,
					'logo_scale'     => $scale,
					'duplicate_logo' => $duplicate,
					'analysis'       => array(
						'existing_logos' => $vision['existing_logos'],
						'vision_used'    => true,
					),
					'text'           => $message,
					'message'        => $message,
				);
			}
		}

		// Resolve the final position. Auto runs the content-aware candidate search.
		$position        = $requested_position;
		$anchor_for_calc = 'custom' === $requested_position ? $anchor_fraction : null;

		if ( 'auto' === $requested_position ) {
			$blocked     = is_array( $vision ) && ! empty( $vision['blocked_corners'] ) ? $vision['blocked_corners'] : array();
			$recommended = is_array( $vision ) && ! empty( $vision['recommended_corner'] ) ? $vision['recommended_corner'] : '';

			// Solid-background detection: reports whether the artwork has a flat
			// whole-canvas or partial solid backdrop that a logo can sit on cleanly.
			$background = $this->detect_logo_background( $image_editor );
			if ( is_array( $background ) ) {
				$placement['background'] = $background;
			}

			$separation_state = empty( $avoid_boxes ) ? 'none' : 'enforced';

			// A vision-supplied fractional anchor is scored alongside the grid candidates.
			$extra_anchors = array();
			if ( is_array( $vision ) && ! empty( $vision['recommended_anchor'] ) ) {
				$extra_anchors[] = array(
					'name'     => '',
					'key'      => 'vision-anchor',
					'x'        => (float) $vision['recommended_anchor']['x'],
					'y'        => (float) $vision['recommended_anchor']['y'],
					'interior' => true,
				);
			}

			// Fractional whitelist anchors that are not on the 5x5 grid are scored
			// as extra candidates (their key is the normalised "x,y" fraction).
			if ( ! empty( $allowed_anchors ) ) {
				$known_keys = array_column( $this->get_logo_candidate_anchors(), 'key' );
				foreach ( $allowed_anchors as $allowed_anchor ) {
					if ( in_array( $allowed_anchor['key'], $known_keys, true ) ) {
						continue;
					}
					$extra_anchors[] = array(
						'name'     => $allowed_anchor['name'],
						'key'      => $allowed_anchor['key'],
						'x'        => (float) $allowed_anchor['x'],
						'y'        => (float) $allowed_anchor['y'],
						'interior' => ( $allowed_anchor['x'] > 0.0 && $allowed_anchor['x'] < 1.0 && $allowed_anchor['y'] > 0.0 && $allowed_anchor['y'] < 1.0 ),
					);
				}
			}

			// Busyness-driven size ladder: evaluate the requested size and the
			// smaller rungs, then keep the largest rung whose best anchor is legible.
			$ladder_factors = $use_size_ladder ? self::LOGO_SCALE_LADDER : array( 1.0 );
			$rungs          = array();
			$rung_seen      = array();

			foreach ( $ladder_factors as $factor ) {
				$rung_scale = round( max( 0.05, min( 0.5, $scale * (float) $factor ) ), 4 );
				$rung_scale = min( $scale, $rung_scale );
				$rung_size  = $this->calculate_logo_dimensions( $image_size, $logo_size, $rung_scale );
				$size_key   = $rung_size['width'] . 'x' . $rung_size['height'];

				if ( isset( $rung_seen[ $size_key ] ) ) {
					continue;
				}
				$rung_seen[ $size_key ] = true;

				$rung_engine = $this->score_logo_candidates( $image_editor, $logo_editor, $rung_size, $insets, $margin, $extra_anchors );

				// Co-brand separation: reject candidates sharing a row with an
				// existing mark unless they form a spaced symmetric corner pair.
				$rung_engine_choice = $rung_engine;
				if ( ! empty( $avoid_boxes ) && ! empty( $rung_engine['candidates'] ) ) {
					$separated = array();
					foreach ( $rung_engine['candidates'] as $pool_candidate ) {
						if ( ! $this->logo_separation_violation( $pool_candidate, $rung_size, $avoid_boxes ) ) {
							$separated[] = $pool_candidate;
						}
					}
					if ( ! empty( $separated ) ) {
						$rung_engine_choice['candidates'] = $separated;
					} else {
						$separation_state = 'relaxed';
					}
				}

				$rung_pool = $rung_engine_choice['candidates'];

				// A whitelist restricts every rung's anchor pool to the allowed
				// anchors; blocked/reserved anchors are still excluded by
				// choose_best_anchor(), which falls back to the allowed pool when
				// every anchor in it is unavailable.
				if ( ! empty( $allowed_anchors ) ) {
					$allowed_keys = array_column( $allowed_anchors, 'key' );
					$filtered     = array();
					foreach ( $rung_pool as $pool_candidate ) {
						if ( isset( $pool_candidate['key'] ) && in_array( $pool_candidate['key'], $allowed_keys, true ) ) {
							$filtered[] = $pool_candidate;
						}
					}
					if ( ! empty( $filtered ) ) {
						$rung_pool = $filtered;
					}
				}

				$rung_chosen = $this->choose_best_anchor( $rung_pool, $blocked, $recommended, $reserved_corners, $vision, $logo_role );

				$rungs[] = array(
					'scale'     => $rung_scale,
					'width'     => (int) $rung_size['width'],
					'height'    => (int) $rung_size['height'],
					'engine'    => $rung_engine_choice,
					'candidate' => $rung_chosen,
				);
			}

			// Secondary marks and whitelisted searches use the anchor policy: a
			// secondary signature tries the lower perimeter at the 4.5:1 target and
			// then the 3:1 floor before any top anchor, and a whitelist pins the
			// search to the allowed anchors. Everything else keeps the default
			// per-rung best-anchor ladder.
			$selected      = null;
			$anchor_policy = 'grid';
			if ( 'secondary' === $logo_role || ! empty( $allowed_anchors ) ) {
				$selected = $this->choose_logo_anchor_policy_rung( $rungs, $blocked, $recommended, $reserved_corners, $vision, $logo_role, $allowed_anchors );
				if ( null !== $selected ) {
					$anchor_policy = isset( $selected['policy'] ) ? (string) $selected['policy'] : 'role';
				}
			}
			if ( null === $selected ) {
				$selected      = $this->choose_logo_scale_rung( $rungs );
				$anchor_policy = 'grid';
			}

			$engine          = $selected['engine'];
			$chosen          = $selected['candidate'];
			$new_logo_width  = (int) $selected['width'];
			$new_logo_height = (int) $selected['height'];
			$effective_scale = (float) $selected['scale'];

			// Solid-patch rescue: on artwork with a solid or partial solid backdrop,
			// trade a colliding box for the lowest-cost clean box (collision <= 2%)
			// that passes the 4.5:1 legibility gates; a secondary mark stays on the
			// bottom row when a clean bottom-row box exists.
			$solid_zone = false;
			if ( is_array( $background )
				&& in_array( $background['kind'], array( 'whole', 'partial' ), true )
				&& empty( $allowed_anchors )
				&& isset( $chosen['conflict'] )
				&& (float) $chosen['conflict'] > self::LOGO_BG_SOLID_CONFLICT
			) {
				$rescue_pool       = isset( $selected['engine']['candidates'] ) && is_array( $selected['engine']['candidates'] ) ? $selected['engine']['candidates'] : array();
				$rescue_context    = $this->get_logo_anchor_context( $rescue_pool, $blocked, $recommended, $reserved_corners, $vision, $logo_role );
				$rescue_candidates = array();
				foreach ( $rescue_pool as $rescue_candidate ) {
					if ( ! isset( $rescue_candidate['conflict'] ) || (float) $rescue_candidate['conflict'] > self::LOGO_BG_SOLID_CONFLICT ) {
						continue;
					}
					if ( ! $this->logo_rung_passes( array( 'candidate' => $rescue_candidate ) ) ) {
						continue;
					}
					$rescue_candidates[] = $rescue_candidate;
				}
				if ( 'secondary' === $logo_role ) {
					$bottom_candidates = array();
					foreach ( $rescue_candidates as $rescue_candidate ) {
						if ( isset( $rescue_candidate['y'] ) && (float) $rescue_candidate['y'] >= 1.0 ) {
							$bottom_candidates[] = $rescue_candidate;
						}
					}
					if ( ! empty( $bottom_candidates ) ) {
						$rescue_candidates = $bottom_candidates;
					}
				}
				$rescue_best      = null;
				$rescue_best_cost = null;
				foreach ( $rescue_candidates as $rescue_candidate ) {
					$rescue_cost = $this->get_logo_candidate_adjusted_cost( $rescue_candidate, $rescue_context );
					if ( null === $rescue_best_cost || $rescue_cost < $rescue_best_cost ) {
						$rescue_best_cost         = $rescue_cost;
						$rescue_candidate['cost'] = $rescue_cost;
						$rescue_best              = $rescue_candidate;
					}
				}
				if ( null !== $rescue_best ) {
					$chosen     = $rescue_best;
					$solid_zone = true;
				}
			}

			$position        = '' !== $chosen['name'] ? $chosen['name'] : 'custom';
			$anchor_for_calc = array(
				'x' => (float) $chosen['x'],
				'y' => (float) $chosen['y'],
			);

			$placement['position']             = $position;
			$placement['anchor']               = $anchor_for_calc;
			$placement['anchor_key']           = $chosen['key'];
			$placement['corner_scores']        = ! empty( $engine['corner_scores'] ) ? $engine['corner_scores'] : null;
			$placement['contrast_scores']      = ! empty( $engine['corner_contrast'] ) ? $engine['corner_contrast'] : null;
			$placement['conflict_scores']      = ! empty( $engine['corner_conflict'] ) ? $engine['corner_conflict'] : null;
			$placement['candidate_scores']     = ! empty( $engine['top_candidates'] ) ? $engine['top_candidates'] : null;
			$placement['candidates_evaluated'] = isset( $engine['count'] ) ? (int) $engine['count'] : 0;
			if ( ! empty( $chosen['blocked'] ) ) {
				$placement['blocked_corners'] = $chosen['blocked'];
			}

			$ladder_report = array();
			foreach ( $rungs as $rung_index => $rung ) {
				$rung_candidate = $rung['candidate'];
				if ( isset( $selected['ladder_candidates'][ $rung_index ] ) && is_array( $selected['ladder_candidates'][ $rung_index ] ) ) {
					$rung_candidate = $selected['ladder_candidates'][ $rung_index ];
				}
				if ( (int) $rung_index === (int) $selected['index'] ) {
					$rung_candidate = $chosen;
				}
				$ladder_report[] = array(
					'scale'    => (float) $rung['scale'],
					'width'    => (int) $rung['width'],
					'height'   => (int) $rung['height'],
					'anchor'   => isset( $rung_candidate['key'] ) ? $rung_candidate['key'] : '',
					'cost'     => isset( $rung_candidate['cost'] ) ? $rung_candidate['cost'] : null,
					'contrast' => isset( $rung_candidate['contrast'] ) ? $rung_candidate['contrast'] : null,
					'conflict' => isset( $rung_candidate['conflict'] ) ? $rung_candidate['conflict'] : null,
					'busyness' => isset( $rung_candidate['busyness'] ) ? $rung_candidate['busyness'] : null,
					'passed'   => $this->logo_rung_passes( array( 'candidate' => $rung_candidate ) ),
					'chosen'   => (int) $rung_index === (int) $selected['index'],
				);
			}
			$placement['scale_requested'] = $input_scale;
			$placement['scale_used']      = $effective_scale;
			$placement['scale_reason']    = $use_size_ladder ? $selected['reason'] : null;
			$placement['scale_ladder']    = $use_size_ladder ? $ladder_report : null;
			$placement['anchor_policy']   = $anchor_policy;
			$placement['separation']      = $separation_state;
			$placement['solid_zone']      = $solid_zone;

			$vision_picked       = is_array( $vision ) && ( 'vision-anchor' === $chosen['key'] || ( '' !== $recommended && $chosen['key'] === $this->normalise_anchor_name( $recommended ) ) );
			$placement['source'] = $vision_picked ? 'vision' : 'heuristic';

			if ( '' === $placement['reason'] ) {
				if ( $solid_zone ) {
					$placement['reason'] = __( 'Chosen inside a clean solid-background patch: the lowest-collision, highest-contrast box that passes the legibility gates on the flat backdrop.', 'mcp-ai-wpoos' );
				} elseif ( $vision_picked ) {
					$placement['reason'] = __( 'AI vision selected the placement with the best legibility, contrast and balanced symmetry, away from existing logos and focal content.', 'mcp-ai-wpoos' );
				} elseif ( 'allowed' === $anchor_policy ) {
					$placement['reason'] = __( 'Chosen within the allowed anchors: the calmest, clearest box with the strongest logo contrast at the pinned anchor set.', 'mcp-ai-wpoos' );
				} else {
					$placement['reason'] = __( 'Chosen by the content-aware candidate search: the calmest, clearest box with the strongest logo contrast across a 9-anchor + 5x5 grid inside the safe area.', 'mcp-ai-wpoos' );
				}
			}
		}

		// Resize logo if needed.
		if ( $new_logo_width !== $logo_size['width'] ) {
			$resize_result = $logo_editor->resize( $new_logo_width, $new_logo_height, false );
			if ( is_wp_error( $resize_result ) ) {
				if ( isset( $image_editor->temp_file ) ) {
					$this->delete_temp_file( $image_editor->temp_file );
				}
				if ( isset( $logo_editor->temp_file ) ) {
					$this->delete_temp_file( $logo_editor->temp_file );
				}
				return $resize_result;
			}
			$logo_size = $logo_editor->get_size();
		}

		// Calculate position, honouring the per-side safe inset.
		$coords = $this->calculate_safe_position( $image_size, $logo_size, $position, $margin, $insets, $anchor_for_calc );

		// Overlay using multi_resize method (WordPress doesn't have a native overlay method).
		// We'll need to use direct image resource manipulation.
		$overlay_result = $this->overlay_images( $image_editor, $logo_editor, $coords['x'], $coords['y'] );

		if ( isset( $logo_editor->temp_file ) ) {
			$this->delete_temp_file( $logo_editor->temp_file );
		}

		if ( is_wp_error( $overlay_result ) ) {
			if ( isset( $image_editor->temp_file ) ) {
				$this->delete_temp_file( $image_editor->temp_file );
			}
			return $overlay_result;
		}

		// Save as new attachment.
		$storage = $this->save_as_attachment( $image_editor, $arguments, $user_id, 'logo-added' );

		if ( isset( $image_editor->temp_file ) ) {
			$this->delete_temp_file( $image_editor->temp_file );
		}

		if ( is_wp_error( $storage ) ) {
			return $storage;
		}

		$selection_note = '';
		if ( 'auto' === $requested_position ) {
			$selection_note = 'vision' === $placement['source']
				? __( ' (auto-selected by AI vision)', 'mcp-ai-wpoos' )
				: __( ' (auto-selected by local corner analysis)', 'mcp-ai-wpoos' );
		}

		$message = sprintf(
			/* translators: 1: logo position, 2: optional selection note */
			__( 'Successfully added logo at %1$s position%2$s.', 'mcp-ai-wpoos' ),
			$position,
			$selection_note
		);

		return array(
			'attachment_id'   => $storage['attachment_id'],
			'url'             => $storage['url'],
			'file_name'       => $storage['file_name'],
			'mime_type'       => $storage['mime_type'],
			'bytes'           => $storage['bytes'],
			'title'           => $storage['title'],
			'operation'       => 'add_logo',
			'logo_role'       => $logo_role,
			'skipped'         => false,
			'logo_position'   => $position,
			'logo_anchor'     => $anchor_for_calc,
			'logo_scale'      => $effective_scale,
			'logo_margin'     => $margin,
			'logo_safe_inset' => $insets,
			'logo_width'      => $logo_size['width'],
			'logo_height'     => $logo_size['height'],
			'coordinates'     => $coords,
			'placement'       => $placement,
			'text'            => $message,
			'message'         => $message,
		);
	}

	/**
	 * Analyse the source image with the analyze_image vision tool when available.
	 *
	 * @param array $arguments Tool arguments (source image reference).
	 * @param array $logo_args Logo source arguments (attachment_id or url).
	 * @param array $context   Execution context.
	 * @return array|WP_Error Normalised analysis or error when vision is unavailable.
	 */
	protected function analyse_logo_placement_with_vision( $arguments, $logo_args, $context = array() ) {
		if ( ! function_exists( 'wp_mcp_ai_get_tool_registry' ) ) {
			return new WP_Error( 'wp_mcp_ai_no_registry', __( 'Tool registry not available.', 'mcp-ai-wpoos' ) );
		}

		$registry = wp_mcp_ai_get_tool_registry();
		if ( ! $registry || ! $registry->is_tool_registered( 'analyze_image' ) ) {
			return new WP_Error( 'wp_mcp_ai_vision_unavailable', __( 'Image analysis tool not available.', 'mcp-ai-wpoos' ) );
		}

		$source = $this->get_vision_source_args( $arguments );
		if ( empty( $source ) ) {
			return new WP_Error( 'wp_mcp_ai_vision_source_missing', __( 'No vision-compatible image source was provided.', 'mcp-ai-wpoos' ) );
		}

		$brand_terms = $this->get_logo_identity_terms( $arguments, $logo_args );

		$reserved_terms = array();
		if ( isset( $arguments['logo_reserved_corners'] ) && is_array( $arguments['logo_reserved_corners'] ) ) {
			foreach ( $arguments['logo_reserved_corners'] as $reserved_corner ) {
				$reserved_corner = $this->normalise_anchor_name( (string) $reserved_corner );
				if ( '' !== $reserved_corner ) {
					$reserved_terms[] = $reserved_corner;
				}
			}
			$reserved_terms = array_values( array_unique( $reserved_terms ) );
		}

		$logo_role = isset( $arguments['logo_role'] ) ? $this->normalise_logo_role( $arguments['logo_role'] ) : 'primary';

		$result = $registry->execute_tool(
			'analyze_image',
			array_merge(
				$source,
				array(
					'prompt'     => $this->build_logo_analysis_prompt( $brand_terms, $reserved_terms, $logo_role ),
					'max_tokens' => 400,
				)
			),
			$context
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$text = $this->extract_vision_text( $result );
		if ( '' === $text ) {
			return new WP_Error( 'wp_mcp_ai_vision_empty', __( 'Vision analysis returned no text.', 'mcp-ai-wpoos' ) );
		}

		$parsed = $this->parse_vision_json( $text );
		if ( empty( $parsed ) ) {
			return new WP_Error( 'wp_mcp_ai_vision_parse_failed', __( 'Vision analysis response could not be parsed.', 'mcp-ai-wpoos' ) );
		}

		return $this->normalise_logo_analysis( $parsed );
	}

	/**
	 * Build the analyze_image source arguments from the tool arguments.
	 *
	 * @param array $arguments Tool arguments.
	 * @return array Source arguments (attachment_id, file_id, url or image_url).
	 */
	protected function get_vision_source_args( $arguments ) {
		$source = array();

		if ( ! empty( $arguments['attachment_id'] ) ) {
			$source['attachment_id'] = absint( $arguments['attachment_id'] );
		} elseif ( ! empty( $arguments['file_id'] ) ) {
			$source['file_id'] = sanitize_text_field( $arguments['file_id'] );
		} elseif ( ! empty( $arguments['url'] ) ) {
			$source['url'] = esc_url_raw( $arguments['url'] );
		} elseif ( ! empty( $arguments['image_url'] ) ) {
			$source['image_url'] = esc_url_raw( $arguments['image_url'] );
		}

		return $source;
	}

	/**
	 * Extract the text payload from an analyze_image result.
	 *
	 * @param mixed $result Tool result.
	 * @return string
	 */
	protected function extract_vision_text( $result ) {
		if ( is_string( $result ) ) {
			return trim( $result );
		}

		if ( ! is_array( $result ) ) {
			return '';
		}

		foreach ( array( 'analysis', 'text', 'message' ) as $key ) {
			if ( isset( $result[ $key ] ) && is_string( $result[ $key ] ) && '' !== trim( $result[ $key ] ) ) {
				return trim( $result[ $key ] );
			}
		}

		if ( isset( $result['data'] ) && is_array( $result['data'] ) ) {
			foreach ( array( 'analysis', 'text' ) as $key ) {
				if ( isset( $result['data'][ $key ] ) && is_string( $result['data'][ $key ] ) && '' !== trim( $result['data'][ $key ] ) ) {
					return trim( $result['data'][ $key ] );
				}
			}
		}

		return '';
	}

	/**
	 * Build the vision prompt used for logo placement analysis.
	 *
	 * The model scores each corner for busyness and logo contrast, flags blocked
	 * corners (existing marks, text, faces, product, headlines) and recommends the
	 * corner that maximises legibility while keeping the composition balanced and
	 * symmetric. Corners reserved by another logo overlay are excluded.
	 *
	 * @param array  $brand_terms      Brand terms derived from the logo attachment.
	 * @param array  $reserved_corners Corners already used by another logo overlay.
	 * @param string $logo_role        Logo role: primary (default) or secondary.
	 * @return string
	 */
	protected function build_logo_analysis_prompt( $brand_terms = array(), $reserved_corners = array(), $logo_role = 'primary' ) {
		$brand_hint = '';
		if ( ! empty( $brand_terms ) ) {
			$brand_hint = ' The logo about to be added represents: ' . implode( ', ', array_slice( $brand_terms, 0, 3 ) ) . '.';
		}

		$role_hint = '';
		if ( 'secondary' === $logo_role ) {
			$role_hint = ' The logo being added is a SECONDARY supporting mark (for example a retailer or stockist signature), not the featured brand: recommend a small, subtle spot on the quiet lower perimeter (bottom-right or bottom-left), never a top corner beside the headline, product or the primary brand logo.';
		} elseif ( 'primary' === $logo_role ) {
			$role_hint = ' The logo being added is the PRIMARY featured brand: it may take the calmest, most prominent legible corner.';
		}

		$reserved_hint = '';
		if ( ! empty( $reserved_corners ) ) {
			$reserved_hint = ' These corners are already reserved by another logo and must not be recommended: ' . implode( ', ', array_slice( $reserved_corners, 0, 4 ) ) . '.';
		}

		return 'Audit this image for a logo overlay and return ONLY minified JSON with this exact shape: '
			. '{"existing_logos":[{"label":"brand or wordmark text","position":"top-left|top-right|bottom-left|bottom-right|center|other","confidence":0.0}],'
			. '"corner_scores":{"top-left":0,"top-right":0,"bottom-left":0,"bottom-right":0},'
			. '"contrast_scores":{"top-left":0,"top-right":0,"bottom-left":0,"bottom-right":0},'
			. '"blocked_corners":["top-right"],"recommended_corner":"bottom-right","recommended_anchor":{"x":0.0,"y":0.0},"reason":"short reason"}. '
			. 'corner_scores are 0-10 where 0 = calm, empty area suitable for a logo and 10 = busy with text, faces, product, patterns, an existing logo, or a headline or edge that would cut through the logo. '
			. 'contrast_scores are 0-10 for how well the logo colour would read on that corner: 10 = strong contrast on a uniform tone, 0 = the logo colour would disappear into the background. '
			. 'blocked_corners lists corners that already contain a logo or wordmark, important text, a face, the main product or a headline the logo would overlap. '
			. 'existing_logos lists every visible brand logo, wordmark, watermark or large text overlay already in the image (use an empty array when none). '
			. 'recommended_corner must maximise legibility (contrast, no overlap with text, faces, product or existing marks) and keep the composition balanced and symmetric: a logo on one side is balanced by one on the opposite side at the same height, with equal visual weight top and bottom. '
			. 'recommended_anchor is the ideal logo placement for the logo being added, given as fractions of the available travel inside the title-safe area: x 0 = flush with the left safe edge, x 1 = flush with the right safe edge; y 0 = top safe edge, y 1 = bottom safe edge. Corners are x,y of 0 or 1 (top-left 0,0; top-right 1,0; bottom-left 0,1; bottom-right 1,1), edge midpoints are 0.5 on one axis, centre is 0.5,0.5. Use it whenever the calmest, least cluttered, highest-contrast spot is not exactly a corner (for example a clear band along the top or bottom edge, or a quiet side margin). '
			. 'reason is one short sentence.'
			. $brand_hint
			. $role_hint
			. $reserved_hint;
	}

	/**
	 * Parse JSON out of a vision model response.
	 *
	 * @param string $text Raw model text.
	 * @return array Decoded array, or empty array when parsing fails.
	 */
	protected function parse_vision_json( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return array();
		}

		// Strip fenced code blocks some providers wrap JSON in.
		$text = preg_replace( '/^```(?:json)?\s*/i', '', $text );
		$text = trim( (string) preg_replace( '/\s*```$/', '', (string) $text ) );

		$decoded = json_decode( $text, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}

		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		if ( false !== $start && false !== $end && $end > $start ) {
			$decoded = json_decode( substr( $text, $start, $end - $start + 1 ), true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		return array();
	}

	/**
	 * Normalise the parsed vision analysis into a predictable structure.
	 *
	 * @param array $parsed Decoded JSON from the vision model.
	 * @return array Normalised analysis.
	 */
	protected function normalise_logo_analysis( $parsed ) {
		$analysis = array(
			'existing_logos'     => array(),
			'corner_scores'      => array(),
			'contrast_scores'    => array(),
			'blocked_corners'    => array(),
			'recommended_corner' => '',
			'recommended_anchor' => null,
			'reason'             => '',
		);

		// Existing logos / wordmarks.
		$logos = isset( $parsed['existing_logos'] ) && is_array( $parsed['existing_logos'] ) ? $parsed['existing_logos'] : array();
		foreach ( array_slice( $logos, 0, 10 ) as $logo ) {
			$label      = '';
			$position   = '';
			$confidence = 0.0;

			if ( is_string( $logo ) ) {
				$label = sanitize_text_field( $logo );
			} elseif ( is_array( $logo ) ) {
				foreach ( array( 'label', 'brand', 'text', 'name' ) as $key ) {
					if ( isset( $logo[ $key ] ) && is_string( $logo[ $key ] ) && '' !== trim( $logo[ $key ] ) ) {
						$label = sanitize_text_field( $logo[ $key ] );
						break;
					}
				}
				if ( isset( $logo['position'] ) && is_string( $logo['position'] ) ) {
					$position = sanitize_text_field( $logo['position'] );
				}
				if ( isset( $logo['confidence'] ) && is_numeric( $logo['confidence'] ) ) {
					$confidence = max( 0.0, min( 1.0, (float) $logo['confidence'] ) );
				}
			}

			$position = $this->normalise_corner_name( $position );
			if ( '' === $label && '' === $position ) {
				continue;
			}

			$analysis['existing_logos'][] = array(
				'label'      => $label,
				'position'   => '' !== $position ? $position : 'other',
				'confidence' => $confidence,
			);

			// Never place a new logo on top of an existing mark.
			if ( '' !== $position ) {
				$analysis['blocked_corners'][] = $position;
			}
		}

		// Corner busyness scores.
		$scores = isset( $parsed['corner_scores'] ) && is_array( $parsed['corner_scores'] ) ? $parsed['corner_scores'] : array();
		foreach ( self::LOGO_CORNERS as $corner ) {
			if ( isset( $scores[ $corner ] ) && is_numeric( $scores[ $corner ] ) ) {
				$analysis['corner_scores'][ $corner ] = round( max( 0.0, min( 10.0, (float) $scores[ $corner ] ) ), 2 );
			}
		}

		// Corner contrast scores (0-10, higher = stronger contrast for the logo colour).
		$contrast_scores = isset( $parsed['contrast_scores'] ) && is_array( $parsed['contrast_scores'] ) ? $parsed['contrast_scores'] : array();
		foreach ( self::LOGO_CORNERS as $corner ) {
			if ( isset( $contrast_scores[ $corner ] ) && is_numeric( $contrast_scores[ $corner ] ) ) {
				$analysis['contrast_scores'][ $corner ] = round( max( 0.0, min( 10.0, (float) $contrast_scores[ $corner ] ) ), 2 );
			}
		}

		// Explicit blocked corners from the model.
		if ( isset( $parsed['blocked_corners'] ) && is_array( $parsed['blocked_corners'] ) ) {
			foreach ( $parsed['blocked_corners'] as $corner ) {
				$corner = $this->normalise_corner_name( (string) $corner );
				if ( '' !== $corner ) {
					$analysis['blocked_corners'][] = $corner;
				}
			}
		}
		$analysis['blocked_corners'] = array_values( array_unique( $analysis['blocked_corners'] ) );

		if ( isset( $parsed['recommended_corner'] ) && is_string( $parsed['recommended_corner'] ) ) {
			$analysis['recommended_corner'] = $this->normalise_corner_name( $parsed['recommended_corner'] );
		}

		if ( isset( $parsed['recommended_anchor'] ) ) {
			$anchor = $this->normalise_anchor_fraction( $parsed['recommended_anchor'] );
			if ( null !== $anchor ) {
				$analysis['recommended_anchor'] = $anchor;
			}
		}

		if ( isset( $parsed['reason'] ) && is_string( $parsed['reason'] ) ) {
			$analysis['reason'] = sanitize_text_field( $parsed['reason'] );
		}

		return $analysis;
	}

	/**
	 * Normalise a corner name returned by a vision model.
	 *
	 * @param string $value Raw corner value.
	 * @return string Corner name, or empty string when not a placement corner.
	 */
	protected function normalise_corner_name( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$value = (string) preg_replace( '/[\s_]+/', '-', $value );

		$aliases = array(
			'upper-left'   => 'top-left',
			'upper-right'  => 'top-right',
			'lower-left'   => 'bottom-left',
			'lower-right'  => 'bottom-right',
			'left-top'     => 'top-left',
			'right-top'    => 'top-right',
			'left-bottom'  => 'bottom-left',
			'right-bottom' => 'bottom-right',
		);

		if ( isset( $aliases[ $value ] ) ) {
			$value = $aliases[ $value ];
		}

		return in_array( $value, self::LOGO_CORNERS, true ) ? $value : '';
	}

	/**
	 * Normalise an anchor name (corner, edge midpoint or centre) to a canonical anchor.
	 *
	 * @param string $value Raw anchor value.
	 * @return string Anchor name, or empty string when not a placement anchor.
	 */
	protected function normalise_anchor_name( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$value = (string) preg_replace( '/[\s_]+/', '-', $value );

		$aliases = array(
			'upper-left'   => 'top-left',
			'upper-right'  => 'top-right',
			'lower-left'   => 'bottom-left',
			'lower-right'  => 'bottom-right',
			'left-top'     => 'top-left',
			'right-top'    => 'top-right',
			'left-bottom'  => 'bottom-left',
			'right-bottom' => 'bottom-right',
			'upper'        => 'top-center',
			'lower'        => 'bottom-center',
			'top'          => 'top-center',
			'bottom'       => 'bottom-center',
			'left'         => 'middle-left',
			'right'        => 'middle-right',
			'middle'       => 'center',
			'centre'       => 'center',
		);

		if ( isset( $aliases[ $value ] ) ) {
			$value = $aliases[ $value ];
		}

		return isset( self::LOGO_ANCHORS[ $value ] ) ? $value : '';
	}

	/**
	 * Normalise a list of anchor names, dropping invalid or duplicate entries.
	 *
	 * @param array $anchors Raw anchor names.
	 * @return string[] Canonical anchor names.
	 */
	protected function normalise_anchor_list( $anchors ) {
		$list = array();
		foreach ( (array) $anchors as $anchor ) {
			$anchor = $this->normalise_anchor_name( (string) $anchor );
			if ( '' !== $anchor ) {
				$list[] = $anchor;
			}
		}

		return array_values( array_unique( $list ) );
	}

	/**
	 * Normalise a logo_allowed_anchors whitelist.
	 *
	 * Accepts canonical anchor names (aliases included) and fractional keys in the
	 * form "x,y" (0-1 fractions of the safe travel, matching the 5x5 candidate
	 * grid) or an {x, y} array/object. Invalid entries are dropped and duplicates
	 * are removed while preserving the supplied order.
	 *
	 * @param array $anchors Raw whitelist entries.
	 * @return array<int,array{key:string,name:string,x:float,y:float}> Normalised anchors.
	 */
	protected function normalise_allowed_anchor_list( $anchors ) {
		$list = array();
		$seen = array();

		foreach ( (array) $anchors as $anchor ) {
			if ( is_object( $anchor ) ) {
				$anchor = (array) $anchor;
			}

			if ( is_array( $anchor ) && isset( $anchor['x'], $anchor['y'] ) ) {
				$fraction = $this->normalise_anchor_fraction( $anchor );
				if ( null === $fraction ) {
					continue;
				}
				$key = sprintf( '%.2f,%.2f', $fraction['x'], $fraction['y'] );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$list[]       = array(
					'key'  => $key,
					'name' => '',
					'x'    => $fraction['x'],
					'y'    => $fraction['y'],
				);
				continue;
			}

			$raw  = strtolower( trim( (string) $anchor ) );
			$name = $this->normalise_anchor_name( $raw );
			if ( '' !== $name ) {
				if ( isset( $seen[ $name ] ) ) {
					continue;
				}
				$seen[ $name ] = true;
				$list[]        = array(
					'key'  => $name,
					'name' => $name,
					'x'    => (float) self::LOGO_ANCHORS[ $name ][0],
					'y'    => (float) self::LOGO_ANCHORS[ $name ][1],
				);
				continue;
			}

			if ( preg_match( '/^\s*([0-9]*\.?[0-9]+)\s*,\s*([0-9]*\.?[0-9]+)\s*$/', $raw, $matches ) ) {
				$fraction = $this->normalise_anchor_fraction(
					array(
						'x' => (float) $matches[1],
						'y' => (float) $matches[2],
					)
				);
				if ( null === $fraction ) {
					continue;
				}
				$key = sprintf( '%.2f,%.2f', $fraction['x'], $fraction['y'] );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$list[]       = array(
					'key'  => $key,
					'name' => '',
					'x'    => $fraction['x'],
					'y'    => $fraction['y'],
				);
			}
		}

		return $list;
	}

	/**
	 * Normalise a logo_avoid_boxes list of existing-mark bounding boxes.
	 *
	 * Each entry is {x, y, width, height, anchor_key?} in source-image pixels;
	 * entries without a positive width and height are dropped. anchor_key accepts
	 * the same named anchors or fractional "x,y" keys as logo_allowed_anchors.
	 *
	 * @param array $boxes Raw avoid-box entries.
	 * @return array<int,array{x:int,y:int,width:int,height:int,anchor_key:string}> Normalised boxes.
	 */
	protected function normalise_avoid_boxes( $boxes ) {
		$list = array();

		foreach ( (array) $boxes as $entry ) {
			if ( is_object( $entry ) ) {
				$entry = (array) $entry;
			}
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$width  = isset( $entry['width'] ) ? absint( $entry['width'] ) : 0;
			$height = isset( $entry['height'] ) ? absint( $entry['height'] ) : 0;
			if ( $width < 1 || $height < 1 ) {
				continue;
			}

			$anchor_key = '';
			if ( isset( $entry['anchor_key'] ) && is_string( $entry['anchor_key'] ) && '' !== trim( $entry['anchor_key'] ) ) {
				$normalised = $this->normalise_allowed_anchor_list( array( $entry['anchor_key'] ) );
				if ( ! empty( $normalised ) ) {
					$anchor_key = (string) $normalised[0]['key'];
				}
			}

			$list[] = array(
				'x'          => isset( $entry['x'] ) ? absint( $entry['x'] ) : 0,
				'y'          => isset( $entry['y'] ) ? absint( $entry['y'] ) : 0,
				'width'      => $width,
				'height'     => $height,
				'anchor_key' => $anchor_key,
			);
		}

		return $list;
	}

	/**
	 * Normalise a fractional anchor ({x, y} within the safe rectangle, 0-1).
	 *
	 * Used for explicit custom anchors (logo_anchor) and for the vision model's
	 * recommended_anchor. Values are clamped to the safe rectangle.
	 *
	 * @param mixed $value Raw anchor array or object with x and y keys.
	 * @return array{x:float,y:float}|null Normalised anchor, or null when invalid.
	 */
	protected function normalise_anchor_fraction( $value ) {
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( ! is_array( $value ) ) {
			return null;
		}

		$x = isset( $value['x'] ) && is_numeric( $value['x'] ) ? (float) $value['x'] : null;
		$y = isset( $value['y'] ) && is_numeric( $value['y'] ) ? (float) $value['y'] : null;
		if ( null === $x || null === $y ) {
			return null;
		}

		return array(
			'x' => round( max( 0.0, min( 1.0, $x ) ), 4 ),
			'y' => round( max( 0.0, min( 1.0, $y ) ), 4 ),
		);
	}

	/**
	 * Return the mirror anchor across the canvas, used for symmetric logo lockups.
	 *
	 * @param string $anchor Canonical anchor name.
	 * @return string Mirror anchor name, or empty string when the anchor has no horizontal mirror.
	 */
	protected function mirror_anchor( $anchor ) {
		$mirrors = array(
			'top-left'     => 'top-right',
			'top-right'    => 'top-left',
			'bottom-left'  => 'bottom-right',
			'bottom-right' => 'bottom-left',
			'middle-left'  => 'middle-right',
			'middle-right' => 'middle-left',
		);

		return isset( $mirrors[ $anchor ] ) ? $mirrors[ $anchor ] : '';
	}

	/**
	 * Derive brand identity terms for the logo being added.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $logo_args Logo source arguments.
	 * @return string[] Lowercase brand terms.
	 */
	protected function get_logo_identity_terms( $arguments, $logo_args ) {
		$sources = array();

		if ( isset( $arguments['logo_brand_name'] ) && is_string( $arguments['logo_brand_name'] ) ) {
			$sources[] = sanitize_text_field( $arguments['logo_brand_name'] );
		}

		$attachment_id = isset( $logo_args['attachment_id'] ) ? absint( $logo_args['attachment_id'] ) : 0;
		if ( $attachment_id ) {
			$title = get_the_title( $attachment_id );
			if ( $title ) {
				$sources[] = $title;
			}
			$alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
			if ( is_string( $alt ) && '' !== $alt ) {
				$sources[] = $alt;
			}
			$file = get_attached_file( $attachment_id );
			if ( $file ) {
				$sources[] = pathinfo( $file, PATHINFO_FILENAME );
			}
		} elseif ( ! empty( $logo_args['url'] ) ) {
			$path = wp_parse_url( $logo_args['url'], PHP_URL_PATH );
			if ( is_string( $path ) && '' !== $path ) {
				$sources[] = pathinfo( $path, PATHINFO_FILENAME );
			}
		}

		$stopwords = array( 'logo', 'logos', 'image', 'icon', 'icononly', 'png', 'jpg', 'jpeg', 'webp', 'svg', 'pdf', 'the', 'and', 'for', 'with', 'final', 'new', 'copy', 'brand', 'mark', 'transparent', 'version', 'scaled' );
		$terms     = array();

		foreach ( $sources as $source ) {
			$normalised = strtolower( remove_accents( (string) $source ) );
			$parts      = preg_split( '/[^a-z0-9]+/', $normalised );
			if ( ! is_array( $parts ) ) {
				continue;
			}
			foreach ( $parts as $part ) {
				if ( strlen( $part ) < 2 || in_array( $part, $stopwords, true ) ) {
					continue;
				}
				$terms[] = $part;
			}
		}

		return array_values( array_unique( $terms ) );
	}

	/**
	 * Find an existing logo entry whose label matches one of the brand terms.
	 *
	 * @param array    $existing_logos Normalised existing logo entries.
	 * @param string[] $terms          Brand terms derived from the logo attachment.
	 * @return array|null Matching entry or null.
	 */
	protected function find_matching_existing_logo( $existing_logos, $terms ) {
		if ( empty( $existing_logos ) || empty( $terms ) ) {
			return null;
		}

		foreach ( $existing_logos as $logo ) {
			if ( ! is_array( $logo ) ) {
				continue;
			}

			$label = isset( $logo['label'] ) ? (string) $logo['label'] : '';
			if ( '' === $label ) {
				continue;
			}

			$normalised_label = preg_replace( '/[^a-z0-9]+/', '', strtolower( remove_accents( $label ) ) );
			if ( '' === $normalised_label ) {
				continue;
			}

			$label_tokens = preg_split( '/[^a-z0-9]+/', strtolower( remove_accents( $label ) ) );

			foreach ( $terms as $term ) {
				$term = preg_replace( '/[^a-z0-9]+/', '', strtolower( remove_accents( $term ) ) );
				if ( '' === $term ) {
					continue;
				}
				if ( strlen( $term ) >= 3 && false !== strpos( $normalised_label, $term ) ) {
					return $logo;
				}
				if ( is_array( $label_tokens ) && in_array( $term, $label_tokens, true ) ) {
					return $logo;
				}
			}
		}

		return null;
	}

	/**
	 * Build a source reference for results where the image was not modified.
	 *
	 * @param array $arguments Tool arguments.
	 * @return array Source attachment metadata.
	 */
	protected function get_source_reference( $arguments ) {
		$attachment_id = isset( $arguments['attachment_id'] ) ? absint( $arguments['attachment_id'] ) : 0;
		$reference     = array(
			'attachment_id' => $attachment_id,
			'url'           => '',
			'file_name'     => '',
			'mime_type'     => '',
			'bytes'         => 0,
			'title'         => '',
		);

		if ( $attachment_id ) {
			$reference['url']   = (string) wp_get_attachment_url( $attachment_id );
			$reference['title'] = get_the_title( $attachment_id );
			$file               = get_attached_file( $attachment_id );
			if ( $file ) {
				$reference['file_name'] = basename( $file );
				$reference['mime_type'] = (string) get_post_mime_type( $attachment_id );
				$reference['bytes']     = file_exists( $file ) ? (int) filesize( $file ) : 0;
			}
		} elseif ( ! empty( $arguments['url'] ) ) {
			$reference['url'] = esc_url_raw( $arguments['url'] );
		} elseif ( ! empty( $arguments['image_url'] ) ) {
			$reference['url'] = esc_url_raw( $arguments['image_url'] );
		}

		return $reference;
	}

	/**
	 * Score each corner for legibility, collision and balance.
	 *
	 * Backwards-compatible subset of score_logo_candidates(): returns the
	 * composite cost, WCAG contrast ratio and logo-box conflict share for the
	 * four corner anchors.
	 *
	 * @param WP_Image_Editor $image_editor Source image editor.
	 * @param WP_Image_Editor $logo_editor  Logo image editor.
	 * @param array           $logo_size    Target logo width/height.
	 * @param array           $insets       Per-side safe insets.
	 * @param int             $margin       Extra margin in pixels (same value used for the final overlay).
	 * @return array<string,array<string,float>> Composite scores, contrast ratios and conflict shares keyed by corner.
	 */
	protected function score_corner_placement( $image_editor, $logo_editor, $logo_size, $insets, $margin = 0 ) {
		$result = $this->score_logo_candidates( $image_editor, $logo_editor, $logo_size, $insets, $margin );

		return array(
			'scores'   => $result['corner_scores'],
			'contrast' => $result['corner_contrast'],
			'conflict' => $result['corner_conflict'],
		);
	}

	/**
	 * Build the ordered candidate anchors evaluated by automatic logo placement.
	 *
	 * Starts with the nine canonical anchors (corners, edge midpoints, centre)
	 * so ties keep the house-corner preference, then adds the remaining points
	 * of a 5x5 grid across the safe rectangle. Each candidate is an anchor
	 * fraction: x/y of the available travel inside the safe area (0 = flush
	 * with the left/top safe edge, 1 = flush with the right/bottom safe edge).
	 *
	 * @return array<int,array<string,mixed>> Ordered candidate anchors.
	 */
	protected function get_logo_candidate_anchors() {
		$candidates = array();
		$seen       = array();

		foreach ( self::LOGO_ANCHORS as $name => $fraction ) {
			$candidates[] = array(
				'name'     => $name,
				'key'      => $name,
				'x'        => (float) $fraction[0],
				'y'        => (float) $fraction[1],
				'interior' => ( $fraction[0] > 0.0 && $fraction[0] < 1.0 && $fraction[1] > 0.0 && $fraction[1] < 1.0 ),
			);
			$seen[ sprintf( '%.2f,%.2f', $fraction[0], $fraction[1] ) ] = true;
		}

		$steps = array( 0.0, 0.25, 0.5, 0.75, 1.0 );
		foreach ( $steps as $fy ) {
			foreach ( $steps as $fx ) {
				$grid_key = sprintf( '%.2f,%.2f', $fx, $fy );
				if ( isset( $seen[ $grid_key ] ) ) {
					continue;
				}
				$seen[ $grid_key ] = true;
				$candidates[]      = array(
					'name'     => '',
					'key'      => $grid_key,
					'x'        => (float) $fx,
					'y'        => (float) $fy,
					'interior' => ( $fx > 0.0 && $fx < 1.0 && $fy > 0.0 && $fy < 1.0 ),
				);
			}
		}

		return $candidates;
	}

	/**
	 * Score every candidate anchor for automatic logo placement.
	 *
	 * Content-aware search: each candidate is the exact logo box at that anchor,
	 * measured for clutter (brightness contrast + edge energy inside the box),
	 * logo-box collision (share of box pixels far from the box median — a
	 * headline, product edge or wordmark crossing the logo) and WCAG contrast
	 * between the logo colour and the box background. Lower cost is better.
	 * Interior candidates carry a small penalty so the logo prefers the safe
	 * perimeter unless an interior spot is clearly cleaner.
	 *
	 * @param WP_Image_Editor $image_editor Image editor.
	 * @param WP_Image_Editor $logo_editor  Logo image editor.
	 * @param array           $logo_size    Target logo width/height.
	 * @param array           $insets       Per-side safe insets.
	 * @param int             $margin       Extra margin in pixels.
	 * @param array           $extra        Additional candidate anchors (name, key, x, y, interior).
	 * @return array<string,mixed> Scored candidates, top list, corner maps and candidate count.
	 */
	protected function score_logo_candidates( $image_editor, $logo_editor, $logo_size, $insets, $margin = 0, $extra = array() ) {
		$candidates = array_merge( $this->get_logo_candidate_anchors(), is_array( $extra ) ? $extra : array() );
		$defaults   = array(
			'candidates'      => array(),
			'top_candidates'  => array(),
			'count'           => 0,
			'corner_scores'   => array_fill_keys( self::LOGO_CORNERS, 5.0 ),
			'corner_contrast' => array_fill_keys( self::LOGO_CORNERS, 4.5 ),
			'corner_conflict' => array_fill_keys( self::LOGO_CORNERS, 0.0 ),
		);

		$resource = $this->get_editor_image_resource( $image_editor );
		if ( is_wp_error( $resource ) || ! $resource ) {
			return $defaults;
		}

		$image_size = $image_editor->get_size();
		$logo_w     = isset( $logo_size['width'] ) ? (int) $logo_size['width'] : (int) round( $image_size['width'] * 0.1 );
		$logo_h     = isset( $logo_size['height'] ) ? (int) $logo_size['height'] : (int) round( $image_size['height'] * 0.05 );
		$logo_lum   = $this->get_logo_mean_luminance( $logo_editor );
		$scored     = array();

		foreach ( $candidates as $candidate ) {
			$name  = isset( $candidate['name'] ) ? (string) $candidate['name'] : '';
			$key   = isset( $candidate['key'] ) ? (string) $candidate['key'] : $name;
			$fx    = max( 0.0, min( 1.0, isset( $candidate['x'] ) ? (float) $candidate['x'] : 0.0 ) );
			$fy    = max( 0.0, min( 1.0, isset( $candidate['y'] ) ? (float) $candidate['y'] : 0.0 ) );
			$coord = $this->calculate_safe_position(
				$image_size,
				array(
					'width'  => $logo_w,
					'height' => $logo_h,
				),
				'' !== $name ? $name : 'custom',
				(int) $margin,
				$insets,
				array(
					'x' => $fx,
					'y' => $fy,
				)
			);

			$stats = $this->get_region_image_stats( $resource, (int) $coord['x'], (int) $coord['y'], $logo_w, $logo_h );
			if ( null === $stats ) {
				continue;
			}

			$conflict = isset( $stats['conflict'] ) ? (float) $stats['conflict'] : 0.0;
			$bg_lum   = isset( $stats['mean_luminance'] ) ? (float) $stats['mean_luminance'] : 0.5;

			if ( null === $logo_lum ) {
				$ratio = 4.5; // Neutral when the logo luminance cannot be read.
			} else {
				$ratio = ( max( $logo_lum, $bg_lum ) + 0.05 ) / ( min( $logo_lum, $bg_lum ) + 0.05 );
			}

			$tone_contrast = min( 10.0, ( isset( $stats['stdev'] ) ? (float) $stats['stdev'] : 0.0 ) / 12.0 );
			$texture       = min( 10.0, ( isset( $stats['edge'] ) ? (float) $stats['edge'] : 0.0 ) / 6.0 );
			$busyness      = min( 10.0, ( 0.5 * $tone_contrast ) + ( 0.5 * $texture ) );

			$cost = 10.0 - ( 1.2 * min( 7.0, $ratio ) ) + ( 40.0 * $conflict ) + ( 0.3 * $busyness );

			// Prefer the safe perimeter unless an interior spot is clearly cleaner.
			if ( ! empty( $candidate['interior'] ) ) {
				$cost += 0.4;
			}

			$scored[] = array(
				'name'     => $name,
				'key'      => $key,
				'x'        => $fx,
				'y'        => $fy,
				'cost'     => round( $cost, 3 ),
				'contrast' => round( $ratio, 2 ),
				'conflict' => round( $conflict, 3 ),
				'busyness' => round( $busyness, 2 ),
				'coords'   => $coord,
			);
		}

		if ( empty( $scored ) ) {
			return $defaults;
		}

		$by_key = array();
		foreach ( $scored as $entry ) {
			$by_key[ $entry['key'] ] = $entry;
		}

		$ranked = $scored;
		usort(
			$ranked,
			static function ( $a, $b ) {
				if ( $a['cost'] === $b['cost'] ) {
					return 0;
				}
				return ( $a['cost'] < $b['cost'] ) ? -1 : 1;
			}
		);

		$top = array();
		foreach ( array_slice( $ranked, 0, 5 ) as $entry ) {
			$top[] = array(
				'key'      => $entry['key'],
				'cost'     => $entry['cost'],
				'contrast' => $entry['contrast'],
				'conflict' => $entry['conflict'],
			);
		}

		$corner_scores   = array();
		$corner_contrast = array();
		$corner_conflict = array();
		foreach ( self::LOGO_CORNERS as $corner ) {
			if ( isset( $by_key[ $corner ] ) ) {
				$corner_scores[ $corner ]   = $by_key[ $corner ]['cost'];
				$corner_contrast[ $corner ] = $by_key[ $corner ]['contrast'];
				$corner_conflict[ $corner ] = $by_key[ $corner ]['conflict'];
			}
		}

		return array(
			'candidates'      => $scored,
			'top_candidates'  => $top,
			'count'           => count( $scored ),
			'corner_scores'   => $corner_scores,
			'corner_contrast' => $corner_contrast,
			'corner_conflict' => $corner_conflict,
		);
	}

	/**
	 * Normalise a logo_role argument to a supported role.
	 *
	 * @param string $role Raw role value.
	 * @return string 'primary' or 'secondary'.
	 */
	protected function normalise_logo_role( $role ) {
		$role = strtolower( trim( sanitize_text_field( (string) $role ) ) );
		return in_array( $role, self::LOGO_ROLES, true ) ? $role : 'primary';
	}

	/**
	 * Role-based cost adjustment for a candidate anchor.
	 *
	 * A secondary (retailer/stockist/attribution) mark belongs on the quiet lower
	 * perimeter: top-row anchors and interior anchors carry a small penalty so the
	 * supporting mark does not compete with the headline or the featured brand
	 * unless a top or interior spot is clearly cleaner.
	 *
	 * @param array  $candidate Scored candidate anchor.
	 * @param string $role      Normalised logo role.
	 * @return float Extra cost (0 for primary, penalty for secondary).
	 */
	protected function logo_role_cost_adjustment( $candidate, $role ) {
		if ( 'secondary' !== $role ) {
			return 0.0;
		}
		$fy = isset( $candidate['y'] ) ? (float) $candidate['y'] : 0.0;
		if ( $fy <= 0.0 ) {
			return self::LOGO_SECONDARY_TOP_PENALTY;
		}
		if ( $fy >= 1.0 ) {
			return 0.0;
		}
		return self::LOGO_SECONDARY_INTERIOR_PENALTY;
	}

	/**
	 * Build the shared anchor-selection context for a scored candidate list.
	 *
	 * @param array  $candidates  Scored candidates (used for the corner costs filter).
	 * @param array  $blocked     Anchors that must not be used (vision blocked_corners).
	 * @param string $recommended Vision-recommended anchor or corner name.
	 * @param array  $reserved    Anchors reserved by another logo overlay.
	 * @param array  $vision      Normalised vision analysis (optional).
	 * @param string $role        Logo role: primary (default) or secondary.
	 * @return array<string,mixed> Anchor selection context.
	 */
	protected function get_logo_anchor_context( $candidates, $blocked = array(), $recommended = '', $reserved = array(), $vision = array(), $role = 'primary' ) {
		$role        = $this->normalise_logo_role( $role );
		$blocked     = $this->normalise_anchor_list( $blocked );
		$reserved    = $this->normalise_anchor_list( $reserved );
		$unavailable = array_values( array_unique( array_merge( $blocked, $reserved ) ) );
		$recommended = $this->normalise_anchor_name( $recommended );

		$mirrors = array();
		foreach ( $reserved as $anchor ) {
			$mirror = $this->mirror_anchor( $anchor );
			if ( '' !== $mirror ) {
				$mirrors[ $mirror ] = true;
			}
		}

		$corner_scores = is_array( $vision ) && ! empty( $vision['corner_scores'] ) ? $vision['corner_scores'] : array();

		// Corner tie-break preference (legacy filter, applied as a tiny bias so it only breaks exact ties).
		$corner_costs = array();
		foreach ( (array) $candidates as $candidate ) {
			if ( isset( $candidate['key'], $candidate['cost'] ) && in_array( $candidate['key'], self::LOGO_CORNERS, true ) ) {
				$corner_costs[ $candidate['key'] ] = (float) $candidate['cost'];
			}
		}
		$preference = apply_filters( 'wp_mcp_ai_graphic_editor_logo_corner_preference', self::LOGO_CORNERS, $corner_costs, $unavailable );
		$preference = is_array( $preference ) ? array_values( array_intersect( $preference, self::LOGO_CORNERS ) ) : array();

		return array(
			'role'          => $role,
			'blocked'       => $blocked,
			'reserved'      => $reserved,
			'unavailable'   => $unavailable,
			'recommended'   => $recommended,
			'mirrors'       => $mirrors,
			'corner_scores' => $corner_scores,
			'preference'    => $preference,
			'pref_count'    => count( $preference ),
		);
	}

	/**
	 * Adjusted cost of a candidate anchor under the role, vision and lockup priors.
	 *
	 * @param array<string,mixed> $candidate Scored candidate anchor.
	 * @param array<string,mixed> $context   Anchor context from get_logo_anchor_context().
	 * @return float Adjusted cost (lower is better).
	 */
	protected function get_logo_candidate_adjusted_cost( $candidate, $context ) {
		$key  = isset( $candidate['key'] ) ? (string) $candidate['key'] : '';
		$cost = isset( $candidate['cost'] ) ? (float) $candidate['cost'] : 5.0;

		if ( '' !== $context['recommended'] && $key === $context['recommended'] ) {
			$cost -= 0.8;
		}
		if ( isset( $context['corner_scores'][ $key ] ) && is_numeric( $context['corner_scores'][ $key ] ) ) {
			$cost -= 0.06 * ( 5.0 - max( 0.0, min( 10.0, (float) $context['corner_scores'][ $key ] ) ) );
		}
		if ( 'secondary' !== $context['role'] && isset( $context['mirrors'][ $key ] ) ) {
			$cost -= 0.5;
		}
		$pref_index = array_search( $key, $context['preference'], true );
		if ( false !== $pref_index ) {
			$cost -= 0.001 * ( $context['pref_count'] - (int) $pref_index );
		}
		if ( 'vision-anchor' === $key ) {
			$cost -= 1.2;
		}
		$cost += $this->logo_role_cost_adjustment( $candidate, $context['role'] );

		return round( $cost, 3 );
	}

	/**
	 * Choose the best candidate anchor from the scored candidate list.
	 *
	 * Applies the layout priors on top of the local scores: blocked anchors
	 * (vision) and reserved anchors (another logo already placed) are excluded,
	 * the mirror of a reserved anchor gets a symmetry bonus so a lockup stays
	 * balanced, a vision recommendation nudges its anchor, vision corner scores
	 * tune the corner anchors and a vision-supplied fractional anchor gets a
	 * stronger bonus. Ties keep the candidate order (house corners first).
	 *
	 * @param array  $candidates  Scored candidates from score_logo_candidates().
	 * @param array  $blocked     Anchors that must not be used (vision blocked_corners).
	 * @param string $recommended Vision-recommended anchor or corner name.
	 * @param array  $reserved    Anchors reserved by another logo overlay.
	 * @param array  $vision      Normalised vision analysis (optional).
	 * @param string $role        Logo role: primary (default) or secondary.
	 * @return array Chosen candidate with the adjusted cost, blocked list and adjusted scores.
	 */
	protected function choose_best_anchor( $candidates, $blocked = array(), $recommended = '', $reserved = array(), $vision = array(), $role = 'primary' ) {
		$context     = $this->get_logo_anchor_context( $candidates, $blocked, $recommended, $reserved, $vision, $role );
		$unavailable = $context['unavailable'];

		if ( empty( $candidates ) ) {
			return array(
				'name'    => 'bottom-right',
				'key'     => 'bottom-right',
				'x'       => 1.0,
				'y'       => 1.0,
				'cost'    => null,
				'blocked' => $unavailable,
			);
		}

		$available = array();
		foreach ( (array) $candidates as $candidate ) {
			$key = isset( $candidate['key'] ) ? (string) $candidate['key'] : '';
			if ( '' === $key || in_array( $key, $unavailable, true ) ) {
				continue;
			}
			$available[] = $candidate;
		}

		// If every candidate was blocked, fall back to the full candidate list.
		if ( empty( $available ) ) {
			$available = (array) $candidates;
		}

		$best      = null;
		$best_cost = null;
		$adjusted  = array();

		foreach ( $available as $candidate ) {
			$key              = (string) $candidate['key'];
			$cost             = $this->get_logo_candidate_adjusted_cost( $candidate, $context );
			$adjusted[ $key ] = $cost;

			if ( null === $best_cost || $cost < $best_cost ) {
				$best_cost = $cost;
				$best      = $candidate;
			}
		}

		if ( null === $best ) {
			$best = (array) reset( $candidates );
		}

		$best['cost']            = $best_cost;
		$best['adjusted_scores'] = $adjusted;
		$best['blocked']         = $unavailable;

		return $best;
	}

	/**
	 * Anchor priority order for a secondary logo: lower perimeter first, then
	 * the remaining corners in the house preference order, then the edge
	 * midpoints and centre.
	 *
	 * @param array<string,mixed> $context Anchor context from get_logo_anchor_context().
	 * @return string[] Anchor keys in priority order.
	 */
	protected function get_logo_secondary_anchor_order( $context ) {
		$order = self::LOGO_SECONDARY_ANCHORS;
		foreach ( $context['preference'] as $corner ) {
			if ( ! in_array( $corner, $order, true ) ) {
				$order[] = $corner;
			}
		}
		foreach ( array_keys( self::LOGO_ANCHORS ) as $name ) {
			if ( ! in_array( $name, $order, true ) ) {
				$order[] = $name;
			}
		}

		return $order;
	}

	/**
	 * Pick the lowest-cost candidate among an anchor order at one rung.
	 *
	 * @param array<string,array<string,mixed>> $map     Scored candidates keyed by anchor key.
	 * @param string[]                          $order   Anchor keys in priority order.
	 * @param array<string,mixed>               $context Anchor context.
	 * @return array<string,mixed>|null Candidate with adjusted cost, or null when none exist.
	 */
	protected function pick_logo_candidate_in_order( $map, $order, $context ) {
		$best      = null;
		$best_cost = null;
		foreach ( $order as $key ) {
			if ( ! isset( $map[ $key ] ) ) {
				continue;
			}
			$candidate = $map[ $key ];
			$cost      = $this->get_logo_candidate_adjusted_cost( $candidate, $context );
			if ( null === $best_cost || $cost < $best_cost ) {
				$best_cost    = $cost;
				$best         = $candidate;
				$best['cost'] = $cost;
			}
		}

		return $best;
	}

	/**
	 * Pick the lowest-cost candidate among an anchor order that passes the gates.
	 *
	 * @param array<string,array<string,mixed>> $map       Scored candidates keyed by anchor key.
	 * @param string[]                          $order     Anchor keys in priority order.
	 * @param array<string,mixed>               $context   Anchor context.
	 * @param bool                              $use_floor True for the 3:1 floor instead of the 4.5:1 target.
	 * @return array<string,mixed>|null Passing candidate with adjusted cost, or null when none pass.
	 */
	protected function pick_logo_passing_candidate( $map, $order, $context, $use_floor = false ) {
		$best      = null;
		$best_cost = null;
		foreach ( $order as $key ) {
			if ( ! isset( $map[ $key ] ) ) {
				continue;
			}
			$candidate = $map[ $key ];
			if ( ! $this->logo_rung_passes( array( 'candidate' => $candidate ), $use_floor ) ) {
				continue;
			}
			$cost = $this->get_logo_candidate_adjusted_cost( $candidate, $context );
			if ( null === $best_cost || $cost < $best_cost ) {
				$best_cost    = $cost;
				$best         = $candidate;
				$best['cost'] = $cost;
			}
		}

		return $best;
	}

	/**
	 * Assemble a rung selection entry from a rung and its chosen candidate.
	 *
	 * @param int   $index     Rung index (0 = largest).
	 * @param array $rung      Rung evaluation (scale, width, height, engine).
	 * @param array $candidate Chosen candidate with adjusted cost.
	 * @return array<string,mixed> Rung selection.
	 */
	protected function build_logo_rung_selection( $index, $rung, $candidate ) {
		return array(
			'index'     => (int) $index,
			'scale'     => $rung['scale'],
			'width'     => $rung['width'],
			'height'    => $rung['height'],
			'engine'    => isset( $rung['engine'] ) ? $rung['engine'] : array(),
			'candidate' => $candidate,
		);
	}

	/**
	 * Largest rung (rungs are largest first) with a candidate in the anchor
	 * order passing every gate including the 4.5:1 contrast target.
	 *
	 * @param array $rungs   Rung evaluations, largest first.
	 * @param array $maps    Scored candidates keyed by rung index then anchor key.
	 * @param array $anchors Anchor keys in priority order.
	 * @param array $context Anchor context.
	 * @return array<string,mixed>|null Rung selection, or null when no rung passes.
	 */
	protected function select_logo_target_rung( $rungs, $maps, $anchors, $context ) {
		foreach ( $rungs as $index => $rung ) {
			$candidate = $this->pick_logo_passing_candidate( isset( $maps[ $index ] ) ? $maps[ $index ] : array(), $anchors, $context, false );
			if ( null !== $candidate ) {
				return $this->build_logo_rung_selection( $index, $rung, $candidate );
			}
		}

		return null;
	}

	/**
	 * Rung with the lowest-cost floor-passing candidate at the first anchor in
	 * priority order that has any passing rung.
	 *
	 * @param array $rungs     Rung evaluations, largest first.
	 * @param array $maps      Scored candidates keyed by rung index then anchor key.
	 * @param array $anchors   Anchor keys in priority order.
	 * @param array $context   Anchor context.
	 * @param bool  $use_floor True for the 3:1 floor (false tests the 4.5:1 target).
	 * @return array<string,mixed>|null Rung selection, or null when no anchor passes.
	 */
	protected function select_logo_floor_rung( $rungs, $maps, $anchors, $context, $use_floor = true ) {
		foreach ( $anchors as $anchor ) {
			$best      = null;
			$best_cost = null;
			foreach ( $rungs as $index => $rung ) {
				if ( ! isset( $maps[ $index ][ $anchor ] ) ) {
					continue;
				}
				$candidate = $maps[ $index ][ $anchor ];
				if ( ! $this->logo_rung_passes( array( 'candidate' => $candidate ), $use_floor ) ) {
					continue;
				}
				$cost = $this->get_logo_candidate_adjusted_cost( $candidate, $context );
				if ( null === $best_cost || $cost < $best_cost - 0.0001 ) {
					$best_cost         = $cost;
					$candidate['cost'] = $cost;
					$best              = $this->build_logo_rung_selection( $index, $rung, $candidate );
				}
			}
			if ( null !== $best ) {
				return $best;
			}
		}

		return null;
	}

	/**
	 * Lowest-cost rung among an anchor order, ignoring the gates (fixed-anchor fallback).
	 *
	 * @param array $rungs   Rung evaluations, largest first.
	 * @param array $maps    Scored candidates keyed by rung index then anchor key.
	 * @param array $anchors Anchor keys in priority order.
	 * @param array $context Anchor context.
	 * @return array<string,mixed>|null Rung selection, or null when no candidate exists.
	 */
	protected function select_logo_lowest_cost_rung( $rungs, $maps, $anchors, $context ) {
		$best      = null;
		$best_cost = null;
		foreach ( $rungs as $index => $rung ) {
			$candidate = $this->pick_logo_candidate_in_order( isset( $maps[ $index ] ) ? $maps[ $index ] : array(), $anchors, $context );
			if ( null === $candidate ) {
				continue;
			}
			$cost = (float) $candidate['cost'];
			if ( null === $best_cost || $cost < $best_cost - 0.05 ) {
				$best_cost = $cost;
				$best      = $this->build_logo_rung_selection( $index, $rung, $candidate );
			}
		}

		return $best;
	}

	/**
	 * Per-rung candidate under the anchor policy, used for the ladder report.
	 *
	 * @param array  $map          Scored candidates keyed by anchor key.
	 * @param array  $bottom_order Bottom-row anchors in priority order.
	 * @param array  $other_order  Remaining anchors in priority order.
	 * @param string $role         Normalised logo role.
	 * @param array  $context      Anchor context.
	 * @return array<string,mixed>|null Candidate with adjusted cost.
	 */
	protected function pick_logo_policy_candidate_for_rung( $map, $bottom_order, $other_order, $role, $context ) {
		$tiers = array();
		if ( 'secondary' === $role ) {
			$tiers = array(
				array( $bottom_order, false ),
				array( $bottom_order, true ),
				array( $other_order, false ),
				array( $other_order, true ),
			);
		} else {
			$order = array_merge( $bottom_order, $other_order );
			$tiers = array(
				array( $order, false ),
				array( $order, true ),
			);
		}

		foreach ( $tiers as $tier ) {
			$candidate = $this->pick_logo_passing_candidate( $map, $tier[0], $context, $tier[1] );
			if ( null !== $candidate ) {
				return $candidate;
			}
		}

		return $this->pick_logo_candidate_in_order( $map, array_merge( $bottom_order, $other_order ), $context );
	}

	/**
	 * Select the size-ladder rung under the anchor policy.
	 *
	 * - `logo_allowed_anchors` whitelist: search only the allowed anchors (named
	 *   anchors or fractional "x,y" grid keys); if none passes the gates use the
	 *   lowest-cost rung at those anchors.
	 * - Secondary role: try the lower perimeter (bottom-right, bottom-left,
	 *   bottom-center) at the 4.5:1 target and then at the 3:1 floor before any
	 *   top-row or interior anchor, so a retailer signature stays on the footer
	 *   even when only floor contrast is available there; fall back to the full
	 *   grid ladder when nothing in the role order passes.
	 *
	 * @param array  $rungs     Rung evaluations, largest first.
	 * @param array  $blocked   Anchors blocked by vision.
	 * @param string $recommended Vision-recommended corner name.
	 * @param array  $reserved  Anchors reserved by another logo.
	 * @param array  $vision    Normalised vision analysis.
	 * @param string $role      Logo role: primary (default) or secondary.
	 * @param array  $allowed   Normalised allowed anchors from normalise_allowed_anchor_list().
	 * @return array<string,mixed>|null Rung selection with reason, passed and policy.
	 */
	protected function choose_logo_anchor_policy_rung( $rungs, $blocked = array(), $recommended = '', $reserved = array(), $vision = array(), $role = 'primary', $allowed = array() ) {
		$rungs = array_values( array_filter( is_array( $rungs ) ? $rungs : array(), 'is_array' ) );
		if ( empty( $rungs ) ) {
			return null;
		}
		$role = $this->normalise_logo_role( $role );

		$maps = array();
		foreach ( $rungs as $index => $rung ) {
			$map = array();
			if ( isset( $rung['engine']['candidates'] ) && is_array( $rung['engine']['candidates'] ) ) {
				foreach ( $rung['engine']['candidates'] as $candidate ) {
					if ( isset( $candidate['key'] ) ) {
						$map[ (string) $candidate['key'] ] = $candidate;
					}
				}
			}
			$maps[ $index ] = $map;
		}

		$first_map = reset( $maps );
		$context   = $this->get_logo_anchor_context( array_values( is_array( $first_map ) ? $first_map : array() ), $blocked, $recommended, $reserved, $vision, $role );

		$allowed_keys = array();
		foreach ( (array) $allowed as $entry ) {
			if ( is_array( $entry ) && isset( $entry['key'] ) ) {
				$allowed_keys[] = (string) $entry['key'];
			} elseif ( is_string( $entry ) && '' !== $entry ) {
				$allowed_keys[] = $entry;
			}
		}
		$allowed_keys = array_values( array_unique( $allowed_keys ) );

		if ( ! empty( $allowed_keys ) ) {
			$order  = $allowed_keys;
			$policy = 'allowed';
		} elseif ( 'secondary' === $role ) {
			$order  = $this->get_logo_secondary_anchor_order( $context );
			$policy = 'role';
		} else {
			return null;
		}

		// Reserved and vision-blocked anchors are skipped unless the whitelist
		// consists only of those anchors (an explicit pin still wins).
		$usable = array_values( array_diff( $order, $context['unavailable'] ) );
		if ( empty( $usable ) ) {
			$usable = $order;
		}

		$bottom_order = array();
		$other_order  = array();
		foreach ( $usable as $key ) {
			$is_bottom = in_array( $key, self::LOGO_SECONDARY_ANCHORS, true );
			if ( ! $is_bottom ) {
				foreach ( $maps as $map ) {
					if ( isset( $map[ $key ]['y'] ) && (float) $map[ $key ]['y'] >= 1.0 ) {
						$is_bottom = true;
						break;
					}
				}
			}
			if ( $is_bottom ) {
				$bottom_order[] = $key;
			} else {
				$other_order[] = $key;
			}
		}

		$passes = array();
		if ( 'secondary' === $role ) {
			$passes = array(
				array( $bottom_order, false, true ),  // Bottom row at 4.5:1, largest rung first.
				array( $bottom_order, true, false ),  // Bottom row at 3:1 floor, lowest cost.
				array( $other_order, false, true ),   // Remaining anchors at 4.5:1.
				array( $other_order, true, false ),   // Remaining anchors at 3:1 floor.
			);
		} else {
			$passes = array(
				array( $usable, false, true ),
				array( $usable, true, false ),
			);
		}

		$ladder_candidates = array();
		foreach ( $rungs as $index => $rung ) {
			$ladder_candidates[ $index ] = $this->pick_logo_policy_candidate_for_rung( $maps[ $index ], $bottom_order, $other_order, $role, $context );
		}

		foreach ( $passes as $pass ) {
			$anchors        = $pass[0];
			$use_floor      = (bool) $pass[1];
			$prefer_largest = (bool) $pass[2];
			if ( empty( $anchors ) ) {
				continue;
			}

			$selected = $prefer_largest
				? $this->select_logo_target_rung( $rungs, $maps, $anchors, $context )
				: $this->select_logo_floor_rung( $rungs, $maps, $anchors, $context, $use_floor );

			if ( null !== $selected ) {
				$selected['reason']            = $use_floor ? 'contrast_floor' : 'gates_met';
				$selected['passed']            = true;
				$selected['policy']            = $policy;
				$selected['ladder_candidates'] = $ladder_candidates;

				return $selected;
			}
		}

		if ( 'allowed' === $policy ) {
			$selected = $this->select_logo_lowest_cost_rung( $rungs, $maps, $usable, $context );
			if ( null !== $selected ) {
				$selected['reason']            = 'lowest_cost';
				$selected['passed']            = false;
				$selected['policy']            = 'allowed';
				$selected['ladder_candidates'] = $ladder_candidates;

				return $selected;
			}
		}

		// Nothing in the role order passed the gates: fall back to the full grid ladder.
		$fallback = $this->choose_logo_scale_rung( $rungs );
		if ( null !== $fallback ) {
			$fallback['policy'] = 'grid';
		}

		return $fallback;
	}

	/**
	 * Whether a size-ladder rung's best anchor passes the legibility gates.
	 *
	 * Conflict and busyness gates are absolute; the contrast gate is either the
	 * preferred WCAG AA target (4.5:1, since logos usually carry a wordmark) or
	 * the WCAG 2.1 SC 1.4.11 non-text graphical floor (3:1).
	 *
	 * @param array $rung      Rung evaluation with a candidate entry.
	 * @param bool  $use_floor True to test the 3:1 non-text floor instead of the 4.5:1 target.
	 * @return bool True when the rung passes the gates.
	 */
	protected function logo_rung_passes( $rung, $use_floor = false ) {
		$candidate = isset( $rung['candidate'] ) && is_array( $rung['candidate'] ) ? $rung['candidate'] : array();
		if ( ! isset( $candidate['conflict'], $candidate['busyness'], $candidate['contrast'] ) ) {
			return false;
		}
		if ( (float) $candidate['conflict'] > self::LOGO_RUNG_MAX_CONFLICT ) {
			return false;
		}
		if ( (float) $candidate['busyness'] > self::LOGO_RUNG_MAX_BUSYNESS ) {
			return false;
		}
		$min_contrast = $use_floor ? self::LOGO_RUNG_FLOOR_CONTRAST : self::LOGO_RUNG_TARGET_CONTRAST;

		return (float) $candidate['contrast'] >= $min_contrast;
	}

	/**
	 * Choose the logo size rung whose best anchor gives the most legible result.
	 *
	 * Rungs arrive largest first. The first (largest) rung passing every gate
	 * including the preferred 4.5:1 contrast target wins; if none reaches 4.5:1,
	 * the first (largest) rung meeting the gates at the 3:1 non-text floor wins;
	 * if no rung passes at all, the rung with the lowest best-anchor cost is
	 * used (ties keep the larger rung, so a clean frame never shrinks).
	 *
	 * @param array<int,array<string,mixed>> $rungs Rung evaluations, largest first.
	 * @return array|null Chosen rung plus index, reason and passed flag; null when empty.
	 */
	protected function choose_logo_scale_rung( $rungs ) {
		$rungs = array_values( array_filter( is_array( $rungs ) ? $rungs : array(), 'is_array' ) );
		if ( empty( $rungs ) ) {
			return null;
		}

		$passes = array(
			'gates_met'      => false,
			'contrast_floor' => true,
		);

		foreach ( $passes as $reason => $use_floor ) {
			foreach ( $rungs as $index => $rung ) {
				if ( $this->logo_rung_passes( $rung, $use_floor ) ) {
					$chosen           = $rung;
					$chosen['index']  = $index;
					$chosen['reason'] = $reason;
					$chosen['passed'] = true;

					return $chosen;
				}
			}
		}

		$best      = 0;
		$best_cost = null;
		foreach ( $rungs as $index => $rung ) {
			$candidate = isset( $rung['candidate'] ) && is_array( $rung['candidate'] ) ? $rung['candidate'] : array();
			if ( ! isset( $candidate['cost'] ) || ! is_numeric( $candidate['cost'] ) ) {
				continue;
			}
			$cost = (float) $candidate['cost'];
			if ( null === $best_cost || $cost < $best_cost ) {
				$best_cost = $cost;
				$best      = $index;
			}
		}

		$chosen           = $rungs[ $best ];
		$chosen['index']  = $best;
		$chosen['reason'] = 'lowest_cost';
		$chosen['passed'] = false;

		return $chosen;
	}

	/**
	 * Mean WCAG relative luminance of the opaque pixels of a logo image.
	 *
	 * Used by score_corner_placement() to judge whether the logo will read
	 * against each candidate corner background.
	 *
	 * @param WP_Image_Editor $logo_editor Logo image editor.
	 * @return float|null Relative luminance (0-1), or null when the logo has no opaque pixels.
	 */
	protected function get_logo_mean_luminance( $logo_editor ) {
		$resource = $this->get_editor_image_resource( $logo_editor );
		if ( is_wp_error( $resource ) || ! $resource ) {
			return null;
		}

		$size   = $logo_editor->get_size();
		$width  = max( 1, (int) $size['width'] );
		$height = max( 1, (int) $size['height'] );

		if ( $resource instanceof Imagick ) {
			$grid = $this->read_imagick_luminance_grid( $resource, 0, 0, $width, $height );
		} elseif ( is_resource( $resource ) || ( is_object( $resource ) && 'GdImage' === get_class( $resource ) ) ) {
			$grid = $this->read_gd_luminance_grid( $resource, 0, 0, $width, $height );
		} else {
			return null;
		}

		$sum   = 0.0;
		$count = 0;
		foreach ( (array) $grid as $row ) {
			foreach ( (array) $row as $value ) {
				if ( null === $value ) {
					continue;
				}
				$c    = max( 0.0, min( 1.0, (float) $value / 255.0 ) );
				$sum += ( $c <= 0.03928 ) ? ( $c / 12.92 ) : pow( ( $c + 0.055 ) / 1.055, 2.4 );
				++$count;
			}
		}

		return $count > 0 ? $sum / $count : null;
	}

	/**
	 * Read a luminance grid from a GD image resource.
	 *
	 * @param mixed $gd       GD resource or GdImage instance.
	 * @param int   $offset_x Left offset.
	 * @param int   $offset_y Top offset.
	 * @param int   $region_w Region width.
	 * @param int   $region_h Region height.
	 * @return array 2D luminance grid (null entries for transparent pixels).
	 */
	protected function read_gd_luminance_grid( $gd, $offset_x, $offset_y, $region_w, $region_h ) {
		$width  = imagesx( $gd );
		$height = imagesy( $gd );
		$step_x = max( 1, (int) floor( max( $region_w, $region_h ) / 64 ) );
		$step_y = $step_x;
		$grid   = array();

		for ( $y = 0; $y < $region_h; $y += $step_y ) {
			$py = $offset_y + $y;
			if ( $py < 0 || $py >= $height ) {
				continue;
			}
			$row = array();
			for ( $x = 0; $x < $region_w; $x += $step_x ) {
				$px = $offset_x + $x;
				if ( $px < 0 || $px >= $width ) {
					continue;
				}

				$color = imagecolorat( $gd, $px, $py );
				if ( imageistruecolor( $gd ) ) {
					$alpha = ( $color >> 24 ) & 0x7F;
					$r     = ( $color >> 16 ) & 0xFF;
					$g     = ( $color >> 8 ) & 0xFF;
					$b     = $color & 0xFF;
				} else {
					$rgba  = imagecolorsforindex( $gd, $color );
					$alpha = isset( $rgba['alpha'] ) ? (int) $rgba['alpha'] : 0;
					$r     = (int) $rgba['red'];
					$g     = (int) $rgba['green'];
					$b     = (int) $rgba['blue'];
				}

				if ( $alpha >= 100 ) {
					$row[] = null;
					continue;
				}

				$row[] = ( 0.2126 * $r ) + ( 0.7152 * $g ) + ( 0.0722 * $b );
			}
			$grid[] = $row;
		}

		return $grid;
	}

	/**
	 * Read a luminance grid from an Imagick image resource.
	 *
	 * @param Imagick $imagick  Imagick image resource.
	 * @param int     $offset_x Left offset.
	 * @param int     $offset_y Top offset.
	 * @param int     $region_w Region width.
	 * @param int     $region_h Region height.
	 * @return array 2D luminance grid.
	 */
	protected function read_imagick_luminance_grid( $imagick, $offset_x, $offset_y, $region_w, $region_h ) {
		try {
			$region = $imagick->getImageRegion( $region_w, $region_h, $offset_x, $offset_y );
			if ( ! $region ) {
				return array();
			}

			$pixels = $region->exportImagePixels( 0, 0, $region_w, $region_h, 'RGB', Imagick::PIXEL_CHAR );
			$region->clear();
			$region->destroy();

			if ( ! is_array( $pixels ) || empty( $pixels ) ) {
				return array();
			}

			$step_x = max( 1, (int) floor( max( $region_w, $region_h ) / 64 ) );
			$step_y = $step_x;
			$grid   = array();

			for ( $y = 0; $y < $region_h; $y += $step_y ) {
				$row = array();
				for ( $x = 0; $x < $region_w; $x += $step_x ) {
					$index = ( ( $y * $region_w ) + $x ) * 3;
					if ( ! isset( $pixels[ $index ], $pixels[ $index + 1 ], $pixels[ $index + 2 ] ) ) {
						continue;
					}
					$row[] = ( 0.2126 * $pixels[ $index ] ) + ( 0.7152 * $pixels[ $index + 1 ] ) + ( 0.0722 * $pixels[ $index + 2 ] );
				}
				$grid[] = $row;
			}

			return $grid;
		} catch ( Exception $e ) {
			return array();
		}
	}

	/**
	 * Detect a whole-canvas or partial solid background in an image.
	 *
	 * Samples a border-median background colour, then measures how much of the
	 * image sits within LOGO_BG_TOL of it: a whole-canvas solid background needs
	 * every edge strip near the background AND a flat border (mean channel
	 * deviation <= 1.5, which textured paper fails); a partial solid background
	 * needs >= 35% coverage, two solid corners, or one solid edge. Used by auto
	 * placement to rescue a colliding logo box onto a clean solid patch.
	 *
	 * @param WP_Image_Editor $image_editor Image editor.
	 * @return array<string,mixed>|null Detection report, or null when unreadable.
	 */
	protected function detect_logo_background( $image_editor ) {
		$resource = $this->get_editor_image_resource( $image_editor );
		if ( is_wp_error( $resource ) || ! $resource ) {
			return null;
		}

		$size   = $image_editor->get_size();
		$width  = max( 1, (int) $size['width'] );
		$height = max( 1, (int) $size['height'] );

		// Sample down to ~320 px on the longer side to keep detection cheap.
		$step = max( 1, (int) ceil( max( $width, $height ) / 320 ) );

		if ( $resource instanceof Imagick ) {
			$grid = $this->read_imagick_rgb_grid( $resource, $step );
		} elseif ( is_resource( $resource ) || ( is_object( $resource ) && 'GdImage' === get_class( $resource ) ) ) {
			$grid = $this->read_gd_rgb_grid( $resource, $step );
		} else {
			return null;
		}

		$rows = count( $grid );
		$cols = ( $rows > 0 && isset( $grid[0] ) && is_array( $grid[0] ) ) ? count( $grid[0] ) : 0;
		if ( $rows < 4 || $cols < 4 ) {
			return null;
		}

		$border_r = array();
		$border_g = array();
		$border_b = array();

		foreach ( $grid[0] as $pixel ) {
			$border_r[] = $pixel[0];
			$border_g[] = $pixel[1];
			$border_b[] = $pixel[2];
		}
		foreach ( $grid[ $rows - 1 ] as $pixel ) {
			$border_r[] = $pixel[0];
			$border_g[] = $pixel[1];
			$border_b[] = $pixel[2];
		}
		for ( $y = 0; $y < $rows; $y++ ) {
			$first      = $grid[ $y ][0];
			$last       = $grid[ $y ][ $cols - 1 ];
			$border_r[] = $first[0];
			$border_g[] = $first[1];
			$border_b[] = $first[2];
			$border_r[] = $last[0];
			$border_g[] = $last[1];
			$border_b[] = $last[2];
		}

		$bg = array(
			$this->median_value( $border_r ),
			$this->median_value( $border_g ),
			$this->median_value( $border_b ),
		);

		$near_grid = array();
		$dev_grid  = array();
		$near_sum  = 0;

		foreach ( $grid as $row ) {
			$near_row = array();
			$dev_row  = array();
			foreach ( $row as $pixel ) {
				$dev  = max(
					abs( $pixel[0] - $bg[0] ),
					abs( $pixel[1] - $bg[1] ),
					abs( $pixel[2] - $bg[2] )
				);
				$near = ( $dev <= self::LOGO_BG_TOL ) ? 1 : 0;

				$near_row[] = $near;
				$dev_row[]  = (float) $dev;
				$near_sum  += $near;
			}
			$near_grid[] = $near_row;
			$dev_grid[]  = $dev_row;
		}

		$coverage = $near_sum / ( $rows * $cols );

		$strip_h = max( 1, (int) round( $rows * 0.03 ) );
		$strip_w = max( 1, (int) round( $cols * 0.03 ) );

		$edge_near_sum = array(
			'top'    => 0,
			'bottom' => 0,
			'left'   => 0,
			'right'  => 0,
		);
		$edge_dev_sum  = array(
			'top'    => 0.0,
			'bottom' => 0.0,
			'left'   => 0.0,
			'right'  => 0.0,
		);
		$edge_count    = array(
			'top'    => 0,
			'bottom' => 0,
			'left'   => 0,
			'right'  => 0,
		);

		for ( $y = 0; $y < $strip_h; $y++ ) {
			$last_y = $rows - 1 - $y;
			for ( $x = 0; $x < $cols; $x++ ) {
				$edge_near_sum['top'] += $near_grid[ $y ][ $x ];
				$edge_dev_sum['top']  += $dev_grid[ $y ][ $x ];
				++$edge_count['top'];

				$edge_near_sum['bottom'] += $near_grid[ $last_y ][ $x ];
				$edge_dev_sum['bottom']  += $dev_grid[ $last_y ][ $x ];
				++$edge_count['bottom'];
			}
		}
		for ( $y = 0; $y < $rows; $y++ ) {
			for ( $x = 0; $x < $strip_w; $x++ ) {
				$last_x = $cols - 1 - $x;

				$edge_near_sum['left'] += $near_grid[ $y ][ $x ];
				$edge_dev_sum['left']  += $dev_grid[ $y ][ $x ];
				++$edge_count['left'];

				$edge_near_sum['right'] += $near_grid[ $y ][ $last_x ];
				$edge_dev_sum['right']  += $dev_grid[ $y ][ $last_x ];
				++$edge_count['right'];
			}
		}

		$edges    = array();
		$edge_dev = array();
		foreach ( array( 'top', 'bottom', 'left', 'right' ) as $edge ) {
			$edges[ $edge ]    = $edge_count[ $edge ] > 0 ? $edge_near_sum[ $edge ] / $edge_count[ $edge ] : 0.0;
			$edge_dev[ $edge ] = $edge_count[ $edge ] > 0 ? $edge_dev_sum[ $edge ] / $edge_count[ $edge ] : 0.0;
		}
		$flatness = round( max( $edge_dev ), 2 );

		$corner_size   = max( 1, (int) floor( min( $rows, $cols ) / 6 ) );
		$corner_defs   = array(
			'top-left'     => array( 0, 0 ),
			'top-right'    => array( $cols - $corner_size, 0 ),
			'bottom-left'  => array( 0, $rows - $corner_size ),
			'bottom-right' => array( $cols - $corner_size, $rows - $corner_size ),
		);
		$corners       = array();
		$solid_corners = array();
		foreach ( $corner_defs as $corner_name => $origin ) {
			$sum = 0;
			$n   = 0;
			for ( $dy = 0; $dy < $corner_size; $dy++ ) {
				for ( $dx = 0; $dx < $corner_size; $dx++ ) {
					$sum += $near_grid[ $origin[1] + $dy ][ $origin[0] + $dx ];
					++$n;
				}
			}
			$share                   = $n > 0 ? $sum / $n : 0.0;
			$corners[ $corner_name ] = round( $share, 3 );
			if ( $share >= self::LOGO_BG_CORNER_SHARE ) {
				$solid_corners[] = $corner_name;
			}
		}

		$top_run = 0;
		for ( $y = 0; $y < $rows; $y++ ) {
			$share = array_sum( $near_grid[ $y ] ) / $cols;
			if ( $share < self::LOGO_BG_PARTIAL_EDGE ) {
				break;
			}
			++$top_run;
		}
		$bottom_run = 0;
		for ( $y = $rows - 1; $y >= 0; $y-- ) {
			$share = array_sum( $near_grid[ $y ] ) / $cols;
			if ( $share < self::LOGO_BG_PARTIAL_EDGE ) {
				break;
			}
			++$bottom_run;
		}

		$min_edge = min( $edges );
		$max_edge = max( $edges );

		if ( $min_edge >= self::LOGO_BG_WHOLE_EDGE && $flatness <= self::LOGO_BG_WHOLE_MAX_DEV ) {
			$kind = 'whole';
		} elseif ( $coverage >= self::LOGO_BG_PARTIAL_COVERAGE
			|| count( $solid_corners ) >= 2
			|| $max_edge >= self::LOGO_BG_PARTIAL_EDGE
		) {
			$kind = 'partial';
		} else {
			$kind = 'none';
		}

		return array(
			'kind'          => $kind,
			'bg_rgb'        => array( (int) round( $bg[0] ), (int) round( $bg[1] ), (int) round( $bg[2] ) ),
			'coverage'      => round( $coverage, 3 ),
			'edges'         => array(
				'top'    => round( $edges['top'], 3 ),
				'bottom' => round( $edges['bottom'], 3 ),
				'left'   => round( $edges['left'], 3 ),
				'right'  => round( $edges['right'], 3 ),
			),
			'flatness'      => $flatness,
			'corners'       => $corners,
			'top_run'       => $top_run,
			'bottom_run'    => $bottom_run,
			'solid_corners' => $solid_corners,
			'sample_step'   => $step,
		);
	}

	/**
	 * Read a sampled RGB grid from a GD image resource.
	 *
	 * @param mixed $gd   GD resource or GdImage instance.
	 * @param int   $step Sample step in pixels (1 = every pixel).
	 * @return array 2D RGB grid (each cell is array{r:int,g:int,b:int}).
	 */
	protected function read_gd_rgb_grid( $gd, $step = 1 ) {
		$width  = imagesx( $gd );
		$height = imagesy( $gd );
		$step_x = max( 1, (int) $step );
		$step_y = $step_x;
		$rows   = array();
		$true   = imageistruecolor( $gd );

		for ( $py = 0; $py < $height; $py += $step_y ) {
			$row = array();
			for ( $px = 0; $px < $width; $px += $step_x ) {
				$color = imagecolorat( $gd, $px, $py );
				if ( $true ) {
					$row[] = array(
						( $color >> 16 ) & 0xFF,
						( $color >> 8 ) & 0xFF,
						$color & 0xFF,
					);
				} else {
					$rgba  = imagecolorsforindex( $gd, $color );
					$row[] = array(
						(int) $rgba['red'],
						(int) $rgba['green'],
						(int) $rgba['blue'],
					);
				}
			}
			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * Read a sampled RGB grid from an Imagick image resource.
	 *
	 * @param Imagick $imagick Imagick image resource.
	 * @param int     $step    Sample step in pixels (1 = every pixel).
	 * @return array 2D RGB grid (each cell is array{r:int,g:int,b:int}).
	 */
	protected function read_imagick_rgb_grid( $imagick, $step = 1 ) {
		$step_x = max( 1, (int) $step );
		$step_y = $step_x;

		try {
			$width  = $imagick->getImageWidth();
			$height = $imagick->getImageHeight();
			$rows   = array();

			for ( $py = 0; $py < $height; $py += $step_y ) {
				$pixels = $imagick->exportImagePixels( 0, $py, $width, 1, 'RGB', Imagick::PIXEL_CHAR );
				if ( ! is_array( $pixels ) || empty( $pixels ) ) {
					continue;
				}
				$row = array();
				for ( $px = 0; $px < $width; $px += $step_x ) {
					$index = $px * 3;
					if ( ! isset( $pixels[ $index ], $pixels[ $index + 1 ], $pixels[ $index + 2 ] ) ) {
						continue;
					}
					$row[] = array(
						(int) $pixels[ $index ],
						(int) $pixels[ $index + 1 ],
						(int) $pixels[ $index + 2 ],
					);
				}
				$rows[] = $row;
			}

			return $rows;
		} catch ( Exception $e ) {
			return array();
		}
	}

	/**
	 * Median of a list of numeric values (average of the middle two when even).
	 *
	 * @param array $values Numeric values.
	 * @return float Median value (0.0 when empty).
	 */
	protected function median_value( $values ) {
		$values = is_array( $values ) ? $values : array();
		$count  = count( $values );
		if ( 0 === $count ) {
			return 0.0;
		}
		sort( $values, SORT_NUMERIC );
		$middle = (int) floor( ( $count - 1 ) / 2 );
		if ( 0 === $count % 2 ) {
			return ( (float) $values[ $middle ] + (float) $values[ $middle + 1 ] ) / 2.0;
		}

		return (float) $values[ $middle ];
	}

	/**
	 * Compute luminance contrast and edge energy for a rectangular region.
	 *
	 * @param mixed $image_resource GD or Imagick image resource.
	 * @param int   $offset_x       Left offset.
	 * @param int   $offset_y       Top offset.
	 * @param int   $region_w       Region width.
	 * @param int   $region_h       Region height.
	 * @return array|null Array with stdev and edge keys, or null on failure.
	 */
	protected function get_region_image_stats( $image_resource, $offset_x, $offset_y, $region_w, $region_h ) {
		if ( $region_w < 1 || $region_h < 1 ) {
			return null;
		}

		$grid = null;
		if ( $image_resource instanceof Imagick ) {
			$grid = $this->read_imagick_luminance_grid( $image_resource, $offset_x, $offset_y, $region_w, $region_h );
		} elseif ( is_resource( $image_resource ) || ( is_object( $image_resource ) && 'GdImage' === get_class( $image_resource ) ) ) {
			$grid = $this->read_gd_luminance_grid( $image_resource, $offset_x, $offset_y, $region_w, $region_h );
		}

		if ( empty( $grid ) ) {
			return null;
		}

		$values = array();
		$edges  = array();
		$rows   = count( $grid );

		for ( $y = 0; $y < $rows; $y++ ) {
			$row  = $grid[ $y ];
			$cols = count( $row );
			for ( $x = 0; $x < $cols; $x++ ) {
				$value = $row[ $x ];
				if ( null === $value ) {
					continue;
				}
				$values[] = $value;

				if ( $x > 0 && isset( $row[ $x - 1 ] ) && null !== $row[ $x - 1 ] ) {
					$edges[] = abs( $value - $row[ $x - 1 ] );
				}
				if ( $y > 0 && isset( $grid[ $y - 1 ][ $x ] ) && null !== $grid[ $y - 1 ][ $x ] ) {
					$edges[] = abs( $value - $grid[ $y - 1 ][ $x ] );
				}
			}
		}

		if ( count( $values ) < 4 ) {
			return null;
		}

		$count = count( $values );
		$mean  = array_sum( $values ) / $count;
		$var   = 0.0;
		foreach ( $values as $value ) {
			$var += ( $value - $mean ) * ( $value - $mean );
		}

		$step = max( 1, (int) floor( max( $region_w, $region_h ) / 64 ) );
		$edge = ! empty( $edges ) ? ( array_sum( $edges ) / count( $edges ) ) / $step : 0.0;

		// Collision share: pixels far from the region median (~12% of full scale).
		$sorted = $values;
		sort( $sorted );
		$median = $sorted[ (int) floor( ( $count - 1 ) / 2 ) ];
		$far    = 0;
		foreach ( $sorted as $value ) {
			if ( abs( $value - $median ) > 30 ) {
				++$far;
			}
		}

		// Mean WCAG relative luminance of the region.
		$lin_sum = 0.0;
		foreach ( $sorted as $value ) {
			$c        = max( 0.0, min( 1.0, (float) $value / 255.0 ) );
			$lin_sum += ( $c <= 0.03928 ) ? ( $c / 12.92 ) : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}

		return array(
			'stdev'          => sqrt( $var / $count ),
			'edge'           => $edge,
			'conflict'       => $far / $count,
			'mean_luminance' => $lin_sum / $count,
		);
	}

	/**
	 * Whether a candidate logo box sits beside an existing mark on the same row.
	 *
	 * Co-brand guidance keeps clear space between partner marks and forbids
	 * ad-hoc side-by-side lockups. Two boxes are on the same row when their
	 * vertical overlap is at least 35% of the smaller box height. A candidate is
	 * a violation when it overlaps an avoid box, or when it shares a row with an
	 * avoid box in any position other than a symmetric corner pair
	 * (top-left/top-right or bottom-left/bottom-right) with at least one
	 * logo-height of horizontal clear space between the boxes.
	 *
	 * @param array $candidate  Scored candidate anchor with coords, x, y and key.
	 * @param array $logo_size  Logo width/height being evaluated.
	 * @param array $avoid_boxes Normalised avoid boxes from normalise_avoid_boxes().
	 * @return bool True when the candidate must be rejected for separation.
	 */
	protected function logo_separation_violation( $candidate, $logo_size, $avoid_boxes ) {
		if ( empty( $avoid_boxes ) || ! is_array( $candidate ) || ! isset( $candidate['coords'] ) ) {
			return false;
		}

		$logo_w = isset( $logo_size['width'] ) ? (int) $logo_size['width'] : 0;
		$logo_h = isset( $logo_size['height'] ) ? (int) $logo_size['height'] : 0;
		if ( $logo_w < 1 || $logo_h < 1 ) {
			return false;
		}

		$ax0 = (float) $candidate['coords']['x'];
		$ay0 = (float) $candidate['coords']['y'];
		$ax1 = $ax0 + $logo_w;
		$ay1 = $ay0 + $logo_h;

		$candidate_key = isset( $candidate['key'] ) ? (string) $candidate['key'] : '';

		foreach ( $avoid_boxes as $avoid ) {
			if ( ! isset( $avoid['x'], $avoid['y'], $avoid['width'], $avoid['height'] ) ) {
				continue;
			}
			$bx0 = (float) $avoid['x'];
			$by0 = (float) $avoid['y'];
			$bw  = (float) $avoid['width'];
			$bh  = (float) $avoid['height'];
			$bx1 = $bx0 + $bw;
			$by1 = $by0 + $bh;

			$overlap = min( $ay1, $by1 ) - max( $ay0, $by0 );
			$min_h   = min( $logo_h, $bh );
			if ( $overlap <= 0 || $overlap < self::LOGO_SEPARATION_ROW_OVERLAP * $min_h ) {
				continue;
			}

			$gap = max( $bx0 - $ax1, $ax0 - $bx1 );
			if ( $gap < 0 ) {
				return true;
			}

			$avoid_key = isset( $avoid['anchor_key'] ) ? (string) $avoid['anchor_key'] : '';
			if ( $this->is_logo_symmetric_pair( $candidate_key, $avoid_key ) && $gap >= $min_h ) {
				continue;
			}

			return true;
		}

		return false;
	}

	/**
	 * Whether two anchor keys form a symmetric corner pair that may share a row.
	 *
	 * @param string $first  First anchor key.
	 * @param string $second Second anchor key.
	 * @return bool True for top-left/top-right or bottom-left/bottom-right pairs.
	 */
	protected function is_logo_symmetric_pair( $first, $second ) {
		if ( '' === $first || '' === $second ) {
			return false;
		}
		foreach ( self::LOGO_SYMMETRIC_PAIRS as $pair ) {
			if ( ( $first === $pair[0] && $second === $pair[1] ) || ( $first === $pair[1] && $second === $pair[0] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Choose the best corner from placement scores.
	 *
	 * Lower scores are better. Blocked corners (existing logos, text, product) and
	 * reserved corners (a logo already placed by the caller) are skipped so the
	 * lockup stays balanced and symmetric. An optional contrast score map nudges
	 * the choice toward the corner where the logo reads best.
	 *
	 * @param array  $corner_scores   Placement cost per corner (0 = best).
	 * @param array  $blocked         Corners that should not be used.
	 * @param string $recommended     Optional vision-recommended corner.
	 * @param array  $reserved        Corners reserved by another logo overlay.
	 * @param array  $contrast_scores Optional contrast scores per corner (0-10, higher = stronger contrast).
	 * @return array Chosen corner data.
	 */
	protected function choose_best_corner( $corner_scores, $blocked = array(), $recommended = '', $reserved = array(), $contrast_scores = array() ) {
		$scores      = is_array( $corner_scores ) ? $corner_scores : array();
		$blocked     = array_values( array_intersect( array_map( 'sanitize_text_field', (array) $blocked ), self::LOGO_CORNERS ) );
		$reserved    = array_values( array_intersect( array_map( 'sanitize_text_field', (array) $reserved ), self::LOGO_CORNERS ) );
		$unavailable = array_values( array_unique( array_merge( $blocked, $reserved ) ) );

		$preference = apply_filters( 'wp_mcp_ai_graphic_editor_logo_corner_preference', self::LOGO_CORNERS, $scores, $unavailable );
		$preference = is_array( $preference ) ? array_values( array_intersect( $preference, self::LOGO_CORNERS ) ) : array();
		if ( empty( $preference ) ) {
			$preference = self::LOGO_CORNERS;
		}

		$recommended = '' !== $recommended ? $this->normalise_corner_name( $recommended ) : '';

		if ( '' !== $recommended && ! in_array( $recommended, $unavailable, true ) ) {
			return array(
				'corner'  => $recommended,
				'score'   => isset( $scores[ $recommended ] ) ? (float) $scores[ $recommended ] : null,
				'blocked' => $unavailable,
				'scores'  => $scores,
			);
		}

		$candidates = array_values( array_diff( $preference, $unavailable ) );
		if ( empty( $candidates ) ) {
			$candidates = $preference;
		}

		$contrast_scores = is_array( $contrast_scores ) ? $contrast_scores : array();

		$cost = array();
		foreach ( $candidates as $corner ) {
			$value = isset( $scores[ $corner ] ) ? (float) $scores[ $corner ] : 5.0;
			if ( isset( $contrast_scores[ $corner ] ) && is_numeric( $contrast_scores[ $corner ] ) ) {
				$value -= 0.25 * max( 0.0, min( 10.0, (float) $contrast_scores[ $corner ] ) );
			}
			$cost[ $corner ] = $value;
		}

		$best       = $candidates[0];
		$best_score = $cost[ $best ];

		foreach ( $candidates as $corner ) {
			if ( $cost[ $corner ] < $best_score ) {
				$best       = $corner;
				$best_score = $cost[ $corner ];
			}
		}

		return array(
			'corner'  => $best,
			'blocked' => $unavailable,
			'scores'  => $scores,
		);
	}

	/**
	 * Calculate per-side safe insets for logo placement.
	 *
	 * Industry guidance keeps logos inside a safe zone of roughly 10% of the
	 * shorter side and reserves larger top/bottom margins for vertical
	 * full-screen formats (9:16 Stories/Reels) where platform UI overlays the
	 * frame edges and a right-side action stack.
	 *
	 * @param array    $image_size Image size with width and height.
	 * @param int|null $override   Explicit inset in pixels, or null for automatic.
	 * @return array<string,int> Insets keyed by top, right, bottom, left.
	 */
	protected function calculate_safe_insets( $image_size, $override = null ) {
		$width  = max( 1, (int) $image_size['width'] );
		$height = max( 1, (int) $image_size['height'] );

		if ( null !== $override ) {
			$inset = max( 0, (int) $override );
			return array(
				'top'    => min( $inset, $height ),
				'right'  => min( $inset, $width ),
				'bottom' => min( $inset, $height ),
				'left'   => min( $inset, $width ),
			);
		}

		$short  = min( $width, $height );
		$base   = max( 24, (int) round( $short * 0.10 ) );
		$insets = array(
			'top'    => $base,
			'right'  => $base,
			'bottom' => $base,
			'left'   => $base,
		);

		if ( ( $height / $width ) >= 1.5 ) {
			$vertical         = max( $base, (int) round( $height * 0.12 ) );
			$insets['top']    = $vertical;
			$insets['bottom'] = $vertical;
			$insets['right']  = max( $base, (int) round( $width * 0.08 ) );
		}

		// Never consume more than 20% of a dimension (tiny canvases).
		$insets['top']    = min( $insets['top'], (int) floor( $height * 0.2 ) );
		$insets['bottom'] = min( $insets['bottom'], (int) floor( $height * 0.2 ) );
		$insets['left']   = min( $insets['left'], (int) floor( $width * 0.2 ) );
		$insets['right']  = min( $insets['right'], (int) floor( $width * 0.2 ) );

		return $insets;
	}

	/**
	 * Calculate the logo dimensions for a target scale.
	 *
	 * The logo is never upscaled past its native width and never distorted:
	 * height follows the source aspect ratio.
	 *
	 * @param array $image_size Canvas size with width and height.
	 * @param array $logo_size  Native logo size with width and height.
	 * @param float $scale      Logo scale relative to the canvas width.
	 * @return array{width:int,height:int} Target logo dimensions.
	 */
	protected function calculate_logo_dimensions( $image_size, $logo_size, $scale ) {
		$image_width = max( 1, (int) $image_size['width'] );
		$logo_width  = max( 1, (int) $logo_size['width'] );
		$logo_height = max( 1, (int) $logo_size['height'] );
		$ratio       = $logo_width / $logo_height;

		$max_width = (int) round( $image_width * (float) $scale );
		$target_w  = max( 1, min( $max_width, $logo_width ) );
		$target_h  = max( 1, (int) round( $target_w / $ratio ) );

		return array(
			'width'  => $target_w,
			'height' => $target_h,
		);
	}

	/**
	 * Calculate logo coordinates honouring per-side safe insets.
	 *
	 * @param array      $image_size   Image size.
	 * @param array      $overlay_size Logo size.
	 * @param string     $position     Position name (anchor name or 'custom').
	 * @param int        $margin       Extra margin in pixels.
	 * @param array      $insets       Per-side safe insets.
	 * @param array|null $anchor       Fractional anchor {x, y} (0-1) used when $position is 'custom'.
	 * @return array Coordinates with x and y keys.
	 */
	protected function calculate_safe_position( $image_size, $overlay_size, $position, $margin, $insets = array(), $anchor = null ) {
		$margin = max( 0, (int) $margin );
		$insets = array_merge(
			array(
				'top'    => 0,
				'right'  => 0,
				'bottom' => 0,
				'left'   => 0,
			),
			is_array( $insets ) ? $insets : array()
		);

		$left   = max( $margin, (int) $insets['left'] );
		$right  = max( $margin, (int) $insets['right'] );
		$top    = max( $margin, (int) $insets['top'] );
		$bottom = max( $margin, (int) $insets['bottom'] );

		$width  = (int) $image_size['width'];
		$height = (int) $image_size['height'];
		$logo_w = (int) $overlay_size['width'];
		$logo_h = (int) $overlay_size['height'];

		$travel_x = max( 0, $width - $left - $right - $logo_w );
		$travel_y = max( 0, $height - $top - $bottom - $logo_h );

		switch ( $position ) {
			case 'top-left':
				$coords = array(
					'x' => $left,
					'y' => $top,
				);
				break;
			case 'top-center':
				$coords = array(
					'x' => $left + (int) round( $travel_x / 2 ),
					'y' => $top,
				);
				break;
			case 'top-right':
				$coords = array(
					'x' => $width - $logo_w - $right,
					'y' => $top,
				);
				break;
			case 'middle-left':
				$coords = array(
					'x' => $left,
					'y' => $top + (int) round( $travel_y / 2 ),
				);
				break;
			case 'middle-right':
				$coords = array(
					'x' => $width - $logo_w - $right,
					'y' => $top + (int) round( $travel_y / 2 ),
				);
				break;
			case 'bottom-left':
				$coords = array(
					'x' => $left,
					'y' => $height - $logo_h - $bottom,
				);
				break;
			case 'bottom-center':
				$coords = array(
					'x' => $left + (int) round( $travel_x / 2 ),
					'y' => $height - $logo_h - $bottom,
				);
				break;
			case 'bottom-right':
				$coords = array(
					'x' => $width - $logo_w - $right,
					'y' => $height - $logo_h - $bottom,
				);
				break;
			case 'custom':
				$fraction = $this->normalise_anchor_fraction( $anchor );
				$fx       = null !== $fraction ? $fraction['x'] : 0.5;
				$fy       = null !== $fraction ? $fraction['y'] : 0.5;
				$coords   = array(
					'x' => $left + (int) round( $fx * $travel_x ),
					'y' => $top + (int) round( $fy * $travel_y ),
				);
				break;
			case 'center':
			default:
				$coords = array(
					'x' => (int) round( ( $width - $logo_w ) / 2 ),
					'y' => (int) round( ( $height - $logo_h ) / 2 ),
				);
				break;
		}

		$coords['x'] = max( 0, min( $coords['x'], max( 0, $width - $logo_w ) ) );
		$coords['y'] = max( 0, min( $coords['y'], max( 0, $height - $logo_h ) ) );

		return $coords;
	}

	/**
	 * Execute resize graphic operation (LOCAL).
	 *
	 * @param array $arguments Tool arguments.
	 * @param int   $user_id   User ID.
	 * @return array|WP_Error Tool results or error.
	 */
	protected function execute_resize_graphic( $arguments, $user_id ) {
		$image_editor = $this->load_source_image( $arguments, $user_id );
		if ( is_wp_error( $image_editor ) ) {
			return $image_editor;
		}

		$original_size = $image_editor->get_size();
		$width         = isset( $arguments['target_width'] ) ? absint( $arguments['target_width'] ) : 0;
		$height        = isset( $arguments['target_height'] ) ? absint( $arguments['target_height'] ) : 0;

		if ( ! $width && ! $height ) {
			if ( isset( $image_editor->temp_file ) ) {
				$this->delete_temp_file( $image_editor->temp_file );
			}
			return new WP_Error( 'wp_mcp_ai_missing_dimensions', __( 'Either target_width or target_height must be specified.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
		}

		$maintain_ratio = isset( $arguments['maintain_ratio'] ) ? (bool) $arguments['maintain_ratio'] : true;

		if ( $maintain_ratio ) {
			if ( $width && ! $height ) {
				$ratio  = $width / $original_size['width'];
				$height = (int) round( $original_size['height'] * $ratio );
			} elseif ( ! $width && $height ) {
				$ratio = $height / $original_size['height'];
				$width = (int) round( $original_size['width'] * $ratio );
			}
		} else {
			$width  = ! empty( $width ) ? $width : $original_size['width'];
			$height = ! empty( $height ) ? $height : $original_size['height'];
		}

		$result = $image_editor->resize( $width, $height, false );

		if ( is_wp_error( $result ) ) {
			if ( isset( $image_editor->temp_file ) ) {
				$this->delete_temp_file( $image_editor->temp_file );
			}
			return $result;
		}

		// Handle format conversion.
		$output_format = isset( $arguments['output_format'] ) ? sanitize_text_field( $arguments['output_format'] ) : 'png';
		$output_format = ( 'jpg' === $output_format ) ? 'jpeg' : $output_format;

		if ( in_array( $output_format, array( 'jpeg', 'webp' ), true ) ) {
			$quality = isset( $arguments['quality'] ) ? absint( $arguments['quality'] ) : 90;
			$image_editor->set_quality( max( 1, min( 100, $quality ) ) );
		}

		$arguments['target_format'] = $output_format;
		$storage                    = $this->save_as_attachment( $image_editor, $arguments, $user_id, 'resized-' . $output_format );

		if ( isset( $image_editor->temp_file ) ) {
			$this->delete_temp_file( $image_editor->temp_file );
		}

		if ( is_wp_error( $storage ) ) {
			return $storage;
		}

		$new_size = isset( $storage['size'] ) ? $storage['size'] : array(
			'width'  => $width,
			'height' => $height,
		);

		$message = sprintf(
			/* translators: 1: original dimensions, 2: new dimensions, 3: format */
			__( 'Successfully resized from %1$s to %2$s (%3$s)', 'mcp-ai-wpoos' ),
			$original_size['width'] . 'x' . $original_size['height'],
			$new_size['width'] . 'x' . $new_size['height'],
			strtoupper( $output_format )
		);

		return array(
			'attachment_id'   => $storage['attachment_id'],
			'url'             => $storage['url'],
			'file_name'       => $storage['file_name'],
			'mime_type'       => $storage['mime_type'],
			'bytes'           => $storage['bytes'],
			'title'           => $storage['title'],
			'original_width'  => $original_size['width'],
			'original_height' => $original_size['height'],
			'new_width'       => $new_size['width'],
			'new_height'      => $new_size['height'],
			'output_format'   => $output_format,
			'operation'       => 'resize_graphic',
			'text'            => $message,
			'message'         => $message,
		);
	}

	/**
	 * Execute expand scene operation (LOCAL).
	 *
	 * @param array $arguments Tool arguments.
	 * @param int   $user_id   User ID.
	 * @return array|WP_Error Tool results or error.
	 */
	protected function execute_expand_scene( $arguments, $user_id ) {
		// Load source image.
		$image_editor = $this->load_source_image( $arguments, $user_id );
		if ( is_wp_error( $image_editor ) ) {
			return $image_editor;
		}

		$original_size = $image_editor->get_size();

		// Get parameters.
		$direction        = isset( $arguments['expand_direction'] ) ? sanitize_text_field( $arguments['expand_direction'] ) : 'all';
		$pixels           = isset( $arguments['expand_pixels'] ) ? absint( $arguments['expand_pixels'] ) : 50;
		$background_color = isset( $arguments['background_color'] ) ? sanitize_text_field( $arguments['background_color'] ) : 'transparent';

		// Validate direction.
		$valid_directions = array( 'all', 'top', 'bottom', 'left', 'right', 'horizontal', 'vertical' );
		if ( ! in_array( $direction, $valid_directions, true ) ) {
			if ( isset( $image_editor->temp_file ) ) {
				$this->delete_temp_file( $image_editor->temp_file );
			}
			return new WP_Error( 'wp_mcp_ai_invalid_direction', __( 'Invalid expansion direction.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
		}

		// Calculate new dimensions and offsets.
		$expansion = $this->calculate_expansion( $original_size, $direction, $pixels );

		// Parse background color.
		if ( 'transparent' !== $background_color ) {
			$color = $this->parse_hex_color( $background_color );
			if ( is_wp_error( $color ) ) {
				if ( isset( $image_editor->temp_file ) ) {
					$this->delete_temp_file( $image_editor->temp_file );
				}
				return $color;
			}
		} else {
			$color = 'transparent';
		}

		// Perform canvas expansion.
		$expand_result = $this->expand_canvas( $image_editor, $expansion, $color );

		if ( is_wp_error( $expand_result ) ) {
			if ( isset( $image_editor->temp_file ) ) {
				$this->delete_temp_file( $image_editor->temp_file );
			}
			return $expand_result;
		}

		// Save as new attachment.
		$storage = $this->save_as_attachment( $image_editor, $arguments, $user_id, 'expanded' );

		if ( isset( $image_editor->temp_file ) ) {
			$this->delete_temp_file( $image_editor->temp_file );
		}

		if ( is_wp_error( $storage ) ) {
			return $storage;
		}

		$message = sprintf(
			/* translators: 1: direction, 2: pixels, 3: original dimensions, 4: new dimensions */
			__( 'Successfully expanded canvas %1$s by %2$d pixels from %3$s to %4$s.', 'mcp-ai-wpoos' ),
			$direction,
			$pixels,
			$original_size['width'] . 'x' . $original_size['height'],
			$expansion['new_width'] . 'x' . $expansion['new_height']
		);

		return array(
			'attachment_id'   => $storage['attachment_id'],
			'url'             => $storage['url'],
			'file_name'       => $storage['file_name'],
			'mime_type'       => $storage['mime_type'],
			'bytes'           => $storage['bytes'],
			'title'           => $storage['title'],
			'operation'       => 'expand_scene',
			'direction'       => $direction,
			'pixels'          => $pixels,
			'original_width'  => $original_size['width'],
			'original_height' => $original_size['height'],
			'new_width'       => $expansion['new_width'],
			'new_height'      => $expansion['new_height'],
			'text'            => $message,
			'message'         => $message,
		);
	}

	/**
	 * Calculate position coordinates.
	 *
	 * @param array  $image_size   Image size.
	 * @param array  $overlay_size Overlay size.
	 * @param string $position     Position name.
	 * @param int    $margin       Margin pixels.
	 * @return array Coordinates.
	 */
	protected function calculate_position( $image_size, $overlay_size, $position, $margin ) {
		$coords = array(
			'x' => 0,
			'y' => 0,
		);

		switch ( $position ) {
			case 'top-left':
				$coords = array(
					'x' => $margin,
					'y' => $margin,
				);
				break;
			case 'top-right':
				$coords['x'] = $image_size['width'] - $overlay_size['width'] - $margin;
				$coords['y'] = $margin;
				break;
			case 'bottom-left':
				$coords['x'] = $margin;
				$coords['y'] = $image_size['height'] - $overlay_size['height'] - $margin;
				break;
			case 'bottom-right':
				$coords['x'] = $image_size['width'] - $overlay_size['width'] - $margin;
				$coords['y'] = $image_size['height'] - $overlay_size['height'] - $margin;
				break;
			case 'center':
				$coords['x'] = (int) round( ( $image_size['width'] - $overlay_size['width'] ) / 2 );
				$coords['y'] = (int) round( ( $image_size['height'] - $overlay_size['height'] ) / 2 );
				break;
		}

		$coords['x'] = max( 0, $coords['x'] );
		$coords['y'] = max( 0, $coords['y'] );

		return $coords;
	}

	/**
	 * Calculate expansion dimensions and offsets.
	 *
	 * @param array  $original_size Original image size with width and height.
	 * @param string $direction     Expansion direction.
	 * @param int    $pixels        Pixels to expand.
	 * @return array Expansion data with new_width, new_height, offset_x, offset_y.
	 */
	protected function calculate_expansion( $original_size, $direction, $pixels ) {
		$new_width  = $original_size['width'];
		$new_height = $original_size['height'];
		$offset_x   = 0;
		$offset_y   = 0;

		switch ( $direction ) {
			case 'all':
				$new_width  += $pixels * 2;
				$new_height += $pixels * 2;
				$offset_x    = $pixels;
				$offset_y    = $pixels;
				break;
			case 'top':
				$new_height += $pixels;
				$offset_y    = $pixels;
				break;
			case 'bottom':
				$new_height += $pixels;
				break;
			case 'left':
				$new_width += $pixels;
				$offset_x   = $pixels;
				break;
			case 'right':
				$new_width += $pixels;
				break;
			case 'horizontal':
				$new_width += $pixels * 2;
				$offset_x   = $pixels;
				break;
			case 'vertical':
				$new_height += $pixels * 2;
				$offset_y    = $pixels;
				break;
		}

		return array(
			'new_width'  => $new_width,
			'new_height' => $new_height,
			'offset_x'   => $offset_x,
			'offset_y'   => $offset_y,
		);
	}

	/**
	 * Parse hex color string into RGB components.
	 *
	 * @param string $hex_color Hex color string (with or without #).
	 * @return array|WP_Error RGB array with r, g, b keys or error.
	 */
	protected function parse_hex_color( $hex_color ) {
		// Remove # if present.
		$hex = ltrim( $hex_color, '#' );

		// Validate hex string.
		if ( ! preg_match( '/^[0-9A-Fa-f]{3}$|^[0-9A-Fa-f]{6}$/', $hex ) ) {
			return new WP_Error( 'wp_mcp_ai_invalid_color', __( 'Invalid hex color format. Use #RRGGBB or #RGB.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
		}

		// Convert 3-digit hex to 6-digit.
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		// Parse RGB components.
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );

		return array(
			'r' => $r,
			'g' => $g,
			'b' => $b,
		);
	}

	/**
	 * Get the underlying image resource from a WordPress image editor.
	 *
	 * WP_Image_Editor_Imagick::get_image() and WP_Image_Editor_GD::get_image()
	 * are unavailable on WordPress 6.9+/7.x, so fall back to reflecting the
	 * protected image property when the public accessor does not exist.
	 *
	 * @param WP_Image_Editor $editor Image editor instance.
	 * @return mixed|WP_Error Image resource (Imagick or GdImage) or error.
	 */
	protected function get_editor_image_resource( $editor ) {
		if ( ! is_object( $editor ) ) {
			return new WP_Error( 'wp_mcp_ai_resource_error', __( 'Invalid image editor instance.', 'mcp-ai-wpoos' ) );
		}

		if ( method_exists( $editor, 'get_image' ) ) {
			return $editor->get_image();
		}

		try {
			$reflection = new ReflectionClass( $editor );
			$property   = $reflection->getProperty( 'image' );
			$property->setAccessible( true );

			return $property->getValue( $editor );
		} catch ( ReflectionException $e ) {
			return new WP_Error( 'wp_mcp_ai_resource_error', __( 'Failed to access image resource.', 'mcp-ai-wpoos' ) );
		}
	}

	/**
	 * Expand canvas of an image.
	 *
	 * @param WP_Image_Editor $image_editor Image editor instance.
	 * @param array           $expansion    Expansion data from calculate_expansion().
	 * @param array|string    $color        RGB color array or 'transparent'.
	 * @return true|WP_Error True on success, error on failure.
	 */
	protected function expand_canvas( $image_editor, $expansion, $color ) {
		$image_resource = $this->get_editor_image_resource( $image_editor );

		if ( is_wp_error( $image_resource ) ) {
			return new WP_Error( 'wp_mcp_ai_resource_error', __( 'Failed to get image resource.', 'mcp-ai-wpoos' ) );
		}

		$new_width  = $expansion['new_width'];
		$new_height = $expansion['new_height'];
		$offset_x   = $expansion['offset_x'];
		$offset_y   = $expansion['offset_y'];

		// Handle ImageMagick.
		if ( $image_resource instanceof Imagick ) {
			try {
				// Set background color.
				if ( 'transparent' === $color ) {
					$background = new ImagickPixel( 'transparent' );
				} else {
					$background = new ImagickPixel( sprintf( 'rgb(%d,%d,%d)', $color['r'], $color['g'], $color['b'] ) );
				}

				// Extend the image (canvas expansion).
				$image_resource->extentImage( $new_width, $new_height, -$offset_x, -$offset_y );
				$image_resource->setImageBackgroundColor( $background );

				return true;
			} catch ( Exception $e ) {
				return new WP_Error( 'wp_mcp_ai_imagick_error', $e->getMessage() );
			}
		}

		// Handle GD.
		if ( is_resource( $image_resource ) || ( is_object( $image_resource ) && get_class( $image_resource ) === 'GdImage' ) ) {
			// Create new canvas.
			$new_canvas = imagecreatetruecolor( $new_width, $new_height );

			// Set up transparency or background color.
			if ( 'transparent' === $color ) {
				// Enable alpha blending.
				imagealphablending( $new_canvas, false );
				imagesavealpha( $new_canvas, true );

				// Fill with transparent color.
				$transparent = imagecolorallocatealpha( $new_canvas, 0, 0, 0, 127 );
				imagefill( $new_canvas, 0, 0, $transparent );
			} else {
				// Fill with solid color.
				$bg_color = imagecolorallocate( $new_canvas, $color['r'], $color['g'], $color['b'] );
				imagefill( $new_canvas, 0, 0, $bg_color );
			}

			// Enable alpha blending for copying.
			imagealphablending( $new_canvas, true );

			// Copy original image onto new canvas.
			$original_size = $image_editor->get_size();
			$result        = imagecopy( $new_canvas, $image_resource, $offset_x, $offset_y, 0, 0, $original_size['width'], $original_size['height'] );

			if ( ! $result ) {
				imagedestroy( $new_canvas );
				return new WP_Error( 'wp_mcp_ai_gd_error', __( 'Failed to expand canvas with GD.', 'mcp-ai-wpoos' ) );
			}

			// Replace the image resource in the editor.
			// For GD editors, we need to use reflection to set the resource.
			if ( method_exists( $image_editor, 'update_image' ) ) {
				$image_editor->update_image( $new_canvas );
			} else {
				// Fallback: Destroy old resource and set new one via reflection.
				imagedestroy( $image_resource );
				$reflection = new ReflectionClass( $image_editor );
				$property   = $reflection->getProperty( 'image' );
				$property->setAccessible( true );
				$property->setValue( $image_editor, $new_canvas );

				// Update size property.
				$size_property = $reflection->getProperty( 'size' );
				$size_property->setAccessible( true );
				$size_property->setValue(
					$image_editor,
					array(
						'width'  => $new_width,
						'height' => $new_height,
					)
				);
			}

			return true;
		}

		return new WP_Error( 'wp_mcp_ai_unsupported', __( 'Unsupported image editor type for canvas expansion.', 'mcp-ai-wpoos' ) );
	}

	/**
	 * Overlay images using direct image manipulation.
	 *
	 * @param WP_Image_Editor $base_editor    Base image editor.
	 * @param WP_Image_Editor $overlay_editor Overlay image editor.
	 * @param int             $x              X position.
	 * @param int             $y              Y position.
	 * @return true|WP_Error True on success, error on failure.
	 */
	protected function overlay_images( $base_editor, $overlay_editor, $x, $y ) {
		$base_resource    = $this->get_editor_image_resource( $base_editor );
		$overlay_resource = $this->get_editor_image_resource( $overlay_editor );

		if ( is_wp_error( $base_resource ) || is_wp_error( $overlay_resource ) ) {
			return new WP_Error( 'wp_mcp_ai_resource_error', __( 'Failed to get image resources.', 'mcp-ai-wpoos' ) );
		}

		$overlay_size = $overlay_editor->get_size();

		// Handle ImageMagick.
		if ( $base_resource instanceof Imagick && $overlay_resource instanceof Imagick ) {
			try {
				$base_resource->compositeImage( $overlay_resource, Imagick::COMPOSITE_OVER, $x, $y );
				return true;
			} catch ( Exception $e ) {
				return new WP_Error( 'wp_mcp_ai_imagick_error', $e->getMessage() );
			}
		}

		// Handle GD.
		if ( is_resource( $base_resource ) || ( is_object( $base_resource ) && get_class( $base_resource ) === 'GdImage' ) ) {
			imagealphablending( $base_resource, true );
			imagesavealpha( $base_resource, true );

			$result = imagecopy( $base_resource, $overlay_resource, $x, $y, 0, 0, $overlay_size['width'], $overlay_size['height'] );

			return $result ? true : new WP_Error( 'wp_mcp_ai_gd_error', __( 'GD overlay failed.', 'mcp-ai-wpoos' ) );
		}

		return new WP_Error( 'wp_mcp_ai_unsupported', __( 'Unsupported image editor type.', 'mcp-ai-wpoos' ) );
	}
}
