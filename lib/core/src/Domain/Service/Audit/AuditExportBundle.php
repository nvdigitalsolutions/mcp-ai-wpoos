<?php

/**
 * Verifiable audit export bundle.
 *
 * Decision D8 requires the export to carry a `chain_proof.json`. This service
 * produces one bundle that contains the signed manifest, the chained events, and
 * a head hash, and it refuses to export a chain that is already invalid — an
 * export that silently ships a broken chain is worse than a failed export.
 *
 * The manifest is HMAC'd with the same secret as the chain. That binds the
 * export's counts and head hash to the chain: editing an event fails the chain
 * check, and editing the manifest fails the manifest check.
 *
 * Retention is deliberately not applied here. Retention policy is a host
 * concern (PD-6); this service exports what the store holds, verifies it, and
 * leaves trimming to the caller.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Service\Audit;

use Nvoos\Core\Domain\Contract\AuditChainStoreInterface;
use Nvoos\Core\Domain\ValueObject\Audit\AuditVerificationResult;
use Nvoos\Core\Support\CanonicalJson;

final class AuditExportBundle
{
    public const SCHEMA = 'nvoos.audit.export.v1';

    /**
     * Export a verified chain.
     *
     * @param array<string, mixed> $metadata Export metadata; canonical v1 scalars only.
     *
     * @return array{schema: string, manifest: array<string, mixed>, events: list<array<string, mixed>>}
     *
     * @throws \InvalidArgumentException When the secret or timestamp is empty.
     * @throws \RuntimeException         When the stored chain does not verify.
     */
    public function export(
        AuditChainStoreInterface $store,
        string $secret,
        string $exportedAt,
        array $metadata = array()
    ): array {
        if ('' === $secret) {
            throw new \InvalidArgumentException('An audit HMAC secret cannot be empty.');
        }

        if ('' === \trim($exportedAt)) {
            throw new \InvalidArgumentException('An export needs a timestamp.');
        }

        $events = $store->tail(\PHP_INT_MAX);
        $result = AuditChainVerifier::verify($events, $secret);

        if (! $result->valid) {
            throw new \RuntimeException(
                \sprintf(
                    'Refusing to export an invalid audit chain (sequence %d: %s).',
                    (int) $result->firstInvalidSequence,
                    (string) $result->reason
                )
            );
        }

        $headHash = $this->headHash($events);

        $manifest = array(
            'schema'      => self::SCHEMA,
            'exported_at' => $exportedAt,
            'event_count' => \count($events),
            'head_hash'   => $headHash,
            'metadata'    => $metadata,
        );

        $manifest['manifest_hash'] = $this->manifestHash($manifest, $secret);

        return array(
            'schema'   => self::SCHEMA,
            'manifest' => $manifest,
            'events'   => $events,
        );
    }

    /**
     * Verify an exported bundle.
     *
     * Checks, in order: schema, manifest HMAC, chain integrity, event count, and
     * head hash. The first failure is reported with the sequence the verifier
     * stopped at (1 for a manifest failure).
     *
     * @param array<mixed> $bundle Decoded bundle.
     *
     * @throws \InvalidArgumentException When the secret is empty.
     */
    public function verify(array $bundle, string $secret): AuditVerificationResult
    {
        if ('' === $secret) {
            throw new \InvalidArgumentException('An audit HMAC secret cannot be empty.');
        }

        if (self::SCHEMA !== ($bundle['schema'] ?? null)) {
            return AuditVerificationResult::invalid(0, 1, 'Unsupported export schema.');
        }

        $manifest = $bundle['manifest'] ?? null;
        $events   = $bundle['events'] ?? null;

        if (! \is_array($manifest) || ! \is_array($events) || ! \array_is_list($events)) {
            return AuditVerificationResult::invalid(0, 1, 'Export manifest or events are missing.');
        }

        $manifestHash = $manifest['manifest_hash'] ?? null;

        if (! \is_string($manifestHash)) {
            return AuditVerificationResult::invalid(\count($events), 1, 'Manifest hash is missing.');
        }

        if (! \hash_equals($this->manifestHash($manifest, $secret), $manifestHash)) {
            return AuditVerificationResult::invalid(\count($events), 1, 'Manifest hash does not match.');
        }

        $result = AuditChainVerifier::verify($events, $secret);

        if (! $result->valid) {
            return $result;
        }

        if (($manifest['event_count'] ?? null) !== \count($events)) {
            return AuditVerificationResult::invalid(
                \count($events),
                1,
                'Manifest event count does not match the exported events.'
            );
        }

        $headHash = $this->headHash($events);
        $declared = $manifest['head_hash'] ?? null;

        if ((null === $headHash && null !== $declared) || (\is_string($headHash) && $declared !== $headHash)) {
            return AuditVerificationResult::invalid(
                \count($events),
                1,
                'Manifest head hash does not match the exported events.'
            );
        }

        return $result;
    }

    /**
     * Head hash of a chained event list.
     *
     * @param list<array<string, mixed>> $events Chained events.
     */
    private function headHash(array $events): ?string
    {
        if (array() === $events) {
            return null;
        }

        $head = $events[ \count($events) - 1 ]['entry_hash'] ?? null;

        return \is_string($head) && '' !== $head ? $head : null;
    }

    /**
     * HMAC over the manifest without its own hash.
     *
     * @param array<string, mixed> $manifest Manifest payload.
     */
    private function manifestHash(array $manifest, string $secret): string
    {
        unset($manifest['manifest_hash']);

        return 'hmac-sha256:' . \hash_hmac('sha256', CanonicalJson::encode($manifest), $secret);
    }
}
