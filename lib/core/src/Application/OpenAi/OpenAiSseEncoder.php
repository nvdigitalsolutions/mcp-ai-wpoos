<?php

/**
 * Encode OpenAI `chat.completion.chunk` frames.
 *
 * Two callers use this: a host replaying a non-streamed provider response as a
 * stream, and (once the host stream path lands) a host forwarding live deltas.
 * Both need the same frame shape, the same empty-`delta` object, and the same
 * `[DONE]` terminator.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\OpenAi;

final class OpenAiSseEncoder
{
    public const DONE = "data: [DONE]\n\n";

    /**
     * Encode one chunk payload as an SSE data frame.
     *
     * @param array<string, mixed> $chunk Chunk payload.
     */
    public function encode(array $chunk): string
    {
        return 'data: ' . json_encode(
            $chunk,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ) . "\n\n";
    }

    public function done(): string
    {
        return self::DONE;
    }

    /**
     * Build the frames for an already-assembled response.
     *
     * @param array<string, mixed> $response Normalised `chat.completion`.
     *
     * @return list<string> SSE frames, ending with `[DONE]`.
     */
    public function framesFromResponse(array $response, bool $includeUsage): array
    {
        $id      = is_string($response['id'] ?? null) && '' !== $response['id'] ? $response['id'] : 'chatcmpl-stream';
        $model   = is_string($response['model'] ?? null) ? $response['model'] : '';
        $created = isset($response['created']) && is_int($response['created']) ? $response['created'] : time();

        $frames   = array();
        $frames[] = $this->encode(
            $this->chunk($id, $model, $created, array( 'role' => 'assistant', 'content' => '' ), null)
        );

        $choices = is_array($response['choices'] ?? null) ? $response['choices'] : array();
        $choice  = is_array($choices[0] ?? null) ? $choices[0] : array();
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : array();

        $content = is_string($message['content'] ?? null) ? $message['content'] : '';

        if ('' !== $content) {
            $frames[] = $this->encode($this->chunk($id, $model, $created, array( 'content' => $content ), null));
        }

        return array_merge($frames, $this->tailFrames($response, $includeUsage, $id, $model, $created));
    }

    /**
     * Emit the frames that follow live content deltas.
     *
     * A live stream has already sent the role and content frames, so only the
     * tool calls, finish reason, usage chunk (when requested) and `[DONE]`
     * remain. The id/model/created triple is passed in so every frame of one
     * stream shares them, including when the provider returns a different id.
     *
     * @param array<string, mixed> $response Normalised `chat.completion`.
     *
     * @return list<string> SSE frames, ending with `[DONE]`.
     */
    public function tailFrames(
        array $response,
        bool $includeUsage,
        string $id,
        string $model,
        int $created,
    ): array {
        $choices = is_array($response['choices'] ?? null) ? $response['choices'] : array();
        $choice  = is_array($choices[0] ?? null) ? $choices[0] : array();
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : array();

        $toolCalls = is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : array();
        $delta     = array();

        foreach (array_values($toolCalls) as $index => $call) {
            if (! is_array($call)) {
                continue;
            }

            $function = is_array($call['function'] ?? null) ? $call['function'] : array();

            $delta[] = array(
                'index'    => $index,
                'id'       => is_string($call['id'] ?? null) ? $call['id'] : '',
                'type'     => 'function',
                'function' => array(
                    'name'      => is_string($function['name'] ?? null) ? $function['name'] : '',
                    'arguments' => is_string($function['arguments'] ?? null) ? $function['arguments'] : '{}',
                ),
            );
        }

        $frames = array();

        if (array() !== $delta) {
            $frames[] = $this->encode($this->chunk($id, $model, $created, array( 'tool_calls' => $delta ), null));
        }

        $finish = is_string($choice['finish_reason'] ?? null)
            ? $choice['finish_reason']
            : ( array() !== $toolCalls ? 'tool_calls' : 'stop' );

        $frames[] = $this->encode($this->chunk($id, $model, $created, array(), $finish));

        if ($includeUsage && is_array($response['usage'] ?? null)) {
            $frames[] = $this->encode(
                array(
                    'id'      => $id,
                    'object'  => 'chat.completion.chunk',
                    'created' => $created,
                    'model'   => $model,
                    'choices' => array(),
                    'usage'   => $response['usage'],
                )
            );
        }

        $frames[] = $this->done();

        return $frames;
    }

    /**
     * Build one chunk payload. An empty `delta` encodes as `{}`, not `[]`.
     *
     * @param array<string, mixed> $delta Delta payload.
     *
     * @return array<string, mixed>
     */
    public function chunk(
        string $id,
        string $model,
        int $created,
        array $delta,
        ?string $finishReason,
    ): array {
        return array(
            'id'      => $id,
            'object'  => 'chat.completion.chunk',
            'created' => $created,
            'model'   => $model,
            'choices' => array(
                array(
                    'index'         => 0,
                    'delta'         => array() === $delta ? new \stdClass() : $delta,
                    'finish_reason' => $finishReason,
                ),
            ),
        );
    }
}
