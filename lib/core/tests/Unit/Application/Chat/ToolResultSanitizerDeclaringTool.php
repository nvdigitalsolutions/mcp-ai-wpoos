<?php

/**
 * Declaring tool double for the tool-result sanitizer trust tests.
 *
 * Kept in its own file because the package standard requires one class per
 * file (PSR1.Classes.ClassDeclaration.MultipleClasses).
 *
 * @package Nvoos\Core\Tests
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Chat;

use Nvoos\Core\Domain\Contract\LlmSanitizerInterface;

/**
 * @internal Test double.
 */
final class ToolResultSanitizerDeclaringTool implements LlmSanitizerInterface
{
    public function __construct(private readonly mixed $copy)
    {
    }

    public function sanitizeForLlm(mixed $result): mixed
    {
        return $this->copy;
    }
}
