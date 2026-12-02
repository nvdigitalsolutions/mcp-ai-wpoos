<?php
/**
 * CRM training-data provider tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group   pro
 * @group   ml
 */

use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;

/**
 * CRM deal provider tests.
 */
class WP_MCP_AI_ML_CRM_Provider_Test extends WP_UnitTestCase {

	/**
	 * Load the provider and the registry.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$base = defined( 'WP_MCP_AI_PRO_PATH' ) ? WP_MCP_AI_PRO_PATH . 'includes/ml/' : dirname( __DIR__ ) . '/includes/ml/';

		foreach ( array( 'providers/class-wp-mcp-ai-ml-crm-provider.php', 'class-wp-mcp-ai-ml-training-data.php' ) as $file ) {
			if ( file_exists( $base . $file ) ) {
				require_once $base . $file;
			}
		}
	}

	/**
	 * The provider declares the numeric feature set and win label.
	 */
	public function test_feature_spec(): void {
		$provider = new WP_MCP_AI_ML_CRM_Provider();
		$spec     = $provider->getFeatureSpec();

		$this->assertInstanceOf( FeatureSpec::class, $spec );
		$this->assertSame( 'is_won', $spec->targetKey() );
		$this->assertContains( 'deal_amount', $spec->names() );
		$this->assertContains( 'lead_score', $spec->names() );
		$this->assertContains( 'lead_engagement', $spec->names() );
	}

	/**
	 * Only closed deals enter the dataset, with fallback join keys resolved.
	 */
	public function test_rows_join_closed_deals_and_skip_open(): void {
		$lead_id = wp_insert_post(
			array(
				'post_type'   => 'mcp_ai_lead',
				'post_title'  => 'Test lead',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $lead_id, 'lead_score', 80 );
		update_post_meta( $lead_id, '_engagement_score', 60 );

		$created = gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS );

		$deal_a = $this->deal(
			$created,
			array(
				'_deal_stage'       => 'closed_won',
				'_lead_id'          => $lead_id,
				'_deal_amount'      => 1000,
				'_deal_probability' => 100,
				'_deal_close_date'  => gmdate( 'Y-m-d', time() ),
			)
		);

		$deal_b = $this->deal(
			$created,
			array(
				'pipeline_stage'  => 'closed_lost',
				'lead_id'         => $lead_id,
				'amount'          => 500,
				'win_probability' => 0,
			)
		);

		// Open deals must not enter supervised data.
		$this->deal(
			$created,
			array(
				'deal_stage' => 'qualification',
				'lead_id'    => $lead_id,
				'amount'     => 900,
			)
		);

		$deal_d = $this->deal(
			$created,
			array(
				'_deal_stage'       => 'closed_won',
				'_deal_lead_id'     => $lead_id,
				'_deal_amount'      => 250,
				'_deal_probability' => 50,
			)
		);

		// No lead link: the deal is still usable with zeroed lead features.
		$deal_e = $this->deal(
			$created,
			array(
				'_deal_stage'  => 'closed_lost',
				'_deal_amount' => 50,
			)
		);

		$provider = new WP_MCP_AI_ML_CRM_Provider();
		$rows     = $provider->getRows();

		$this->assertCount( 4, $rows );

		$by_deal = array();
		foreach ( $rows as $row ) {
			$by_deal[ (int) $row['deal_amount'] ] = $row;
		}

		$this->assertArrayHasKey( 1000, $by_deal );
		$this->assertArrayHasKey( 500, $by_deal );
		$this->assertArrayHasKey( 250, $by_deal );
		$this->assertArrayHasKey( 50, $by_deal );

		$this->assertSame( 1, $by_deal[1000]['is_won'] );
		$this->assertSame( 0, $by_deal[500]['is_won'] );
		$this->assertSame( 1, $by_deal[250]['is_won'] );
		$this->assertSame( 0, $by_deal[50]['is_won'] );

		$this->assertSame( 80.0, $by_deal[1000]['lead_score'] );
		$this->assertSame( 60.0, $by_deal[1000]['lead_engagement'] );
		$this->assertSame( 80.0, $by_deal[250]['lead_score'] );
		$this->assertSame( 0.0, $by_deal[50]['lead_score'] );

		$this->assertSame( 100.0, $by_deal[1000]['win_probability'] );
		$this->assertSame( 0.0, $by_deal[500]['win_probability'] );
		$this->assertGreaterThanOrEqual( 9.0, $by_deal[1000]['days_to_close'] );

		foreach ( $rows as $row ) {
			$this->assertArrayNotHasKey( 'email', $row );
			$this->assertArrayNotHasKey( 'phone', $row );
			$this->assertArrayNotHasKey( 'first_name', $row );
			$this->assertArrayNotHasKey( 'last_name', $row );
		}

		$this->assertGreaterThan( 0, $deal_a );
		$this->assertGreaterThan( 0, $deal_b );
		$this->assertGreaterThan( 0, $deal_d );
		$this->assertGreaterThan( 0, $deal_e );
	}

	/**
	 * The registry exposes the CRM source.
	 */
	public function test_registry_registers_crm_source(): void {
		$registry = new WP_MCP_AI_ML_Training_Data();

		$this->assertContains( 'crm_deals', $registry->sources() );
		$this->assertInstanceOf( WP_MCP_AI_ML_CRM_Provider::class, $registry->get( 'crm_deals' ) );
	}

	/**
	 * Insert a deal with the given meta.
	 *
	 * @param string $created Post date (GMT).
	 * @param array  $meta    Meta key to value map.
	 * @return int Deal post id.
	 */
	private function deal( $created, array $meta ) {
		$deal_id = wp_insert_post(
			array(
				'post_type'     => 'mcp_ai_deal',
				'post_title'    => 'Deal',
				'post_status'   => 'publish',
				'post_date_gmt' => $created,
			)
		);

		foreach ( $meta as $key => $value ) {
			update_post_meta( $deal_id, $key, $value );
		}

		return $deal_id;
	}
}
