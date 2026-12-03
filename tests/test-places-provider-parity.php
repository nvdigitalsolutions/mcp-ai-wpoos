<?php
/**
 * Parity between the WordPress partner settings and the core link providers.
 *
 * The link rules moved into `lib/core` so a template, a tool and a forge build
 * cannot each implement "when does a Tripadvisor link appear" differently. The
 * static `WP_MCP_AI_Place_Provider_*` classes still own HTTP and persistence;
 * these tests prove the two paths agree on the parts they share — the rendered
 * URL, the link kind, the `rel`, and the identifiers a sync resolves.
 *
 * A drift here is silent and expensive: an affiliate id that stops being
 * appended, or a Tripadvisor link that loses `sponsored`, is a revenue or a
 * compliance failure that no other test would catch.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;

/**
 * Static-vs-core provider parity.
 */
class WP_MCP_AI_Places_Provider_Parity_Test extends WP_UnitTestCase {

	/**
	 * Store used to create places.
	 *
	 * @var WP_MCP_AI_Place_Store
	 */
	private $store;

	/**
	 * Original plugin settings.
	 *
	 * @var array
	 */
	private $original_settings;

	/**
	 * Original Places settings.
	 *
	 * @var array
	 */
	private $original_place_settings;

	/**
	 * Set up: enable Places, register the CPT, build the store.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->original_settings       = get_option( 'wp_mcp_ai_settings', array() );
		$this->original_place_settings = get_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, array() );

		global $wp_post_types, $wp_taxonomies;
		unset( $wp_post_types['mcp_ai_place'] );
		foreach ( array( 'mcp_ai_place_type', 'mcp_ai_place_location', 'mcp_ai_place_tag' ) as $taxonomy ) {
			unset( $wp_taxonomies[ $taxonomy ] );
		}

		$settings                             = $this->original_settings;
		$settings['enable_places_management'] = true;
		update_option( 'wp_mcp_ai_settings', $settings );
		update_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, array() );

		wp_mcp_ai_register_places_management_post_type();
		wp_mcp_ai_register_place_meta();

		$this->store = new WP_MCP_AI_Place_Store();
		WP_MCP_AI_Places_Runtime::reset();
	}

	/**
	 * Tear down: restore settings.
	 */
	public function tearDown(): void {
		update_option( 'wp_mcp_ai_settings', $this->original_settings );
		update_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, $this->original_place_settings );
		WP_MCP_AI_Places_Runtime::reset();

