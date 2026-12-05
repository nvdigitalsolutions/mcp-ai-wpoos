<?php

/**
 * Dispatch an assistant-mode OpenAI request through the chat orchestrator.
 *
 * Assistant mode is the second contract on the same facade: the caller selects
 * an NV oOS assistant (`nvoos/assistant/<id>`) and NV oOS owns the tool loop.
 * Incoming `tools` are ignored — the assistant's configured tools are the only
 * ones that can run, and its tool calls are internal, never returned to the
 * caller.
 *
 * The assistant is buffered rather than token-streamed: the orchestrator can
 * run several provider turns and tools before the final answer exists, so the
 * only content the facade can honestly stream is the answer itself. The stream
 * therefore opens with the role frame, runs the turn, then emits the answer,
 * finish reason, usage (when requested) and `[DONE]`. That keeps one frame
 * contract for both modes without interleaving NV oOS progress events into an
 * OpenAI stream.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\OpenAi;

use Nvoos\Core\Application\Chat\ChatOrchestrator;
use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;

final readonly class OpenAiAssistantDispatcher
{
    public function __construct(
        private ChatOrchestrator $orchestrator,
        private AssistantDirectoryInterface $assistants,
        private ErrorFactoryInterface $errors,
    ) {
    }

    /**
     * Check the selector and the credential binding before any provider call.
     *
     * Hosts that stream call this before opening the transport, so a 400/403/
     * 404 is an HTTP response rather than an error frame inside a 200 stream.
     *
     * @param OpenAiChatRequest $request           Parsed request.
     * @param int               $boundAssistantId Assistant the credential is bound to (0 = unbound).
     *
     * @return mixed The host error object, or null when the turn can run.
     */
    public function validate(OpenAiChatRequest $request, int $boundAssistantId = 0): mixed
    {
        if (OpenAiChatRequest::MODE_ASSISTANT !== $request->mode) {
            return $this->errors->create(
                'raw_mode_required',
                'This dispatcher serves nvoos/assistant/<id> selectors only.',
                array( 'status' => 400 )
            );
        }

        $assistantId = (int) $request->assistantId;

        if ($boundAssistantId > 0 && $boundAssistantId !== $assistantId) {
            return $this->errors->create(
                'assistant_mismatch',
                sprintf(
                    'The credential is bound to assistant %d and cannot act as assistant %d.',
                    $boundAssistantId,
                    $assistantId
                ),
                array(
                    'status'       => 403,
                    'assistant_id' => $assistantId,
                )
            );
        }

        if (null === $this->assistants->assistantConfig($assistantId)) {
            return $this->errors->create(
                'assistant_not_found',
                sprintf('The assistant "%d" was not found in this estate.', $assistantId),
                array(
                    'status'       => 404,
                    'assistant_id' => $assistantId,
                )
            );
        }

        return null;
    }

    /**
     * Run the assistant's agentic loop and present the answer as an OpenAI body.
     *
     * @param OpenAiChatRequest $request           Parsed request.
     * @param int               $userId            Caller (0 = guest).
     * @param int               $boundAssistantId Assistant the credential is bound to (0 = unbound).
     *
     * @return array<string, mixed>|mixed Normalised `chat.completion`, or the host error object.
     */
    public function dispatch(OpenAiChatRequest $request, int $userId = 0, int $boundAssistantId = 0): mixed
    {
        $invalid = $this->validate($request, $boundAssistantId);

        if (null !== $invalid) {
            return $invalid;
        }

        $assistantId = (int) $request->assistantId;
        $config      = $this->assistants->assistantConfig($assistantId);

        // validate() has already answered 404; this guard keeps the dispatcher
        // total if a host's directory changes between the two reads.
        if (null === $config) {
            return $this->errors->create(
                'assistant_not_found',
                sprintf('The assistant "%d" was not found in this estate.', $assistantId),
                array(
                    'status'       => 404,
                    'assistant_id' => $assistantId,
                )
            );
        }

        try {
            $result = $this->orchestrator->handleChat(
                messages: $request->messages,
                assistantConfig: $config,
                userId: $userId,
                assistantId: $assistantId,
                options: self::optionsFor($request),
            );
        } catch (\Throwable) {
            return $this->errors->create(
                'orchestrator_failed',
                'The assistant could not complete this turn.',
                array( 'status' => 500 )
            );
        }

        $response = is_array($result) ? ( $result['response'] ?? null ) : null;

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

        return $this->present(
            $response,
            $request,
            $assistantId,
            isset($result['iterations']) && is_numeric($result['iterations']) ? (int) $result['iterations'] : 0
        );
    }

    /**
     * Stream an assistant turn as OpenAI chunk frames.
     *
     * @param OpenAiChatRequest     $request           Parsed request.
     * @param callable(string): void $emit             Receives each SSE frame in order.
     * @param int                   $userId            Caller (0 = guest).
     * @param int                   $boundAssistantId Assistant the credential is bound to (0 = unbound).
     *
     * @return array<string, mixed>|mixed The normalised body, or the host error object.
     */
    public function stream(
        OpenAiChatRequest $request,
        callable $emit,
        int $userId = 0,
        int $boundAssistantId = 0,
    ): mixed {
        $encoder = new OpenAiSseEncoder();
        $id      = 'chatcmpl-' . bin2hex(random_bytes(12));
        $created = time();

        // Open the transport before the loop runs: an assistant that executes
        // tools can take several seconds, and an SSE client that has seen no
        // bytes may give up before the answer exists.
        $emit(
            $encoder->encode(
                $encoder->chunk($id, $request->model, $created, array( 'role' => 'assistant', 'content' => '' ), null)
            )
        );

        $body = $this->dispatch($request, $userId, $boundAssistantId);

        if ($this->errors->isError($body)) {
            $mapped = OpenAiError::fromError($body, $this->errors);

            $emit($encoder->encode($mapped['body']));
            $emit($encoder->done());

            return $body;
        }

        /** @var array<string, mixed> $body */
        $choices = isset($body['choices']) && is_array($body['choices']) ? $body['choices'] : array();
        $choice  = isset($choices[0]) && is_array($choices[0]) ? $choices[0] : array();
        $message = isset($choice['message']) && is_array($choice['message']) ? $choice['message'] : array();
        $content = $message['content'] ?? '';

        if (is_string($content) && '' !== $content) {
            $chunk = $encoder->chunk($id, $request->model, $created, array( 'content' => $content ), null);

            $emit($encoder->encode($chunk));
        }

        foreach ($encoder->tailFrames($body, $request->includeUsage, $id, $request->model, $created) as $frame) {
            $emit($frame);
        }

        return $body;
    }

    /**
     * Provider options for an assistant turn.
     *
     * `tools` and `tool_choice` are deliberately absent: the assistant owns its
     * tool loop, and the orchestrator replaces whatever it receives with the
     * assistant's resolved tool definitions anyway.
     *
     * @return array<string, mixed>
     */
    public static function optionsFor(OpenAiChatRequest $request): array
    {
        $options = $request->providerOptions;

        unset($options['tools'], $options['tool_choice'], $options['provider'], $options['model']);

        return $options;
    }

    /**
     * Whether the caller sent tools that assistant mode will ignore.
     */
    public static function toolsWereSent(OpenAiChatRequest $request): bool
    {
        return array() !== $request->tools;
    }

    /**
     * Present the orchestrator's final provider response as a `chat.completion`.
     *
     * @param array<string, mixed> $response    Final provider response.
     * @param int                  $assistantId Assistant that ran.
     * @param int                  $iterations  Agentic iterations used.
     *
     * @return array<string, mixed>
     */
    private function present(
        array $response,
        OpenAiChatRequest $request,
        int $assistantId,
        int $iterations,
    ): array {
        $body = OpenAiChatResponse::fromProviderResponse($response, $request);

        // Assistant tool calls are internal. If the loop stopped at its
        // iteration cap, the final turn can still carry them; exposing those
        // names would invite the caller to execute NV oOS tools it cannot see.
        $choices = isset($body['choices']) && is_array($body['choices']) ? $body['choices'] : array();
        $choice  = isset($choices[0]) && is_array($choices[0]) ? $choices[0] : null;

        if (null !== $choice) {
            $message = isset($choice['message']) && is_array($choice['message']) ? $choice['message'] : array();

            unset($message['tool_calls']);

            $choice['message'] = $message;

            if ('tool_calls' === ( $choice['finish_reason'] ?? '' )) {
                $choice['finish_reason'] = 'stop';
            }

            $body['choices'][0] = $choice;
        }

        $nvoos = isset($body['nvoos']) && is_array($body['nvoos']) ? $body['nvoos'] : array();

        $nvoos['assistant_id'] = $assistantId;
        $nvoos['iterations']   = $iterations;

        if (self::toolsWereSent($request)) {
            $nvoos['tools_ignored'] = true;
        }

        $body['nvoos'] = $nvoos;

        return $body;
    }
}
