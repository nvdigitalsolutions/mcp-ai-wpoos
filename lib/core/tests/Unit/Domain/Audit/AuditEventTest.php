<?php

/**
 * Tests for the audit event envelope.
 *
 * The envelope is the signed payload, so the round-trip and the excluded
 * `entry_hash` are part of the contract, not an implementation detail.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Audit;

use Nvoos\Core\Domain\Error\ValidationException;
use Nvoos\Core\Domain\ValueObject\Audit\AuditEvent;
use PHPUnit\Framework\TestCase;

final class AuditEventTest extends TestCase
{
    public function test_a_valid_event_loads_and_round_trips(): void
    {
        $event = AuditEvent::fromArray($this->event());

        $this->assertSame(7, $event->sequence);
        $this->assertSame('acme', $event->tenantId);
        $this->assertSame(AuditEvent::DECISION_ALLOW, $event->decision);
        $this->assertSame('evt-7', $event->toArray()['event_id']);
    }

    public function test_without_entry_hash_removes_only_the_hash(): void
    {
        $event = AuditEvent::fromArray($this->event());
        $payload = $event->withoutEntryHash();

        $this->assertArrayNotHasKey('entry_hash', $payload);
        $this->assertSame('sha256:prev', $payload['prev_hash']);
        $this->assertSame('evt-7', $payload['event_id']);
    }

    public function test_with_entry_hash_returns_a_new_event(): void
    {
        $event = AuditEvent::fromArray($this->event());
        $signed = $event->withEntryHash('hmac-sha256:abc');

        $this->assertSame('hmac-sha256:entry', $event->entryHash);
        $this->assertSame('hmac-sha256:abc', $signed->entryHash);
        $this->assertNotSame($event, $signed);
    }

    public function test_a_missing_field_is_rejected(): void
    {
        $data = $this->event();
        unset($data['tenant_id']);

        try {
            AuditEvent::fromArray($data);
            $this->fail('A missing tenant id must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('tenant_id', $exception->errors);
        }
    }

    public function test_an_unknown_decision_is_rejected(): void
    {
        $data = $this->event();
        $data['decision'] = 'maybe';

        try {
            AuditEvent::fromArray($data);
            $this->fail('An unknown decision must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('decision', $exception->errors);
        }
    }

    public function test_an_unknown_risk_is_rejected(): void
    {
        $data = $this->event();
        $data['risk'] = 'severe';

        try {
            AuditEvent::fromArray($data);
            $this->fail('An unknown risk must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('risk', $exception->errors);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function event(): array
    {
        return array(
            'schema'              => AuditEvent::SCHEMA,
            'sequence'            => 7,
            'prev_hash'           => 'sha256:prev',
            'entry_hash'          => 'hmac-sha256:entry',
            'hmac_schema_version' => 1,
            'event_id'            => 'evt-7',
            'occurred_at'         => '2026-12-03T12:04:11Z',
            'tenant_id'           => 'acme',
            'actor'               => array('type' => 'user', 'id' => 'wp:42'),
            'agent'               => array('id' => 'assistant:7'),
            'resource'            => array('type' => 'db', 'id' => 'orders'),
            'action'              => 'read',
            'decision'            => AuditEvent::DECISION_ALLOW,
            'reason'              => 'allow-tenant-db-read',
            'risk'                => 'low',
            'trace_id'            => '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01',
            'policy'              => array(
                'decision_id'    => 'dec_1',
                'policy_version' => 1,
                'rule_id'        => 'allow-tenant-db-read',
            ),
            'payload_hash'        => 'sha256:payload',
        );
    }
}
