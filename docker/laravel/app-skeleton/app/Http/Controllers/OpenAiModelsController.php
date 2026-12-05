<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Nvoos\Core\Application\OpenAi\OpenAiModelCatalogue;
use Nvoos\Core\Application\Provider\ProviderRouter;

/**
 * `GET /api/v1/openai/v1/models` — the OpenAI model list for this estate.
 *
 * Raw models only: assistant rows are added with assistant mode (F3), so the
 * catalogue never advertises a selector that answers `assistant_mode_unavailable`.
 */
class OpenAiModelsController
{
    public function __construct(private readonly ProviderRouter $router)
    {
    }

    public function __invoke(): JsonResponse
    {
        $catalogue = new OpenAiModelCatalogue($this->router);

        return response()->json($catalogue->toArray());
    }
}
