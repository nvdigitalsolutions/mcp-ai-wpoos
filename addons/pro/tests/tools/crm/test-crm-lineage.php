<?php
/**
 * Lineage helper tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Lineage helper tests.
 */
class Test_CRM_Lineage extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-crm-lineage.php';
	}

	/**
	 * Tracking parameters and fragments are removed.
	 */
	public function test_canonicalize_url_strips_tracking() {
		$url = WP_MCP_AI_CRM_Lineage::canonicalize_url( 'https://example.com/page?utm_source=x&id=1#frag' );

		$this->assertSame( 'https://example.com/page?id=1', $url );
	}

	/**
	 * Hashes are stable.
	 */
	public function test_hash_stable() {
		$row = array(
			'email'   => 'a@b.test',
			'company' => 'Acme',
		);

		$this->assertSame( WP_MCP_AI_CRM_Lineage::hash_row( $row ), WP_MCP_AI_CRM_Lineage::hash_row( $row ) );
		$this->assertNotSame( WP_MCP_AI_CRM_Lineage::hash_row( $row ), WP_MCP_AI_CRM_Lineage::hash_row( array( 'email' => 'c@d.test' ) ) );
	}

	/**
	 * Existing source meta is preserved.
	 */
	public function test_write_preserves_source() {
		$lead_id = $this->factory->post->create( array( 'post_type' => 'mcp_ai_lead' ) );

		WP_MCP_AI_CRM_Lineage::write( $lead_id, array( WP_MCP_AI_CRM_Lineage::META_SOURCE => 'csv' ) );
		WP_MCP_AI_CRM_Lineage::write( $lead_id, array( WP_MCP_AI_CRM_Lineage::META_SOURCE => 'linkedin' ) );

		$this->assertSame( 'csv', get_post_meta( $lead_id, WP_MCP_AI_CRM_Lineage::META_SOURCE, true ) );
	}

	/**
	 * Read returns fit and lineage fields.
	 */
	public function test_read_returns_fit() {
		$lead_id = $this->factory->post->create( array( 'post_type' => 'mcp_ai_lead' ) );
		update_post_meta( $lead_id, WP_MCP_AI_CRM_Lineage::META_FIT_STATUS, 'fit' );
		update_post_meta( $lead_id, WP_MCP_AI_CRM_Lineage::META_FIT_SCORE, 80 );

		$lineage = WP_MCP_AI_CRM_Lineage::read( $lead_id );

		$this->assertSame( 'fit', $lineage['fit_status'] );
		$this->assertSame( '80', $lineage['fit_score'] );
	}
}
