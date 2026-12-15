<?php

/**
 * Batch reconciler for ACP transcript projections.
 *
 * Re-projects up to `$limit` unprojected session rows (pending or failed, plus
 * previously skipped rows when requested). Used by the scheduled sweeps and the
 * host operator commands; idempotent and safe to re-run.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

use Nvoos\Core\Domain\Contract\AcpProjectionStateInterface;
use Nvoos\Core\Domain\Contract\AcpSessionProjectorInterface;
use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;

final class AcpSessionProjectorReconciler
{
    /**
     * @param (\Closure(string, string, \Throwable): void)|null $onFailure Content-free reporter.
     */
    public function __construct(
        private readonly AcpSessionStoreInterface $store,
        private readonly AcpSessionProjectorInterface $projector,
        private readonly ?\Closure $onFailure = null,
    ) {
        if (! $store instanceof AcpProjectionStateInterface) {
            throw new \InvalidArgumentException('The store must implement AcpProjectionStateInterface.');
        }
    }

    /**
     * Project unprojected sessions in a bounded batch.
     *
     * @return array{scanned: int, synced: int, skipped: int, failed: int, candidates?: list<string>}
     */
    public function reconcile(int $limit = 100, bool $includeSkipped = false, bool $dryRun = false): array
    {
        $limit = \max(1, $limit);
        $stateStore = $this->stateStore();
        $candidates = $stateStore->listUnprojected($limit, $includeSkipped);

        $result = array(
            'scanned' => \count($candidates),
            'synced' => 0,
            'skipped' => 0,
            'failed' => 0,
        );

        if ($dryRun) {
            $result['candidates'] = array_values(
                array_map(
                    static fn (array $row): string => (string) $row['session_id'],
                    $candidates
                )
            );

            return $result;
        }

        foreach ($candidates as $candidate) {
            $sessionId = (string) $candidate['session_id'];

            if ('' === $sessionId) {
                continue;
            }

            try {
                $session = $this->store->find($sessionId);

                if (null === $session) {
                    continue;
                }

                $history = $this->store->getHistory($sessionId);
                $state = $this->projector->project($session, $history);
                $normalised = AcpProjectionStateInterface::SKIPPED === $state
                    ? AcpProjectionStateInterface::SKIPPED
                    : AcpProjectionStateInterface::SYNCED;

                $stateStore->markProjectionState($sessionId, $normalised, \time());

                if (AcpProjectionStateInterface::SKIPPED === $normalised) {
                    ++$result['skipped'];
                } else {
                    ++$result['synced'];
                }
            } catch (\Throwable $error) {
                try {
                    $stateStore->markProjectionState($sessionId, AcpProjectionStateInterface::FAILED, \time());
                } catch (\Throwable) {
                    // Reporting must still run when the state write fails.
                }

                $this->report($sessionId, 'reconcile', $error);
                ++$result['failed'];
            }
        }

        return $result;
    }

    private function stateStore(): AcpProjectionStateInterface
    {
        if (! $this->store instanceof AcpProjectionStateInterface) {
            throw new \LogicException('The store must implement AcpProjectionStateInterface.');
        }

        return $this->store;
    }

    private function report(string $sessionId, string $operation, \Throwable $error): void
    {
        if (null === $this->onFailure) {
            return;
        }

        try {
            ($this->onFailure)($sessionId, $operation, $error);
        } catch (\Throwable) {
            // A broken reporter must never abort the batch.
        }
    }
}
