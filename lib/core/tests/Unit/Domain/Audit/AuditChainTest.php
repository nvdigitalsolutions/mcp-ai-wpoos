<?php

/**
 * Tests for audit chain construction and verification.
 *
 * The chain must detect a tampered entry at the tampered sequence, reject a
 * wrong secret, and reject a missing entry as a sequence gap.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Audit;

use Nvoos\Core\Domain\Service\Audit\AuditChainVerifier;
use Nvoos\Core\Domain\Service\Audit\AuditHasher;
use PHPUnit\Framework\TestCase;

final class AuditChainTest extends TestCase
{
    private const SECRET = 'test-hmac-secret';

    public function test_a_built_chain_verifies(): void
    {
        $chain = AuditHasher::chain(array($this->event(1), $this->event(2), $this->event(3)), self::SECRET);
        $result = AuditChainVerifier::verify($chain, self::SECRET);

        $this->assertTrue($result->valid);
        $this->assertSame(3, $result->total);
        $this->assertNull($chain[0]['prev_hash']);
        $this->assertSame($chain[0]['entry_hash'], $chain[1]['prev_hash']);
        $this->assertSame(2, $chain[1]['sequence']);
    }

    public function test_a_tampered_entry_fails_at_its_sequence(): void
    {
        $chain = AuditHasher::chain(array($this->event(1), $this->event(2), $this->event(3)), self::SECRET);
        $chain[1]['reason'] = 'tampered';

        $result = AuditChainVerifier::verify($chain, self::SECRET);

        $this->assertFalse($result->valid);
        $this->assertSame(2, $result->firstInvalidSequence);
    }

    public function test_a_wrong_secret_fails_at_the_first_entry(): void
    {
        $chain = AuditHasher::chain(array($this->event(1), $this->event(2)), self::SECRET);
        $result = AuditChainVerifier::verify($chain, 'wrong-secret');

        $this->assertFalse($result->valid);
        $this->assertSame(1, $result->firstInvalidSequence);
    }

    public function test_a_missing_entry_is_a_sequence_gap(): void
    {
        $chain = AuditHasher::chain(array($this->event(1), $this->event(2), $this->event(3)), self::SECRET);
        unset($chain[1]);
        $chain = \array_values($chain);

        $result = AuditChainVerifier::verify($chain, self::SECRET);

        $this->assertFalse($result->valid);
        $this->assertSame(3, $result->firstInvalidSequence);
    }

    public function test_an_empty_chain_is_valid(): void
    {
        $result = AuditChainVerifier::verify(array(), self::SECRET);

        $this->assertTrue($result->valid);
        $this->assertSame(0, $result->total);
    }

    /**
     * @return array<string, mixed>
     */
    private function event(int $index): array
    {
        return array(
            'schema'              => 'nvoos.audit.v1',
            'sequence'            => 0,
            'prev_hash'           => null,
            'entry_hash'          => null,
            'hmac_schema_version' => 1,
            'event_id'            => 'evt-' . $index,
            'occurred_at'         => '2026-12-03T12:04:11Z',
            'tenant_id'           => 'acme',
            'actor'               => array('type' => 'user', 'id' => 'wp:42'),
            'resource'            => array('type' => 'db', 'id' => 'orders'),
            'action'              => 'read',
            'decision'            => 'allow',
            'reason'              => 'allow-tenant-db-read',
            'risk'                => 'low',
            'trace_id'            => '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-0' . $index,
            'policy'              => array(
                'decision_id'    => 'dec_' . $index,
                'policy_version' => 1,
                'rule_id'        => 'allow-tenant-db-read',
            ),
            'payload_hash'        => 'sha256:payload-' . $index,
        );
    }
}
