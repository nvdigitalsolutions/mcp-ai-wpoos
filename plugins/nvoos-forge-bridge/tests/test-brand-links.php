<?php
// phpcs:ignoreFile
/**
 * Brand ↔ listing links: identity, candidates, decisions.
 *
 * @package NvoosForgeBridge\Tests
 */

use NvoosForgeBridge\Claims\Brand_Matcher;
use NvoosForgeBridge\Claims\Brands;
use NvoosForgeBridge\Claims\Keys;
use NvoosForgeBridge\Claims\Schema;
use NvoosForgeBridge\Claims\Write_Guard;

final class Test_Brand_Links extends WP_UnitTestCase {

	private $brand_id;
	private $brand_key;
	private $listing_id;
	private $listing_key;

	public function set_up(): void {
		parent::set_up();

		Schema::install();

		Write_Guard::trust();

		$this->brand_id = self::factory()->post->create(
			array(
				'post_type'   => 'brands',
				'post_status' => 'publish',
				'post_title'  => 'Island Kaya Group',
				'post_name'   => 'island-kaya-group',
			)
		);
		update_post_meta( $this->brand_id, 'brand-website', 'https://kayaherbhouse.com' );

		$this->listing_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_place',
				'post_status' => 'publish',
				'post_title'  => 'Kaya Herb House',
				'post_name'   => 'kaya-herb-house',
			)
		);
		update_post_meta( $this->listing_id, 'listing-website', 'https://www.kayaherbhouse.com/visit' );

		$this->brand_key   = Brands::key( $this->brand_id );
		$this->listing_key = Keys::store( $this->listing_id );

		Write_Guard::untrust();
	}

	private function brand( string $name = 'Island Kaya Group', string $slug = 'island-kaya-group', string $site = 'https://kayaherbhouse.com' ): array {
		return array(
			'brand_key'     => 'brand-key',
			'brand_name'    => $name,
			'brand_slug'    => $slug,
			'brand_website' => $site,
		);
	}

	private function listing( string $name, string $slug, string $site = '' ): array {
		return array(
			'listing_key'     => 'listing-key',
			'listing_name'    => $name,
			'listing_slug'    => $slug,
			'listing_website' => $site,
		);
	}

	public function test_a_brand_key_is_its_own_namespace() {
		$this->assertNotSame( '', $this->brand_key );
		$this->assertNotSame( $this->listing_key, $this->brand_key );
		$this->assertStringContainsString( 'island-kaya-group-', $this->brand_key );

		// Stable: a second read does not mint a new key.
		$this->assertSame( $this->brand_key, Brands::key( $this->brand_id ) );
	}

	public function test_the_matcher_strips_a_legal_suffix() {
		$this->assertSame( 'kaya herb house', Brand_Matcher::normalise( 'Kaya Herb House, LLC' ) );
		$this->assertSame( 'plant science', Brand_Matcher::normalise( 'Plant Science Incorporated' ) );
		$this->assertSame( 'kaya herb house', Brand_Matcher::normalise( 'KAYA   Herb-House Ltd' ) );
	}

	public function test_the_matcher_treats_shared_menu_hosts_as_identifying_nobody() {
		$this->assertSame( '', Brand_Matcher::domain( 'https://shop.dutchie.com/menu' ) );
		$this->assertSame( '', Brand_Matcher::domain( 'https://www.weedmaps.com/dispensaries/x' ) );
		$this->assertSame( 'kayaherbhouse.com', Brand_Matcher::domain( 'https://www.kayaherbhouse.com/visit' ) );
	}

	public function test_same_domain_is_enough_to_queue() {
		$result = Brand_Matcher::compare(
			$this->brand(),
			$this->listing( 'Kaya Herb House', 'kaya-herb-house', 'https://www.kayaherbhouse.com/' )
		);

		$this->assertGreaterThanOrEqual( Brand_Matcher::THRESHOLD, $result['score'] );
		$this->assertStringContainsString( 'same-domain', $result['reasons'] );
	}

	public function test_unrelated_names_score_below_the_threshold() {
		$result = Brand_Matcher::compare(
			$this->brand( 'Hitoki', 'hitoki', 'https://hitoki.com' ),
			$this->listing( 'Farmacy Santa Ana', 'farmacy-santa-ana', 'https://farmacyshop.com/santa-ana' )
		);

		$this->assertLessThan( Brand_Matcher::THRESHOLD, $result['score'] );
	}

	public function test_a_scan_queues_a_candidate_and_never_confirms_it() {
		$result = Brands::scan();

		$this->assertSame( 1, $result['queued'] );

		$rows = Brands::links( array( 'status' => 'candidate' ) );

		$this->assertCount( 1, $rows );
		$this->assertSame( 'candidate', $rows[0]['status'] );
		$this->assertGreaterThanOrEqual( Brand_Matcher::THRESHOLD, (int) $rows[0]['score'] );
		$this->assertNull( $rows[0]['decided_at'] );

		// Nothing is public until a human decides.
		$this->assertSame( array(), Brands::for_listing( $this->listing_key ) );
	}

	public function test_a_second_scan_does_not_duplicate_or_requeue() {
		Brands::scan();
		$second = Brands::scan();

		$this->assertSame( 0, $second['queued'] );
		$this->assertGreaterThanOrEqual( 1, $second['skipped'] );
		$this->assertCount( 1, Brands::links( array( 'status' => 'candidate' ) ) );
	}

	public function test_a_rejected_pair_stays_rejected_across_scans() {
		Brands::scan();
		Brands::decide( $this->brand_key, $this->listing_key, 'rejected', 1 );

		Brands::scan();

		$rows = Brands::links( array( 'listing_key' => $this->listing_key ) );

		$this->assertCount( 1, $rows );
		$this->assertSame( 'rejected', $rows[0]['status'] );
	}

	public function test_confirming_publishes_the_brand_on_the_listing() {
		Brands::scan();
		$decided = Brands::decide( $this->brand_key, $this->listing_key, 'confirmed', 7 );

		$this->assertTrue( $decided );

		$brands = Brands::for_listing( $this->listing_key );

		$this->assertCount( 1, $brands );
		$this->assertSame( 'Island Kaya Group', $brands[0]['name'] );
		$this->assertSame( 'island-kaya-group', $brands[0]['slug'] );
	}

	public function test_deciding_an_unknown_pair_reports_nothing_changed() {
		$this->assertFalse( Brands::decide( 'no-such-brand', 'no-such-listing', 'confirmed', 1 ) );
	}

	public function test_decide_refuses_a_status_that_is_not_a_decision() {
		$result = Brands::decide( $this->brand_key, $this->listing_key, 'candidate', 1 );

		$this->assertWPError( $result );
	}

	public function test_a_pair_is_queued_once() {
		$first  = Brands::candidate( $this->brand_key, $this->listing_key, 80, 'test' );
		$second = Brands::candidate( $this->brand_key, $this->listing_key, 90, 'test again' );

		$this->assertIsInt( $first );
		$this->assertGreaterThan( 0, $first );
		$this->assertSame( 0, $second );
	}
}
