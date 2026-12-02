<?php

/**
 * Thrown when an ML resource cap is exceeded.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Exception;

use RuntimeException;

final class ResourceLimitException extends RuntimeException
{
    public function __construct(
        private readonly string $limitName,
        private readonly int $limitValue,
        private readonly int $actualValue,
        private readonly string $remediation = ''
    ) {
        $message = sprintf(
            'ML resource limit %s exceeded: %d (limit %d).',
            $limitName,
            $actualValue,
            $limitValue
        );

        if ($remediation !== '') {
            $message .= ' ' . $remediation;
        }

        parent::__construct($message);
    }

    public function limitName(): string
    {
        return $this->limitName;
    }

    public function limitValue(): int
    {
        return $this->limitValue;
    }

    public function actualValue(): int
    {
        return $this->actualValue;
    }

    public function remediation(): string
    {
        return $this->remediation;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'limit_name'   => $this->limitName,
            'limit_value'  => $this->limitValue,
            'actual_value' => $this->actualValue,
            'remediation'  => $this->remediation,
        );
    }
}
