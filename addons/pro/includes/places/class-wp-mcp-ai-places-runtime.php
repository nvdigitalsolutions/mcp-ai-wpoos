<?php
/**
 * Wires the framework-agnostic Places service for the WordPress runtime.
 *
 * One factory, so the 13 toolkit tools, a REST caller and a future WP-CLI
 * command all receive the same store, the same providers and the same landing
 * policy. Building the service per call would duplicate the provider list and
 * let two surfaces disagree about which partners are enabled.
 *
 * The prefixes are filterable rather than hardcoded because a forged site picks
 * its own URLs (`/attractions/`, `/what-to-do/`, `/where-to-go/` on the
 * directory this toolkit was written against) and the domain's `PlacesPaths`
 * is the single place that normalises them.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Nvoos\\Core\\Application\\Places\\PlacesService' ) ) {
	return;
}

use Nvoos\Core\Application\Places\PlaceLinkAggregator;
use Nvoos\Core\Application\Places\PlacesLandingPolicy;
use Nvoos\Core\Application\Places\PlacesPaths;
use Nvoos\Core\Application\Places\PlacesService;

/**
 * Runtime assembly for `PlacesService`.
 */
final class WP_MCP_AI_Places_Runtime {

	/**
	 * Shared service instance.
	 *
	 * @var PlacesService|null
	 */
	private static $service = null;

	/**
	 * The shared service.
	 *
	 * @return PlacesService
	 */
	public static function service() {
		if ( null === self::$service ) {
			$providers = self::providers();

			self::$service = new PlacesService(
				new WP_MCP_AI_Place_Store(),
				new PlaceLinkAggregator( $providers ),
				$providers,
				self::paths(),
				self::landing_policy()
			);
		}

		return self::$service;
	}

	/**
	 * The configured provider list, in display order.
	 *
	 * @return list<WP_MCP_AI_Places_Provider_Delegator>
	 */
	public static function providers() {
		$providers = array();

		foreach ( WP_MCP_AI_Place_Provider::IDS as $id ) {
			$class = WP_MCP_AI_Place_Provider::class_for( $id );

			if ( is_string( $class ) && class_exists( $class ) ) {
				$providers[] = new WP_MCP_AI_Places_Provider_Delegator( $class );
			}
		}

		return $providers;
	}

	/**
	 * The site's URL shape.
	 *
	 * @return PlacesPaths
	 */
	public static function paths() {
		return new PlacesPaths(
			(string) apply_filters( 'wp_mcp_ai_places_base_path', '/places' ),
			(string) apply_filters( 'wp_mcp_ai_places_category_base_path', '/what-to-do' ),
			(string) apply_filters( 'wp_mcp_ai_places_location_base_path', '/where-to-go' ),
			(bool) apply_filters( 'wp_mcp_ai_places_hide_locations', false )
		);
	}

	/**
	 * The search-quality floor for landing pages.
	 *
	 * @return PlacesLandingPolicy
	 */
	public static function landing_policy() {
		$floor = (int) apply_filters(
			'wp_mcp_ai_places_landing_min_places',
			PlacesLandingPolicy::DEFAULT_MIN_PLACES
		);

		try {
			return new PlacesLandingPolicy( $floor );
		} catch ( \InvalidArgumentException ) {
			return new PlacesLandingPolicy();
		}
	}

	/**
	 * Drop the cached service (tests, or after a settings change).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$service = null;
	}
}
