<?php

/**
 * `CompletionInterface` over the runtime's provider router.
 *
 * The router decides which provider answers, records health and, on failure,
 * retries a servable sibling model before failing over. Re-implementing that
 * here would diverge the moment the router's policy changes, so the adapter
 * calls the router and only normalises the response.
 *
 * The three provider clients already normalise to the OpenAI
 * `choices[0].message.content` shape (Anthropic and Gemini included), so one
 * extraction covers every provider. Content may be a list of parts
 * (Gemini/OpenAI gateways); the parts are flattened.
 *
 * `provider` and `model` are the route that was *requested*. A failover can
 * change the answering provider, and the router does not report which one
 * answered, so provenance is labelled as requested rather than asserted.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Provider;

use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Domain\Contract\CompletionInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;

final class ProviderRouterCompletion implements CompletionInterface
{
    public function __construct(
        private readonly ProviderRouter $router,
        private readonly SettingsStoreInterface $settings,
    ) {
    }

    public function complete(array $messages, array $options = array()): mixed
    {
        $client = $this->router->resolveForChat($options);

        $result = $this->router->chat($messages, $options);

        // An error object is the router's failure channel; pass it through.
        if (! is_array($result)) {
            return $result;
        }

        return array(
            'content'  => $this->content($result),
            'provider' => null === $client ? '' : $client->getProviderSlug(),
            'model'    => isset($options['model']) && is_string($options['model'])
                ? $options['model']
                : $this->settings->getDefaultModel(),
            'usage'    => is_array($result['usage'] ?? null) ? $result['usage'] : array(),
            'raw'      => $result,
        );
    }

    /**
     * The assistant text, flattening array content parts.
     *
     * @param array<string, mixed> $result Provider response.
     */
    private function content(array $result): string
    {
        $message = $result['choices'][0]['message'] ?? null;

        if (! is_array($message)) {
            return '';
        }

        $content = $message['content'] ?? '';

        if (is_string($content)) {
            return $content;
        }

        if (! is_array($content)) {
            return '';
        }

        $text = '';

        foreach ($content as $part) {
            if (is_string($part)) {
                $text .= $part;
                continue;
            }

            if (is_array($part) && isset($part['text']) && is_scalar($part['text'])) {
                $text .= (string) $part['text'];
            }
        }

        return $text;
    }
}
