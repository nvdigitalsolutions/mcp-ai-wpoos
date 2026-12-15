<?php

/**
 * ACP v1 wire shapes.
 *
 * Owns every v1-shaped payload the dispatcher returns: the initialize result,
 * auth method descriptors, SessionInfo objects and JSON-RPC error envelopes.
 * A future AcpProtocolV2 replaces this class without touching the session or
 * chat logic.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

final class AcpProtocolV1
{
    public const PROTOCOL_VERSION = 1;
    public const BRIDGE_VERSION = 1;
    public const AUTH_METHOD_CONNECT = 'nvoos-connect';
    public const AUTH_METHOD_SETUP = 'nvoos-setup';

    public function __construct(
        private readonly string $agentName = 'nv-oos',
        private readonly string $agentTitle = 'NV oOS',
        private readonly string $agentVersion = '1.0.0',
    ) {
    }

    /**
     * Build the v1 initialize result.
     *
     * Capabilities are advertised only when implemented: embedded context is
     * supported, images/audio are not, client MCP servers are not yet connected,
     * and the session list/delete/resume/close methods are implemented by the
     * dispatcher.
     *
     * @param array<string, mixed> $clientCapabilities ACP clientCapabilities from the request.
     * @return array<string, mixed>
     */
    public function initializeResult(array $clientCapabilities = array()): array
    {
        $terminal = isset($clientCapabilities['auth']['terminal']) && true === $clientCapabilities['auth']['terminal'];

        return array(
            'protocolVersion'   => self::PROTOCOL_VERSION,
            'agentCapabilities' => array(
                'loadSession'        => true,
                'promptCapabilities' => array(
                    'embeddedContext' => true,
                ),
                'sessionCapabilities' => array(
                    'list'   => new \stdClass(),
                    'delete' => new \stdClass(),
                    'resume' => new \stdClass(),
                    'close'  => new \stdClass(),
                ),
                'auth'               => array(
                    'logout' => new \stdClass(),
                ),
            ),
            'agentInfo'         => array(
                'name'    => $this->agentName,
                'title'   => $this->agentTitle,
                'version' => $this->agentVersion,
            ),
            'authMethods'       => $this->authMethods($terminal),
            '_meta'             => array(
                'nvoos' => array(
                    'bridgeVersion' => self::BRIDGE_VERSION,
                ),
            ),
        );
    }

    /**
     * Auth method descriptors.
     *
     * An `agent`-type method is always advertised (the registry validator does
     * not send `clientCapabilities.auth.terminal` and defaults untyped methods
     * to `agent`). The `terminal` method is advertised only when the client
     * explicitly supports terminal authentication.
     *
     * @return list<array<string, mixed>>
     */
    public function authMethods(bool $clientSupportsTerminalAuth = false): array
    {
        $methods = array(
            array(
                'id'          => self::AUTH_METHOD_CONNECT,
                'name'        => 'Connect an NV oOS site',
                'description' => 'Open a local page to enter your site URL and credential.',
                'type'        => 'agent',
            ),
        );

        if ($clientSupportsTerminalAuth) {
            $methods[] = array(
                'id'          => self::AUTH_METHOD_SETUP,
                'name'        => 'Set up from the terminal',
                'description' => 'Run the adapter setup flow in a terminal.',
                'type'        => 'terminal',
                'args'        => array('--setup'),
            );
        }

        return $methods;
    }

    /**
     * Map a session record to an ACP SessionInfo object.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    public function sessionInfo(array $record): array
    {
        $cwd        = isset($record['cwd']) && is_string($record['cwd']) && '' !== $record['cwd'] ? $record['cwd'] : '/';
        $updated_at = isset($record['updated_at']) ? (int) $record['updated_at'] : time();

        $info = array(
            'sessionId' => (string) ( $record['session_id'] ?? $record['id'] ?? '' ),
            'cwd'       => $cwd,
            'updatedAt' => gmdate('Y-m-d\TH:i:s\Z', $updated_at),
        );

        if (! empty($record['title']) && is_string($record['title'])) {
            $info['title'] = $record['title'];
        }

        return $info;
    }

    /**
     * JSON-RPC error envelope.
     *
     * @param mixed                $id
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function errorEnvelope(mixed $id, int $code, string $message, array $data = array()): array
    {
        $error = array(
            'code'    => $code,
            'message' => $message,
        );

        if (array() !== $data) {
            $error['data'] = $data;
        }

        return array(
            'jsonrpc' => '2.0',
            'id'      => $id,
            'error'   => $error,
        );
    }

    /**
     * JSON-RPC success envelope. Empty array results are emitted as `{}`.
     *
     * @param mixed $id
     * @param mixed $result
     * @return array<string, mixed>
     */
    public static function successEnvelope(mixed $id, mixed $result): array
    {
        if (array() === $result) {
            $result = new \stdClass();
        }

        return array(
            'jsonrpc' => '2.0',
            'id'      => $id,
            'result'  => $result,
        );
    }
}
