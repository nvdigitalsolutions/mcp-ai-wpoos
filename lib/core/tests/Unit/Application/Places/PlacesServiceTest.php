<?php

/**
 * Tests for the Places application service.
 *
 * The cases that matter are the ones a host would get wrong: a page applied
 * before the filter, a landing emitted for a one-place facet, a provider sync
 * that writes during a dry run, and a duplicate provider id resolving to
 * whichever was registered last.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Places;

use Nvoos\Core\Application\Places\PlaceLinkAggregator;
use Nvoos\Core\Application\Places\PlacesLandingPolicy;
use Nvoos\Core\Application\Places\PlacesPaths;
use Nvoos\Core\Application\Places\PlacesService;
use Nvoos\Core\Domain\Contract\PlaceProviderInterface;
use Nvoos\Core\Domain\Contract\PlaceStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceCollection;
use Nvoos\Core\Domain\Entity\PlaceFacets;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\PlaceFacetBucket;
use Nvoos\Core\Domain\ValueObject\PlaceLandingKind;
use Nvoos\Core\Domain\ValueObject\PlaceLink;
use Nvoos\Core\Domain\ValueObject\PlaceLinkKind;
use PHPUnit\Framework\TestCase;

final class PlacesServiceTest extends TestCase
{
    public function test_get_and_get_by_slug_delegate_to_the_store(): void
    {
        $store   = $this->store(array(new Place(1, 'Rick\'s Cafe', slug: 'ricks-cafe')));
        $service = $this->service($store);

        $this->assertSame('Rick\'s Cafe', $service->get(1)->title);
        $this->assertNull($service->get(99));
        $this->assertSame('Rick\'s Cafe', $service->getBySlug('ricks-cafe')->title);
        $this->assertNull($service->getBySlug('missing'));
    }

    public function test_list_passes_the_query_and_returns_the_page(): void
    {
        $store = $this->store(
            array(
                new Place(1, 'A'),
                new Place(2, 'B'),
                new Place(3, 'C'),
            )
        );
        $service = $this->service($store);

        $page = $service->list(new PlaceQuery(page: 2, perPage: 2));

        $this->assertSame(3, $page->total);
        $this->assertCount(1, $page->items);
        $this->assertSame('C', $page->items[0]->title);
        $this->assertSame(2, $page->page);
    }

    public function test_facets_are_returned_as_the_store_computed_them(): void
    {
        $service = $this->service($this->store(array(), $this->facets()));

        $facets = $service->facets(new PlaceQuery());

        $this->assertCount(2, $facets->categories);
        $this->assertSame(8, PlaceFacets::bucket($facets->locations, 'negril')->count);
    }

    public function test_landings_apply_the_floor(): void
    {
        $service = $this->service($this->store(array(), $this->facets()));

        $index = $service->landingIndex(new PlaceQuery());

        $this->assertSame(
            array('category:restaurant', 'location:negril'),
            array_keys($index)
        );
        $this->assertSame('/what-to-do/restaurant/', $index['category:restaurant']->path);
        $this->assertSame('/where-to-go/negril/', $index['location:negril']->path);
        $this->assertCount(2, $service->landings());
    }

    public function test_landings_hide_locations_when_the_site_has_none(): void
    {
        $service = $this->service(
            $this->store(array(), $this->facets()),
            array(),
            new PlacesPaths(hideLocations: true)
        );

        $index = $service->landingIndex();

        $this->assertSame(array('category:restaurant'), array_keys($index));
    }

    public function test_landings_use_the_configured_prefixes(): void
    {
        $service = $this->service(
            $this->store(array(), $this->facets()),
            array(),
            new PlacesPaths('/places', '/eat', '/island')
        );

        $index = $service->landingIndex();

        $this->assertSame('/eat/restaurant/', $index['category:restaurant']->path);
        $this->assertSame('/island/negril/', $index['location:negril']->path);
    }

    public function test_a_small_directory_can_lower_the_floor(): void
    {
        $service = $this->service(
            $this->store(array(), $this->facets()),
            array(),
            new PlacesPaths(),
            new PlacesLandingPolicy(2)
        );

        $index = $service->landingIndex();

        $this->assertCount(4, $index);
        $this->assertArrayHasKey('category:spa', $index);
        $this->assertArrayHasKey('location:falmouth', $index);
    }

    public function test_provider_links_are_grouped_by_kind(): void
    {
        $provider = $this->provider(
            'tripadvisor',
            array(
                new PlaceLink(
                    'tripadvisor',
                    'Read reviews on Tripadvisor',
                    'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html',
                    PlaceLinkKind::Reviews,
                ),
            )
        );

        $service = $this->service($this->store(array(new Place(1, 'Test'))), array($provider));

        $links = $service->providerLinks(new Place(1, 'Test'));

        $this->assertCount(1, $links->reviews);
        $this->assertCount(0, $links->booking);
    }

    public function test_a_dry_run_sync_does_not_persist(): void
    {
        $store    = $this->store(array(new Place(1, 'Test')));
        $provider = $this->provider('booking');
        $service  = $this->service($store, array($provider));

        $place = $service->syncProvider(new Place(1, 'Test'), 'booking', 'ricks-cafe', true);

        $this->assertSame(array(), $store->saved);
        $this->assertNull($place->bookingHotelId);
    }

    public function test_a_preview_sync_returns_the_identifiers_without_persisting(): void
    {
        $store    = $this->store(array(new Place(1, 'Test')));
        $provider = $this->provider('booking');
        $service  = $this->service($store, array($provider));

        $place = $service->previewProviderSync(new Place(1, 'Test'), 'booking', 'ricks-cafe');

        $this->assertSame(array(), $store->saved);
        $this->assertSame('ricks-cafe', $place->bookingHotelId);
    }

    public function test_a_preview_sync_refuses_an_unknown_provider(): void
    {
        $service = $this->service($this->store(array()));

        $this->expectException(\InvalidArgumentException::class);

        $service->previewProviderSync(new Place(1, 'Test'), 'expedia', 'anything');
    }

    public function test_a_real_sync_persists_the_identifiers(): void
    {
        $store    = $this->store(array(new Place(1, 'Test')));
        $provider = $this->provider('booking');
        $service  = $this->service($store, array($provider));

        $place = $service->syncProvider(new Place(1, 'Test'), 'booking', 'ricks-cafe');

        $this->assertCount(1, $store->saved);
        $this->assertSame('ricks-cafe', $place->bookingHotelId);
        $this->assertSame('Test', $place->title);
    }

    public function test_an_unknown_provider_is_refused(): void
    {
        $service = $this->service($this->store(array()));

        $this->expectException(\InvalidArgumentException::class);

        $service->syncProvider(new Place(1, 'Test'), 'expedia', 'anything');
    }

    public function test_a_duplicate_provider_id_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->service(
            $this->store(array()),
            array($this->provider('booking'), $this->provider('booking'))
        );
    }

    public function test_provider_status_reports_label_and_configuration(): void
    {
        $service = $this->service(
            $this->store(array()),
            array($this->provider('booking', array(), false), $this->provider('ubereats'))
        );

        $status = $service->providers();

        $this->assertSame('Booking', $status['booking']['label']);
        $this->assertFalse($status['booking']['configured']);
        $this->assertTrue($status['ubereats']['configured']);
    }

    public function test_save_and_delete_delegate(): void
    {
        $store   = $this->store(array(new Place(1, 'Test')));
        $service = $this->service($store);

        $this->assertSame('Test', $service->save(new Place(1, 'Test'))->title);
        $this->assertTrue($service->delete(1));
        $this->assertFalse($service->delete(99));
    }

    public function test_paths_are_exposed(): void
    {
        $paths   = new PlacesPaths('/directory', '/do', '/go');
        $service = $this->service($this->store(array()), array(), $paths);

        $this->assertSame('/directory/one/', $service->paths()->placePath('one'));
    }

    /**
     * @param list<PlaceProviderInterface> $providers
     */
    private function service(
        PlaceStoreInterface $store,
        array $providers = array(),
        ?PlacesPaths $paths = null,
        ?PlacesLandingPolicy $policy = null,
    ): PlacesService {
        return new PlacesService(
            $store,
            new PlaceLinkAggregator($providers),
            $providers,
            $paths ?? new PlacesPaths(),
            $policy ?? new PlacesLandingPolicy(),
        );
    }

    /**
     * @param list<Place> $places
     */
    private function store(array $places, ?PlaceFacets $facets = null): PlaceStoreInterface
    {
        return new class ($places, $facets) implements PlaceStoreInterface {
            /**
             * @var list<Place>
             */
            public array $saved = array();

            /**
             * @param list<Place> $places
             */
            public function __construct(
                private readonly array $places,
                private readonly ?PlaceFacets $facets,
            ) {
            }

            public function find(int $id): ?Place
            {
                foreach ($this->places as $place) {
                    if ($place->id === $id) {
                        return $place;
                    }
                }

                return null;
            }

            public function findBySlug(string $slug): ?Place
            {
                foreach ($this->places as $place) {
                    if ($place->slug === $slug) {
                        return $place;
                    }
                }

                return null;
            }

            public function query(PlaceQuery $query): PlaceCollection
            {
                return new PlaceCollection(
                    array_slice($this->places, $query->offset(), $query->perPage),
                    count($this->places),
                    $query->page,
                    $query->perPage,
                );
            }

            public function facets(PlaceQuery $query): PlaceFacets
            {
                return $this->facets ?? new PlaceFacets();
            }

            public function save(Place $place): Place
            {
                $this->saved[] = $place;

                return $place;
            }

            public function delete(int $id): bool
            {
                return null !== $this->find($id);
            }
        };
    }

    /**
     * @param list<PlaceLink> $links
     */
    private function provider(string $id, array $links = array(), bool $configured = true): PlaceProviderInterface
    {
        return new class ($id, $links, $configured) implements PlaceProviderInterface {
            /**
             * @param list<PlaceLink> $links
             */
            public function __construct(
                private readonly string $providerId,
                private readonly array $links,
                private readonly bool $configured,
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
                return $this->configured;
            }

            public function links(Place $place): array
            {
                return $this->links;
            }

            public function sync(Place $place, string $value, bool $dryRun = false): Place
            {
                if ($dryRun) {
                    return $place;
                }

                return match ($this->providerId) {
                    'booking'  => $place->withProviderIds(null, $value),
                    'ubereats' => $place->withProviderIds(null, null, $value),
                    default    => $place->withProviderIds($value),
                };
            }
        };
    }

    private function facets(): PlaceFacets
    {
        return new PlaceFacets(
            categories: array(
                new PlaceFacetBucket('restaurant', 'Restaurant', 12),
                new PlaceFacetBucket('spa', 'Spa', 3),
            ),
            locations: array(
                new PlaceFacetBucket('negril', 'Negril', 8),
                new PlaceFacetBucket('falmouth', 'Falmouth', 2),
            ),
        );
    }
}
