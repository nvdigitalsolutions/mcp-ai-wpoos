<?php

/**
 * ToolApprovalBrokerInterface implementation backed by the ACP permission flow.
 *
 * When ToolRegistry receives a `KIND_ASK` policy decision it calls
 * requestApproval(). The broker checks remembered session decisions, otherwise
 * opens a permission request in the shared store, emits it on the active prompt
 * stream, and polls for the answer posted by the adapter through the host's
 * `/acp/permission` endpoint. Unknown outcomes, cancellation, disconnect and
 * timeout all fail closed as denial.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

use Nvoos\Core\Domain\Contract\AcpPermissionEmitterInterface;
use Nvoos\Core\Domain\Contract\AcpPermissionStoreInterface;
use Nvoos\Core\Domain\Contract\ToolApprovalBrokerInterface;

final class AcpApprovalBroker implements ToolApprovalBrokerInterface
{
    public const OPTION_ALLOW_ONCE = 'allow_once';
    public const OPTION_ALLOW_ALWAYS = 'allow_always';
    public const OPTION_REJECT_ONCE = 'reject_once';
    public const OPTION_REJECT_ALWAYS = 'reject_always';

    public const DEFAULT_TIMEOUT_SECONDS = 120.0;

    /** @var callable(int): void */
    private $sleeper;

    /** @var callable(): float */
    private $clock;

    /**
     * @param (callable(int): void)|null $sleeper Test seam for sleep (receives milliseconds).
     * @param (callable(): float)|null   $clock   Test seam for monotonic clock.
     */
    public function __construct(
        private readonly AcpSessionManager $sessions,
        private readonly AcpPermissionStoreInterface $permissions,
        private readonly AcpPermissionEmitterInterface $emitter,
        private readonly AcpToolCallMapper $toolCalls = new AcpToolCallMapper(),
        private readonly float $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
        private readonly int $pollIntervalMs = 100,
        ?callable $sleeper = null,
        ?callable $clock = null,
    ) {
        $this->sleeper = $sleeper ?? static function (int $milliseconds): void {
            \usleep($milliseconds * 1000);
        };
        $this->clock = $clock ?? static function (): float {
            return \microtime(true);
        };
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     * @return array{decision: string, reason: string}
     */
    public function requestApproval(string $toolSlug, array $arguments, array $context): array
    {
        $sessionId = isset($context['acp_session_id']) && is_string($context['acp_session_id'])
            ? $context['acp_session_id']
            : '';

        if ('' === $sessionId) {
            return $this->deny('Approval requires an active ACP session.');
        }

        // Session-level remembered decision (allow_always / reject_always).
        $remembered = $this->sessions->rememberedDecision($sessionId, $toolSlug);

        if ('allow' === $remembered) {
            return $this->allow('Allowed for this session.');
        }

        if ('deny' === $remembered) {
            return $this->deny("Tool '{$toolSlug}' was denied for this session.");
        }

        if ($this->sessions->isCancelled($sessionId)) {
            return $this->deny('Session cancelled before approval.');
        }

        $requestId   = 'perm_' . \bin2hex(\random_bytes(12));
        $toolCallId  = 'call_' . \substr(\hash('sha256', $sessionId . '|' . $toolSlug . '|' . $requestId), 0, 12);
        $toolCall    = $this->toolCalls->createCall($toolCallId, $toolSlug, 'pending', $arguments);
        $options     = $this->options();
        $requestData = array(
            'requestId' => $requestId,
            'toolCall'  => $toolCall,
            'options'   => $options,
        );

        $this->permissions->open($sessionId, $requestId, array(
            'toolCall' => $toolCall,
            'options'  => $options,
        ));

        try {
            $this->emitter->emit($sessionId, $requestId, $requestData);

            $deadline = ( $this->clock )() + \max(0.0, $this->timeoutSeconds);
            $status   = null;

            while (( $this->clock )() < $deadline) {
                // Cancellation is written by a separate request, so re-read the store each poll.
                if ($this->sessions->store()->isCancelled($sessionId)) {
                    return $this->deny('Session cancelled while awaiting approval.');
                }

                $status = $this->permissions->status($sessionId, $requestId);

                if (null === $status) {
                    return $this->deny('Permission request expired or was closed.');
                }

                if ('answered' === ( $status['state'] ?? '' )) {
                    break;
                }

                ( $this->sleeper )(\max(1, $this->pollIntervalMs));
            }

            if (! is_array($status) || 'answered' !== ( $status['state'] ?? '' )) {
                return $this->deny('Permission request timed out.');
            }

            return $this->interpretOutcome($sessionId, $toolSlug, $status['outcome'] ?? array());
        } finally {
            $this->permissions->close($sessionId, $requestId);
        }
    }

    /**
     * @return list<array{optionId: string, name: string, kind: string}>
     */
    public function options(): array
    {
        return array(
            array(
                'optionId' => self::OPTION_ALLOW_ONCE,
                'name'     => 'Allow once',
                'kind'     => self::OPTION_ALLOW_ONCE,
            ),
            array(
                'optionId' => self::OPTION_ALLOW_ALWAYS,
                'name'     => 'Always allow for this session',
                'kind'     => self::OPTION_ALLOW_ALWAYS,
            ),
            array(
                'optionId' => self::OPTION_REJECT_ONCE,
                'name'     => 'Reject',
                'kind'     => self::OPTION_REJECT_ONCE,
            ),
            array(
                'optionId' => self::OPTION_REJECT_ALWAYS,
                'name'     => 'Always reject for this session',
                'kind'     => self::OPTION_REJECT_ALWAYS,
            ),
        );
    }

    /**
     * @param mixed $outcome ACP RequestPermissionOutcome.
     * @return array{decision: string, reason: string}
     */
    private function interpretOutcome(string $sessionId, string $toolSlug, mixed $outcome): array
    {
        if (! is_array($outcome)) {
            return $this->deny('Permission request was cancelled.');
        }

        if ('selected' !== ( $outcome['outcome'] ?? '' )) {
            return $this->deny('Permission request was cancelled.');
        }

        $optionId = isset($outcome['optionId']) && is_string($outcome['optionId']) ? $outcome['optionId'] : '';

        switch ($optionId) {
            case self::OPTION_ALLOW_ONCE:
                return $this->allow('Approved once by the user.');

            case self::OPTION_ALLOW_ALWAYS:
                $this->sessions->rememberDecision($sessionId, $toolSlug, 'allow');
                return $this->allow('Approved for this session.');

            case self::OPTION_REJECT_ONCE:
                return $this->deny("Tool '{$toolSlug}' was rejected by the user.");

            case self::OPTION_REJECT_ALWAYS:
                $this->sessions->rememberDecision($sessionId, $toolSlug, 'deny');
                return $this->deny("Tool '{$toolSlug}' was rejected for this session.");

            default:
                return $this->deny('Permission request was answered with an unknown option.');
        }
    }

    /**
     * @return array{decision: string, reason: string}
     */
    private function allow(string $reason): array
    {
        return array('decision' => 'allow', 'reason' => $reason);
    }

    /**
     * @return array{decision: string, reason: string}
     */
    private function deny(string $reason): array
    {
        return array('decision' => 'deny', 'reason' => $reason);
    }
}
