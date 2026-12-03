<?php

/**
 * Tests for the incremental audit chain service.
 *
 * The service is the piece a live call actually uses, so these pin the chain
 * invariants end to end: contiguous sequences, previous-hash linkage, a
 * verifier that fails at the tampered entry, a corrupt tail that is refused
 * rather than guessed at, and an envelope round-trip.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Audit;

use Nvoos\Core\Domain\Service\Audit\AuditChainService;
use Nvoos\Core\Domain\ValueObject\Audit\AuditEvent;
use Nvoos\Core\Infrastructure\Audit\InMemoryAuditChainStore;
use PHPUnit\Framework\TestCase;

final class AuditChainServiceTest extends TestCase
{
    public function test_record_assigns_contiguous_sequences_and_links_hashes(): void
    {
        $store   = new InMemoryAuditChainStore();
        $service = new AuditChainService($store);

        $first  = $service->record(array('event_id' => 'evt-1', 'decision' => 'allow'), 'secret');
        $second = $service->record(array('event_id' => 'evt-2', 'decision' => 'deny'), 'secret');

        $this->assertSame(1, $first['sequence']);
        $this->assertNull($first['prev_hash']);
        $this->assertIsString($first['entry_hash']);

        $this->assertSame(2, $second['sequence']);
        $this->assertSame($first['entry_hash'], $second['prev_hash']);
        $this->assertCount(2, $store->all());
    }

    public function test_verify_accepts_an_intact_chain(): void
    {
        $store   = new InMemoryAuditChainStore();
        $service = new AuditChainService($store);

        $service->record(array('event_id' => 'evt-1'), 'secret');
        $service->record(array('event_id' => 'evt-2'), 'secret');
        $service->record(array('event_id' => 'evt-3'), 'secret');

        $result = $service->verify('secret');

        $this->assertTrue($result->valid);
        $this->assertSame(3, $result->total);
    }

    public function test_verify_rejects_a_tampered_entry(): void
    {
        $store   = new TamperableAuditChainStore();
        $service = new AuditChainService($store);

        $service->record(array('event_id' => 'evt-1', 'decision' => 'deny'), 'secret');
        $service->record(array('event_id' => 'evt-2', 'decision' => 'deny'), 'secret');
        $service->record(array('event_id' => 'evt-3', 'decision' => 'deny'), 'secret');

        $store->events[1]['decision'] = 'allow';

        $result = $service->verify('secret');

        $this->assertFalse($result->valid);
        $this->assertSame(2, $result->firstInvalidSequence);
    }

    public function test_verify_rejects_the_wrong_secret(): void
    {
        $store   = new InMemoryAuditChainStore();
        $service = new AuditChainService($store);

        $service->record(array('event_id' => 'evt-1'), 'secret');

        $result = $service->verify('different-secret');

        $this->assertFalse($result->valid);
        $this->assertSame(1, $result->firstInvalidSequence);
    }

    public function test_an_empty_chain_verifies_as_valid(): void
    {
        $service = new AuditChainService(new InMemoryAuditChainStore());

        $result = $service->verify('secret');

        $this->assertTrue($result->valid);
        $this->assertSame(0, $result->total);
    }

    public function test_record_rejects_an_empty_secret(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new AuditChainService(new InMemoryAuditChainStore()))->record(array('event_id' => 'evt-1'), '');
    }

    public function test_a_corrupt_tail_is_refused(): void
    {
        $store         = new TamperableAuditChainStore();
        $store->events = array(array('sequence' => 3));

        $this->expectException(\RuntimeException::class);

        (new AuditChainService($store))->record(array('event_id' => 'evt-1'), 'secret');
    }

    public function test_record_overwrites_caller_supplied_chain_fields(): void
    {
        $service = new AuditChainService(new InMemoryAuditChainStore());

        $signed = $service->record(
            array(
                'event_id'   => 'evt-1',
                'sequence'   => 99,
                'prev_hash'  => 'bogus',
                'entry_hash' => 'bogus',
            ),
            'secret'
        );

        $this->assertSame(1, $signed['sequence']);
        $this->assertNull($signed['prev_hash']);
        $this->assertNotSame('bogus', $signed['entry_hash']);
    }

    public function test_record_event_signs_an_envelope(): void
    {
        $store   = new InMemoryAuditChainStore();
        $service = new AuditChainService($store);

        $first  = $service->recordEvent(self::event('evt-1'), 'secret');
        $second = $service->recordEvent(self::event('evt-2'), 'secret');

        $this->assertSame(1, $first->sequence);
        $this->assertNull($first->prevHash);
        $this->assertNotNull($first->entryHash);

        $this->assertSame(2, $second->sequence);
        $this->assertSame($first->entryHash, $second->prevHash);

        $this->assertTrue($service->verify('secret')->valid);
    }

    private static function event(string $eventId): AuditEvent
    {
        return new AuditEvent(
            1,
            null,
            null,
            1,
            $eventId,
            '2026-12-01T00:00:00Z',
            'acme',
            array('type' => 'user', 'id' => 'u-1'),
            null,
            array('type' => 'tool', 'id' => 'demo.read'),
            'tool.execute',
            AuditEvent::DECISION_ALLOW,
            'Allowed by test rule.',
            'low',
            'trace-' . $eventId,
            array('decision_id' => 'dec_1', 'version' => 1, 'rule_id' => 'allow_demo'),
            'sha256:payload'
        );
    }
}
