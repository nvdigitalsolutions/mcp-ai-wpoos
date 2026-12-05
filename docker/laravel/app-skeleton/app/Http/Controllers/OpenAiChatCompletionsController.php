<?php

namespace App\Http\Controllers;

use App\Support\ActivityRecorder;
use App\Support\Budgets\BudgetExceededException;
use App\Support\Budgets\BudgetGuard;
use App\Support\Budgets\BudgetUnverifiableException;
use App\Support\Streaming\SseConnectionRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nvoos\Core\Application\Chat\ChatOrchestrator;
use Nvoos\Core\Application\OpenAi\OpenAiAssistantDispatcher;
use Nvoos\Core\Application\OpenAi\OpenAiChatRequest;
use Nvoos\Core\Application\OpenAi\OpenAiChatResponse;
use Nvoos\Core\Application\OpenAi\OpenAiError;
use Nvoos\Core\Application\OpenAi\OpenAiLiveStreamer;
use Nvoos\Core\Application\OpenAi\OpenAiRawDispatcher;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\ModelRoutingCatalogueInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * `POST /api/v1/openai/v1/chat/completions` — OpenAI-compatible facade.
 *
 * Parsing, dispatch, normalisation and framing live in `lib/core`; this
 * controller only adapts HTTP, the estate budget, and the SSE transport.
 *
 * Raw mode keeps the caller's tool loop: `tools` is forwarded and the
 * provider's `tool_calls` come back unchanged. Assistant mode
 * (`nvoos/assistant/<id>`) runs the assistant's own agentic loop through
 * `ChatOrchestrator`; incoming tools are ignored, its tool calls are internal,
 * and only the final answer is returned.
 *
 * Credential binding: an `oos-assistant-<id>` Sanctum token may only act as
 * that assistant. Any other token is unbound and relies on the estate scope.
 */
class OpenAiChatCompletionsController
{
    public function __construct(
        private readonly ProviderRouter $router,
        private readonly ErrorFactoryInterface $errors,
        private readonly ModelRoutingCatalogueInterface $catalogue,
        private readonly BudgetGuard $budgets,
    ) {
    }

    public function __invoke(Request $request): JsonResponse|StreamedResponse
    {
        $decoded = json_decode($request->getContent(), true);
        $parsed = OpenAiChatRequest::fromArray(is_array($decoded) ? $decoded : null, $this->errors);

        if ($this->errors->isError($parsed)) {
            return $this->errorResponse($parsed);
        }

        /** @var OpenAiChatRequest $parsed */
        try {
            $this->budgets->assertWithinBudget(0);
        } catch (BudgetExceededException $error) {
            return $this->errorResponse(
                $this->errors->create(
                    'rate_limited',
                    $error->getMessage(),
                    array('status' => 429, 'retry_after' => 30),
                )
            );
        } catch (BudgetUnverifiableException $error) {
            return $this->errorResponse(
                $this->errors->create(
                    'upstream_error',
                    $error->getMessage(),
                    array('status' => 503),
                )
            );
        }

        if (OpenAiChatRequest::MODE_ASSISTANT === $parsed->mode) {
            return $this->assistantCompletions(
                $parsed,
                $this->boundAssistantId($request),
                (int) ($request->user()?->id ?? 0)
            );
        }

        $dispatcher = new OpenAiRawDispatcher($this->router, $this->errors, $this->catalogue);
        $invalid = $dispatcher->validate($parsed);

        if ($this->errors->isError($invalid)) {
            return $this->errorResponse($invalid);
        }

        $userId = (int) ($request->user()?->id ?? 0);

        if ($parsed->stream) {
            $connections = app(SseConnectionRegistry::class);

            if (! $connections->acquire($userId)) {
                return $this->connectionLimitResponse($connections);
            }

            $streamer = new OpenAiLiveStreamer($this->router, $this->errors);

            $this->audit('raw', $parsed->model, 'stream_opened');

            return response()->stream(function () use ($streamer, $parsed, $connections, $userId): void {
                try {
                    $streamer->stream($parsed, static function (string $frame): void {
                        echo $frame;
                        flush();
                    });
                } finally {
                    $connections->release($userId);
                }
            }, 200, $this->streamHeaders());
        }

        $result = $dispatcher->dispatch($parsed);

        if ($this->errors->isError($result)) {
            $this->audit('raw', $parsed->model, 'error:'.$this->errorCode($result));

            return $this->errorResponse($result);
        }

        if (! is_array($result)) {
            $this->audit('raw', $parsed->model, 'error:provider_bad_response');

            return $this->errorResponse(
                $this->errors->create(
                    'provider_bad_response',
                    'The provider returned an unexpected response.',
                    array('status' => 502),
                )
            );
        }

        $body = OpenAiChatResponse::fromProviderResponse($result, $parsed);

        $this->audit('raw', $parsed->model, 'ok', 0, $this->usageFrom($body));

        return response()->json($body);
    }

