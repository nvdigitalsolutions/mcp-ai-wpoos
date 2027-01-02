<?php
declare(strict_types=1);

namespace NvoosContentGraph\Tests\Unit\Visual;

use NvoosContentGraph\Schema;
use NvoosContentGraph\Visual\Tokens;
use WP_UnitTestCase;

/**
 * Unit tests for the visual token registry and WCAG contrast math.
 *
 * The contrast gate asserts that every curated type color, after the
 * deterministic per-theme lightness correction (ensure_contrast), meets
 * WCAG 2.2 SC 1.4.11 (>= 3:1) against BOTH canvases.
 *
 * @since 1.0.4
 */
class TokensTest extends WP_UnitTestCase {

	/**
	 * Tear down test fixtures.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		remove_all_filters( Schema::FILTER_TYPE_PALETTE );
		remove_all_filters( Schema::FILTER_TYPE_ICONS );
		remove_all_filters( Schema::FILTER_VISUAL_CONFIG );
		parent::tearDown();
	}

	/**
	 * Relative luminance: white is 1.0, black is 0.0.
	 *
	 * @return void
	 */
	public function test_relative_luminance_extremes(): void {
		$this->assertEqualsWithDelta( 1.0, Tokens::relative_luminance( '#ffffff' ), 0.0001 );
		$this->assertEqualsWithDelta( 0.0, Tokens::relative_luminance( '#000000' ), 0.0001 );
		$this->assertEqualsWithDelta( 0.0, Tokens::relative_luminance( 'not-a-color' ), 0.0001 );
	}

	/**
	 * WCAG contrast ratio: white on black is 21:1.
	 *
	 * @return void
	 */
	public function test_contrast_ratio_white_black(): void {
		$this->assertEqualsWithDelta( 21.0, Tokens::contrast_ratio( '#ffffff', '#000000' ), 0.01 );
		$this->assertEqualsWithDelta( Tokens::contrast_ratio( '#fff', '#000' ), Tokens::contrast_ratio( '#ffffff', '#000000' ), 0.01 );
	}

