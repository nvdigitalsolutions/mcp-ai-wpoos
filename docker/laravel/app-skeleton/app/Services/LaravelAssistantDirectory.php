<?php

namespace App\Services;

use App\Models\Assistant;
use App\Support\TenantContext;
use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;

/**
 * Estate-scoped assistant directory for the OpenAI-compatible facade.
 *
 * Two reads, both answered from the assistant table the console already uses:
 * one record for dispatch, and the list `/models` advertises. The model's
 * global tenant scope is the isolation boundary; the explicit `tenant_id`
 * filter mirrors `LaravelAssistantService` so a future scope change cannot
 * silently widen this surface.
 */
class LaravelAssistantDirectory implements AssistantDirectoryInterface
{
    /**
     * Upper bound on the `/models` assistant list.
     */
    private const MAX_ASSISTANTS = 200;

    public function assistantConfig(int $assistantId): ?array
    {
        if ($assistantId <= 0) {
            return null;
        }

        $assistant = Assistant::query()
            ->where('tenant_id', TenantContext::current())
            ->whereKey($assistantId)
            ->first();

        return $assistant?->toRecord();
    }

    public function assistantModels(): array
    {
        return Assistant::query()
            ->where('tenant_id', TenantContext::current())
            ->orderBy('id')
            ->limit(self::MAX_ASSISTANTS)
            ->get()
            ->map(static fn (Assistant $assistant): array => [
                'id' => (int) $assistant->id,
                'name' => (string) $assistant->title,
                'created' => null === $assistant->created_at ? 0 : $assistant->created_at->getTimestamp(),
            ])
            ->all();
    }
}
