<?php

/**
 * Live OpenAI chunk streaming over a provider stream.
 *
 * Both hosts use this once a request has been validated: the emitter writes
 * each frame as it is produced, the provider's text deltas become `content`
 * chunks, and the assembled response supplies the tool-call, finish and usage
 * frames. A provider failure after the transport opened becomes one error
 * frame followed by `[DONE]`, because the status line is already committed.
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

final readonly class OpenAiLiveStreamer
{
    public function __construct(
        private ProviderRouter $router,
        private ErrorFactoryInterface $errors,
    ) {
    }

    /**
     * Stream a validated raw request.
     *
     * @param callable(string): void $emit Receives each SSE frame in order.
     *
     * @return array<string, mixed>|mixed The assembled provider response, or the host error object.
     */
    public function stream(OpenAiChatRequest $request, callable $emit): mixed
    {
        $encoder = new OpenAiSseEncoder();
        $id      = 'chatcmpl-' . bin2hex(random_bytes(12));
        $created = time();
        $model   = $request->model;

        $emit(
            $encoder->encode(
                $encoder->chunk($id, $model, $created, array( 'role' => 'assistant', 'content' => '' ), null)
            )
        );

        $options = OpenAiRawDispatcher::optionsFor($request);

        if ($request->includeUsage) {
            $options['stream_options'] = array( 'include_usage' => true );
        }

        $result = $this->router->stream(
            $request->messages,
            $options,
            array(),
            static function (string $token) use ($emit, $encoder, $id, $model, $created): void {
                if ('' === $token) {
                    return;
                }

                $emit($encoder->encode($encoder->chunk($id, $model, $created, array( 'content' => $token ), null)));
            },
        );

        if ($this->errors->isError($result)) {
            $this->emitError($emit, $encoder, $result);

            return $result;
        }

        if (! is_array($result)) {
            $error = $this->errors->create(
                'provider_bad_response',
                'The provider returned an unexpected response.',
                array( 'status' => 502 )
            );

            $this->emitError($emit, $encoder, $error);

            return $error;
        }

        foreach ($encoder->tailFrames($result, $request->includeUsage, $id, $model, $created) as $frame) {
            $emit($frame);
        }

        /** @var array<string, mixed> $result */
        return $result;
    }

    /**
     * Emit one OpenAI error frame and terminate the stream.
     *
     * OpenAI SDKs look for an `error` key on a chunk and raise, so a late
     * failure is still visible to the caller instead of a silent truncation.
     *
     * @param callable(string): void $emit Emitter.
     */
    private function emitError(callable $emit, OpenAiSseEncoder $encoder, mixed $error): void
    {
        $mapped = OpenAiError::fromError($error, $this->errors);

        $emit($encoder->encode($mapped['body']));
        $emit($encoder->done());
    }
}
