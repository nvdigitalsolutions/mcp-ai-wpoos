<?php

/**
 * In-memory AcpSessionStoreInterface for unit tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Domain\Contract\AcpProjectionStateInterface;
use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;

final class InMemoryAcpSessionStore implements AcpSessionStoreInterface, AcpProjectionStateInterface
{
    /** @var array<string, array<string, mixed>> */
    public array $sessions = array();

    /** @var array<string, list<array<string, mixed>>> */
    public array $history = array();

    /** @var array<string, array{state: string, at: int}> */
    public array $projectionStates = array();

    public function create(array $record): array
    {
        $id = (string) ( $record['session_id'] ?? '' );

        $record['messages'] = $record['messages'] ?? array();
        $row                = $record;

        $this->sessions[ $id ] = $row;
        $this->history[ $id ]  = array();
        $this->projectionStates[ $id ] = array(
            'state' => AcpProjectionStateInterface::PENDING,
            'at'    => 0,
        );

        return $row;
    }

    public function find(string $sessionId): ?array
    {
        return $this->sessions[ $sessionId ] ?? null;
    }

    public function update(string $sessionId, array $patch): ?array
    {
        if (! isset($this->sessions[ $sessionId ])) {
            return null;
        }

        $this->sessions[ $sessionId ] = array_merge($this->sessions[ $sessionId ], $patch);
        $this->projectionStates[ $sessionId ] = array(
            'state' => AcpProjectionStateInterface::PENDING,
            'at'    => 0,
        );

        return $this->sessions[ $sessionId ];
    }

    public function delete(string $sessionId): void
    {
        unset($this->sessions[ $sessionId ], $this->history[ $sessionId ], $this->projectionStates[ $sessionId ]);
    }

    public function listForPrincipal(
        string $principalId,
        string $tenantId,
        ?string $cwd = null,
        ?string $cursor = null,
        int $limit = 50,
    ): array {
        $rows = array();

        foreach ($this->sessions as $session) {
            if ((string) ( $session['principal_id'] ?? '' ) !== $principalId) {
                continue;
            }

            if ((string) ( $session['tenant_id'] ?? '' ) !== $tenantId) {
                continue;
            }

            if (null !== $cwd && (string) ( $session['cwd'] ?? '' ) !== $cwd) {
                continue;
            }

            $rows[] = $session;
        }

        usort(
            $rows,
            static fn (array $a, array $b): int => (int) ( $b['updated_at'] ?? 0 ) <=> (int) ( $a['updated_at'] ?? 0 )
        );

        $offset = null !== $cursor && ctype_digit($cursor) ? (int) $cursor : 0;
        $page   = array_slice($rows, $offset, \max(1, $limit));
        $out    = array('sessions' => $page);

        if ($offset + \max(1, $limit) < \count($rows)) {
            $out['nextCursor'] = (string) ( $offset + \max(1, $limit) );
        }

        return $out;
    }

    public function appendMessage(string $sessionId, array $message, int $maxMessages = 200): void
    {
        if (! isset($this->history[ $sessionId ])) {
            $this->history[ $sessionId ] = array();
        }

        $this->history[ $sessionId ][] = $message;

        if (\count($this->history[ $sessionId ]) > $maxMessages) {
            $this->history[ $sessionId ] = array_slice($this->history[ $sessionId ], -$maxMessages);
        }

        if (isset($this->sessions[ $sessionId ])) {
            $this->sessions[ $sessionId ]['updated_at'] = \time();
            $this->projectionStates[ $sessionId ] = array(
                'state' => AcpProjectionStateInterface::PENDING,
                'at'    => 0,
            );
        }
    }

    public function getHistory(string $sessionId): array
    {
        return $this->history[ $sessionId ] ?? array();
    }

    public function setCancel(string $sessionId, bool $cancelled = true): void
    {
        if (isset($this->sessions[ $sessionId ])) {
            $this->sessions[ $sessionId ]['cancelled'] = $cancelled;
        }
    }

    public function isCancelled(string $sessionId): bool
    {
        return (bool) ( $this->sessions[ $sessionId ]['cancelled'] ?? false );
    }

    public function markProjectionState(string $sessionId, string $state, int $at): void
    {
        if (! isset($this->sessions[ $sessionId ])) {
            return;
        }

        $this->projectionStates[ $sessionId ] = array(
            'state' => $state,
            'at'    => $at,
        );
    }

    public function listUnprojected(int $limit, bool $includeSkipped = false): array
    {
        $allowed = array(
            AcpProjectionStateInterface::PENDING,
            AcpProjectionStateInterface::FAILED,
        );

        if ($includeSkipped) {
            $allowed[] = AcpProjectionStateInterface::SKIPPED;
        }

        $rows = array();

        foreach ($this->sessions as $id => $session) {
            $state = (string) ( $this->projectionStates[ $id ]['state'] ?? AcpProjectionStateInterface::PENDING );

            if (! \in_array($state, $allowed, true)) {
                continue;
            }

            $rows[] = array(
                'session_id'       => (string) $id,
                'updated_at'       => (int) ( $session['updated_at'] ?? 0 ),
                'projection_state' => $state,
            );
        }

        usort(
            $rows,
            static function (array $a, array $b): int {
                return array( (int) $a['updated_at'], $a['session_id'] ) <=> array( (int) $b['updated_at'], $b['session_id'] );
            }
        );

        return \array_slice($rows, 0, \max(1, $limit));
    }
}
