<?php

/**
 * ACP session lifecycle over the host's AcpSessionStoreInterface.
 *
 * Owns ownership enforcement, assistant binding, cancellation flags, remembered
 * permission decisions and the assistant config option.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;
use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;
use Nvoos\Core\Domain\Entity\AcpPrincipal;

final class AcpSessionManager
{
    public function __construct(
        private readonly AcpSessionStoreInterface $store,
        private readonly ?AssistantDirectoryInterface $assistants = null,
    ) {
    }

    public function store(): AcpSessionStoreInterface
    {
        return $this->store;
    }

    /**
     * Create a session bound to the principal and assistant.
     *
     * @return array<string, mixed>
     */
    public function create(AcpPrincipal $principal, ?int $assistantId, string $cwd, string $title = ''): array
    {
        if (null === $assistantId || 0 === $assistantId) {
            if ($principal->assistantId > 0) {
                $assistantId = $principal->assistantId;
            } elseif (isset($principal->metadata['default_assistant_id']) && is_int($principal->metadata['default_assistant_id'])) {
                $assistantId = \max(0, $principal->metadata['default_assistant_id']);
            } else {
                $assistantId = 0;
            }
        } else {
            $assistantId = \max(0, $assistantId);
        }

        if ($assistantId > 0 && ! $this->assistantAllowed($principal, $assistantId)) {
            throw AcpProtocolException::notFound('Assistant not found', array('assistantId' => $assistantId));
        }

        $now = time();

        return $this->store->create(
            array(
                'session_id'   => 'sess_' . bin2hex(random_bytes(16)),
                'principal_id' => $principal->id,
                'tenant_id'    => $principal->tenantId,
                'user_id'      => $principal->userId,
                'assistant_id' => $assistantId,
                'cwd'          => $cwd,
                'title'        => $title,
                'created_at'   => $now,
                'updated_at'   => $now,
                'messages'     => array(),
                'config'       => array(),
                'cancelled'    => false,
            )
        );
    }

    /**
     * Load a session owned by the principal.
     *
     * @return array<string, mixed>
     */
    public function load(AcpPrincipal $principal, string $sessionId): array
    {
        return $this->ownedOrThrow($principal, $sessionId);
    }

    /**
     * @return array{sessions: list<array<string, mixed>>, nextCursor?: string}
     */
    public function list(AcpPrincipal $principal, ?string $cwd = null, ?string $cursor = null, int $limit = 50): array
    {
        return $this->store->listForPrincipal($principal->id, $principal->tenantId, $cwd, $cursor, $limit);
    }

    /**
     * Delete an owned session. Deleting an unknown/foreign session is a no-op
     * (ACP requires idempotent delete without revealing existence).
     */
    public function delete(AcpPrincipal $principal, string $sessionId): void
    {
        $session = $this->store->find($sessionId);

        if (null !== $session && $this->owned($principal, $session)) {
            $this->store->delete($sessionId);
        }
    }

    /**
     * Request cancellation of an owned session's active turn.
     */
    public function cancel(AcpPrincipal $principal, string $sessionId): void
    {
        $session = $this->store->find($sessionId);

        if (null !== $session && $this->owned($principal, $session)) {
            $this->store->setCancel($sessionId, true);
        }
    }

    /**
     * Close an active session. Idempotent; cancels any running turn.
     */
    public function close(AcpPrincipal $principal, string $sessionId): void
    {
        $session = $this->store->find($sessionId);

        if (null !== $session && $this->owned($principal, $session)) {
            $this->store->setCancel($sessionId, true);
        }
    }

    /**
     * Resume an owned session without replay (clears cancellation).
     *
     * @return array<string, mixed>
     */
    public function resume(AcpPrincipal $principal, string $sessionId): array
    {
        $session = $this->ownedOrThrow($principal, $sessionId);
        $this->store->setCancel($sessionId, false);

        return $session;
    }

    /**
     * Bind a session to another accessible assistant.
     *
     * @return array<string, mixed>
     */
    public function setAssistant(AcpPrincipal $principal, string $sessionId, int $assistantId): array
    {
        $session = $this->ownedOrThrow($principal, $sessionId);

        if ($assistantId <= 0 || ! $this->assistantAllowed($principal, $assistantId)) {
            throw AcpProtocolException::invalidParams('Unknown assistant', array('configId' => 'assistant'));
        }

        $updated = $this->store->update($sessionId, array('assistant_id' => $assistantId, 'updated_at' => time()));

        return null !== $updated ? $updated : $session;
    }

    /**
     * @param array<string, mixed> $session
     * @param array<string, mixed> $message
     */
    public function appendMessage(array $session, array $message): void
    {
        $sessionId = (string) ( $session['session_id'] ?? '' );

        if ('' !== $sessionId) {
            $this->store->appendMessage($sessionId, $message);
        }
    }

    /**
     * @param array<string, mixed> $session
     * @return list<array<string, mixed>>
     */
    public function history(array $session): array
    {
        $sessionId = (string) ( $session['session_id'] ?? '' );

        return '' !== $sessionId ? $this->store->getHistory($sessionId) : array();
    }

    /**
     * @param array<string, mixed> $patch
     * @return array<string, mixed>|null
     */
    public function update(string $sessionId, array $patch): ?array
    {
        return $this->store->update($sessionId, $patch);
    }

    public function isCancelled(string $sessionId): bool
    {
        return $this->store->isCancelled($sessionId);
    }

    public function clearCancel(string $sessionId): void
    {
        $this->store->setCancel($sessionId, false);
    }

    public function clearCancellation(string $sessionId): void
    {
        $this->clearCancel($sessionId);
    }

    public function rememberedDecision(string $sessionId, string $toolSlug): ?string
    {
        $session = $this->store->find($sessionId);

        if (null === $session) {
            return null;
        }

        $decisions = $session['config']['permission_decisions'] ?? array();
        $decision  = is_array($decisions) ? ( $decisions[ $toolSlug ] ?? null ) : null;

        return in_array($decision, array('allow', 'deny'), true) ? $decision : null;
    }

    public function rememberDecision(string $sessionId, string $toolSlug, string $decision): void
    {
        if (! in_array($decision, array('allow', 'deny'), true)) {
            return;
        }

        $session = $this->store->find($sessionId);

        if (null === $session) {
            return;
        }

        $config = isset($session['config']) && is_array($session['config']) ? $session['config'] : array();
        $config['permission_decisions'] = isset($config['permission_decisions']) && is_array($config['permission_decisions'])
            ? $config['permission_decisions']
            : array();
        $config['permission_decisions'][ $toolSlug ] = $decision;

        $this->store->update($sessionId, array('config' => $config, 'updated_at' => time()));
    }

    /**
     * Build the assistant config options for session setup responses.
     *
     * Included only when the session is bound to an assistant and the host
     * exposes more than one assistant.
     *
     * @param array<string, mixed> $session
     * @return list<array<string, mixed>>
     */
    public function configOptions(array $session): array
    {
        if (null === $this->assistants) {
            return array();
        }

        $assistantId = isset($session['assistant_id']) ? (int) $session['assistant_id'] : 0;

        if ($assistantId <= 0) {
            return array();
        }

        $models = $this->assistants->assistantModels();

        if (count($models) < 2) {
            return array();
        }

        $options = array();

        foreach ($models as $model) {
            if (! isset($model['id'])) {
                continue;
            }

            $options[] = array(
                'value' => (string) $model['id'],
                'name'  => isset($model['name']) && '' !== (string) $model['name'] ? (string) $model['name'] : 'Assistant #' . (int) $model['id'],
            );
        }

        if (array() === $options) {
            return array();
        }

        return array(
            array(
                'id'           => 'assistant',
                'name'         => 'Assistant',
                'description'  => 'NV oOS assistant for this session',
                'type'         => 'select',
                'currentValue' => (string) $assistantId,
                'options'      => $options,
            ),
        );
    }

    /**
     * @param array<string, mixed> $session
     */
    public function owned(AcpPrincipal $principal, array $session): bool
    {
        $principalId = (string) ( $session['principal_id'] ?? '' );
        $tenantId    = (string) ( $session['tenant_id'] ?? '' );

        return '' !== $principalId
            && hash_equals($principalId, $principal->id)
            && hash_equals($tenantId, $principal->tenantId);
    }

    /**
     * @return array<string, mixed>
     */
    private function ownedOrThrow(AcpPrincipal $principal, string $sessionId): array
    {
        $session = $this->store->find($sessionId);

        if (null === $session || ! $this->owned($principal, $session)) {
            throw AcpProtocolException::notFound('Resource not found', array('sessionId' => $sessionId));
        }

        return $session;
    }

    /**
     * Whether the principal may use an assistant.
     *
     * A credential bound to one assistant cannot select another; otherwise the
     * host assistant directory decides (estate-scoped).
     */
    public function assistantAllowed(AcpPrincipal $principal, int $assistantId): bool
    {
        if ($principal->assistantId > 0 && $principal->assistantId !== $assistantId) {
            return false;
        }

        if (null !== $this->assistants && null === $this->assistants->assistantConfig($assistantId)) {
            return false;
        }

        return true;
    }
}
