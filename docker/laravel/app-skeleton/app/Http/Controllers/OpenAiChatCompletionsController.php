<?php

namespace App\Http\Controllers;

use App\Support\Budgets\BudgetExceededException;
use App\Support\Budgets\BudgetGuard;
use App\Support\Budgets\BudgetUnverifiableException;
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
            return $this->assistantCompletions($request, $parsed, $this->boundAssistantId($request));
        }

        $dispatcher = new OpenAiRawDispatcher($this->router, $this->errors, $this->catalogue);
        $invalid = $dispatcher->validate($parsed);

        if ($this->errors->isError($invalid)) {
            return $this->errorResponse($invalid);
        }

        if ($parsed->stream) {
            $streamer = new OpenAiLiveStreamer($this->router, $this->errors);

            return response()->stream(static function () use ($streamer, $parsed): void {
                $streamer->stream($parsed, static function (string $frame): void {
                    echo $frame;
                    flush();
                });
            }, 200, $this->streamHeaders());
        }

        $result = $dispatcher->dispatch($parsed);

        if ($this->errors->isError($result)) {
            return $this->errorResponse($result);
        }

        if (! is_array($result)) {
            return $this->errorResponse(
                $this->errors->create(
                    'provider_bad_response',
                    'The provider returned an unexpected response.',
                    array('status' => 502),
                )
            );
        }

        return response()->json(OpenAiChatResponse::fromProviderResponse($result, $parsed));
    }

    /**
     * Assistant mode: the assistant owns the tool loop.
     */
    private function assistantCompletions(
        Request $request,
        OpenAiChatRequest $parsed,
        int $boundAssistantId,
    ): JsonResponse|StreamedResponse {
        $dispatcher = new OpenAiAssistantDispatcher(
            app(ChatOrchestrator::class),
            app(AssistantDirectoryInterface::class),
            $this->errors,
        );

        $invalid = $dispatcher->validate($parsed, $boundAssistantId);

        if ($this->errors->isError($invalid)) {
            return $this->errorResponse($invalid);
        }

        $headers = OpenAiAssistantDispatcher::toolsWereSent($parsed)
            ? array('X-NV-oOS-Tools-Ignored' => 'true')
            : array();

        $userId = (int) ($request->user()?->id ?? 0);

        if ($parsed->stream) {
            return response()->stream(
                static function () use ($dispatcher, $parsed, $userId, $boundAssistantId): void {
                    $dispatcher->stream($parsed, static function (string $frame): void {
                        echo $frame;
                        flush();
                    }, $userId, $boundAssistantId);
                },
                200,
                array_merge($this->streamHeaders(), $headers)
            );
        }

        $result = $dispatcher->dispatch($parsed, $userId, $boundAssistantId);

        if ($this->errors->isError($result)) {
            return $this->errorResponse($result);
        }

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
     * Map a host error to the OpenAI envelope.
     */
    private function errorResponse(mixed $error): JsonResponse
    {
        $mapped = OpenAiError::fromError($error, $this->errors);

        return response()->json($mapped['body'], $mapped['status'], $mapped['headers']);
    }
}
