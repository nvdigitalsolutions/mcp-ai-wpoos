<?php

/**
 * Idempotency gate — one logical submission per key.
 *
 * Three outcomes the adapter must not conflate:
 *
 *   * **claim** — the key is new, proceed to the sink;
 *   * **replay** — the key completed with the same fingerprint, return the
 *     recorded outcome and do not call the sink;
 *   * **reject** — same key with a different payload (422), or the same key
 *     while the first is still in flight (409).
 *
 * The 422 and the 409 are different codes on purpose: a mismatched fingerprint
 * is a client bug or a forged key, while in-flight is a genuine race that a
 * retry after the first completes will resolve.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Gate;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use Nvoos\FormsCore\Port\IdempotencyStore;

/**
 * Deduplicates retried submissions.
 */
final class IdempotencyGate
{
    /**
     * Payload key holding the client key.
     */
    public const KEY = 'idempotency_key';

    /**
     * Payload key holding the submission fingerprint.
     */
    public const FINGERPRINT = 'fingerprint';

    /**
     * Accepted key shape: 1–128 characters, no whitespace.
     *
     * A key with whitespace is almost always an accidental paste; accepting it
     * would make two visually identical keys hash differently.
     */
    private const PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/';

    /**
     * Store.
     *
     * @var IdempotencyStore
     */
    private $store;

    /**
     * Whether the last evaluation was a replay.
     *
     * @var bool
     */
    private $replay = false;

    /**
     * Constructor.
     *
     * @param IdempotencyStore $store Store.
     */
    public function __construct(IdempotencyStore $store)
    {
        $this->store = $store;
    }

    /**
     * Evaluate the request.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return Verdict
     */
    public function evaluate(RequestSnapshot $request, IngressConfig $config): Verdict
    {
        $this->replay = false;

        $key = trim((string) $request->payload(self::KEY, ''));
        if ('' === $key) {
            // No key means no dedupe promise, which the caller opted into.
            return Verdict::allow();
        }

        if (1 !== preg_match(self::PATTERN, $key)) {
            return Verdict::reject('idempotency_invalid', 400);
        }

        $fingerprint = (string) $request->payload(self::FINGERPRINT, '');
        $prior = $this->store->find($key);

        if (null === $prior) {
            $this->store->claim($key, $fingerprint, $config->idempotencyTtl());

            return Verdict::allow();
        }

        if ('pending' === ($prior['state'] ?? '')) {
            return Verdict::reject('idempotency_in_flight', 409);
        }

        if ((string) ($prior['fingerprint'] ?? '') !== $fingerprint) {
            return Verdict::reject('idempotency_mismatch', 422);
        }

        $this->replay = true;

        return Verdict::allow();
    }

    /**
     * Whether the last evaluation was a replay of a completed claim.
     *
     * @return bool
     */
    public function isReplay(): bool
    {
        return $this->replay;
    }
}
