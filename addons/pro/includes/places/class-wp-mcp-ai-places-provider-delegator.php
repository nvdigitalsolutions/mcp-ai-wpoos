<?php
/**
 * Adapts a static Pro place provider to the Nvoos\Core provider contract.
 *
 * The three partner classes (`WP_MCP_AI_Place_Provider_Tripadvisor`,
 * `…_Booking`, `…_Ubereats`) are stateless WordPress classes: they read
 * `_place_*` meta and write identifiers straight to the post. The domain
 * contract is stricter — a provider builds links from the entity it is given
 * and returns a *copy* carrying new identifiers, and it never persists and
 * never fetches licensed content.
 *
 * This delegator is the bridge. It reuses the partner classes' parsers and
 * URL builders, so there is one implementation of each partner's rules, and it
 * keeps every write out of the provider path: the store persists, not the
 * provider.
 *
 * `sync()` follows the contract literally — a dry run returns the place
 * unchanged (after validating the value, which still throws on garbage), and a
 * real sync returns an enriched copy that the caller may save.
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
use Nvoos\Core\Domain\ValueObject\PlaceLink;
use Nvoos\Core\Domain\ValueObject\PlaceLinkKind;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;

/**
 * Domain-contract view over a partner provider class.
 */
final class WP_MCP_AI_Places_Provider_Delegator implements PlaceProviderInterface {

	/**
	 * Partner provider class name.
	 *
	 * @var string
	 */
	private $provider_class;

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
		return (string) call_user_func( array( $this->provider_class, 'id' ) );
	}

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function label(): string {
		return (string) call_user_func( array( $this->provider_class, 'label' ) );
	}

	/**
	 * Whether the operator configured the credentials this provider needs.
	 *
	 * @return bool
	 */
	public function isConfigured(): bool {
		return (bool) call_user_func( array( $this->provider_class, 'is_configured' ) );
	}

	/**
	 * Outbound links built from the identifiers stored on the entity.
	 *
	 * The partner class reads storage by id, so an unsaved place has nothing to
	 * link to and correctly yields no links. No network I/O happens here.
	 *
	 * @param Place $place Place.
	 * @return list<PlaceLink>
	 */
	public function links( Place $place ): array {
		if ( null === $place->id || ! is_callable( array( $this->provider_class, 'links' ) ) ) {
			return array();
		}

		$descriptors = call_user_func( array( $this->provider_class, 'links' ), $place->id );

		if ( ! is_array( $descriptors ) ) {
			return array();
		}

		$links = array();

		foreach ( $descriptors as $descriptor ) {
			if ( ! is_array( $descriptor ) || empty( $descriptor['url'] ) ) {
				continue;
			}

			$kind = PlaceLinkKind::tryFrom( (string) ( $descriptor['kind'] ?? '' ) );

			if ( null === $kind ) {
				continue;
			}

			$rel         = isset( $descriptor['rel'] ) ? (string) $descriptor['rel'] : '';
			$disclosure  = isset( $descriptor['disclosure'] ) ? (string) $descriptor['disclosure'] : '';
			$attribution = isset( $descriptor['attribution'] ) ? (string) $descriptor['attribution'] : '';

			try {
				$links[] = new PlaceLink(
					(string) ( $descriptor['provider'] ?? $this->id() ),
					(string) ( $descriptor['label'] ?? $this->label() ),
					(string) $descriptor['url'],
					$kind,
					'' !== $rel ? $rel : 'noopener',
					'' !== $disclosure ? $disclosure : null,
					'' !== $attribution ? $attribution : null
				);
			} catch ( \InvalidArgumentException $exception ) {
				// A malformed descriptor must not break a card grid.
				continue;
			}
		}

		return $links;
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
		$value = trim( $value );

		if ( '' === $value ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A provider label and a literal, never echoed.
			throw new \InvalidArgumentException( 'Provide a ' . $this->label() . ' URL or identifier.' );
		}

		$enriched = $this->enrich( $place, $value );

		return $dry_run ? $place : $enriched;
	}

	/**
	 * Build the enriched copy for this provider.
	 *
	 * @param Place  $place Place.
	 * @param string $value Non-empty value.
	 * @return Place
	 *
	 * @throws \InvalidArgumentException When the value cannot be parsed.
	 */
	private function enrich( Place $place, $value ) {
		switch ( $this->id() ) {
			case 'tripadvisor':
				$location_id = (string) call_user_func( array( $this->provider_class, 'parse_location_id' ), $value );
				$url         = (string) call_user_func( array( $this->provider_class, 'clean_url' ), $value );

				if ( '' === $location_id && '' === $url ) {
					throw new \InvalidArgumentException( 'Provide a Tripadvisor URL or location id.' );
				}

				$enriched = $place->withProviderIds( '' !== $location_id ? $location_id : null );

				return '' !== $url ? $this->with_social( $enriched, 'tripadvisor', $url ) : $enriched;

			case 'booking':
				$parsed = call_user_func( array( $this->provider_class, 'parse' ), $value );

				if ( ! is_array( $parsed ) || ( empty( $parsed['url'] ) && empty( $parsed['hotel_id'] ) ) ) {
					throw new \InvalidArgumentException( 'Provide a Booking.com property URL.' );
				}

				$enriched = $place->withProviderIds( null, ! empty( $parsed['hotel_id'] ) ? (string) $parsed['hotel_id'] : null );

				return ! empty( $parsed['url'] ) ? $this->with_social( $enriched, 'booking', (string) $parsed['url'] ) : $enriched;

			case 'ubereats':
				$parsed = call_user_func( array( $this->provider_class, 'parse' ), $value );

				if ( ! is_array( $parsed ) || ( empty( $parsed['url'] ) && empty( $parsed['store_id'] ) ) ) {
					throw new \InvalidArgumentException( 'Provide an Uber Eats store URL or UUID.' );
				}

				$enriched = $place->withProviderIds( null, null, ! empty( $parsed['store_id'] ) ? (string) $parsed['store_id'] : null );

				return ! empty( $parsed['url'] ) ? $this->with_social( $enriched, 'ubereats', (string) $parsed['url'] ) : $enriched;

			default:
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A provider id from a fixed map, never echoed.
				throw new \InvalidArgumentException( 'Unknown place provider: ' . $this->id() . '.' );
		}
	}

	/**
	 * Return a copy with one social/profile URL replaced.
	 *
	 * @param Place  $place Place.
	 * @param string $key   Social key.
	 * @param string $url   URL.
	 * @return Place
	 */
	private function with_social( Place $place, $key, $url ) {
		$socials         = $place->socials->toArray();
		$socials[ $key ] = $url;

		return $place->withSocials( PlaceSocials::fromArray( $socials ) );
	}
}
