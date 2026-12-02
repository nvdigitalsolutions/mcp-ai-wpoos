<?php

/**
 * Data-leakage inspection result.
 *
 * Errors block training (for example, the target used as a feature); warnings
 * are advisory (a time key used as a feature is legitimate for lag models but
 * must be paired with a temporal split).
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

final class LeakageReport
{
    /**
     * @param list<string> $errors   Blocking findings.
     * @param list<string> $warnings Advisory findings.
     */
    public function __construct(
        public readonly array $errors = array(),
        public readonly array $warnings = array()
    ) {
    }

    public function isClean(): bool
    {
        return $this->errors === array();
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'errors'   => $this->errors,
            'warnings' => $this->warnings,
        );
    }
}