	/**
	 * ensure_contrast returns a valid hex that meets the requested ratio.
	 *
	 * @return void
	 */
	public function test_ensure_contrast_meets_minimum(): void {
		$canvas = Tokens::themes()['dark']['canvas'];
		$fixed  = Tokens::ensure_contrast( '#f1c40f', $canvas, 3.0 );

		$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $fixed );
		$this->assertGreaterThanOrEqual( 3.0, Tokens::contrast_ratio( $fixed, $canvas ) );
	}

	/**
	 * Every curated palette color must reach 3:1 on both canvases after
	 * per-theme correction.
	 *
	 * @return void
	 */
	public function test_default_palette_passes_contrast_gate_on_both_themes(): void {
		$themes = Tokens::themes();

		foreach ( Tokens::type_palette() as $type => $color ) {
			foreach ( array( 'dark', 'light' ) as $theme ) {
				$canvas  = $themes[ $theme ]['canvas'];
				$fixed   = Tokens::ensure_contrast( $color, $canvas );
				$message = sprintf( 'Type "%s" (%s) must reach 3:1 on the %s canvas (got %s).', $type, $color, $theme, $fixed );

				$this->assertGreaterThanOrEqual( 3.0, Tokens::contrast_ratio( $fixed, $canvas ), $message );
			}
		}
	}

	/**
	 * Theme token sets are complete (every required key in both themes).
	 *
	 * @return void
	 */
	public function test_themes_define_full_token_sets(): void {
		$required = array( 'canvas', 'surface', 'node_label', 'edge', 'edge_hierarchy', 'edge_similarity', 'edge_reference', 'edge_authorship', 'edge_label', 'border', 'selection', 'accent', 'muted' );

		foreach ( Tokens::themes() as $theme => $tokens ) {
			foreach ( $required as $key ) {
				$this->assertArrayHasKey( $key, $tokens, "Theme {$theme} is missing the {$key} token." );
				$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $tokens[ $key ] );
			}
		}
	}

	/**
	 * visual_defaults() covers the full visual_* key set with valid enums.
	 *
	 * @return void
	 */
	public function test_visual_defaults_shape(): void {
		$defaults = Tokens::visual_defaults();

		$this->assertContains( $defaults['visual_theme'], array( 'dark', 'light', 'auto', 'admin' ) );
		$this->assertContains( $defaults['visual_color_by'], array( 'type', 'community', 'degree', 'monochrome' ) );
		$this->assertContains( $defaults['visual_icon_mode'], array( 'filled', 'outline', 'high' ) );
		$this->assertContains( $defaults['visual_edge_style'], array( 'plain', 'arrows', 'tapered', 'density', 'auto' ) );
		$this->assertContains( $defaults['visual_edge_labels'], array( 'off', 'hover', 'always' ) );
		$this->assertSame( array(), $defaults['visual_type_colors'] );
		$this->assertSame( array(), $defaults['visual_type_icons'] );

		// Every default must be present in the Schema defaults merge.
		$schemaDefaults = Schema::defaultSettings();
		foreach ( $defaults as $key => $value ) {
			$this->assertArrayHasKey( $key, $schemaDefaults, "Schema::defaultSettings() is missing {$key}." );
		}
	}

	/**
	 * visual_config() resolves settings into the nested JS delivery shape
	 * and falls back to defaults for invalid values.
	 *
	 * @return void
	 */
	public function test_visual_config_delivery_shape(): void {
		$config = Tokens::visual_config( array() );

		$this->assertSame( 'dark', $config['theme'] );
		$this->assertSame( 'type', $config['color_by'] );
		$this->assertTrue( $config['show_icons'] );
		$this->assertTrue( $config['hover_focus'] );
		$this->assertFalse( $config['edge_flow'] );
		$this->assertTrue( $config['lens_enabled'] );
		$this->assertTrue( $config['depth_focus'] );
		$this->assertArrayHasKey( 'type_palette', $config );
		$this->assertArrayHasKey( 'community_palette', $config );
		$this->assertArrayHasKey( 'degree_ramp', $config );
		$this->assertArrayHasKey( 'fallback_palette', $config );
		$this->assertNotEmpty( $config['fallback_palette'] );
		$this->assertArrayHasKey( 'edge_families', $config );
		$this->assertArrayHasKey( 'shape_map', $config );
		$this->assertArrayHasKey( 'dark', $config['themes'] );
		$this->assertArrayHasKey( 'light', $config['themes'] );
	}

	/**
	 * The Okabe-Ito fallback palette (unknown node types) must also pass
	 * the 3:1 contrast gate on both canvases after correction.
	 *
	 * @return void
	 */
	public function test_fallback_palette_passes_contrast_gate_on_both_themes(): void {
		$themes = Tokens::themes();

		$this->assertNotEmpty( Tokens::fallback_palette() );
		foreach ( Tokens::fallback_palette() as $color ) {
			foreach ( array( 'dark', 'light' ) as $theme ) {
				$canvas  = $themes[ $theme ]['canvas'];
				$fixed   = Tokens::ensure_contrast( $color, $canvas );
				$message = sprintf( 'Fallback color %s must reach 3:1 on the %s canvas (got %s).', $color, $theme, $fixed );

				$this->assertGreaterThanOrEqual( 3.0, Tokens::contrast_ratio( $fixed, $canvas ), $message );
			}
		}
	}

	/**
	 * Invalid settings values fall back to defaults in visual_config().
	 *
	 * @return void
	 */
	public function test_visual_config_invalid_values_fall_back(): void {
		$config = Tokens::visual_config(
			array(
				'visual_theme'          => 'neon',
				'visual_color_by'       => 'mood',
				'visual_size_min'       => 999,
				'visual_size_max'       => 1,
				'visual_min_label_zoom' => 42,
			)
		);

		$this->assertSame( 'dark', $config['theme'] );
		$this->assertSame( 'type', $config['color_by'] );
		$this->assertLessThanOrEqual( 40, $config['size_min'] );
		$this->assertGreaterThanOrEqual( $config['size_min'], $config['size_max'] );
		$this->assertLessThanOrEqual( 1.0, $config['min_label_zoom'] );
	}

	/**
	 * The continuous-lens config keys ship with the documented defaults and
	 * the default views bundle is present.
	 *
	 * @return void
	 */
	public function test_continuous_lens_defaults(): void {
		$config = Tokens::visual_config( array() );

		$this->assertTrue( $config['lens_enabled'] );
		$this->assertTrue( $config['depth_focus'] );
		$this->assertSame( 'off', $config['cluster_mode'] );
		$this->assertSame( 0.5, $config['cluster_collapse_below'] );
		$this->assertSame( 0.8, $config['cluster_expand_above'] );
		$this->assertFalse( $config['tour_enabled'] );
		$this->assertSame( 2500, $config['tour_interval_ms'] );

		$views = (array) $config['views'];
		$this->assertArrayHasKey( 'explore', $views );
		$this->assertArrayHasKey( 'communities', $views );
		$this->assertArrayHasKey( 'density', $views );
	}

	/**
	 * Invalid cluster/tour values are clamped to defaults.
	 *
	 * @return void
	 */
	public function test_continuous_lens_invalid_values_fall_back(): void {
		$config = Tokens::visual_config(
			array(
				'visual_cluster_mode'           => 'bogus',
				'visual_cluster_collapse_below' => 5,
				'visual_cluster_expand_above'   => -2,
				'visual_tour_interval_ms'       => 999999,
			)
		);

		$this->assertSame( 'off', $config['cluster_mode'] );
		$this->assertSame( 1.0, $config['cluster_collapse_below'] );
		$this->assertSame( 0.0, $config['cluster_expand_above'] );
		$this->assertSame( 6000, $config['tour_interval_ms'] );
	}

	/**
	 * A view bundle is sanitized (allowlisted encodings, clamped zoom).
	 *
	 * @return void
	 */
	public function test_sanitize_view(): void {
		$clean = Tokens::sanitize_view(
			array(
				'id'             => 'My View!',
				'label'          => 'My <b>View</b>',
				'color_by'       => 'nope',
				'edge_style'     => 'nope',
				'min_label_zoom' => 9,
				'show_legend'    => 1,
			)
		);

		$this->assertSame( 'myview', $clean['id'] );
		$this->assertSame( 'My View', $clean['label'] );
		$this->assertSame( 'type', $clean['color_by'] );
		$this->assertSame( 'plain', $clean['edge_style'] );
		$this->assertSame( 1.0, $clean['min_label_zoom'] );
		$this->assertTrue( $clean['show_legend'] );
	}

	/**
	 * type color overrides are sanitized (hex only, sanitized keys).
	 *
	 * @return void
	 */
	public function test_sanitize_type_colors(): void {
		$clean = Tokens::sanitize_type_colors(
			array(
				'post'       => '#ff0000',
				'bad color!' => '#00ff00',
				'term'       => 'not-a-hex',
				'page'       => '#abc',
				'entity'     => 'javascript:alert(1)',
			)
		);

		$this->assertArrayHasKey( 'post', $clean );
		$this->assertSame( '#ff0000', $clean['post'] );
		$this->assertArrayNotHasKey( 'bad color!', $clean );
		$this->assertArrayNotHasKey( 'term', $clean );
		$this->assertArrayNotHasKey( 'entity', $clean );
	}

	/**
	 * Icon overrides are allowlisted against the icon catalog.
	 *
	 * @return void
	 */
	public function test_sanitize_type_icons(): void {
		$clean = Tokens::sanitize_type_icons(
			array(
				'post' => 'doc',
				'page' => 'not-an-icon',
				'term' => 'tag',
			)
		);

		$this->assertArrayHasKey( 'post', $clean );
		$this->assertSame( 'doc', $clean['post'] );
		$this->assertArrayNotHasKey( 'page', $clean );
		$this->assertSame( 'tag', $clean['term'] );
	}

	/**
	 * The contrast report covers every palette type and its fixes pass.
	 *
	 * @return void
	 */
	public function test_contrast_report_rows_and_fixes(): void {
		$report = Tokens::contrast_report( array() );

		$this->assertNotEmpty( $report );

		$types = array();
		foreach ( $report as $row ) {
			$types[] = $row['type'];
			$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $row['color'] );
			$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $row['fix_dark'] );
			$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $row['fix_light'] );
			$this->assertGreaterThanOrEqual( 3.0, Tokens::contrast_ratio( $row['fix_dark'], Tokens::themes()['dark']['canvas'] ) );
			$this->assertGreaterThanOrEqual( 3.0, Tokens::contrast_ratio( $row['fix_light'], Tokens::themes()['light']['canvas'] ) );
		}

		foreach ( array_keys( Tokens::type_palette() ) as $type ) {
			$this->assertContains( $type, $types, "Contrast report is missing type {$type}." );
		}
	}

	/**
	 * The 3D lens setting defaults on, can be turned off, and the
	 * nvoos_content_graph/enable_3d filter can hide it; views carry a 3D layout.
	 *
	 * @return void
	 */
	public function test_3d_lens_config_and_filter(): void {
		$defaults = Tokens::visual_defaults();
		$this->assertSame( 1, $defaults['visual_3d_enabled'] );

		$config = Tokens::visual_config( array() );
		$this->assertTrue( $config['enable_3d'] );

		$off = Tokens::visual_config( array( 'visual_3d_enabled' => 0 ) );
		$this->assertFalse( $off['enable_3d'] );

		$views = (array) $config['views'];
		$this->assertSame( '3d-force', $views['explore']['layout3d'] );
		$this->assertSame( '3d-layers', $views['communities']['layout3d'] );
		$this->assertSame( '3d-force', $views['density']['layout3d'] );

		$clean = Tokens::sanitize_view( array( 'layout3d' => '3d-layers' ) );
		$this->assertSame( '3d-layers', $clean['layout3d'] );
		$fallback = Tokens::sanitize_view( array( 'layout3d' => 'nope' ) );
		$this->assertSame( '3d-force', $fallback['layout3d'] );

		$filter = static function (): bool {
			return false;
		};
		add_filter( Schema::FILTER_ENABLE_3D, $filter );
		try {
			$filtered = Tokens::visual_config( array( 'visual_3d_enabled' => 1 ) );
			$this->assertFalse( $filtered['enable_3d'] );
		} finally {
			remove_filter( Schema::FILTER_ENABLE_3D, $filter );
		}
	}

	/**
	 * The type_palette and visual_config filters are applied.
	 *
	 * @return void
	 */
	public function test_filters_are_applied(): void {
		add_filter(
			Schema::FILTER_TYPE_PALETTE,
			static function ( array $palette ): array {
				$palette['widget'] = '#123456';
				return $palette;
			}
		);

		add_filter(
			Schema::FILTER_VISUAL_CONFIG,
			static function ( array $visual ): array {
				$visual['brand'] = 'nvoos';
				return $visual;
			},
			10,
			2
		);

		$this->assertArrayHasKey( 'widget', Tokens::type_palette() );

		$config = Tokens::visual_config( array() );
		$this->assertSame( 'nvoos', $config['brand'] );
	}
}
