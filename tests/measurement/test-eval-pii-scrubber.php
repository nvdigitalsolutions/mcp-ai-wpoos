<?php
/**
 * Tests for `WP_MCP_AI_Eval_PII_Scrubber`.
 *
 * @package WP_MCP_AI
 */

/**
 * Class Test_WP_MCP_AI_Eval_PII_Scrubber.
 */
class Test_WP_MCP_AI_Eval_PII_Scrubber extends WP_UnitTestCase {

	/**
	 * A payload with no PII stays clean.
	 */
	public function test_clean_payload_stays_clean() {
		$result = ( new WP_MCP_AI_Eval_PII_Scrubber() )->scrub( array( 'question' => 'What is 2 + 2?' ) );

		$this->assertSame( WP_MCP_AI_Eval_PII_Scrubber::STATUS_CLEAN, $result['status'] );
		$this->assertSame( 0, $result['redactions'] );
		$this->assertSame( array(), $result['categories'] );
	}

	/**
	 * Emails and phones are redacted and attributed.
	 */
	public function test_email_and_phone_are_redacted_and_counted() {
		$result = ( new WP_MCP_AI_Eval_PII_Scrubber() )->scrub(
			array( 'text' => 'Email jane@example.com or call 555-123-4567.' )
		);

		$this->assertSame( WP_MCP_AI_Eval_PII_Scrubber::STATUS_SCRUBBED, $result['status'] );
		$this->assertGreaterThanOrEqual( 2, $result['redactions'] );
		$this->assertStringContainsString( '[REDACTED_EMAIL]', $result['value']['text'] );
		$this->assertStringContainsString( '[REDACTED_PHONE]', $result['value']['text'] );
		$this->assertSame( 1, $result['categories']['email'] );
		$this->assertSame( 1, $result['categories']['phone'] );
	}

	/**
	 * A payment-card shape refuses the payload by default.
	 */
	public function test_a_card_number_refuses_by_default() {
		$result = ( new WP_MCP_AI_Eval_PII_Scrubber() )->scrub( 'Card 4111 1111 1111 1111 on file.' );

		$this->assertSame( WP_MCP_AI_Eval_PII_Scrubber::STATUS_REFUSED, $result['status'] );
		$this->assertSame( 1, $result['categories']['card'] );
	}

	/**
	 * The refusal set is filterable.
	 */
	public function test_refusal_categories_can_be_configured() {
		$scrubber = new WP_MCP_AI_Eval_PII_Scrubber( array( 'email' ) );
		$result   = $scrubber->scrub( 'Contact jane@example.com.' );

		$this->assertSame( WP_MCP_AI_Eval_PII_Scrubber::STATUS_REFUSED, $result['status'] );
	}

	/**
	 * Nested arrays are walked.
	 */
	public function test_nested_metadata_is_scrubbed() {
		$result = ( new WP_MCP_AI_Eval_PII_Scrubber() )->scrub(
			array( 'meta' => array( 'contact' => 'jane@example.com' ) )
		);

		$this->assertStringContainsString( '[REDACTED_EMAIL]', $result['value']['meta']['contact'] );
		$this->assertSame( 'email', array_key_first( $result['categories'] ) );
	}

	/**
	 * Ordinary numbers are not treated as cards.
	 */
	public function test_a_short_number_is_clean() {
		$result = ( new WP_MCP_AI_Eval_PII_Scrubber() )->scrub( 'Order 12345 shipped.' );

		$this->assertSame( WP_MCP_AI_Eval_PII_Scrubber::STATUS_CLEAN, $result['status'] );
	}
}
