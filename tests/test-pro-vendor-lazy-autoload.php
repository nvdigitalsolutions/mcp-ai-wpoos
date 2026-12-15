<?php
/**
 * Tests for the Pro addon lazy vendor autoloader.
 *
 * @package WP_MCP_AI
 */

/**
 * Pro vendor lazy autoloader tests.
 *
 * @group bootstrap
 * @group pro-vendor
 */
class Test_Pro_Vendor_Lazy_Autoload extends WP_UnitTestCase {

	/**
	 * The lazy vendor helper functions should be available when Pro is loaded.
	 */
	public function test_pro_vendor_lazy_loader_functions_exist() {
		if ( ! function_exists( 'wp_mcp_ai_pro_init' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		$this->assertTrue( function_exists( 'wp_mcp_ai_pro_load_vendor_autoloader' ) );
		$this->assertTrue( function_exists( 'wp_mcp_ai_pro_register_vendor_autoload_shim' ) );
		$this->assertTrue( function_exists( 'wp_mcp_ai_pro_should_trigger_vendor_autoload' ) );
	}

	/**
	 * Only Pro vendor namespaces/classes should trigger the lazy loader.
	 */
	public function test_vendor_autoload_trigger_is_scoped_to_pro_vendor_prefixes() {
		if ( ! function_exists( 'wp_mcp_ai_pro_should_trigger_vendor_autoload' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		$this->assertTrue( wp_mcp_ai_pro_should_trigger_vendor_autoload( 'Dompdf\\Dompdf' ) );
		$this->assertTrue( wp_mcp_ai_pro_should_trigger_vendor_autoload( 'PhpOffice\\PhpSpreadsheet\\Spreadsheet' ) );
		$this->assertTrue( wp_mcp_ai_pro_should_trigger_vendor_autoload( 'Safe\\Exceptions\\FilesystemException' ) );
		$this->assertTrue( wp_mcp_ai_pro_should_trigger_vendor_autoload( 'Symfony\\Component\\Yaml\\Yaml' ) );
		$this->assertTrue( wp_mcp_ai_pro_should_trigger_vendor_autoload( 'Smalot\\PdfParser\\Parser' ) );

		$this->assertFalse( wp_mcp_ai_pro_should_trigger_vendor_autoload( 'Symfony\\Component\\Process\\Process' ) );
		$this->assertFalse( wp_mcp_ai_pro_should_trigger_vendor_autoload( 'Psr\\Log\\LoggerInterface' ) );
		$this->assertFalse( wp_mcp_ai_pro_should_trigger_vendor_autoload( 'WP_MCP_AI_Tool_Registry' ) );
	}

	/**
	 * Loading the Pro vendor autoloader should resolve a vendor class.
	 */
	public function test_pro_vendor_autoloader_loads_on_demand() {
		if ( ! function_exists( 'wp_mcp_ai_pro_load_vendor_autoloader' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		$vendor_dir = defined( 'WP_MCP_AI_PRO_PATH' ) ? WP_MCP_AI_PRO_PATH . 'vendor' : '';
		if ( '' === $vendor_dir || ! file_exists( $vendor_dir . '/autoload.php' ) ) {
			$this->markTestSkipped( 'Pro vendor directory is not installed in this test run.' );
		}

		$this->assertTrue( wp_mcp_ai_pro_load_vendor_autoloader() );
		$this->assertTrue(
			class_exists( 'PhpOffice\\PhpSpreadsheet\\Spreadsheet' ),
			'PhpSpreadsheet should be autoloadable after loading the Pro vendor autoloader.'
		);
	}
}
