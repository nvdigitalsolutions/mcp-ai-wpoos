<?php

/**
 * The audit envelope written for every policy decision and tool call.
 *
 * The event is immutable. Hashes may be attached later (`withEntryHash`) as the
 * chain is built; the signed payload is `toArray()` without `entry_hash`, so a
 * verifier can recompute it from the stored event.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject\Audit;

final readonly class AuditEvent
{
    public const SCHEMA = 'nvoos.audit.v1';

    public const DECISION_ALLOW            = 'allow';
    public const DECISION_DENY             = 'deny';
    public const DECISION_REQUIRE_APPROVAL = 'require_approval';

    /** @var list<string> */
    public const RISKS = array('low', 'medium', 'high', 'critical');

    /** @var list<string> */
    private const DECISIONS = array(
        self::DECISION_ALLOW,
        self::DECISION_DENY,
        self::DECISION_REQUIRE_APPROVAL,
    );

    /**
     * @param array<string, mixed>      $actor   Actor shape: type and id.
     * @param array<string, mixed>|null $agent   Agent shape, when the call is agent-originated.
     * @param array<string, mixed>      $resource Resource shape: type and id at minimum.
     * @param array<string, mixed>      $policy  Policy shape: decision id, version, rule id.
     *
     * @throws \InvalidArgumentException When an invariant is broken.
     */
    public function __construct(
        public int $sequence,
        public ?string $prevHash,
        public ?string $entryHash,
        public int $hmacSchemaVersion,
        public string $eventId,
        public string $occurredAt,
        public string $tenantId,
        public array $actor,
        public ?array $agent,
        public array $resource,
        public string $action,
        public string $decision,
        public string $reason,
        public string $risk,
        public string $traceId,
        public array $policy,
        public string $payloadHash,
    ) {
        if ($sequence < 1) {
            throw new \InvalidArgumentException('An audit sequence starts at 1.');
        }

        if ($hmacSchemaVersion < 1) {
            throw new \InvalidArgumentException('The HMAC schema version must be at least 1.');
        }

        $requiredStrings = array(
            'event_id'     => $eventId,
            'occurred_at'  => $occurredAt,
            'tenant_id'    => $tenantId,
            'action'       => $action,
            'reason'       => $reason,
            'trace_id'     => $traceId,
            'payload_hash' => $payloadHash,
        );

        foreach ($requiredStrings as $field => $value) {
            if ('' === \trim($value)) {
                throw new \InvalidArgumentException(\sprintf('Audit field "%s" cannot be empty.', $field));
            }
        }

        if (! \in_array($decision, self::DECISIONS, true)) {
            throw new \InvalidArgumentException(\sprintf('Unknown audit decision "%s".', $decision));
        }

        if (! \in_array($risk, self::RISKS, true)) {
            throw new \InvalidArgumentException(\sprintf('Unknown audit risk "%s".', $risk));
        }

        if (! \is_string($actor['type'] ?? null) || ! \is_string($actor['id'] ?? null)) {
            throw new \InvalidArgumentException('An audit actor needs string type and id fields.');
        }

        if (! \is_string($resource['type'] ?? null)) {
            throw new \InvalidArgumentException('An audit resource needs a string type field.');
        }
    }

    /**
     * Build from a decoded event.
     *
     * @param array<mixed> $data Raw event.
     *
     * @throws \Nvoos\Core\Domain\Error\ValidationException When the shape is invalid.
     */
    public static function fromArray(array $data): self
    {
        $errors = array();

        if (self::SCHEMA !== ($data['schema'] ?? null)) {
            $errors['schema'][] = 'Schema must be ' . self::SCHEMA . '.';
        }

        $sequence = $data['sequence'] ?? null;
        if (! \is_int($sequence) || $sequence < 1) {
            $errors['sequence'][] = 'Sequence must be an integer of at least 1.';
        }

        $prevHash = $data['prev_hash'] ?? null;
        if (null !== $prevHash && ! \is_string($prevHash)) {
            $errors['prev_hash'][] = 'Previous hash must be a string or null.';
        }

        $entryHash = $data['entry_hash'] ?? null;
        if (null !== $entryHash && ! \is_string($entryHash)) {
            $errors['entry_hash'][] = 'Entry hash must be a string or null.';
        }

        $schemaVersion = $data['hmac_schema_version'] ?? 1;
        if (! \is_int($schemaVersion) || $schemaVersion < 1) {
            $errors['hmac_schema_version'][] = 'HMAC schema version must be an integer of at least 1.';
        }

        $requiredFields = array(
            'event_id',
            'occurred_at',
            'tenant_id',
            'action',
            'decision',
            'reason',
            'risk',
            'trace_id',
            'payload_hash',
        );

        foreach ($requiredFields as $field) {
            if (! \is_string($data[$field] ?? null) || '' === \trim((string) ($data[$field] ?? ''))) {
                $errors[$field][] = 'Field must be a non-empty string.';
            }
        }

        $decision = $data['decision'] ?? null;
        if (\is_string($decision) && ! \in_array($decision, self::DECISIONS, true)) {
            $errors['decision'][] = 'Decision must be allow, deny, or require_approval.';
        }

        $risk = $data['risk'] ?? null;
        if (\is_string($risk) && ! \in_array($risk, self::RISKS, true)) {
            $errors['risk'][] = 'Risk must be low, medium, high, or critical.';
        }

        $actor = $data['actor'] ?? null;
        if (! \is_array($actor) || ! \is_string($actor['type'] ?? null) || ! \is_string($actor['id'] ?? null)) {
            $errors['actor'][] = 'Actor must be an object with string type and id.';
        }

        $agent = $data['agent'] ?? null;
        if (null !== $agent && ! \is_array($agent)) {
            $errors['agent'][] = 'Agent must be an object or null.';
        }

        $resource = $data['resource'] ?? null;
        if (! \is_array($resource) || ! \is_string($resource['type'] ?? null)) {
            $errors['resource'][] = 'Resource must be an object with a string type.';
        }

        $policy = $data['policy'] ?? null;
        if (! \is_array($policy)) {
            $errors['policy'][] = 'Policy must be an object.';
        }

        if (array() !== $errors) {
            throw new \Nvoos\Core\Domain\Error\ValidationException('Audit event failed validation.', $errors);
        }

        if (
            ! \is_int($sequence)
            || ! \is_string($data['event_id'])
            || ! \is_string($data['occurred_at'])
            || ! \is_string($data['tenant_id'])
            || ! \is_array($actor)
            || ! \is_array($resource)
            || ! \is_string($data['action'])
            || ! \is_string($decision)
            || ! \is_string($data['reason'])
            || ! \is_string($risk)
            || ! \is_string($data['trace_id'])
            || ! \is_array($policy)
            || ! \is_string($data['payload_hash'])
        ) {
            throw new \Nvoos\Core\Domain\Error\ValidationException(
                'Audit event failed validation.',
                array('$' => array('Event could not be parsed after validation.'))
            );
        }

        return new self(
            $sequence,
            \is_string($prevHash) ? $prevHash : null,
            \is_string($entryHash) ? $entryHash : null,
            \is_int($schemaVersion) ? $schemaVersion : 1,
            $data['event_id'],
            $data['occurred_at'],
            $data['tenant_id'],
            $actor,
            \is_array($agent) ? $agent : null,
            $resource,
            $data['action'],
            $decision,
            $data['reason'],
            $risk,
            $data['trace_id'],
            $policy,
            $data['payload_hash']
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $event = array(
            'schema'              => self::SCHEMA,
            'sequence'            => $this->sequence,
            'prev_hash'           => $this->prevHash,
            'entry_hash'          => $this->entryHash,
            'hmac_schema_version' => $this->hmacSchemaVersion,
            'event_id'            => $this->eventId,
            'occurred_at'         => $this->occurredAt,
            'tenant_id'           => $this->tenantId,
            'actor'               => $this->actor,
            'resource'            => $this->resource,
            'action'              => $this->action,
            'decision'            => $this->decision,
            'reason'              => $this->reason,
            'risk'                => $this->risk,
            'trace_id'            => $this->traceId,
            'policy'              => $this->policy,
            'payload_hash'        => $this->payloadHash,
        );

        if (null !== $this->agent) {
            $event['agent'] = $this->agent;
        }

        return $event;
    }

    /**
     * @return array<string, mixed>
     */
    public function withoutEntryHash(): array
    {
        $event = $this->toArray();
        unset($event['entry_hash']);

        return $event;
    }

    public function withEntryHash(string $entryHash): self
    {
        return new self(
            $this->sequence,
            $this->prevHash,
            $entryHash,
            $this->hmacSchemaVersion,
            $this->eventId,
            $this->occurredAt,
            $this->tenantId,
            $this->actor,
            $this->agent,
            $this->resource,
            $this->action,
            $this->decision,
            $this->reason,
            $this->risk,
            $this->traceId,
            $this->policy,
            $this->payloadHash
        );
    }
}
