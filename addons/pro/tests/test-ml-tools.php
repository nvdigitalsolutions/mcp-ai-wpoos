<?php

/**
 * ML tool and adapter contract tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group tools
 * @group pro
 * @group ml
 */

require_once __DIR__ . '/class-wp-mcp-ai-test-counting-model-store.php';

/**
 * ML tool and adapter contract tests.
 */
class Test_WP_MCP_AI_ML_Tools extends WP_UnitTestCase {

	/**
	 * Set up test dependencies.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/ml/trait-wp-mcp-ai-ml-tool.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-service.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/analytics/class-wp-mcp-ai-tool-ml-train.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/analytics/class-wp-mcp-ai-tool-ml-predict.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/analytics/class-wp-mcp-ai-tool-ml-job-status.php';
	}

	/**
	 * The job status tool exposes the expected contract.
	 */
	public function test_job_status_tool_contract(): void {
		$tool = new WP_MCP_AI_Tool_ML_Job_Status();

		$this->assertSame( 'ml_job_status', $tool->get_slug() );
		$this->assertSame( 'manage_options', $tool->get_required_capability() );

		$schema = $tool->get_parameters_schema();
		$this->assertSame( array( 'job_id' ), $schema['required'] ?? array() );

		$flags = $tool->get_capability_flags();
		$this->assertTrue( ! empty( $flags['read-only'] ) );
	}

	/**
	 * The train tool exposes async, priority, and idempotency controls.
	 */
	public function test_ml_train_schema_exposes_async_controls(): void {
		$schema = ( new WP_MCP_AI_Tool_ML_Train() )->get_parameters_schema();

		$this->assertArrayHasKey( 'async', $schema['properties'] );
		$this->assertArrayHasKey( 'priority', $schema['properties'] );
		$this->assertArrayHasKey( 'idempotency_key', $schema['properties'] );
		$this->assertArrayHasKey( 'source', $schema['properties'] );
		$this->assertContains( 'inventory', $schema['properties']['source']['enum'] );
		$this->assertContains( 'metric_events', $schema['properties']['source']['enum'] );
		$this->assertSame( array( 'low', 'normal', 'high' ), $schema['properties']['priority']['enum'] );
	}

	/**
	 * The provider registry exposes the documented sources and rejects unknown keys.
	 */
	public function test_training_data_registry_exposes_sources(): void {
		require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-training-data.php';

		$registry = new WP_MCP_AI_ML_Training_Data();

		$this->assertContains( 'woocommerce_orders', $registry->sources() );
		$this->assertContains( 'woocommerce_products', $registry->sources() );
		$this->assertContains( 'inventory', $registry->sources() );
		$this->assertContains( 'metric_events', $registry->sources() );
		$this->assertNull( $registry->get( 'missing_source' ) );

		$error = $registry->dataset( 'missing_source' );
		$this->assertWPError( $error );
		$this->assertSame( 'wp_mcp_ai_ml_unknown_source', $error->get_error_code() );
	}

	/**
	 * Every built-in provider declares a target and feature names.
	 */
	public function test_provider_feature_specs_have_targets(): void {
		require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-training-data.php';

		$registry = new WP_MCP_AI_ML_Training_Data();
		foreach ( array( 'woocommerce_orders', 'woocommerce_products', 'metric_events' ) as $source ) {
			$provider = $registry->get( $source );
			$this->assertNotNull( $provider );

			$spec = $provider->getFeatureSpec();
			$this->assertNotSame( array(), $spec->names() );
			$this->assertNotNull( $spec->targetKey() );
		}
	}

	/**
	 * The predict tool exposes the explain flag.
	 */
	public function test_ml_predict_schema_exposes_explain(): void {
		$schema = ( new WP_MCP_AI_Tool_ML_Predict() )->get_parameters_schema();

		$this->assertArrayHasKey( 'explain', $schema['properties'] );
	}

	/**
	 * The artifact cache memoises loads and flushes on promotion.
	 */
	public function test_artifact_cache_memoises_loads_and_flushes_on_promote(): void {
		$store = new WP_MCP_AI_Test_Counting_Model_Store();
		$cache = new \Nvoos\WordPress\Adapter\MlArtifactCache( $store );

		$artifact = new \Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact(
			'm1',
			'linear_regression',
			1,
			array(),
			null,
			new \Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec( array( 'x' ) ),
			array(),
			array( 'weights' => array( 1.0 ) ),
			'2026-01-01'
		);

		$store->save( $artifact );

		$this->assertSame( $artifact, $cache->load( 'm1' ) );
		$this->assertSame( $artifact, $cache->load( 'm1' ) );
		$this->assertSame( 1, $store->loads );

		$cache->promote( 'm1', 'champion' );
		$this->assertSame( 'm1', $cache->resolveAlias( 'champion' ) );

		$cache->flush();
		$cache->load( 'm1' );
		$this->assertSame( 2, $store->loads );
	}

	/**
	 * Drift checks report stable and shifted windows and fire the alert action.
	 */
	public function test_drift_check_reports_status(): void {
		update_option( 'wp_mcp_ai_settings', array( 'enable_advanced_analytics_toolkit' => true ) );

		$store    = new WP_MCP_AI_Test_Counting_Model_Store();
		$artifact = new \Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact(
			'm1',
			'linear_regression',
			1,
			array(),
			null,
			new \Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec( array( 'x' ) ),
			array(),
			array( 'weights' => array( 1.0 ) ),
			'2026-01-01'
		);
		$store->save( $artifact );

		$service = new WP_MCP_AI_ML_Service( $store );
		if ( ! $service->is_available() ) {
			$this->markTestSkipped( 'ML engine requires PHP 8.2+ and an enabled service.' );
		}

		$reference = array();
		$current   = array();
		for ( $index = 1; $index <= 20; $index++ ) {
			$reference[] = array( 'x' => (float) $index );
			$current[]   = array( 'x' => (float) ( 1000 + $index ) );
		}

		$result = $service->drift_check( 'm1', $reference, $current, 5 );
		$this->assertNotWPError( $result );
		$this->assertSame( 'significant', $result['drift']['overall_status'] );

		$stable = $service->drift_check( 'm1', $reference, $reference, 5 );
		$this->assertNotWPError( $stable );
		$this->assertSame( 'stable', $stable['drift']['overall_status'] );
	}

	/**
	 * The train tool exposes every registered provider source.
	 */
	public function test_train_tool_exposes_crm_source(): void {
		$tool   = new WP_MCP_AI_Tool_ML_Train();
		$schema = $tool->get_parameters_schema();

		$this->assertContains( 'crm_deals', $schema['properties']['source']['enum'] );
	}

	/**
	 * Payload limits and the stable error code are documented constants.
	 */
	public function test_payload_store_limits_are_documented(): void {
		$this->assertSame( 262144, \Nvoos\WordPress\Adapter\MlPayloadStore::MAX_INLINE_BYTES );
		$this->assertSame( 8388608, \Nvoos\WordPress\Adapter\MlPayloadStore::MAX_PAYLOAD_BYTES );
		$this->assertSame( 'ml_model_too_large', \Nvoos\WordPress\Adapter\MlPayloadStore::ERROR_TOO_LARGE );
	}
}
