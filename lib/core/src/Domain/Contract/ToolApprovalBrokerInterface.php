<?php

/**
 * Approval broker consulted by the ToolRegistry when a `tools/pre_execute`
 * waterfall returns `PreToolDecision::ask`.
 *
 * When no broker is supplied, the registry keeps its fail-closed
 * `approval_required` error. A broker returns `decision: allow` to proceed or
 * `decision: deny` (with a reason) to refuse the call.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface ToolApprovalBrokerInterface
{
    /**
     * Resolve an approval request for a tool call.
     *
     * @param string               $toolSlug  Tool slug.
     * @param array<string, mixed> $arguments Tool arguments.
     * @param array<string, mixed> $context   Execution context (user, assistant, iteration, …).
     *
     * @return array{decision: string, reason: string} `decision` is `allow` or `deny`.
     */
    public function requestApproval(string $toolSlug, array $arguments, array $context): array;
}
