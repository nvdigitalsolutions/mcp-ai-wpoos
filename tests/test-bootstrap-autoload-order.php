<?php
/**
 * Bootstrap load-order regression tests.
 *
 * @package WP_MCP_AI
 */
class Test_Bootstrap_Autoload_Order extends WP_UnitTestCase {

	/**
	 * The oos autoloader must be required before loader.php.
	 *
	 * The Pro addon loads from loader.php and, with the CRM toolkit enabled,
	 * requires support classes that `implements` Nvoos\Core\ contracts at
	 * declaration time. With oos-bridge.php (the original registration point)
	 * loaded after loader.php, that path fataled on activation with
	 * "Interface ... CampaignStoreInterface not found".
	 */
	public function test_oos_autoloader_bootstrap_precedes_loader() {
		$main_file = WP_MCP_AI_PATH . 'mcp-ai-wpoos.php';
		$this->assertFileExists( $main_file );

		$source = file_get_contents( $main_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file in a test, not a remote URL.

		$autoloader_pos = strpos( $source, "require_once __DIR__ . '/includes/bootstrap/oos-autoloader.php';" );
		$loader_pos     = strpos( $source, "require_once __DIR__ . '/includes/bootstrap/loader.php';" );

		$this->assertNotFalse( $autoloader_pos, 'The oos-autoloader bootstrap must be required from the main plugin file.' );
		$this->assertNotFalse( $loader_pos, 'The loader bootstrap must be required from the main plugin file.' );
		$this->assertLessThan(
			$loader_pos,
			$autoloader_pos,
			'includes/bootstrap/oos-autoloader.php must load before includes/bootstrap/loader.php.'
		);
	}

	/**
	 * The bootstrap-integrity guard must know about the autoloader file, or a
	 * partial update would strip it silently.
	 */
	public function test_oos_autoloader_is_in_bootstrap_integrity_list() {
		$source = file_get_contents( WP_MCP_AI_PATH . 'mcp-ai-wpoos.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file in a test, not a remote URL.

		$this->assertStringContainsString( "'includes/bootstrap/oos-autoloader.php',", $source );
	}

	/**
	 * The contract used by the Pro CRM support layer must resolve wherever
	 * the engine is available.
	 */
	public function test_core_campaign_contract_resolves() {
		if ( PHP_VERSION_ID < 80200 || ! is_dir( WP_MCP_AI_PATH . 'lib/core/src/' ) ) {
			$this->markTestSkipped( 'Engine unavailable on this host (needs PHP 8.2+ and lib/core).' );
		}

		$this->assertTrue(
			interface_exists( 'Nvoos\\Core\\Domain\\Contract\\CampaignStoreInterface' ),
			'Nvoos\Core\Domain\Contract\CampaignStoreInterface should autoload from lib/core.'
		);
	}
}
