<?php

/**
 * Unsloth provider client (local AI).
 *
 * OpenAI-compatible API exposed by Unsloth Studio / `unsloth run` on localhost.
 * An API key is required by default; the key is created in Unsloth → Settings → API.
 * Default endpoint: http://localhost:8888/v1.
 *
 * Payload safety: the server-side tool-execution flag (`enable_tools`) is always
 * false unless explicitly opted in through the `enable_server_tools` option;
 * `enabled_tools` and `session_id` are never emitted.
 *
 * @package Nvoos\Core
 * @since   3.9.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Provider;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;

class UnslothClient extends OpenAiCompatibleClient
{
    public function __construct(
        SettingsStoreInterface $settings,
        HttpClientInterface $http,
        ErrorFactoryInterface $errors,
    ) {
        parent::__construct($settings, $http, $errors);
        $this->providerSlug = 'unsloth';
    }

    protected function getDefaultBaseUrl(): string
    {
        return 'http://localhost:8888/v1';
    }

    /**
     * Normalise the configured endpoint so both root and `/v1` URLs work.
     */
    protected function getBaseUrl(): string
    {
        $url = $this->settings->getApiBaseUrl($this->providerSlug);

        if (! is_string($url)) {
            return $this->getDefaultBaseUrl();
        }

        $url = rtrim(trim($url), '/');

        if ('' === $url) {
            return $this->getDefaultBaseUrl();
        }

        if ('/v1' === substr($url, -3)) {
            return $url;
        }

        return $url . '/v1';
    }

    /**
     * Resolve the model id: option → configured `unsloth_model` → `default`.
     *
     * @param array<string, mixed> $options Request options.
     */
    protected function resolveModel(array $options): string
    {
        if (! empty($options['model'])) {
            return (string) $options['model'];
        }

        $configured = $this->settings->get('unsloth_model', '');

        if (is_string($configured) && '' !== trim($configured)) {
            return trim($configured);
        }

        return 'default';
    }

    /**
     * Apply Unsloth's safety and thinking-mode payload fields.
     *
     * @param array<string, mixed> $payload Request payload.
     * @param array<string, mixed> $options Request options.
     * @return array<string, mixed>
     */
    protected function applyProviderPayloadOptions(array $payload, array $options): array
    {
        $payload['enable_tools'] = (bool) ( $options['enable_server_tools'] ?? false );

        $thinking = null;

        if (isset($options['enable_thinking']) && is_bool($options['enable_thinking'])) {
            $thinking = $options['enable_thinking'];
        } elseif (isset($options['thinking_mode']) && is_string($options['thinking_mode'])) {
            $mode = strtolower($options['thinking_mode']);

            if ('on' === $mode) {
                $thinking = true;
            } elseif ('off' === $mode) {
                $thinking = false;
            }
        }

        if (null !== $thinking) {
            $payload['enable_thinking'] = $thinking;
        }

        unset($payload['enabled_tools'], $payload['session_id']);

        return $payload;
    }

    /**
     * Map Unsloth HTTP errors to provider-specific core error codes.
     *
     * @param int    $statusCode HTTP status.
     * @param string $body       Raw response body.
     */
    protected function parseError(int $statusCode, string $body): mixed
    {
        $data    = json_decode($body, true);
        $message = is_array($data) && isset($data['error']['message']) && is_string($data['error']['message'])
            ? $data['error']['message']
            : 'Unsloth API returned status ' . $statusCode;

        if (429 === $statusCode) {
            return $this->errors->rateLimited($message);
        }

        if (401 === $statusCode || 403 === $statusCode) {
            return $this->errors->create(
                'unsloth_unauthorized',
                'Unsloth rejected the API key. Create or copy a key in Unsloth → Settings → API and retry.',
                array( 'status' => $statusCode ),
            );
        }

        if (404 === $statusCode) {
            return $this->errors->create(
                'unsloth_not_found',
                'Unsloth endpoint returned 404. Check the host, port and /v1 path.',
                array( 'status' => $statusCode ),
            );
        }

        if (408 === $statusCode || 504 === $statusCode) {
            return $this->errors->create(
                'unsloth_timeout',
                'Unsloth did not answer in time. The model may still be loading.',
                array( 'status' => $statusCode ),
            );
        }

        if ($statusCode >= 500 || false !== stripos($body, 'Lost connection to the model server')) {
            return $this->errors->create(
                'unsloth_server_error',
                'Unsloth model server stopped or crashed. Reload the model and retry.',
                array( 'status' => $statusCode ),
            );
        }

        if (400 === $statusCode) {
            return $this->errors->create(
                'unsloth_bad_request',
                mb_substr($message, 0, 300),
                array( 'status' => $statusCode ),
            );
        }

        return parent::parseError($statusCode, $body);
    }
}
