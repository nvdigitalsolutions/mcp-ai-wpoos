<?php

/**
 * Tool double that declares capability flags.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Tool;

use Nvoos\Core\Domain\Contract\ToolCapabilityFlagsInterface;
use Nvoos\Core\Domain\Contract\ToolInterface;

/**
 * @internal Test double.
 */
final class ClaimGuardFlaggedTool implements ToolInterface, ToolCapabilityFlagsInterface
{
    /**
     * @param list<string> $flags Capability flags.
     */
    public function __construct(private readonly string $slug, private readonly array $flags)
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
        return array('success' => true);
    }

    public function getCapabilityFlags(): array
    {
        return $this->flags;
    }
}
