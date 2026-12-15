<?php

/**
 * Unflagged tool double for the quarantine guard tests.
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

namespace Nvoos\Core\Tests\Unit\Application\Security;

use Nvoos\Core\Domain\Contract\ToolInterface;

/**
 * @internal Test double.
 */
final class QuarantineUndeclaredTool implements ToolInterface
{
    public function __construct(private readonly string $slug)
    {
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getName(): string
    {
        return $this->slug;
    }

    public function getDescription(): string
    {
        return '';
    }

    public function getParametersSchema(): array
    {
        return array();
    }

    public function getRequiredCapability(): string
    {
        return '';
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        return array();
    }
}
