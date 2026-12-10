<?php

/**
 * Shared transport behaviour for the transactional-email clients.
 *
 * Three things every provider needs and none should re-invent: JSON decoding
 * that never throws on an error body, a classified refusal, and the settings
 * reads that keep the credential keys identical to WordPress.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\EmailMarketing;

use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

abstract class AbstractEmailClient
{
    public function __construct(
        protected readonly SettingsStoreInterface $settings,
        protected readonly HttpClientInterface $http,
    ) {
    }

    /**
     * A string setting, trimmed.
     */
    protected function setting(string $key, string $default = ''): string
    {
        $value = $this->settings->get($key, $default);

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    /**
     * Decode a response body as JSON, or return an empty array.
     *
     * Error bodies are not always JSON and a successful send sometimes has an
     * empty body, so a decode failure is not itself an error. The caller decides
     * from the status code.
     *
     * @return array<string, mixed>
     */
    protected function decode(HttpResponse $response): array
    {
        $body = trim($response->body);

        if ('' === $body) {
            return array();
        }

        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : array();
    }

    /**
     * A refused request, classified by status.
     *
     * The provider's own message wins over a generic one; the code names the
     * action the caller can take (reconnect, wait, fix the request).
     *
     * @param array<string, mixed> $decoded
     */
    protected function refusal(string $provider, HttpResponse $response, array $decoded): EmailMarketingApiException
    {
        $message = '';

        foreach (array('message', 'error', 'detail', 'ErrorMessage') as $key) {
            if (isset($decoded[$key]) && is_scalar($decoded[$key]) && '' !== trim((string) $decoded[$key])) {
                $message = trim((string) $decoded[$key]);
                break;
            }
        }

        if ('' === $message) {
            $message = sprintf('%s refused the request with HTTP %d.', ucfirst($provider), $response->statusCode);
        }

        $code = match (true) {
            401 === $response->statusCode => $provider . '_unauthorized',
            403 === $response->statusCode => $provider . '_forbidden',
            429 === $response->statusCode => $provider . '_rate_limited',
            400 === $response->statusCode,
            404 === $response->statusCode,
            422 === $response->statusCode => $provider . '_invalid_request',
            default => $provider . '_api_error',
        };

        return new EmailMarketingApiException($message, $code, $response->statusCode, $decoded);
    }

    /**
     * The missing-credential refusal.
     */
    protected function missingCredential(string $provider, string $what): EmailMarketingApiException
    {
        return new EmailMarketingApiException(
            sprintf('%s %s has not been configured.', ucfirst($provider), $what),
            $provider . '_missing_credentials',
            400
        );
    }

    /**
     * The missing-sender refusal.
     */
    protected function missingSender(string $provider): EmailMarketingApiException
    {
        return new EmailMarketingApiException(
            sprintf('A %s from email address must be configured before sending.', ucfirst($provider)),
            $provider . '_missing_sender',
            400
        );
    }

    /**
     * @return array<string, string>
     */
    protected function jsonHeaders(): array
    {
        return array(
            'accept'       => 'application/json',
            'content-type' => 'application/json',
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function jsonBody(array $payload): string
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return false === $encoded ? '{}' : $encoded;
    }
}
