<?php
/**
 * Gmail search query noise suppression.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

require_once WP_MCP_AI_PATH . 'includes/google/class-wp-mcp-ai-gmail-search-query.php';

/**
 * Tests for WP_MCP_AI_Gmail_Search_Query.
 */
class WP_MCP_AI_Gmail_Search_Query_Test extends WP_UnitTestCase {

	/**
	 * Restore the default filter state between tests.
	 */
	public function tearDown(): void {
		remove_all_filters( WP_MCP_AI_Gmail_Search_Query::DEFAULT_FILTER );
		parent::tearDown();
	}

	/**
	 * The default profile drops the three classic noise tabs.
	 */
	public function test_standard_mode_appends_noise_tab_exclusions() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply( 'newer_than:7d older_than:1d' );

		$this->assertSame( 'standard', $result['mode'] );
		$this->assertTrue( $result['applied'] );
		$this->assertSame(
			array( '-category:promotions', '-category:social', '-category:forums' ),
			$result['suppressed']
		);
		$this->assertStringContainsString( '-category:promotions', $result['query'] );
		$this->assertStringNotContainsString( '-category:updates', $result['query'] );
	}

	/**
	 * Off is a strict pass-through.
	 */
	public function test_off_mode_leaves_the_query_untouched() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply( 'category:promotions sale', 'off' );

		$this->assertSame( 'off', $result['mode'] );
		$this->assertFalse( $result['applied'] );
		$this->assertSame( array(), $result['suppressed'] );
		$this->assertSame( 'category:promotions sale', $result['query'] );
	}

	/**
	 * An explicit positive category operator must not be contradicted.
	 */
	public function test_positive_category_operator_disables_the_matching_exclusion() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply( 'category:promotions newer_than:7d' );

		$this->assertSame( array( '-category:social', '-category:forums' ), $result['suppressed'] );
		$this->assertStringNotContainsString( '-category:promotions', $result['query'] );
	}

	/**
	 * A CATEGORY_* label id is also explicit intent.
	 */
	public function test_category_label_id_disables_only_that_exclusion() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply( 'newer_than:7d', 'standard', array( 'CATEGORY_PROMOTIONS' ) );

		$this->assertSame( array( '-category:social', '-category:forums' ), $result['suppressed'] );
		$this->assertStringNotContainsString( '-category:promotions', $result['query'] );
	}

	/**
	 * Strict adds Updates, bulk-sender and unsubscribe clauses.
	 */
	public function test_strict_mode_adds_the_extra_clauses() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply( 'in:anywhere invoice', 'strict' );

		$this->assertContains( '-category:updates', $result['suppressed'] );
		$this->assertContains( '-unsubscribe', $result['suppressed'] );
		$this->assertContains( '-from:(noreply OR no-reply OR donotreply)', $result['suppressed'] );
		$this->assertContains( '-in:spam', $result['suppressed'] );
		$this->assertContains( '-in:trash', $result['suppressed'] );
	}

	/**
	 * Gmail already omits spam/trash unless in:anywhere widens the search.
	 */
	public function test_strict_mode_skips_spam_and_trash_without_in_anywhere() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply( 'invoice', 'strict' );

		$this->assertNotContains( '-in:spam', $result['suppressed'] );
		$this->assertNotContains( '-in:trash', $result['suppressed'] );
		$this->assertContains( '-category:updates', $result['suppressed'] );
	}

	/**
	 * A caller-supplied clause must not be appended twice.
	 */
	public function test_existing_clause_is_not_duplicated() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply( 'subject:invoice -category:promotions' );

		$this->assertNotContains( '-category:promotions', $result['suppressed'] );
		$this->assertSame( 1, substr_count( $result['query'], '-category:promotions' ) );
	}

	/**
	 * Unknown modes degrade to the default instead of failing the call.
	 */
	public function test_unknown_mode_falls_back_to_the_default() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply( 'invoice', 'none' );

		$this->assertSame( 'standard', $result['mode'] );
		$this->assertTrue( $result['applied'] );
	}

	/**
	 * Sites can change the default without changing caller behaviour.
	 */
	public function test_default_mode_is_filterable() {
		add_filter( WP_MCP_AI_Gmail_Search_Query::DEFAULT_FILTER, static fn() => 'off' );

		$result = WP_MCP_AI_Gmail_Search_Query::apply( 'invoice' );

		$this->assertSame( 'off', $result['mode'] );
		$this->assertFalse( $result['applied'] );
	}

	/**
	 * Inclusive ISO bounds become Gmail's inclusive-after / exclusive-before pair.
	 */
	public function test_date_bounds_are_translated_inclusively() {
		$result = WP_MCP_AI_Gmail_Search_Query::translate_date_bounds( '2026-11-23', '2026-11-29' );

		$this->assertSame( '', $result['error'] );
		$this->assertSame( array( 'after:2026/11/23', 'before:2026/11/30' ), $result['clauses'] );
	}

	/**
	 * Non-ISO input is rejected instead of silently dropping a boundary day.
	 */
	public function test_invalid_date_bounds_report_an_error() {
		$result = WP_MCP_AI_Gmail_Search_Query::translate_date_bounds( '29-11-2026', '' );

		$this->assertNotSame( '', $result['error'] );
		$this->assertSame( array(), $result['clauses'] );
	}

	/**
	 * A reversed range is a caller error, not an empty result.
	 */
	public function test_reversed_date_bounds_report_an_error() {
		$result = WP_MCP_AI_Gmail_Search_Query::translate_date_bounds( '2026-11-29', '2026-11-23' );

		$this->assertNotSame( '', $result['error'] );
		$this->assertSame( array(), $result['clauses'] );
	}

	/**
	 * The denylist accepts bare domains, URLs, and full addresses.
	 */
	public function test_domain_exclusions_normalize_inputs() {
		$query = WP_MCP_AI_Gmail_Search_Query::append_domain_exclusions(
			'newer_than:7d',
			array(
				'news.example.com',
				'https://promo.example.org/path?x=1',
				'Person <person@mail.example.net>',
				'not a domain',
			)
		);

		$this->assertStringContainsString( '-from:news.example.com', $query );
		$this->assertStringContainsString( '-from:promo.example.org', $query );
		$this->assertStringContainsString( '-from:mail.example.net', $query );
		$this->assertStringNotContainsString( 'not a domain', $query );
	}

	/**
	 * A clause the caller already wrote must not be appended twice.
	 */
	public function test_append_clause_is_idempotent() {
		$query = WP_MCP_AI_Gmail_Search_Query::append_clause( 'invoice has:attachment', 'has:attachment' );

		$this->assertSame( 1, substr_count( $query, 'has:attachment' ) );
	}

	/**
	 * Gmail search spans All Mail by default; the Inbox scope is the working set.
	 */
	public function test_default_scope_restricts_to_the_inbox() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply_scope( 'subject:invoice' );

		$this->assertSame( 'inbox', $result['scope'] );
		$this->assertTrue( $result['applied'] );
		$this->assertSame( 'in:inbox', $result['clause'] );
		$this->assertSame( 'subject:invoice in:inbox', $result['query'] );
	}

	/**
	 * `all` is the escape hatch back to Gmail's native breadth.
	 */
	public function test_scope_all_leaves_the_query_untouched() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply_scope( 'subject:invoice', 'all' );

		$this->assertSame( 'all', $result['scope'] );
		$this->assertFalse( $result['applied'] );
		$this->assertSame( 'subject:invoice', $result['query'] );
	}

	/**
	 * Unread and important scopes anchor on the Inbox as well.
	 */
	public function test_scope_variants_append_their_filters() {
		$unread = WP_MCP_AI_Gmail_Search_Query::apply_scope( 'invoice', 'unread' );
		$this->assertSame( 'invoice in:inbox is:unread', $unread['query'] );

		$important = WP_MCP_AI_Gmail_Search_Query::apply_scope( 'invoice', 'important' );
		$this->assertSame( 'invoice in:inbox is:important', $important['query'] );

		$sent = WP_MCP_AI_Gmail_Search_Query::apply_scope( 'invoice', 'sent' );
		$this->assertSame( 'invoice in:sent', $sent['query'] );
	}

	/**
	 * An explicit `in:` operator is intent and must survive the default scope.
	 */
	public function test_explicit_in_operator_wins_over_scope() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply_scope( 'in:anywhere invoice' );

		$this->assertFalse( $result['applied'] );
		$this->assertSame( 'in:anywhere invoice', $result['query'] );
	}

	/**
	 * A negative `-in:` operator is not scope intent.
	 */
	public function test_negative_in_operator_does_not_disable_scope() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply_scope( 'invoice -in:trash' );

		$this->assertTrue( $result['applied'] );
		$this->assertStringContainsString( 'in:inbox', $result['query'] );
	}

	/**
	 * The default scope is filterable per install, and bad values fall back.
	 */
	public function test_default_scope_is_filterable() {
		$filter = static function () {
			return 'all';
		};
		add_filter( 'wp_mcp_ai_search_gmail_default_scope', $filter );

		$result = WP_MCP_AI_Gmail_Search_Query::apply_scope( 'invoice' );

		remove_filter( 'wp_mcp_ai_search_gmail_default_scope', $filter );

		$this->assertSame( 'all', $result['scope'] );
		$this->assertFalse( $result['applied'] );
	}

	/**
	 * Relative tokens remove hand-composed date arithmetic from the caller.
	 */
	public function test_relative_date_tokens_resolve_against_today() {
		$today  = new DateTimeImmutable( current_time( 'Y-m-d' ), new DateTimeZone( 'UTC' ) );
		$result = WP_MCP_AI_Gmail_Search_Query::translate_date_bounds( 'today-7d', 'yesterday' );

		$this->assertSame( '', $result['error'] );
		$this->assertSame(
			array(
				'after:' . $today->modify( '-7 days' )->format( 'Y/m/d' ),
				'before:' . $today->format( 'Y/m/d' ),
			),
			$result['clauses']
		);
	}

	/**
	 * The allowlist collapses to one OR group so it stays a single clause.
	 */
	public function test_domain_inclusions_build_an_or_group() {
		$query = WP_MCP_AI_Gmail_Search_Query::append_domain_inclusions(
			'subject:invoice',
			array( '@jps.example', 'billing.bank.example', 'jps.example', 'not a domain' )
		);

		$this->assertSame( 'subject:invoice from:(jps.example OR billing.bank.example)', $query );
	}

	/**
	 * A single allowlist entry needs no parentheses.
	 */
	public function test_single_domain_inclusion_is_a_plain_from() {
		$query = WP_MCP_AI_Gmail_Search_Query::append_domain_inclusions( '', 'jps.example' );

		$this->assertSame( 'from:jps.example', $query );
	}

	/**
	 * An empty query is a valid search: scope alone still restricts it.
	 */
	public function test_scope_applies_to_an_empty_query() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply_scope( '' );

		$this->assertTrue( $result['applied'] );
		$this->assertSame( 'in:inbox', $result['query'] );
	}

	/**
	 * Noise suppression must not depend on the caller supplying free text.
	 */
	public function test_noise_filter_applies_to_an_empty_query() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply( '', 'standard' );

		$this->assertTrue( $result['applied'] );
		$this->assertSame( '-category:promotions -category:social -category:forums', $result['query'] );
	}

	/**
	 * The reply/chase-up scope ORs the inbox with sent mail.
	 */
	public function test_inbox_and_sent_scope_uses_an_or_group() {
		$result = WP_MCP_AI_Gmail_Search_Query::apply_scope( 'subject:invoice', 'inbox_and_sent' );

		$this->assertSame( 'inbox_and_sent', $result['scope'] );
		$this->assertSame( 'subject:invoice (in:inbox OR in:sent)', $result['query'] );
	}
}
