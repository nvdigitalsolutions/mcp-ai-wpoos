<?php

/**
 * ACP v1 JSON-RPC dispatcher (stateless, per request).
 *
 * Validates the JSON-RPC 2.0 envelope, enforces initialize ordering, routes the
 * ACP methods to the session manager, and returns a response envelope (or null
 * for notifications). `session/prompt` is intentionally absent: prompt turns
 * run on the host's streaming endpoint and are driven by AcpChatBridge.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

final class AcpJsonRpcDispatcher
{
    public function __construct(
        private readonly AcpSessionManager $sessions,
        private readonly AcpProtocolV1 $protocol = new AcpProtocolV1(),
        private readonly ?AcpChatBridge $bridge = null,
        private readonly AcpContentMapper $content = new AcpContentMapper(),
    ) {
    }

    /**
     * Dispatch one JSON-RPC message.
     *
     * @param array<string, mixed> $message Decoded JSON-RPC message.
     * @return array<string, mixed>|null Response envelope, or null for notifications.
     */
    public function dispatch(array $message, AcpConnectionContext $context): ?array
    {
        if (array() === $message || array_is_list($message)) {
            return AcpProtocolV1::errorEnvelope(null, -32600, 'Invalid Request: batch requests are not supported');
        }

        $isNotification = ! array_key_exists('id', $message);
        $id             = $message['id'] ?? null;

        if (! $isNotification && null !== $id && ! is_string($id) && ! is_int($id) && ! is_float($id)) {
            return AcpProtocolV1::errorEnvelope(null, -32600, 'Invalid Request: id must be a string, number or null');
        }

        try {
            if ('2.0' !== ( $message['jsonrpc'] ?? null )) {
                throw new AcpProtocolException(-32600, 'Invalid Request: jsonrpc must be "2.0"');
            }

            $method = $message['method'] ?? null;

            if (! is_string($method) || '' === $method) {
                throw new AcpProtocolException(-32600, 'Invalid Request: method is required');
            }

            $params = $message['params'] ?? array();

            if (! is_array($params)) {
                throw AcpProtocolException::invalidParams('Invalid params: params must be an object');
            }

            if (! $context->initialized && 'initialize' !== $method) {
                throw new AcpProtocolException(-32600, 'Invalid Request: initialize must be called first');
            }

            $result = $this->handleMethod($method, $params, $context);

            if ($isNotification) {
                return null;
            }

            return AcpProtocolV1::successEnvelope($id, $result);
        } catch (AcpProtocolException $e) {
            if ($isNotification) {
                return null;
            }

            return AcpProtocolV1::errorEnvelope($id, $e->jsonRpcCode, $e->getMessage(), $e->data);
        } catch (\Throwable $e) {
            if ($isNotification) {
                return null;
            }

            return AcpProtocolV1::errorEnvelope(
                $id,
                -32603,
                'Internal error: ' . AcpToolCallMapper::redactString($e->getMessage())
            );
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return mixed Result value (array/object) for success envelopes.
     */
    private function handleMethod(string $method, array $params, AcpConnectionContext $context): mixed
    {
        $principal = $context->principal;

        switch ($method) {
            case 'initialize':
                $clientCapabilities = isset($params['clientCapabilities']) && is_array($params['clientCapabilities'])
                    ? $params['clientCapabilities']
                    : array();

                return $this->protocol->initializeResult($clientCapabilities);

            case 'authenticate':
                $methodId = isset($params['methodId']) && is_string($params['methodId']) ? $params['methodId'] : '';

                if (AcpProtocolV1::AUTH_METHOD_CONNECT !== $methodId) {
                    throw AcpProtocolException::invalidParams(
                        'Unsupported authentication method',
                        array('methodId' => $methodId)
                    );
                }

                return array();

            case 'logout':
                return array();

            case 'session/new':
                return $this->handleSessionNew($params, $context);

            case 'session/load':
                return $this->handleSessionLoad($params, $principal);

            case 'session/list':
                return $this->handleSessionList($params, $principal);

            case 'session/delete':
                $this->sessions->delete($principal, $this->requireSessionId($params));
                return array();

            case 'session/resume':
                return $this->sessionResult($this->sessions->resume($principal, $this->requireSessionId($params)));

            case 'session/close':
                $this->sessions->close($principal, $this->requireSessionId($params));
                return array();

            case 'session/cancel':
                $this->sessions->cancel($principal, $this->requireSessionId($params));
                return array();

            case 'session/set_config_option':
                return $this->handleSetConfigOption($params, $principal);

            case 'session/prompt':
            case 'sessions/prompt':
                throw new AcpProtocolException(
                    -32601,
                    'Method not found: use the streaming prompt endpoint'
                );

            default:
                throw new AcpProtocolException(-32601, 'Method not found: ' . $method);
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function handleSessionNew(array $params, AcpConnectionContext $context): array
    {
        $cwd = isset($params['cwd']) && is_string($params['cwd']) ? $params['cwd'] : '';

        if ('' === $cwd || ! preg_match('#^(?:/|[A-Za-z]:[\\\\/])#', $cwd)) {
            throw AcpProtocolException::invalidParams('Invalid params: cwd must be an absolute path');
        }

        if (isset($params['mcpServers']) && (! is_array($params['mcpServers']) || array() !== $params['mcpServers'])) {
            throw AcpProtocolException::invalidParams('Invalid params: client MCP servers are not supported');
        }

        $assistantId = $this->assistantIdFromMeta($params);
        $title       = '';

        if (isset($params['_meta']['nvoos']['title']) && is_string($params['_meta']['nvoos']['title'])) {
            $title = \trim(\strip_tags($params['_meta']['nvoos']['title']));
            $title = \function_exists('mb_substr') ? \mb_substr($title, 0, 200) : \substr($title, 0, 200);
        }

        $session = $this->sessions->create($context->principal, $assistantId, $cwd, $title);

        return $this->sessionResult($session);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function handleSessionLoad(array $params, \Nvoos\Core\Domain\Entity\AcpPrincipal $principal): array
    {
        if (isset($params['mcpServers']) && (! is_array($params['mcpServers']) || array() !== $params['mcpServers'])) {
            throw AcpProtocolException::invalidParams('Invalid params: client MCP servers are not supported');
        }

        $session = $this->sessions->load($principal, $this->requireSessionId($params));

        $result = $this->sessionResult($session);

        $updates = $this->content->replayUpdates($this->sessions->history($session));
        $result['_meta'] = array(
            'nvoos' => array(
                'replay' => $updates,
            ),
        );

        return $result;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function handleSessionList(array $params, \Nvoos\Core\Domain\Entity\AcpPrincipal $principal): array
    {
        $cwd    = isset($params['cwd']) && is_string($params['cwd']) && '' !== $params['cwd'] ? $params['cwd'] : null;
        $cursor = isset($params['cursor']) && is_string($params['cursor']) && '' !== $params['cursor'] ? $params['cursor'] : null;
        $limit  = 50;

        if (isset($params['limit'])) {
            if (! is_int($params['limit'])) {
                throw AcpProtocolException::invalidParams('Invalid params: limit must be an integer');
            }

            $limit = \max(1, \min(100, $params['limit']));
        }

        $page = $this->sessions->list($principal, $cwd, $cursor, $limit);

        $sessions = array();

        foreach ($page['sessions'] ?? array() as $record) {
            if (is_array($record)) {
                $sessions[] = $this->protocol->sessionInfo($record);
            }
        }

        $result = array('sessions' => $sessions);

        if (! empty($page['nextCursor']) && is_string($page['nextCursor'])) {
            $result['nextCursor'] = $page['nextCursor'];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function handleSetConfigOption(array $params, \Nvoos\Core\Domain\Entity\AcpPrincipal $principal): array
    {
        $sessionId = $this->requireSessionId($params);
        $configId  = isset($params['configId']) && is_string($params['configId']) ? $params['configId'] : '';

        if ('assistant' !== $configId) {
            throw AcpProtocolException::invalidParams('Invalid params: unknown configId', array('configId' => $configId));
        }

        $value = $params['value'] ?? null;

        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        if (! is_int($value) || $value <= 0) {
            throw AcpProtocolException::invalidParams(
                'Invalid params: assistant value must be a positive integer',
                array('configId' => 'assistant')
            );
        }

        $session = $this->sessions->setAssistant($principal, $sessionId, $value);

        return array(
            'configOptions' => $this->sessions->configOptions($session),
        );
    }

    /**
     * @param array<string, mixed> $session
     * @return array<string, mixed>
     */
    private function sessionResult(array $session): array
    {
        $result = array(
            'sessionId' => (string) ( $session['session_id'] ?? '' ),
        );

        $configOptions = $this->sessions->configOptions($session);

        if (array() !== $configOptions) {
            $result['configOptions'] = $configOptions;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function requireSessionId(array $params): string
    {
        $sessionId = isset($params['sessionId']) && is_string($params['sessionId']) ? $params['sessionId'] : '';

        if ('' === $sessionId) {
            throw AcpProtocolException::invalidParams('Invalid params: sessionId is required');
        }

        return $sessionId;
    }

    /**
     * Read the assistant selector from `_meta.nvoos.assistant_id`.
     *
     * @param array<string, mixed> $params
     */
    private function assistantIdFromMeta(array $params): ?int
    {
        $meta = $params['_meta'] ?? null;

        if (! is_array($meta) || ! isset($meta['nvoos']) || ! is_array($meta['nvoos'])) {
            return null;
        }

        if (! array_key_exists('assistant_id', $meta['nvoos']) || null === $meta['nvoos']['assistant_id']) {
            return null;
        }

        $value = $meta['nvoos']['assistant_id'];

        if (! is_int($value) || $value < 0) {
            throw AcpProtocolException::invalidParams('Invalid params: _meta.nvoos.assistant_id must be a non-negative integer');
        }

        return $value > 0 ? $value : null;
    }
}
