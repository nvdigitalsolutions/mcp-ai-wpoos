<?php

/**
 * Audit chain service — assigns sequence, links hashes, signs, and verifies.
 *
 * `AuditHasher` can chain a batch, but a live call arrives one at a time. This
 * service is the incremental form: it reads the store's tail, takes the next
 * sequence and previous hash from it, computes the HMAC, and appends. The
 * persisted event is exactly the array a verifier later recomputes, so no
 * signing logic has to be restated in a host adapter.
 *
 * A corrupt tail (missing sequence or entry hash) is refused rather than
 * repaired: guessing at the last link would break the chain's meaning.
 *
 * **Concurrency.** `record()` is read-then-append. A host with multiple writers
 * must serialise it (transaction, advisory lock); see
 * {@see \Nvoos\Core\Domain\Contract\AuditChainStoreInterface}.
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
use Nvoos\Core\Domain\ValueObject\Audit\AuditEvent;
use Nvoos\Core\Domain\ValueObject\Audit\AuditVerificationResult;

final class AuditChainService
{
    public function __construct(private readonly AuditChainStoreInterface $store)
    {
    }

    /**
     * Append one unsigned event and return the signed envelope.
     *
     * Any `sequence`, `prev_hash`, or `entry_hash` already present is replaced.
     *
     * @param array<string, mixed> $event Event payload without chain fields.
     *
     * @return array<string, mixed>
     *
     * @throws \InvalidArgumentException When the secret is empty.
     * @throws \RuntimeException         When the store tail is corrupt.
     */
    public function record(array $event, string $secret): array
    {
        if ('' === $secret) {
            throw new \InvalidArgumentException('An audit HMAC secret cannot be empty.');
        }

        $tail     = $this->store->tail(1);
        $previous = $tail[0] ?? null;

        $sequence = 1;
        $prevHash = null;

        if (null !== $previous) {
            $lastSequence = $previous['sequence'] ?? null;

            if (! \is_int($lastSequence) || $lastSequence < 1) {
                throw new \RuntimeException('The audit store tail has no valid sequence.');
            }

            $lastHash = $previous['entry_hash'] ?? null;

            if (! \is_string($lastHash) || '' === $lastHash) {
                throw new \RuntimeException('The audit store tail has no valid entry hash.');
            }

            $sequence = $lastSequence + 1;
            $prevHash = $lastHash;
        }

        $event['sequence']  = $sequence;
        $event['prev_hash'] = $prevHash;
        unset($event['entry_hash']);

        $event['entry_hash'] = AuditHasher::hash($secret, $event);

        $this->store->append($event);

        return $event;
    }

    /**
     * Append one envelope and return the signed, validated event.
     *
     * @throws \Nvoos\Core\Domain\Error\ValidationException When the signed event
     *                                                      does not match the envelope.
     */
    public function recordEvent(AuditEvent $event, string $secret): AuditEvent
    {
        return AuditEvent::fromArray($this->record($event->withoutEntryHash(), $secret));
    }

    /**
     * Verify the whole stored chain.
     *
     * @throws \InvalidArgumentException When the secret is empty.
     */
    public function verify(string $secret): AuditVerificationResult
    {
        return AuditChainVerifier::verify($this->store->tail(\PHP_INT_MAX), $secret);
    }
}
