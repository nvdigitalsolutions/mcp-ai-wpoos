<?php

/**
 * Tool resolver double for the quarantine guard tests.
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
use Nvoos\Core\Domain\Contract\ToolResolverInterface;

/**
 * @internal Test double.
 */
final class QuarantineResolver implements ToolResolverInterface
{
    /** @param array<string, ToolInterface> $tools */
    public function __construct(private readonly array $tools)
    {
    }

    public function get(string $slug): ?ToolInterface
    {
        return $this->tools[ $slug ] ?? null;
    }

    public function has(string $slug): bool
    {
        return isset($this->tools[ $slug ]);
    }
}
