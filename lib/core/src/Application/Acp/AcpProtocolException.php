<?php

/**
 * Typed ACP protocol error carrying a JSON-RPC error code and optional data.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

final class AcpProtocolException extends \RuntimeException
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly int $jsonRpcCode,
        string $message,
        public readonly array $data = array(),
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $jsonRpcCode, $previous);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function invalidParams(string $message, array $data = array()): self
    {
        return new self(-32602, $message, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function notFound(string $message, array $data = array()): self
    {
        return new self(-32002, $message, $data);
    }

    public static function authRequired(string $message = 'Authentication required'): self
    {
        return new self(-32000, $message);
    }

    public static function cancelled(string $message = 'Request cancelled'): self
    {
        return new self(-32800, $message);
    }
}
