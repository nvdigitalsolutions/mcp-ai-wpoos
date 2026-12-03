<?php

/**
 * Tests for the default link aggregation.
 *
 * The invariant under test is the Tripadvisor rule: reviews and commercial links
 * are returned in separate lists, never merged. A regression that concatenates
 * them is a partner-terms breach, not a styling change.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Places;

use Nvoos\Core\Application\Places\PlaceLinkAggregator;
use Nvoos\Core\Domain\Contract\PlaceProviderInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceLink;
use Nvoos\Core\Domain\ValueObject\PlaceLinkKind;
use PHPUnit\Framework\TestCase;

final class PlaceLinkAggregatorTest extends TestCase
{
    public function test_links_are_grouped_by_kind(): void
    {
        $aggregator = new PlaceLinkAggregator(
            array(
                $this->provider(
                    'tripadvisor',
                    array(
                        new PlaceLink(
                            'tripadvisor',
                            'Read reviews on Tripadvisor',
                            'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html',
                            PlaceLinkKind::Reviews,
                        ),
                    )
                ),
                $this->provider(
                    'booking',
                    array(
                        new PlaceLink(
                            'booking',
                            'Check availability',
                            'https://www.booking.com/hotel/jm/test.html?aid=1',
                            PlaceLinkKind::Booking,
                            'sponsored nofollow noopener',
                            'We may earn a commission.',
                        ),
                    )
                ),
                $this->provider(
                    'ubereats',
                    array(
                        new PlaceLink(
                            'ubereats',
                            'Order on Uber Eats',
                            'https://www.ubereats.com/store/test/abc123def4567890',
                            PlaceLinkKind::Ordering,
                        ),
                    )
                ),
            )
        );

        $links = $aggregator->linksFor(new Place(null, 'Test'));

        $this->assertCount(1, $links->reviews);
        $this->assertCount(1, $links->booking);
        $this->assertCount(1, $links->ordering);
        $this->assertTrue($links->hasCommercial());
        $this->assertFalse($links->needsTripadvisorAttribution());
    }

    public function test_duplicate_urls_collapse(): void
    {
        $url     = 'https://www.booking.com/hotel/jm/test.html';
        $link    = new PlaceLink('booking', 'Check availability', $url, PlaceLinkKind::Booking);
        $another = new PlaceLink('booking', 'Check availability', $url, PlaceLinkKind::Booking);

        $aggregator = new PlaceLinkAggregator(
            array($this->provider('booking', array($link)), $this->provider('booking', array($another)))
        );

        $this->assertCount(1, $aggregator->linksFor(new Place(null, 'Test'))->booking);
    }

    public function test_no_providers_yields_an_empty_set(): void
    {
        $links = (new PlaceLinkAggregator(array()))->linksFor(new Place(null, 'Test'));

        $this->assertTrue($links->isEmpty());
        $this->assertSame(0, $links->count());
        $this->assertFalse($links->hasCommercial());
    }

    public function test_a_provider_without_an_identifier_contributes_nothing(): void
    {
        $aggregator = new PlaceLinkAggregator(array($this->provider('booking', array())));

        $this->assertTrue($aggregator->linksFor(new Place(null, 'Test'))->isEmpty());
    }

    public function test_an_attribution_link_is_detected(): void
    {
        $aggregator = new PlaceLinkAggregator(
            array(
                $this->provider(
                    'tripadvisor',
                    array(
                        new PlaceLink(
                            'tripadvisor',
                            'Read reviews on Tripadvisor',
                            'https://www.tripadvisor.com/x',
                            PlaceLinkKind::Reviews,
                            'noopener',
                            null,
                            'tripadvisor',
                        ),
                    )
                ),
            )
        );

        $this->assertTrue($aggregator->linksFor(new Place(null, 'Test'))->needsTripadvisorAttribution());
    }

    /**
     * @param list<PlaceLink> $links
     */
    private function provider(string $id, array $links): PlaceProviderInterface
    {
        return new class ($id, $links) implements PlaceProviderInterface {
            /**
             * @param list<PlaceLink> $links
             */
            public function __construct(
                private readonly string $providerId,
                private readonly array $links,
            ) {
            }

            public function id(): string
            {
                return $this->providerId;
            }

            public function label(): string
            {
                return ucfirst($this->providerId);
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function links(Place $place): array
            {
                return $this->links;
            }

            public function sync(Place $place, string $value, bool $dryRun = false): Place
            {
                return $place;
            }
        };
    }
}
