<?php

/**
 * SseHandler replacement that captures orchestrator events instead of echoing.
 *
 * ChatOrchestrator accepts a concrete SseHandler and drives it through
 * sendHeaders()/sendEvent()/sendDone(). For ACP prompt turns the events are
 * translated into `session/update` notifications, so this subclass intercepts
 * every call and invokes callbacks; it never writes to stdout or sends headers.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

use Nvoos\Core\Infrastructure\Streaming\PlatformFlushInterface;
use Nvoos\Core\Infrastructure\Streaming\SseHandler;

final class AcpEventCapture extends SseHandler
{
    /** @var callable(string, mixed, string): void|null */
    private $onEvent;

    /** @var callable(): void|null */
    private $onDone;

    /**
     * @param (callable(string, mixed, string): void)|null $onEvent Invoked with (event, data, id).
     * @param (callable(): void)|null                      $onDone  Invoked when the orchestrator finishes.
     */
    public function __construct(?callable $onEvent = null, ?callable $onDone = null)
    {
        parent::__construct(
            new class () implements PlatformFlushInterface {
                public function flushPlatformBuffers(): void
                {
                }
            }
        );

        $this->onEvent = $onEvent;
        $this->onDone  = $onDone;
    }

    public function sendHeaders(): void
    {
        // Pure capture — never emit HTTP headers or touch output buffers.
    }

    public function sendEvent(string $event, mixed $data, string $id = ''): void
    {
        if (null !== $this->onEvent) {
            ( $this->onEvent )( $event, $data, $id );
        }
    }

    public function sendDone(): void
    {
        if (null !== $this->onDone) {
            ( $this->onDone )();
        }
    }

    public function sendPing(): void
    {
    }

    public function finish(): void
    {
    }
}
