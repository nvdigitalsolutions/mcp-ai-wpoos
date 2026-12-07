<?php
/**
 * Graphify external-table descriptor validation tests.
 *
 * The addon-local tests under addons/graphify/tests are not scanned by the
 * main PHPUnit suite; this file lives in the CI-scanned tests/graphify/
 * directory and relies on its per-suite bootstrap to load the addon.
 *
 * @package NV_oOS_Graphify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Descriptor validation before external-row SQL.
 */
class Test_Graphify_External_Descriptor_Validation extends WP_UnitTestCase {

	/**
	 * Load the detector and bridge classes if the suite bootstrap did not.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$root = dirname( __DIR__, 2 );
		if ( ! class_exists( 'NV_oOS_Graphify_Detector' ) ) {
			require_once $root . '/addons/graphify/includes/class-nvoos-graphify-detector.php';
		}
		if ( ! class_exists( 'NV_oOS_Graphify_NV_oOS_Bridge' ) ) {
			require_once $root . '/addons/graphify/includes/class-nvoos-graphify-nvoos-bridge.php';
		}
	}

	/**
	 * Malformed identifiers must be rejected before any SQL is built.
	 */
	public function test_external_descriptor_rejects_malformed_identifiers() {
		$method = new ReflectionMethod( 'NV_oOS_Graphify_Detector', 'is_valid_descriptor' );
		$method->setAccessible( true );

		$valid           = array(
			'table'       => 'posts',
			'primary_key' => 'ID',
		);
		$bad_table       = array(
			'table'       => 'posts` WHERE 1=1 -- ',
			'primary_key' => 'ID',
		);
		$bad_primary_key = array(
			'table'       => 'posts',
			'primary_key' => 'ID`',
		);
		$bad_label       = array(
			'table'       => 'posts',
			'primary_key' => 'ID',
			'label_field' => 'post_title`',
		);
		$bad_fk          = array(
			'table'        => 'posts',
			'primary_key'  => 'ID',
			'foreign_keys' => array(
				array( 'local_column' => 'post_id;DROP' ),
			),
		);
		$good_fk         = array(
			'table'        => 'posts',
			'primary_key'  => 'ID',
			'foreign_keys' => array(
				array(
					'local_column'   => 'post_id',
					'foreign_column' => 'ID',
				),
			),
		);

		$this->assertTrue( $method->invoke( null, $valid ) );
		$this->assertFalse( $method->invoke( null, $bad_table ) );
		$this->assertFalse( $method->invoke( null, $bad_primary_key ) );
		$this->assertFalse( $method->invoke( null, $bad_label ) );
		$this->assertFalse( $method->invoke( null, $bad_fk ) );
		$this->assertTrue( $method->invoke( null, $good_fk ) );
	}

	/**
	 * A malformed descriptor must be skipped instead of reaching the query.
	 */
	public function test_external_rows_skips_malformed_descriptor() {
		$filter = static function () {
			return array(
				array(
					'table'         => 'posts` WHERE 1=1 -- ',
					'primary_key'   => 'ID',
					'label_field'   => 'post_title',
					'content_field' => 'post_content',
				),
			);
		};

		add_filter( 'nvoos_graphify_external_tables', $filter, PHP_INT_MAX );
		$rows = NV_oOS_Graphify_Detector::detect_external_rows();
		remove_filter( 'nvoos_graphify_external_tables', $filter, PHP_INT_MAX );

		$this->assertSame( array(), $rows );
	}
}
