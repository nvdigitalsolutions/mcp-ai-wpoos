<?php

/**
 * Recording AcpPermissionEmitterInterface for tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Domain\Contract\AcpPermissionEmitterInterface;

final class RecordingPermissionEmitter implements AcpPermissionEmitterInterface
{
    /** @var list<array{sessionId: string, requestId: string, request: array<string, mixed>}> */
    public array $emitted = array();

    /** @var callable(string, string, array<string, mixed>): void|null */
    public $onEmit = null;

    public function emit(string $sessionId, string $requestId, array $request): void
    {
        $this->emitted[] = array(
            'sessionId' => $sessionId,
            'requestId' => $requestId,
            'request'   => $request,
        );

        if (null !== $this->onEmit) {
            ( $this->onEmit )( $sessionId, $requestId, $request );
        }
    }
}
