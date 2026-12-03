<?php
/**
 * Slug/capability parity between the Pro Places toolkit and the frozen core
 * catalogue (`Nvoos\Core\Application\Places\PlaceToolCatalog`).
 *
 * The catalogue is the migration's oracle: a slug is an assistant's allow-list
 * entry and an MCP client's `tools/call` name, and a capability that loosens is
 * a permission regression. This test is the WordPress side of that contract —
 * change a slug, add a Place tool without cataloguing it, or move a tool from
 * `edit_posts` to `read`, and it fails here first.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Parity between the Pro tool classes and the core catalogue.
 */
class Test_Places_Tool_Catalog_Parity extends WP_UnitTestCase {

	/**
	 * Directory the Pro Places tool classes live in.
	 */
	private const TOOL_DIR = __DIR__ . '/../addons/pro/includes/tools/places/';

	/**
	 * The core catalogue file (the package is not autoloaded by the plugin).
	 */
	private const CATALOGUE = __DIR__ . '/../lib/core/src/Application/Places/PlaceToolCatalog.php';

	/**
	 * slug => implementing class. Order matches the catalogue.
	 *
	 * @var array<string, string>
	 */
	private const IMPLEMENTATIONS = array(
		'create_place'             => 'WP_MCP_AI_Tool_Create_Place',
		'get_place'                => 'WP_MCP_AI_Tool_Get_Place',
		'list_places'              => 'WP_MCP_AI_Tool_List_Places',
		'update_place'             => 'WP_MCP_AI_Tool_Update_Place',
		'delete_place'             => 'WP_MCP_AI_Tool_Delete_Place',
		'research_place'           => 'WP_MCP_AI_Tool_Research_Place',
		'search_and_save_places'   => 'WP_MCP_AI_Tool_Search_And_Save_Places',
		'enrich_place_details'     => 'WP_MCP_AI_Tool_Enrich_Place_Details',
		'enrich_place_coordinates' => 'WP_MCP_AI_Tool_Enrich_Place_Coordinates',
		'import_places'            => 'WP_MCP_AI_Tool_Import_Places',
		'import_places_from_html'  => 'WP_MCP_AI_Tool_Import_Places_From_Html',
		'place_providers'          => 'WP_MCP_AI_Tool_Place_Providers',
		'find_bookable_places'     => 'WP_MCP_AI_Tool_Find_Bookable_Places',
	);

	/**
	 * Load the catalogue and every tool class once.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		require_once self::CATALOGUE;

		foreach ( array_keys( self::IMPLEMENTATIONS ) as $slug ) {
			$class = self::IMPLEMENTATIONS[ $slug ];
			$file  = self::TOOL_DIR . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
			require_once $file;
		}
	}

	/**
	 * Every catalogued slug is implemented, and every implementation is catalogued.
	 */
	public function test_the_catalogue_and_the_toolkit_agree_on_the_slug_set(): void {
		$catalogued      = \Nvoos\Core\Application\Places\PlaceToolCatalog::slugs();
		$implemented     = array_keys( self::IMPLEMENTATIONS );
		$catalogued_copy = $catalogued;
		$implemented_copy = $implemented;

		sort( $catalogued_copy );
		sort( $implemented_copy );

		$this->assertSame( $implemented_copy, $catalogued_copy );
	}

	/**
	 * Each tool reports its catalogued slug and the exact capability.
	 */
	public function test_each_tool_reports_the_catalogued_slug_and_capability(): void {
		foreach ( self::IMPLEMENTATIONS as $slug => $class ) {
			$this->assertTrue( class_exists( $class ), $class . ' is not loaded.' );

			$tool = new $class();

			$this->assertSame( $slug, $tool->get_slug(), $class . ' reports the wrong slug.' );
			$this->assertSame(
				\Nvoos\Core\Application\Places\PlaceToolCatalog::capabilityFor( $slug ),
				$tool->get_required_capability(),
				$slug . ' requires a different capability than the catalogue declares.'
			);
		}
	}

	/**
	 * A new Place tool class must be added to the catalogue, not just the folder.
	 */
	public function test_no_place_tool_file_is_outside_the_catalogue(): void {
		$files = glob( self::TOOL_DIR . 'class-wp-mcp-ai-tool-*.php' );
		$files = is_array( $files ) ? $files : array();

		$this->assertCount(
			count( self::IMPLEMENTATIONS ),
			$files,
			'The number of Place tool class files differs from the catalogue. Add a new tool to PlaceToolCatalog and this map.'
		);

		$expected = array();
		foreach ( self::IMPLEMENTATIONS as $class ) {
			$expected[] = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		}

		$actual = array_map( 'basename', $files );
		sort( $actual );
		sort( $expected );

		$this->assertSame( $expected, $actual );
	}
}
