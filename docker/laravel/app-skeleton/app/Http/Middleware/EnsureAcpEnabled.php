<?php

namespace App\Http\Middleware;

use App\Support\Settings\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Feature gate for the ACP bridge routes — Proposal 208.
 *
 * `enable_acp_server` is an estate setting (catalogue default true). When it
 * is false the routes answer 404, indistinguishable from not being mounted, so
 * a disabled bridge cannot be probed for existence.
 *
 * Mounted inside the authenticated + tenant-resolved group: the estate store
 * reads `TenantContext`, which `ResolveApiTenant` pinned first.
 */
final class EnsureAcpEnabled
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $value = $this->settings->value('enable_acp_server');
        $enabled = null === $value ? true : filter_var($value, FILTER_VALIDATE_BOOLEAN);

        if (! $enabled) {
            return response()->json(array(
                'code' => 'acp_disabled',
                'message' => 'Not found',
            ), 404);
        }

        return $next($request);
    }
}