    /**
     * Assistant mode: the assistant owns the tool loop.
     */
    private function assistantCompletions(
        OpenAiChatRequest $parsed,
        int $boundAssistantId,
        int $userId,
    ): JsonResponse|StreamedResponse {
        $dispatcher = new OpenAiAssistantDispatcher(
            app(ChatOrchestrator::class),
            app(AssistantDirectoryInterface::class),
            $this->errors,
        );

        $assistantId = (int) $parsed->assistantId;
        $invalid = $dispatcher->validate($parsed, $boundAssistantId);

        if ($this->errors->isError($invalid)) {
            $this->audit('assistant', $parsed->model, 'refused:'.$this->errorCode($invalid), $assistantId);

            return $this->errorResponse($invalid);
        }

        $headers = OpenAiAssistantDispatcher::toolsWereSent($parsed)
            ? array('X-NV-oOS-Tools-Ignored' => 'true')
            : array();

        if ($parsed->stream) {
            $connections = app(SseConnectionRegistry::class);

            if (! $connections->acquire($userId)) {
                return $this->connectionLimitResponse($connections);
            }

            $this->audit('assistant', $parsed->model, 'stream_opened', $assistantId);

            return response()->stream(
                static function () use ($dispatcher, $parsed, $userId, $boundAssistantId, $connections): void {
                    try {
                        $dispatcher->stream($parsed, static function (string $frame): void {
                            echo $frame;
                            flush();
                        }, $userId, $boundAssistantId);
                    } finally {
                        $connections->release($userId);
                    }
                },
                200,
                array_merge($this->streamHeaders(), $headers)
            );
        }

        $result = $dispatcher->dispatch($parsed, $userId, $boundAssistantId);

        if ($this->errors->isError($result)) {
            $this->audit('assistant', $parsed->model, 'error:'.$this->errorCode($result), $assistantId);

            return $this->errorResponse($result);
        }

        $this->audit('assistant', $parsed->model, 'ok', $assistantId, $this->usageFrom($result));

        return response()->json($result, 200, $headers);
    }

    /**
     * The assistant a credential is bound to, if any.
     *
     * Estate credentials are Sanctum tokens named `oos-assistant-<id>`
     * (`EstateCredentials` is the reader for the same convention). A session
     * or a plain personal token carries no assistant, so it is unbound.
     */
    private function boundAssistantId(Request $request): int
    {
        $token = $request->user()?->currentAccessToken();

        if (! is_object($token) || ! isset($token->name) || ! is_string($token->name)) {
            return 0;
        }

        return 1 === preg_match('/^oos-assistant-(\d+)$/', $token->name, $matches)
            ? (int) $matches[1]
            : 0;
    }

    /**
     * SSE headers shared by both modes.
     *
     * @return array<string, string>
     */
    private function streamHeaders(): array
    {
        return array(
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        );
    }

    /**
     * The per-user simultaneous-stream cap was reached.
     */
    private function connectionLimitResponse(SseConnectionRegistry $connections): JsonResponse
    {
        return response()->json(array(
            'code' => 'sse_connection_limit',
            'message' => 'Too many simultaneous OpenAI streams for this user.',
            'limit' => $connections->limit(),
        ), 429)->header('Retry-After', '30');
    }

    /**
     * Record one audit row for a dispatched facade request.
     *
     * Identifiers and counts only: never message content, never a credential.
     * The estate's activity feed can answer "who called what, and did it
     * succeed" without becoming a second transcript store.
     *
     * @param array<string, int> $usage Token counts, when known.
     */
    private function audit(string $mode, string $model, string $status, int $assistantId = 0, array $usage = array()): void
    {
        $context = array(
            'request_id' => 'oai_'.bin2hex(random_bytes(8)),
            'mode' => $mode,
            'model' => $model,
            'status' => $status,
        );

        if (array() !== $usage) {
            $context = array_merge($context, $usage);
        }

        app(ActivityRecorder::class)->record(
            'openai.request',
            '',
            0 === $assistantId ? null : $assistantId,
            $context
        );
    }

    /**
     * Token counts from a normalised completion body.
     *
     * @param array<string, mixed> $body Completion body.
     *
     * @return array<string, int>
     */
    private function usageFrom(array $body): array
    {
        $usage = isset($body['usage']) && is_array($body['usage']) ? $body['usage'] : array();

        return array(
            'prompt_tokens' => isset($usage['prompt_tokens']) && is_numeric($usage['prompt_tokens'])
                ? (int) $usage['prompt_tokens']
                : 0,
            'completion_tokens' => isset($usage['completion_tokens']) && is_numeric($usage['completion_tokens'])
                ? (int) $usage['completion_tokens']
                : 0,
        );
    }

    /**
     * The error code of a host error.
     */
    private function errorCode(mixed $error): string
    {
        $normalized = $this->errors->normalize($error);

        return isset($normalized['code']) && is_string($normalized['code']) && '' !== $normalized['code']
            ? $normalized['code']
            : 'server_error';
    }

    /**
     * Map a host error to the OpenAI envelope.
     */
    private function errorResponse(mixed $error): JsonResponse
    {
        $mapped = OpenAiError::fromError($error, $this->errors);

        return response()->json($mapped['body'], $mapped['status'], $mapped['headers']);
    }
}
