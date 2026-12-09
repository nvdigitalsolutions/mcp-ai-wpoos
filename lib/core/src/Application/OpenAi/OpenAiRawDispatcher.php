<?php

/**
 * Dispatch a raw OpenAI request to the estate's provider router.
 *
 * Raw mode is a transparent model gateway: the caller keeps the tool loop, the
 * facade forwards `tools` and returns the provider's `tool_calls`. There is no
 * assistant, no server-side tool execution, and no prompt injection from the
 * facade.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\OpenAi;

use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\ModelRoutingCatalogueInterface;

final readonly class OpenAiRawDispatcher
{
    public function __construct(
        private ProviderRouter $router,
        private ErrorFactoryInterface $errors,
        private ?ModelRoutingCatalogueInterface $catalogue = null,
    ) {
    }

    /**
     * Send a validated request through the router.
     *
     * @return array<string, mixed>|mixed The provider response, or the host's error object.
     */
    public function dispatch(OpenAiChatRequest $request): mixed
    {
        $error = $this->validate($request);

        if (null !== $error) {
            return $error;
        }

        $response = $this->router->chat($request->messages, self::optionsFor($request), array());

        if ($this->errors->isError($response)) {
            return $response;
        }

        if (! is_array($response)) {
            return $this->errors->create(
                'provider_bad_response',
                'The provider returned an unexpected response.',
                array( 'status' => 502 )
            );
        }

        /** @var array<string, mixed> $response */
        return $response;
    }

    /**
     * Check mode, provider and catalogue before any provider call.
     *
     * Hosts that stream call this before opening the transport, so a 400/404 is
     * an HTTP response rather than an error frame inside a 200 stream.
     *
     * @return mixed The host error object, or null when the request can be sent.
     */
    public function validate(OpenAiChatRequest $request): mixed
    {
        if (OpenAiChatRequest::MODE_RAW !== $request->mode) {
            return $this->errors->create(
                'assistant_mode_unavailable',
                'Assistant mode is not enabled on this endpoint. Use nvoos/<provider>/<model>.',
                array( 'status' => 400 )
            );
        }

        if (! $this->router->has($request->provider)) {
            return $this->errors->create(
                'model_not_found',
                sprintf('The provider "%s" is not configured.', $request->provider),
                array(
                    'status'   => 404,
                    'provider' => $request->provider,
                )
            );
        }

        if (
            null !== $this->catalogue
            && false === $this->catalogue->serves($request->provider, $request->providerModel)
        ) {
            return $this->errors->create(
                'model_not_found',
                sprintf('The model "%s" is not served by "%s".', $request->providerModel, $request->provider),
                array(
                    'status'   => 404,
                    'provider' => $request->provider,
                    'model'    => $request->providerModel,
                )
            );
        }

        return null;
    }

    /**
     * Build the provider options for a validated raw request.
     *
     * @return array<string, mixed>
     */
    public static function optionsFor(OpenAiChatRequest $request): array
    {
        $options = $request->providerOptions;
        $options['provider'] = $request->provider;
        $options['model']    = $request->providerModel;

        if (array() !== $request->tools) {
            $options['tools'] = $request->tools;
        }

        if (null !== $request->toolChoice) {
            $options['tool_choice'] = $request->toolChoice;
        }

        return $options;
    }
}
