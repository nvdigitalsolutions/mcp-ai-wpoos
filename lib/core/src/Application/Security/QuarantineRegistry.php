<?php

/**
 * Quarantine registry — the policy around a principal's trust state.
 *
 * The store holds records; this class decides what a record means. Three
 * decisions live here, and nowhere else:
 *
 *  - **TTL.** A transition without an explicit TTL gets
 *    {@see self::DEFAULT_TTL}. A non-active state cannot exist without an
 *    expiry, because an unbounded quarantine is an outage that nobody remembers
 *    to end.
 *  - **Expiry.** `state()` applies the clock. An expired record reads as
 *    `active` immediately; `prune()` is housekeeping, not the enforcement path.
 *    Two components reading different notions of "expired" is how a released
 *    assistant stays blocked for a week.
 *  - **Audit.** `release()` writes an `active` record carrying who released it
 *    and when, rather than deleting the history. The store stays append-shaped
 *    in spirit and an operator can see why a state changed.
 *
 * The clock is injectable so expiry is testable without sleeping.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Security;

use Closure;
use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\QuarantineStoreInterface;
use Nvoos\Core\Domain\ValueObject\QuarantineRecord;

final class QuarantineRegistry
{
    /**
     * Default quarantine duration: 24 hours.
     */
    public const DEFAULT_TTL = 86400;

    /**
     * @param QuarantineStoreInterface $store      Persistence.
     * @param int                      $default_ttl Seconds applied when no TTL is given.
     * @param Closure():int|null       $clock      Clock override, for tests.
     */
    public function __construct(
        private readonly QuarantineStoreInterface $store,
        private readonly int $default_ttl = self::DEFAULT_TTL,
        private readonly ?Closure $clock = null,
    ) {
        if ($this->default_ttl < 1) {
            throw new InvalidArgumentException('QuarantineRegistry default TTL must be at least one second.');
        }
    }

    /**
     * The effective state for a principal as of now.
     */
    public function state(string $principal): string
    {
        $record = $this->store->find($this->normalise($principal));

        return null === $record ? QuarantineRecord::STATE_ACTIVE : $record->effectiveState($this->now());
    }

    /**
     * The stored record, including an expired one, for display.
     */
    public function record(string $principal): ?QuarantineRecord
    {
        return $this->store->find($this->normalise($principal));
    }

    /**
     * Place a principal in quarantine.
     */
    public function quarantine(
        string $principal,
        string $reason,
        int $ttl = 0,
        int|string|null $actor = null
    ): QuarantineRecord {
        return $this->transition(QuarantineRecord::STATE_QUARANTINED, $principal, $reason, $ttl, $actor);
    }

    /**
     * Place a principal on probation.
     */
    public function probation(
        string $principal,
        string $reason,
        int $ttl = 0,
        int|string|null $actor = null
    ): QuarantineRecord {
        return $this->transition(QuarantineRecord::STATE_PROBATION, $principal, $reason, $ttl, $actor);
    }

    /**
     * Release a principal.
     *
     * @return bool True when a non-active record was released, false when there
     *              was nothing to release.
     */
    public function release(string $principal, int|string|null $actor = null): bool
    {
        $principal = $this->normalise($principal);
        $record    = $this->store->find($principal);
        $now       = $this->now();

        if (null === $record || $record->isActive($now)) {
            return false;
        }

        $this->store->save(
            new QuarantineRecord(
                $principal,
                QuarantineRecord::STATE_ACTIVE,
                $record->reason,
                0,
                $record->created_at > 0 ? $record->created_at : $now,
                $record->created_by,
                $now,
                $actor
            )
        );

        return true;
    }

    /**
     * Every non-expired quarantine or probation.
     *
     * @return list<QuarantineRecord>
     */
    public function active(): array
    {
        $now     = $this->now();
        $records = array();

        foreach ($this->store->all() as $record) {
            if (! $record->isActive($now)) {
                $records[] = $record;
            }
        }

        return $records;
    }

        /**
         * Every stored record, including expired ones.
         *
         * For operator listings only. Enforcement must use `state()` or `active()`,
         * which apply the clock; an expired record is history, not a quarantine.
         *
         * @return list<QuarantineRecord>
         */
        public function all(): array
        {
            return $this->store->all();
        }

        /**
         * Delete expired records.
     *
     * @return array{pruned:int, remaining:int}
     */
    public function prune(): array
    {
        $now     = $this->now();
        $pruned  = 0;
        $records = $this->store->all();

        foreach ($records as $record) {
            if ($record->isExpired($now)) {
                $this->store->delete($record->principal);
                ++$pruned;
            }
        }

        return array(
            'pruned'    => $pruned,
            'remaining' => count($records) - $pruned,
        );
    }

    private function transition(
        string $state,
        string $principal,
        string $reason,
        int $ttl,
        int|string|null $actor
    ): QuarantineRecord {
        $principal = $this->normalise($principal);
        $ttl       = $ttl > 0 ? $ttl : $this->default_ttl;
        $now       = $this->now();

        $record = new QuarantineRecord(
            $principal,
            $state,
            $reason,
            $now + $ttl,
            $now,
            $actor
        );

        $this->store->save($record);

        return $record;
    }

    private function normalise(string $principal): string
    {
        $principal = trim($principal);

        if ('' === $principal) {
            throw new InvalidArgumentException('Quarantine principal must not be empty.');
        }

        return $principal;
    }

    private function now(): int
    {
        return null !== $this->clock ? (int) ( $this->clock )() : time();
    }
}
