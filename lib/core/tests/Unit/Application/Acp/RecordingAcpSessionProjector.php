<?php

/**
 * Recording AcpSessionProjectorInterface for unit tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.6.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Domain\Contract\AcpProjectionStateInterface;
use Nvoos\Core\Domain\Contract\AcpSessionProjectorInterface;

final class RecordingAcpSessionProjector implements AcpSessionProjectorInterface
{
    /** @var list<array{session: array<string, mixed>, history: list<array<string, mixed>>}> */
    public array $projected = array();

    /** @var list<array{sessionId: string, session: array<string, mixed>}> */
    public array $forgotten = array();

    /** @var list<string> */
    public array $projectReturnQueue = array();

    /** @var list<string> */
    public array $failForSessionIds = array();

    public ?\Throwable $projectError = null;

    public ?\Throwable $forgetError = null;

    public function project(array $session, array $history): string
    {
        if (null !== $this->projectError) {
            throw $this->projectError;
        }

        $sessionId = (string) ( $session['session_id'] ?? '' );

        if (\in_array($sessionId, $this->failForSessionIds, true)) {
            throw new \RuntimeException('Projection failed for ' . $sessionId);
        }

        $this->projected[] = array(
            'session' => $session,
            'history' => $history,
        );

        if (array() !== $this->projectReturnQueue) {
            return \array_shift($this->projectReturnQueue);
        }

        return AcpProjectionStateInterface::SYNCED;
    }

    public function forget(string $sessionId, array $session = array()): void
    {
        if (null !== $this->forgetError) {
            throw $this->forgetError;
        }

        $this->forgotten[] = array(
            'sessionId' => $sessionId,
            'session'   => $session,
        );
    }
}
