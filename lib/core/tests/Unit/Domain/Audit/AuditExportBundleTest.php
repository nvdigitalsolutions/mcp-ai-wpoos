<?php

/**
 * Tests for the verifiable audit export bundle.
 *
 * The export is the artifact a pilot hands to an auditor, so these pin the
 * properties that make it evidence: it refuses to ship an invalid chain, it
 * binds the manifest to the events, and it survives a JSON round trip.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Audit;

use Nvoos\Core\Domain\Service\Audit\AuditChainService;
use Nvoos\Core\Domain\Service\Audit\AuditExportBundle;
use Nvoos\Core\Infrastructure\Audit\InMemoryAuditChainStore;
use PHPUnit\Framework\TestCase;

final class AuditExportBundleTest extends TestCase
{
    public function test_export_produces_a_verifiable_bundle(): void
    {
        $store   = new InMemoryAuditChainStore();
        $chain   = new AuditChainService($store);
        $chain->record(array('event_id' => 'evt-1', 'decision' => 'allow'), 'secret');
        $chain->record(array('event_id' => 'evt-2', 'decision' => 'deny'), 'secret');

        $bundle = (new AuditExportBundle())->export($store, 'secret', '2026-12-03T00:00:00Z');
        $result = (new AuditExportBundle())->verify($bundle, 'secret');

        $this->assertTrue($result->valid);
        $this->assertSame(2, $result->total);
        $this->assertSame(2, $bundle['manifest']['event_count']);
    }

    public function test_verify_rejects_a_tampered_event(): void
    {
        $store   = new TamperableAuditChainStore();
        $chain   = new AuditChainService($store);
        $chain->record(array('event_id' => 'evt-1', 'decision' => 'deny'), 'secret');
        $chain->record(array('event_id' => 'evt-2', 'decision' => 'deny'), 'secret');
        $chain->record(array('event_id' => 'evt-3', 'decision' => 'deny'), 'secret');

        $exporter = new AuditExportBundle();
        $bundle   = $exporter->export($store, 'secret', '2026-12-03T00:00:00Z');

        $store->events[1]['decision'] = 'allow';
        $bundle['events'][1]['decision'] = 'allow';

        $result = $exporter->verify($bundle, 'secret');

        $this->assertFalse($result->valid);
        $this->assertSame(2, $result->firstInvalidSequence);
    }

    public function test_verify_rejects_a_tampered_manifest(): void
    {
        $store = new InMemoryAuditChainStore();
        $chain = new AuditChainService($store);
        $chain->record(array('event_id' => 'evt-1'), 'secret');

        $exporter = new AuditExportBundle();
        $bundle   = $exporter->export($store, 'secret', '2026-12-03T00:00:00Z');

        $bundle['manifest']['event_count'] = 99;

        $result = $exporter->verify($bundle, 'secret');

        $this->assertFalse($result->valid);
        $this->assertSame(1, $result->firstInvalidSequence);
        $this->assertStringContainsString('Manifest hash', (string) $result->reason);
    }

    public function test_verify_rejects_the_wrong_secret(): void
    {
        $store = new InMemoryAuditChainStore();
        $chain = new AuditChainService($store);
        $chain->record(array('event_id' => 'evt-1'), 'secret');

        $bundle = (new AuditExportBundle())->export($store, 'secret', '2026-12-03T00:00:00Z');
        $result = (new AuditExportBundle())->verify($bundle, 'different-secret');

        $this->assertFalse($result->valid);
    }

    public function test_export_refuses_an_invalid_chain(): void
    {
        $store = new TamperableAuditChainStore();
        $chain = new AuditChainService($store);
        $chain->record(array('event_id' => 'evt-1', 'decision' => 'deny'), 'secret');
        $chain->record(array('event_id' => 'evt-2', 'decision' => 'deny'), 'secret');

        $store->events[0]['decision'] = 'allow';

        $this->expectException(\RuntimeException::class);

        (new AuditExportBundle())->export($store, 'secret', '2026-12-03T00:00:00Z');
    }

    public function test_the_manifest_records_the_head_hash(): void
    {
        $store = new InMemoryAuditChainStore();
        $chain = new AuditChainService($store);
        $chain->record(array('event_id' => 'evt-1'), 'secret');
        $chain->record(array('event_id' => 'evt-2'), 'secret');

        $bundle = (new AuditExportBundle())->export($store, 'secret', '2026-12-03T00:00:00Z');
        $events = $store->all();

        $this->assertSame($events[1]['entry_hash'], $bundle['manifest']['head_hash']);
    }

    public function test_a_bundle_survives_a_json_round_trip(): void
    {
        $store = new InMemoryAuditChainStore();
        $chain = new AuditChainService($store);
        $chain->record(array('event_id' => 'evt-1'), 'secret');

        $exporter = new AuditExportBundle();
        $bundle   = $exporter->export($store, 'secret', '2026-12-03T00:00:00Z');
        $decoded  = \json_decode((string) \json_encode($bundle), true);

        $this->assertIsArray($decoded);
        $this->assertTrue($exporter->verify($decoded, 'secret')->valid);
    }

    public function test_an_empty_chain_exports_and_verifies(): void
    {
        $exporter = new AuditExportBundle();
        $bundle   = $exporter->export(new InMemoryAuditChainStore(), 'secret', '2026-12-03T00:00:00Z');

        $this->assertSame(0, $bundle['manifest']['event_count']);
        $this->assertNull($bundle['manifest']['head_hash']);
        $this->assertTrue($exporter->verify($bundle, 'secret')->valid);
    }
}
