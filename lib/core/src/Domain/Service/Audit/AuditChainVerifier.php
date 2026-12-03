<?php

/**
 * Verifies an audit chain: sequence continuity, previous-hash linkage, and the
 * recomputed HMAC for every entry.
 *
 * Verification stops at the first invalid entry and reports that sequence. It
 * never treats an unverifiable entry as valid.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Service\Audit;

use Nvoos\Core\Domain\ValueObject\Audit\AuditVerificationResult;

final class AuditChainVerifier
{
    /**
     * Verify a list of chained events.
     *
     * The first event must have a null `prev_hash`; later events must link to
     * the previous `entry_hash`.
     *
     * @param list<array<mixed>> $events Chained events, in sequence order.
     *
     * @throws \InvalidArgumentException When the secret is empty.
     */
    public static function verify(array $events, string $secret): AuditVerificationResult
    {
        if ('' === $secret) {
            throw new \InvalidArgumentException('An audit HMAC secret cannot be empty.');
        }

        $total            = \count($events);
        $expectedSequence = null;
        $previousHash     = null;

        foreach ($events as $index => $event) {
            if (! \is_array($event)) {
                return AuditVerificationResult::invalid($total, $index + 1, 'Event is not an object.');
            }

            $sequence = $event['sequence'] ?? null;

            if (! \is_int($sequence) || $sequence < 1) {
                return AuditVerificationResult::invalid($total, $index + 1, 'Sequence is missing or invalid.');
            }

            if (null === $expectedSequence) {
                $expectedSequence = $sequence;
            } elseif ($sequence !== $expectedSequence) {
                return AuditVerificationResult::invalid($total, $sequence, 'Sequence is not contiguous.');
            }

            $prevHash = $event['prev_hash'] ?? null;

            if (0 === $index) {
                if (null !== $prevHash) {
                    return AuditVerificationResult::invalid(
                        $total,
                        $sequence,
                        'The first event must not have a previous hash.'
                    );
                }
            } elseif (
                ! \is_string($prevHash)
                || ! \is_string($previousHash)
                || ! \hash_equals($previousHash, $prevHash)
            ) {
                return AuditVerificationResult::invalid(
                    $total,
                    $sequence,
                    'Previous hash does not match the prior entry.'
                );
            }

            $entryHash = $event['entry_hash'] ?? null;

            if (! \is_string($entryHash)) {
                return AuditVerificationResult::invalid($total, $sequence, 'Entry hash is missing.');
            }

            $payload = $event;
            unset($payload['entry_hash']);

            $computed = AuditHasher::hash($secret, $payload);

            if (! \hash_equals($computed, $entryHash)) {
                return AuditVerificationResult::invalid($total, $sequence, 'Entry hash does not match the payload.');
            }

            $previousHash = $entryHash;
            ++$expectedSequence;
        }

        return AuditVerificationResult::valid($total);
    }
}