		parent::tearDown();
	}

	/**
	 * Save a place with the given social URLs.
	 *
	 * @param PlaceSocials $socials Profiles.
	 * @return Place
	 */
	private function save_place( PlaceSocials $socials ) {
		return $this->store->save(
			new Place(
				null,
				'Parity Place',
				'',
				'parity-place-' . wp_generate_password( 6, false ),
				null,
				null,
				null,
				null,
				null,
				$socials
			)
		);
	}

	/**
	 * A delegator for one partner.
	 *
	 * @param string $class_name Partner class.
	 * @return WP_MCP_AI_Places_Provider_Delegator
	 */
	private function delegator( $class_name ) {
		return new WP_MCP_AI_Places_Provider_Delegator( $class_name );
	}

	/**
	 * Booking: affiliate parameters, kind and rel agree.
	 */
	public function test_booking_link_matches_the_static_provider() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array(
				'booking_affiliate_id' => '123456',
				'booking_label'        => 'jm',
				'booking_currency'     => 'jmd',
				'booking_language'     => 'en-gb',
			)
		);

		$place = $this->save_place(
			new PlaceSocials( booking: 'https://www.booking.com/hotel/jm/parity.html' )
		);

		$static = WP_MCP_AI_Place_Provider_Booking::links( $place->id );
		$core   = $this->delegator( 'WP_MCP_AI_Place_Provider_Booking' )->links( $place );

		$this->assertCount( 1, $static );
		$this->assertCount( 1, $core );
		$this->assertSame( $static[0]['url'], $core[0]->url );
		$this->assertSame( $static[0]['kind'], $core[0]->kind->value );
		$this->assertSame( $static[0]['rel'], $core[0]->rel );
	}

	/**
	 * Tripadvisor: the partner id is appended identically.
	 */
	public function test_tripadvisor_link_matches_the_static_provider() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array( 'tripadvisor_partner_id' => 'partner-1' )
		);

		$place = $this->save_place(
			new PlaceSocials( tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567' )
		);

		$static = WP_MCP_AI_Place_Provider_Tripadvisor::links( $place->id );
		$core   = $this->delegator( 'WP_MCP_AI_Place_Provider_Tripadvisor' )->links( $place );

		$this->assertSame( $static[0]['url'], $core[0]->url );
		$this->assertSame( $static[0]['rel'], $core[0]->rel );
		$this->assertSame( 'reviews', $core[0]->kind->value );
	}

	/**
	 * Uber Eats: the tracking parameter is appended identically.
	 */
	public function test_ubereats_link_matches_the_static_provider() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array(
				'ubereats_affiliate_id'    => 'aff-9',
				'ubereats_affiliate_param' => 'utm_source',
			)
		);

		$place = $this->save_place(
			new PlaceSocials( ubereats: 'https://www.ubereats.com/store/parity/abc123def4567890' )
		);

		$static = WP_MCP_AI_Place_Provider_Ubereats::links( $place->id );
		$core   = $this->delegator( 'WP_MCP_AI_Place_Provider_Ubereats' )->links( $place );

		$this->assertSame( $static[0]['url'], $core[0]->url );
		$this->assertSame( 'ordering', $core[0]->kind->value );
	}

	/**
	 * Uber Eats id+param without a network link: both paths stay editorial.
	 *
	 * The id/param pair is analytics-only, so the link must not claim a
	 * commission the network cannot attribute.
	 */
	public function test_ubereats_id_and_param_without_a_network_link_matches_the_static_provider() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array(
				'ubereats_affiliate_id'    => 'aff-9',
				'ubereats_affiliate_param' => 'utm_source',
			)
		);
		WP_MCP_AI_Places_Runtime::reset();

		$place = $this->save_place(
			new PlaceSocials( ubereats: 'https://www.ubereats.com/store/parity/abc123def4567890' )
		);

		$static = WP_MCP_AI_Place_Provider_Ubereats::links( $place->id );
		$core   = $this->delegator( 'WP_MCP_AI_Place_Provider_Ubereats' )->links( $place );

		$this->assertStringContainsString( 'utm_source=aff-9', $static[0]['url'] );
		$this->assertSame( $static[0]['url'], $core[0]->url );
		$this->assertSame( 'nofollow noopener', $static[0]['rel'] );
		$this->assertSame( $static[0]['rel'], $core[0]->rel );
		$this->assertNull( $core[0]->disclosure );
	}

	/**
	 * Tripadvisor network deeplink: both paths encode the destination in u.
	 */
	public function test_tripadvisor_tracking_url_matches_the_static_provider() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array( 'tripadvisor_tracking_url' => 'https://track.example.com/c/1/2/3' )
		);
		WP_MCP_AI_Places_Runtime::reset();

		$place = $this->save_place(
			new PlaceSocials( tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567' )
		);

		$static = WP_MCP_AI_Place_Provider_Tripadvisor::links( $place->id );
		$core   = $this->delegator( 'WP_MCP_AI_Place_Provider_Tripadvisor' )->links( $place );

		$this->assertStringContainsString( 'u=', $static[0]['url'] );
		$this->assertSame( $static[0]['url'], $core[0]->url );
		$this->assertSame( 'sponsored nofollow noopener', $core[0]->rel );
		$this->assertNotNull( $core[0]->disclosure );
	}

	/**
	 * Uber Eats network deeplink: both paths encode the destination in u.
	 */
	public function test_ubereats_tracking_url_matches_the_static_provider() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array( 'ubereats_tracking_url' => 'https://ubereats.sjv.io/c/1/2/3' )
		);
		WP_MCP_AI_Places_Runtime::reset();

		$place = $this->save_place(
			new PlaceSocials( ubereats: 'https://www.ubereats.com/store/parity/abc123def4567890' )
		);

		$static = WP_MCP_AI_Place_Provider_Ubereats::links( $place->id );
		$core   = $this->delegator( 'WP_MCP_AI_Place_Provider_Ubereats' )->links( $place );

		$this->assertStringContainsString( 'u=', $static[0]['url'] );
		$this->assertSame( $static[0]['url'], $core[0]->url );
		$this->assertSame( 'sponsored nofollow noopener', $core[0]->rel );
	}

	/**
	 * A malformed tracking URL is ignored identically by both paths.
	 *
	 * The static provider prefixes a bare string with https://, so this proves
	 * the stricter host check, not just a prefix check.
	 */
	public function test_tripadvisor_malformed_tracking_url_matches_the_static_provider() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array( 'tripadvisor_tracking_url' => 'not a url' )
		);
		WP_MCP_AI_Places_Runtime::reset();

		$place = $this->save_place(
			new PlaceSocials( tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567' )
		);

		$static = WP_MCP_AI_Place_Provider_Tripadvisor::links( $place->id );
		$core   = $this->delegator( 'WP_MCP_AI_Place_Provider_Tripadvisor' )->links( $place );

		$this->assertSame( 'https://www.tripadvisor.com/Restaurant_Review-d1234567', $static[0]['url'] );
		$this->assertSame( $static[0]['url'], $core[0]->url );
		$this->assertSame( 'nofollow noopener', $core[0]->rel );
		$this->assertNull( $core[0]->disclosure );
	}

	/**
	 * The Uber Eats provider agrees on the same guard.
	 */
	public function test_ubereats_malformed_tracking_url_matches_the_static_provider() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array( 'ubereats_tracking_url' => 'not a url' )
		);
		WP_MCP_AI_Places_Runtime::reset();

		$place = $this->save_place(
			new PlaceSocials( ubereats: 'https://www.ubereats.com/store/parity/abc123def4567890' )
		);

		$static = WP_MCP_AI_Place_Provider_Ubereats::links( $place->id );
		$core   = $this->delegator( 'WP_MCP_AI_Place_Provider_Ubereats' )->links( $place );

		$this->assertSame( 'https://www.ubereats.com/store/parity/abc123def4567890', $static[0]['url'] );
		$this->assertSame( $static[0]['url'], $core[0]->url );
		$this->assertSame( 'nofollow noopener', $core[0]->rel );
	}

	/**
	 * Booking sync resolves the same hotel id the static path persists.
	 */
	public function test_booking_sync_matches_the_static_provider() {
		$place = $this->save_place( new PlaceSocials() );

		$static = WP_MCP_AI_Place_Provider_Booking::sync(
			$place->id,
			'https://www.booking.com/hotel/jm/parity-sync.html'
		);

		$core = $this->delegator( 'WP_MCP_AI_Place_Provider_Booking' )->sync(
			$place,
			'https://www.booking.com/hotel/jm/parity-sync.html'
		);

		$this->assertIsArray( $static );
		$this->assertSame( $static['hotel_id'], $core->bookingHotelId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Domain property is camelCase by contract.
		$this->assertSame( get_post_meta( $place->id, '_place_booking', true ), $core->socials->booking );
	}

	/**
	 * Tripadvisor sync resolves the same location id the static path persists.
	 */
	public function test_tripadvisor_sync_matches_the_static_provider() {
		$place = $this->save_place( new PlaceSocials() );

		$static = WP_MCP_AI_Place_Provider_Tripadvisor::sync(
			$place->id,
			'https://www.tripadvisor.com/Restaurant_Review-g147311-d7654321-Reviews-Parity'
		);

		$core = $this->delegator( 'WP_MCP_AI_Place_Provider_Tripadvisor' )->sync(
			$place,
			'https://www.tripadvisor.com/Restaurant_Review-g147311-d7654321-Reviews-Parity'
		);

		$this->assertIsArray( $static );
		$this->assertSame( $static['location_id'], $core->tripadvisorLocationId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Domain property is camelCase by contract.
		$this->assertSame( get_post_meta( $place->id, '_place_tripadvisor', true ), $core->socials->tripadvisor );
	}

	/**
	 * The tool exposes the service's grouped links, not a flat CTA row.
	 */
	public function test_the_tool_returns_grouped_provider_links() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array(
				'tripadvisor_partner_id'   => 'partner-1',
				'booking_affiliate_id'     => '123456',
				'ubereats_affiliate_id'    => 'aff-9',
				'ubereats_affiliate_param' => 'utm_source',
			)
		);
		WP_MCP_AI_Places_Runtime::reset();

		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );

		$place = $this->save_place(
			new PlaceSocials(
				tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567',
				booking: 'https://www.booking.com/hotel/jm/tool.html',
				ubereats: 'https://www.ubereats.com/store/tool/abc123def4567890'
			)
		);

		$tool   = new WP_MCP_AI_Tool_Place_Providers();
		$result = $tool->execute(
			array(
				'place_id' => $place->id,
				'action'   => 'links',
			),
			array( 'user_id' => $user )
		);

		$this->assertIsArray( $result );
		$this->assertCount( 3, $result['links'] );
		$this->assertSame( 'tripadvisor', $result['groups']['reviews'][0]['provider'] );
		$this->assertSame( 'booking', $result['groups']['booking'][0]['provider'] );
		$this->assertSame( 'ubereats', $result['groups']['ordering'][0]['provider'] );
	}

	/**
	 * A dry run validates and returns the place untouched.
	 */
	public function test_delegator_dry_run_is_a_no_op() {
		$place = $this->save_place( new PlaceSocials() );

		$synced = $this->delegator( 'WP_MCP_AI_Place_Provider_Ubereats' )->sync( $place, 'abc123def4567890', true );

		$this->assertSame( $place, $synced );
		$this->assertSame( '', get_post_meta( $place->id, '_place_ubereats_store_id', true ) );
	}
}
