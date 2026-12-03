<?php

/**
 * The resource a policy decision is made about.
 *
 * Capability flags are normalised through {@see CapabilityFlagVocabulary} on
 * construction, so a profile that says `state_changing` and a tool that says
 * `state-changing` cannot disagree.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject\Policy;

use Nvoos\Core\Domain\Service\Safety\CapabilityFlagVocabulary;

final readonly class PolicyResource
{
    /**
     * Canonical capability flags.
     *
     * @var list<string>
     */
    public array $capabilityFlags;

    /**
     * @param string               $type            Resource type (`tool`, `db`, `dataset`, `mcp`, `model`).
     * @param string|null          $id              Resource identifier.
     * @param string|null          $tier            Tier (`read`, `apply_write`, `raw_sql`).
     * @param list<string>         $capabilityFlags Raw flags, normalised on construction.
     * @param string|null          $connectionId    Database connection identifier.
     * @param bool                 $tenantScoped    Whether the resource is tenant-scoped.
     * @param array<string, mixed> $attributes      Additional resource attributes.
     *
     * @throws \InvalidArgumentException When the type is empty.
     */
    public function __construct(
        public string $type,
        public ?string $id = null,
        public ?string $tier = null,
        array $capabilityFlags = array(),
        public ?string $connectionId = null,
        public bool $tenantScoped = false,
        public array $attributes = array(),
    ) {
        if ('' === \trim($type)) {
            throw new \InvalidArgumentException('A policy resource needs a non-empty type.');
        }

        $this->capabilityFlags = CapabilityFlagVocabulary::normalise($capabilityFlags);
    }
}
