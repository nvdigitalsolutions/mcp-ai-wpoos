<?php
/**
 * Adapts the WordPress partner settings to the Nvoos\Core link providers.
 *
 * The partner rules — which URL carries which affiliate parameter, when a
 * Tripadvisor link may appear, how a store id becomes a deep link — now live
 * once, in `lib/core` (MIT), as three `PlaceProviderInterface`
 * implementations. This class is the WordPress half: it reads the toolkit
 * option, builds the core config once, and exposes the provider under the
 * contract the application service expects.
 *
 * The static `WP_MCP_AI_Place_Provider_*` classes remain the HTTP and
 * persistence layer (Content API calls, Demand API hand-off, meta writes). They
 * are not used for link building any more, so a rule cannot drift between the
 * two paths.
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

if ( ! interface_exists( 'Nvoos\\Core\\Domain\\Contract\\PlaceProviderInterface' ) ) {
	return;
}

use Nvoos\Core\Domain\Contract\PlaceProviderInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceProviderConfig;
use Nvoos\Core\Infrastructure\Place\BookingLinkProvider;
use Nvoos\Core\Infrastructure\Place\TripadvisorLinkProvider;
use Nvoos\Core\Infrastructure\Place\UberEatsLinkProvider;

/**
 * Domain-contract view over the toolkit's partner settings.
 */
final class WP_MCP_AI_Places_Provider_Delegator implements PlaceProviderInterface {

	/**
	 * Partner provider class name (kept for id lookup and diagnostics).
	 *
	 * @var string
	 */
	private $provider_class;

	/**
	 * The core provider, built on first use.
	 *
	 * @var PlaceProviderInterface|null
	 */
	private $provider = null;

	/**
	 * Wrap a partner provider class.
	 *
	 * @param string $provider_class A `WP_MCP_AI_Place_Provider_*` class name.
	 */
	public function __construct( $provider_class ) {
		$this->provider_class = (string) $provider_class;
	}

	/**
	 * Stable provider id.
	 *
	 * @return string
	 */
	public function id(): string {
		return $this->provider()->id();
	}

	/**
	 * Human label, translated in the WordPress context.
	 *
	 * The three labels are literal arguments so the string extractor still
	 * finds them; the core provider's own label is the untranslated default.
	 *
	 * @return string
	 */
	public function label(): string {
		$labels = array(
			TripadvisorLinkProvider::ID => __( 'Tripadvisor', 'mcp-ai-wpoos-pro' ),
			BookingLinkProvider::ID     => __( 'Booking.com', 'mcp-ai-wpoos-pro' ),
			UberEatsLinkProvider::ID    => __( 'Uber Eats', 'mcp-ai-wpoos-pro' ),
		);

		$id = $this->id();

		return isset( $labels[ $id ] ) ? $labels[ $id ] : $this->provider()->label();
	}

	/**
	 * Whether the operator configured the credentials this provider needs.
	 *
	 * @return bool
	 */
	public function isConfigured(): bool {
		return $this->provider()->isConfigured();
	}

	/**
	 * Outbound links for a place, from stored identifiers only.
	 *
	 * @param Place $place Place.
	 * @return list<\Nvoos\Core\Domain\ValueObject\PlaceLink>
	 */
	public function links( Place $place ): array {
		return $this->provider()->links( $place );
	}

	/**
	 * Parse a value and return a copy carrying the identifiers.
	 *
	 * @param Place  $place   Place.
	 * @param string $value   Partner URL or identifier.
	 * @param bool   $dry_run Validate without returning the enriched copy.
	 * @return Place
	 *
	 * @throws \InvalidArgumentException When the value cannot be parsed.
	 */
	public function sync( Place $place, string $value, bool $dry_run = false ): Place {
		return $this->provider()->sync( $place, $value, $dry_run );
	}

	/**
	 * Resolve the core provider for this settings snapshot.
	 *
	 * @return PlaceProviderInterface
	 *
	 * @throws \InvalidArgumentException When the wrapped class is not a partner.
	 */
	private function provider(): PlaceProviderInterface {
		if ( null !== $this->provider ) {
			return $this->provider;
		}

		$config = PlaceProviderConfig::fromArray( WP_MCP_AI_Place_Provider::settings() );
		$id     = (string) call_user_func( array( $this->provider_class, 'id' ) );

		switch ( $id ) {
			case TripadvisorLinkProvider::ID:
				$this->provider = new TripadvisorLinkProvider( $config );
				break;

			case BookingLinkProvider::ID:
				$this->provider = new BookingLinkProvider( $config );
				break;

			case UberEatsLinkProvider::ID:
				$this->provider = new UberEatsLinkProvider( $config );
				break;

			default:
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A class-derived id from a fixed map, never echoed.
				throw new \InvalidArgumentException( 'Unknown place provider: ' . $id . '.' );
		}

		return $this->provider;
	}
}
