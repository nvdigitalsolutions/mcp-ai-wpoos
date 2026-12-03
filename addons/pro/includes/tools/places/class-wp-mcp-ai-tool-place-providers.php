<?php
/**
 * Tool for provider links and identifier sync (Tripadvisor / Booking.com / Uber Eats).
 *
 * A directory is an aggregator: the listing is ours, the reviews and the
 * booking/order flow belong to the partner. This tool keeps that boundary
 * explicit:
 *
 *   links   return the outbound links a page may render (no licensed content).
 *   sync    persist identifiers/canonical URLs parsed from a partner URL.
 *   lookup  an ADMIN preview of Tripadvisor content (runtime display only).
 *
 * @package WP_MCP_AI_Pro
 * @since   1.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Domain\Entity\Place;

/**
 * Provider link + identifier sync tool.
 */
class WP_MCP_AI_Tool_Place_Providers implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * {@inheritdoc}
	 */
	public static function is_available() {
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return false;
		}
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		return ! empty( $settings['enable_places_management'] );
	}

	/**
	 * {@inheritdoc}
	 */
	public static function get_unavailable_reason() {
		return __( 'Places Management toolkit required.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'place_providers';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Place Providers', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Read or sync outbound partner links for a place: Tripadvisor reviews, Booking.com availability, Uber Eats ordering. Stores identifiers only — never licensed partner content.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Adding or refreshing the Tripadvisor location id, Booking.com property URL, or Uber Eats store link for a place.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Rendering reviews or availability yourself; use the provider link and let the partner own the transaction. Tripadvisor content must never be persisted or co-located with a Booking.com CTA.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'get_place', 'update_place', 'enrich_place_details' ),
			'notes'           => __( 'Action links is read-only. sync writes identifiers. lookup is an admin-only Tripadvisor preview and must be rendered non-indexable with attribution.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'database-read', 'database-write', 'requires-capability', 'external-api' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_definition() {
		return array(
			'name'                  => $this->get_name(),
			'description'           => $this->get_description(),
			'toolkit'               => 'places',
			'post_type'             => 'mcp_ai_place',
			'pattern_compatibility' => array( 'orchestrator', 'sequential' ),
			'profession_tags'       => array( 'travel_agent', 'content_creator', 'developer' ),
			'risk_level'            => 'standard',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'place_id'    => array(
					'type'        => 'integer',
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
					'description' => __( 'Place post ID.', 'mcp-ai-wpoos-pro' ),
				),
				'action'      => array(
					'type'        => 'string',
					'enum'        => array( 'links', 'sync', 'lookup' ),
					'default'     => 'links',
					'description' => __( 'links: outbound links; sync: store identifiers; lookup: admin-only Tripadvisor preview.', 'mcp-ai-wpoos-pro' ),
				),
				'provider'    => array(
					'type'        => 'string',
					'enum'        => array( 'tripadvisor', 'booking', 'ubereats' ),
					'description' => __( 'Provider to sync/lookup. Required for sync and lookup.', 'mcp-ai-wpoos-pro' ),
				),
				'value'       => array(
					'type'        => 'string',
					'description' => __( 'Provider URL, location id, hotel id or store UUID (sync).', 'mcp-ai-wpoos-pro' ),
				),
				'query'       => array(
					'type'        => 'string',
					'description' => __( 'Tripadvisor search query (lookup).', 'mcp-ai-wpoos-pro' ),
				),
				'location_id' => array(
					'type'        => 'string',
					'description' => __( 'Tripadvisor location id (lookup).', 'mcp-ai-wpoos-pro' ),
				),
				'dry_run'     => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => __( 'Preview a sync without writing.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'place_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context (user_id, etc.).
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$user_id = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, 'edit_posts' ) ) {
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to manage place providers.', 'mcp-ai-wpoos-pro' ) );
		}

		$place_id = isset( $arguments['place_id'] ) ? absint( $arguments['place_id'] ) : 0;
		if ( ! $place_id || 'mcp_ai_place' !== get_post_type( $place_id ) ) {
			return new WP_Error( 'wp_mcp_ai_place_not_found', __( 'Place not found.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! user_can( $user_id, 'edit_post', $place_id ) ) {
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to edit this place.', 'mcp-ai-wpoos-pro' ) );
		}

		$action   = isset( $arguments['action'] ) ? sanitize_key( $arguments['action'] ) : 'links';
		$provider = isset( $arguments['provider'] ) ? sanitize_key( $arguments['provider'] ) : '';

		$providers = array(
			'tripadvisor' => array(
				'configured'   => WP_MCP_AI_Place_Provider_Tripadvisor::is_configured(),
				'display_mode' => WP_MCP_AI_Place_Provider_Tripadvisor::display_mode(),
			),
			'booking'     => array(
				'configured' => WP_MCP_AI_Place_Provider_Booking::is_configured(),
				'demand_api' => WP_MCP_AI_Place_Provider_Booking::is_demand_configured(),
			),
			'ubereats'    => array(
				'configured' => WP_MCP_AI_Place_Provider_Ubereats::is_configured(),
			),
		);

		if ( 'links' === $action ) {
			// The domain service owns the grouping: reviews, booking and ordering
			// are separate lists because Tripadvisor's terms forbid rendering its
			// attribution beside a non-Tripadvisor booking function. `links` stays
			// flat for existing consumers; `groups` is the structural view.
			$place = WP_MCP_AI_Places_Runtime::service()->get( $place_id );

			$groups = null === $place
				? new \Nvoos\Core\Domain\ValueObject\PlaceLinks()
				: WP_MCP_AI_Places_Runtime::service()->providerLinks( $place );

			$flat = array();

			foreach ( $groups->all() as $link ) {
				$flat[] = $link->toArray() + array( 'target' => '_blank' );
			}

			/**
			 * Filter the outbound provider links for a place.
			 *
			 * @param array[] $flat     Flat link descriptors (legacy shape).
			 * @param int     $place_id Place id.
			 */
			$flat = apply_filters( 'wp_mcp_ai_place_provider_links', $flat, $place_id );

			return array(
				'success'   => true,
				'place_id'  => $place_id,
				'links'     => $flat,
				'groups'    => $groups->toArray(),
				'providers' => $providers,
			);
		}

		if ( 'sync' === $action ) {
			$class = WP_MCP_AI_Place_Provider::class_for( $provider );
			if ( ! $class || ! class_exists( $class ) ) {
				return new WP_Error( 'wp_mcp_ai_place_provider', __( 'Choose tripadvisor, booking or ubereats.', 'mcp-ai-wpoos-pro' ) );
			}
			$value = isset( $arguments['value'] ) ? (string) $arguments['value'] : '';
			if ( '' === trim( $value ) ) {
				return new WP_Error( 'wp_mcp_ai_place_provider_value', __( 'A provider URL or id is required.', 'mcp-ai-wpoos-pro' ) );
			}

			$dry_run = ! empty( $arguments['dry_run'] );
			$service = WP_MCP_AI_Places_Runtime::service();
			$place   = $service->get( $place_id );

			if ( null === $place ) {
				return new WP_Error( 'wp_mcp_ai_place_not_found', __( 'Place not found.', 'mcp-ai-wpoos-pro' ) );
			}

			try {
				// The application service owns the transformation and the write, so a
				// rule change in lib/core reaches the tool, the REST surface and a
				// forge build together. The preview is the same provider without a
				// save; a plain dry run would return the place unchanged.
				$synced = $dry_run
					? $service->previewProviderSync( $place, $provider, $value )
					: $service->syncProvider( $place, $provider, $value );
			} catch ( \InvalidArgumentException $e ) {
				return new WP_Error( 'wp_mcp_ai_place_provider_value', $e->getMessage() );
			}

			if ( ! $dry_run ) {
				// The identifiers are the service's write; the audit record is
				// storage metadata the domain does not model.
				WP_MCP_AI_Place_Provider::record_sync( $place_id, $provider, 'ok' );
			}

			return array_merge(
				array(
					'success'   => true,
					'place_id'  => $place_id,
					'providers' => $providers,
				),
				$this->sync_result( $provider, $place_id, $synced, $dry_run )
			);
		}

		if ( 'lookup' === $action ) {
			// Licensed content is an ADMIN preview, never a contributor surface.
			if ( ! user_can( $user_id, 'manage_options' ) ) {
				return new WP_Error( 'wp_mcp_ai_forbidden', __( 'Tripadvisor content lookup requires an administrator.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( 'tripadvisor' !== $provider ) {
				return new WP_Error( 'wp_mcp_ai_place_provider', __( 'lookup is only available for tripadvisor.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( ! WP_MCP_AI_Place_Provider_Tripadvisor::is_configured() ) {
				return new WP_Error( 'wp_mcp_ai_place_provider_unconfigured', __( 'Tripadvisor API key is not configured.', 'mcp-ai-wpoos-pro' ) );
			}

			$location_id = isset( $arguments['location_id'] ) ? (string) $arguments['location_id'] : '';
			if ( '' === $location_id && ! empty( $arguments['query'] ) ) {
				$search = WP_MCP_AI_Place_Provider_Tripadvisor::search( (string) $arguments['query'] );
				if ( is_wp_error( $search ) ) {
					return $search;
				}
				return array(
					'success'       => true,
					'action'        => 'lookup',
					'provider'      => 'tripadvisor',
					'search'        => $search,
					'display_rules' => array(
						'indexable' => false,
						'note'      => __( 'Pick a location id, then call lookup with location_id. Never persist licensed content.', 'mcp-ai-wpoos-pro' ),
					),
				);
			}
			if ( '' === $location_id ) {
				return new WP_Error( 'wp_mcp_ai_place_provider_location', __( 'Provide a Tripadvisor location id or query.', 'mcp-ai-wpoos-pro' ) );
			}

			$preview = WP_MCP_AI_Place_Provider_Tripadvisor::preview( $location_id );
			if ( is_wp_error( $preview ) ) {
				return $preview;
			}
			return array(
				'success'  => true,
				'action'   => 'lookup',
				'provider' => 'tripadvisor',
				'preview'  => $preview,
			);
		}

		return new WP_Error( 'wp_mcp_ai_place_provider_action', __( 'Unknown action. Use links, sync or lookup.', 'mcp-ai-wpoos-pro' ) );
	}

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- `Place` is a lib/core entity; its PSR-12 camelCase properties are the public contract.
	/**
	 * Shape a sync result like the static providers' response.
	 *
	 * `stored` lists the identifier meta keys this sync wrote or refreshed — the
	 * same keys the static paths report. `_place_provider_sync` is recorded by
	 * the caller after the service save and is deliberately not listed here.
	 *
	 * @param string $provider Provider id.
	 * @param int    $place_id Place id.
	 * @param Place  $synced  Synced (or previewed) place.
	 * @param bool   $dry_run Whether nothing was written.
	 * @return array
	 */
	private function sync_result( $provider, $place_id, Place $synced, $dry_run ) {
		switch ( $provider ) {
			case 'tripadvisor':
				$id_key = 'location_id';
				$id     = (string) $synced->tripadvisorLocationId;
				$url    = (string) $synced->socials->tripadvisor;
				$keys   = array( '_place_tripadvisor_location_id', '_place_tripadvisor' );
				break;

			case 'booking':
				$id_key = 'hotel_id';
				$id     = (string) $synced->bookingHotelId;
				$url    = (string) $synced->socials->booking;
				$keys   = array( '_place_booking_hotel_id', '_place_booking' );
				break;

			default:
				$id_key = 'store_id';
				$id     = (string) $synced->ubereatsStoreId;
				$url    = (string) $synced->socials->ubereats;
				$keys   = array( '_place_ubereats_store_id', '_place_ubereats' );
		}

		$result = array(
			'provider' => $provider,
			'place_id' => $place_id,
			'url'      => $url,
			$id_key    => $id,
			'dry_run'  => (bool) $dry_run,
			'stored'   => array(),
		);

		if ( $dry_run ) {
			return $result;
		}

		if ( '' !== $id ) {
			$result['stored'][] = $keys[0];
		}
		if ( '' !== $url ) {
			$result['stored'][] = $keys[1];
		}

		return $result;
	}
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
}
