<?php

namespace App\Http\Controllers;

use App\Support\Budgets\BudgetExceededException;
use App\Support\Budgets\BudgetGuard;
use App\Support\Budgets\BudgetUnverifiableException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nvoos\Core\Application\OpenAi\OpenAiEmbeddingDispatcher;
use Nvoos\Core\Application\OpenAi\OpenAiEmbeddingRequest;
use Nvoos\Core\Application\OpenAi\OpenAiError;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;

/**
 * `POST /api/v1/openai/v1/embeddings` — OpenAI-compatible embeddings.
 *
 * Parsing, the provider call and the list envelope live in `lib/core`; this
 * controller adapts HTTP and applies the estate budget before any spend.
 *
 * The budget check sits before dispatch for the same reason the chat route's
 * does: a 429 has to be an HTTP status, and an embedding request is billed by
 * token like any other provider call.
 */
class OpenAiEmbeddingsController
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly SettingsStoreInterface $settings,
        private readonly ErrorFactoryInterface $errors,
        private readonly BudgetGuard $budgets,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $decoded = json_decode($request->getContent(), true);
        $parsed = OpenAiEmbeddingRequest::fromArray(is_array($decoded) ? $decoded : null, $this->errors);

        if ($this->errors->isError($parsed)) {
            return $this->errorResponse($parsed);
        }

        /** @var OpenAiEmbeddingRequest $parsed */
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

        $dispatcher = new OpenAiEmbeddingDispatcher($this->http, $this->settings, $this->errors);
        $result = $dispatcher->dispatch($parsed);

        if ($this->errors->isError($result)) {
            return $this->errorResponse($result);
        }

        return response()->json($result);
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
