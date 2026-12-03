<?php

/**
 * Resolver double over a fixed slug map.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Tool;

use Nvoos\Core\Domain\Contract\ToolInterface;
use Nvoos\Core\Domain\Contract\ToolResolverInterface;

/**
 * @internal Test double.
 */
final class ClaimGuardResolver implements ToolResolverInterface
{
    /**
     * @param array<string, ToolInterface> $tools Tools by slug.
     */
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
