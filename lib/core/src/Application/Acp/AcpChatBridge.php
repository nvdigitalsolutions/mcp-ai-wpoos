<?php

/**
 * Drives one ACP prompt turn through the ChatOrchestrator.
 *
 * Runs `ChatOrchestrator::handleChatStreaming()` with an AcpEventCapture so the
 * orchestrator's SSE events become ACP v1 `session/update` payloads on the
 * supplied emitter. Maps orchestrator status/error events to ACP stop reasons,
 * persists the user and assistant messages for `session/load` replay, and
 * propagates session cancellation through a CancellationToken probe.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

use Nvoos\Core\Application\Chat\ChatOrchestrator;
use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;
use Nvoos\Core\Domain\Entity\AcpPrincipal;
use Nvoos\Core\Domain\ValueObject\CancellationToken;

final class AcpChatBridge
{
    public function __construct(
        private readonly AcpSessionManager $sessions,
        private readonly ?ChatOrchestrator $orchestrator = null,
        private readonly ?AssistantDirectoryInterface $assistants = null,
        private readonly AcpContentMapper $contentMapper = new AcpContentMapper(),
        private readonly AcpToolCallMapper $toolCallMapper = new AcpToolCallMapper(),
        private readonly float $turnDeadlineSeconds = 300.0,
    ) {
    }

    /**
     * Run one prompt turn for an owned session.
     *
     * @param array<string, mixed> $session     Session record (already ownership-checked by the caller).
     * @param list<mixed>          $promptBlocks ACP ContentBlock list.
     * @param callable(array<string, mixed>): void $emit Receives each SessionUpdate object.
     *
     * @return array{stopReason: string, messageId: string, text: string, error?: array<string, string>}
     */
    public function run(
        array $session,
        AcpPrincipal $principal,
        array $promptBlocks,
        callable $emit,
        ?CancellationToken $cancellation = null,
    ): array {
        if (null === $this->orchestrator) {
            throw new \RuntimeException('ACP chat bridge is not configured with a ChatOrchestrator.');
        }

        $sessionId = (string) ( $session['session_id'] ?? '' );

        if ('' === $sessionId) {
            throw AcpProtocolException::invalidParams('Invalid params: session is missing an id');
        }

        $mapped     = $this->contentMapper->fromPromptBlocks($promptBlocks);
        $userText   = $mapped['text'];
        $userMsgId  = 'msg_user_' . \bin2hex(\random_bytes(8));
        $assistantMessageId = 'msg_agent_' . \bin2hex(\random_bytes(8));

        $this->sessions->clearCancel($sessionId);

        $this->sessions->appendMessage($session, array(
            'id'        => $userMsgId,
            'role'      => 'user',
            'content'   => $userText,
            'timestamp' => \time(),
        ));

        $messages = $this->buildMessages($session, $mapped['messages']);

        $assistantId = isset($session['assistant_id']) ? (int) $session['assistant_id'] : 0;
        $assistantConfig = array();

        if (null !== $this->assistants && $assistantId > 0) {
            $assistantConfig = $this->assistants->assistantConfig($assistantId) ?? array();
        }

        $probe = function () use ($sessionId): bool {
            return $this->sessions->isCancelled($sessionId);
        };

        $token = null !== $cancellation
            ? new CancellationToken($cancellation, $probe)
            : CancellationToken::withDeadline($this->turnDeadlineSeconds, null, $probe);

        $state = array(
            'message_id'          => $assistantMessageId,
            'chunks'              => false,
            'text'                => '',
            'stop_reason'         => null,
            'error'               => null,
            'pending_start_names' => array(),
            'last_tool_id'        => '',
        );

        $capture = new AcpEventCapture(
            function (string $event, mixed $data) use (&$state, $emit, $sessionId): void {
                $this->translateEvent($sessionId, $event, $data, $state, $emit);
            }
        );

        // Redirect this turn's orchestrator events into the capture, restoring
        // the previous handler even when the turn throws.
        $orchestrator = $this->orchestrator;
        $previousSse  = $orchestrator->sseHandler();
        $orchestrator->setSseHandler($capture);

        try {
            $result = $orchestrator->handleChatStreaming(
                $messages,
                $assistantConfig,
                $principal->userId,
                $assistantId,
                array(
                    'tool_context' => array('acp_session_id' => $sessionId),
                ),
                $token,
            );
        } finally {
            $orchestrator->setSseHandler($previousSse);
        }

        $stopReason = $state['stop_reason'];

        if (null === $stopReason) {
            $cancelled = ! empty($result['cancelled']);
            $stopReason = $cancelled ? AcpStopReason::CANCELLED : AcpStopReason::END_TURN;
        }

        $finalText = (string) $state['text'];
        $responseText = $this->extractResponseText($result['response'] ?? null);

        if ('' === $finalText && '' !== $responseText) {
            $finalText = $responseText;

            if (! $state['chunks']) {
                ( $emit )( $this->contentMapper->agentMessageUpdate($state['message_id'], $finalText) );
                $state['chunks'] = true;
            }
        }

        if ('' !== trim($finalText)) {
            $this->sessions->appendMessage($session, array(
                'id'        => $state['message_id'],
                'role'      => 'assistant',
                'content'   => $finalText,
                'timestamp' => \time(),
            ));
        }

        $this->sessions->clearCancel($sessionId);

        $out = array(
            'stopReason' => $stopReason,
            'messageId'  => $state['message_id'],
            'text'       => $finalText,
        );

        if (is_array($state['error'])) {
            $out['error'] = $state['error'];
        }

        return $out;
    }

    /**
     * Build the orchestrator message list from stored session history.
     *
     * @param array<string, mixed>             $session
     * @param array<int, array<string, mixed>> $fallbackMessages
     * @return array<int, array<string, mixed>>
     */
    private function buildMessages(array $session, array $fallbackMessages): array
    {
        $messages = array();

        foreach ($this->sessions->history($session) as $record) {
            if (! is_array($record)) {
                continue;
            }

            $role = isset($record['role']) && is_string($record['role']) ? $record['role'] : '';

            if ('user' !== $role && 'assistant' !== $role) {
                continue;
            }

            $content = $this->contentMapper->textFromMessageContent($record['content'] ?? '');

            if ('' === \trim($content)) {
                continue;
            }

            $messages[] = array(
                'role'    => $role,
                'content' => $content,
            );
        }

        return array() !== $messages ? $messages : $fallbackMessages;
    }

    /**
     * @param array<string, mixed> $state
     * @param callable(array<string, mixed>): void $emit
     */
    private function translateEvent(string $sessionId, string $event, mixed $data, array &$state, callable $emit): void
    {
        if (! is_array($data)) {
            $data = array();
        }

        switch ($event) {
            case 'status':
                $type = isset($data['type']) && is_string($data['type']) ? $data['type'] : '';
                $reason = AcpStopReason::fromStatusType($type);

                if (null !== $reason) {
                    $state['stop_reason'] = $reason;
                }
                return;

            case 'error':
                $code = isset($data['code']) && is_string($data['code']) ? $data['code'] : 'error';
                $state['stop_reason'] = AcpStopReason::fromErrorCode($code);
                $state['error'] = array(
                    'code'    => $code,
                    'message' => isset($data['message']) && is_string($data['message']) ? $data['message'] : 'Provider error',
                );
                return;

            case 'message':
                $delta = $data['choices'][0]['delta']['content'] ?? null;

                if (is_string($delta) && '' !== $delta) {
                    $state['chunks'] = true;
                    $state['text'] .= $delta;
                    ( $emit )( $this->contentMapper->agentMessageUpdate($state['message_id'], $delta) );
                    return;
                }

                if (array_key_exists('data', $data) || array_key_exists('response', $data)) {
                    $final = $this->extractFinalText($data);

                    if (! $state['chunks'] && '' !== $final) {
                        $state['chunks'] = true;
                        $state['text'] = $final;
                        ( $emit )( $this->contentMapper->agentMessageUpdate($state['message_id'], $final) );
                    }
                }
                return;

            case 'tool_execution':
                $this->translateToolEvent($sessionId, $data, $state, $emit);
                return;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $state
     * @param callable(array<string, mixed>): void $emit
     */
    private function translateToolEvent(string $sessionId, array $data, array &$state, callable $emit): void
    {
        $type = isset($data['type']) && is_string($data['type']) ? $data['type'] : '';

        if ('start' === $type) {
            $tools = isset($data['tools']) && is_array($data['tools']) ? $data['tools'] : array();
            $state['pending_start_names'] = array_values(array_filter($tools, 'is_string'));
            return;
        }

        if ('tool_start' === $type) {
            $name = isset($data['tool_name']) && is_string($data['tool_name']) ? $data['tool_name'] : '';
            $id   = isset($data['tool_id']) && is_string($data['tool_id']) ? $data['tool_id'] : '';

            if ('' === $name && array() !== $state['pending_start_names']) {
                $name = (string) array_shift($state['pending_start_names']);
            } elseif ('' !== $name && array() !== $state['pending_start_names']) {
                $index = array_search($name, $state['pending_start_names'], true);
                if (false !== $index) {
                    unset($state['pending_start_names'][ $index ]);
                    $state['pending_start_names'] = array_values($state['pending_start_names']);
                }
            }

            if ('' === $id) {
                $id = 'call_' . \substr(\hash('sha256', $sessionId . '|' . $name . '|' . \microtime(true) . '|' . \random_int(0, PHP_INT_MAX)), 0, 12);
            }

            $arguments = isset($data['arguments']) && is_array($data['arguments']) ? $data['arguments'] : array();

            ( $emit )( $this->toolCallMapper->createCall($id, $name, 'pending', $arguments) );
            ( $emit )( $this->toolCallMapper->statusUpdate($id, 'in_progress') );

            $state['last_tool_id'] = $id;
            return;
        }

        if ('tool_result' === $type) {
            $name   = isset($data['tool_name']) && is_string($data['tool_name']) ? $data['tool_name'] : '';
            $id     = isset($data['tool_id']) && is_string($data['tool_id']) && '' !== $data['tool_id']
                ? $data['tool_id']
                : (string) $state['last_tool_id'];
            $result = isset($data['result']) && is_string($data['result']) ? $data['result'] : '';
            $status = 'error' === ( $data['outcome'] ?? '' ) ? 'failed' : 'completed';

            if ('' === $id) {
                $id = 'call_' . \substr(\hash('sha256', $sessionId . '|' . $name . '|' . \microtime(true)), 0, 12);
            }

            ( $emit )( $this->toolCallMapper->resultUpdate($id, $result, $status) );
            return;
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function extractFinalText(array $payload): string
    {
        foreach (array('data', 'response') as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $text = $this->extractResponseText($payload[ $key ]);

            if ('' !== $text) {
                return $text;
            }
        }

        return '';
    }

    /**
     * Extract choices[0].message.content from a provider response shape.
     *
     * @param mixed $response
     */
    private function extractResponseText(mixed $response): string
    {
        if (is_string($response)) {
            return $response;
        }

        if (! is_array($response)) {
            return '';
        }

        $content = $response['choices'][0]['message']['content'] ?? null;

        if (is_string($content)) {
            return $content;
        }

        if (is_array($content)) {
            return $this->contentMapper->textFromMessageContent($content);
        }

        return '';
    }
}
