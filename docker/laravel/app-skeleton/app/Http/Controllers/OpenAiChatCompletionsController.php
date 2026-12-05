<?php

namespace App\Http\Controllers;

use App\Support\Budgets\BudgetExceededException;
use App\Support\Budgets\BudgetGuard;
use App\Support\Budgets\BudgetUnverifiableException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nvoos\Core\Application\OpenAi\OpenAiChatRequest;
use Nvoos\Core\Application\OpenAi\OpenAiChatResponse;
use Nvoos\Core\Application\OpenAi\OpenAiError;
use Nvoos\Core\Application\OpenAi\OpenAiLiveStreamer;
use Nvoos\Core\Application\OpenAi\OpenAiRawDispatcher;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\ModelRoutingCatalogueInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * `POST /api/v1/openai/v1/chat/completions` — OpenAI-compatible raw mode.
 *
 * Parsing, dispatch, normalisation and framing live in `lib/core`; this
 * controller only adapts HTTP, the estate budget, and the SSE transport. Raw
 * mode keeps the caller's tool loop: `tools` is forwarded and the provider's
 * `tool_calls` come back unchanged.
 *
 * `stream=true` replays the assembled completion as chunk frames in F1. True
 * token streaming (including provider streamed tool deltas) is F2 and does not
 * change the frame contract.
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
                    array( 'status' => 429, 'retry_after' => 30 ),
                )
            );
        } catch (BudgetUnverifiableException $error) {
            return $this->errorResponse(
                $this->errors->create(
                    'upstream_error',
                    $error->getMessage(),
                    array( 'status' => 503 ),
                )
            );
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
            }, 200, array(
                'Content-Type' => 'text/event-stream; charset=utf-8',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'X-Accel-Buffering' => 'no',
            ));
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
                    array( 'status' => 502 ),
                )
            );
        }

        return response()->json(OpenAiChatResponse::fromProviderResponse($result, $parsed));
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
