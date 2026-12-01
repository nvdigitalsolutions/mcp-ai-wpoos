<?php

/**
 * NV oOS Cloud provider client.
 *
 * Hosted, OpenAI-compatible inference served by the NV oOS Cloud Worker
 * (`https://nvoos.cloud/v1`). Requests are routed through Cloudflare AI
 * Gateway to OpenRouter and the underlying model provider.
 *
 * Two differences from a plain OpenAI-compatible endpoint:
 *
 *   1. The bearer token is a per-site connect token (`nvc_…`), not a
 *      provider API key.
 *   2. Every request must carry `X-NV-Site-Url`, and the Worker refuses
 *      requests whose origin does not match the origin the token was
 *      issued for.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Provider;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;

class NvCloudClient extends OpenAiCompatibleClient
{
    /**
     * @param string $fallbackSiteUrl Origin used when `nvcloud_site_url` is
     *                                empty. The Laravel adapter passes
     *                                `config('app.url')`; other hosts may
     *                                omit it and rely on the setting.
     */
    public function __construct(
        SettingsStoreInterface $settings,
        HttpClientInterface $http,
        ErrorFactoryInterface $errors,
        private readonly string $fallbackSiteUrl = '',
    ) {
        parent::__construct($settings, $http, $errors);
        $this->providerSlug = 'nvcloud';
    }

    protected function getDefaultBaseUrl(): string
    {
        return 'https://nvoos.cloud/v1';
    }

    /**
     * Prefer the provider-specific model setting, then the deployment
     * default. The generic OpenAI-compatible resolver only knows the
     * latter, which would make the `nvcloud_model` control inert.
     *
     * @param array<string, mixed> $options
     */
    protected function resolveModel(array $options): string
    {
        if (!empty($options['model'])) {
            return (string) $options['model'];
        }

        $model = \trim((string) $this->settings->get('nvcloud_model', ''));

        return '' !== $model ? $model : parent::resolveModel($options);
    }

    /**
     * Add the origin-bound header the Worker requires.
     *
     * @return array<string, string>
     */
    protected function buildAuthHeaders(string $apiKey): array
    {
        $headers = parent::buildAuthHeaders($apiKey);

        $configured = (string) $this->settings->get('nvcloud_site_url', '');
        $site       = $this->normalizeSiteUrl($configured);

        if ('' === $site) {
            $site = $this->normalizeSiteUrl($this->fallbackSiteUrl);
        }

        if ('' !== $site) {
            $headers['X-NV-Site-Url'] = $site;
        }

        return $headers;
    }

    /**
     * Mirror the Worker's `normalizeSiteUrl()`: scheme + host (with a
     * non-default port), lower-cased, path and query stripped.
     */
    private function normalizeSiteUrl(string $url): string
    {
        $parts = \parse_url(\trim($url));

        if (!\is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        $scheme = \strtolower((string) $parts['scheme']);
        if ('http' !== $scheme && 'https' !== $scheme) {
            return '';
        }

        $host = \strtolower((string) $parts['host']);
        $port = isset($parts['port']) ? (int) $parts['port'] : null;

        // WHATWG URL (and the Worker) drops the scheme's default port.
        if (('https' === $scheme && 443 === $port) || ('http' === $scheme && 80 === $port)) {
            $port = null;
        }

        return $scheme . '://' . $host . (null !== $port ? ':' . $port : '');
    }
}
