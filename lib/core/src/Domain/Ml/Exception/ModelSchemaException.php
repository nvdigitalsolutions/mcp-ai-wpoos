<?php

/**
 * Thrown when a serialised model artifact is malformed or unsupported.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Exception;

use RuntimeException;

final class ModelSchemaException extends RuntimeException
{
    public const UNKNOWN_SCHEMA    = 'unknown_schema';
    public const UNKNOWN_ALGORITHM = 'unknown_algorithm';
    public const MALFORMED_PAYLOAD = 'malformed_payload';
    public const OVERSIZED_PAYLOAD = 'oversized_payload';

    private string $error_code;

    public static function with_code(string $code, string $message): self
    {
        $exception             = new self($message);
        $exception->error_code = $code;

        return $exception;
    }

    public function error_code(): string
    {
        return isset($this->error_code) ? $this->error_code : self::MALFORMED_PAYLOAD;
    }
}
