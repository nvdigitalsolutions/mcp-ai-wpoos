<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Nvoos\Core\Application\OpenAi\OpenAiModelCatalogue;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;

/**
 * `GET /api/v1/openai/v1/models` — the OpenAI model list for this estate.
 *
 * Two families: raw models the router publishes (`nvoos/<provider>/<model>`)
 * and the estate's assistants (`nvoos/assistant/<id>`). Assistant rows are
 * advertised because assistant mode is dispatchable, so every selector this
 * endpoint offers can actually answer a completion.
 */
class OpenAiModelsController
{
    public function __construct(
        private readonly ProviderRouter $router,
        private readonly AssistantDirectoryInterface $assistants,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $catalogue = new OpenAiModelCatalogue($this->router, $this->assistants->assistantModels());

        return response()->json($catalogue->toArray());
    }
}
