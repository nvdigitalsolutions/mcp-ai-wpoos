<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Application\Tool\ToolRegistry;
use Nvoos\Core\Domain\Contract\ProEntitlementInterface;
use Nvoos\Laravel\Adapter\JobStatusStore;

class OpsController
{
    public function __invoke(
        ToolRegistry $registry,
        ProviderRouter $providers,
        JobStatusStore $jobs,
        ProEntitlementInterface $entitlement,
    ): JsonResponse {
        $components = [
            [
                'slug' => 'tool-registry',
                'name' => 'Tool registry',
                'group' => 'runtime',
                'public' => false,
                'status' => $registry->count() > 0 ? 'ok' : 'warning',
            ],
            [
                'slug' => 'providers',
                'name' => 'Providers',
                'group' => 'runtime',
                'public' => false,
                'status' => [] !== $providers->getRegisteredSlugs() ? 'ok' : 'warning',
            ],
            [
                'slug' => 'queue',
                'name' => 'Queue',
                'group' => 'runtime',
                'public' => false,
                'status' => $jobs->isAvailable() ? 'ok' : 'warning',
            ],
        ];

        $overall = in_array('warning', array_column($components, 'status'), true) ? 'warning' : 'ok';

        return response()->json([
            'success' => true,
            'data' => [
                'tools' => [
                    'total' => $registry->count(),
                    'enabled' => $registry->enabledCount(),
                ],
                'providers' => $providers->getRegisteredSlugs(),
                'queue' => [
                    'connection' => config('oos.queue_connection'),
                    'available' => $jobs->isAvailable(),
                    'counts' => $jobs->counts(),
                ],
                'entitlement' => [
                    'plan' => $entitlement->plan(),
                    'source' => $entitlement->source(),
                ],
                // The console's ProOpsPage (shared with the WordPress Pro SPA)
                // renders this service-status shape. The Laravel host had no
                // equivalent, so the page crashed on `status.components` the
                // moment the endpoint answered. The keys above stay for the
                // Phase 0 contract; these are additive.
                'status' => [
                    'overall' => $overall,
                    'components' => $components,
                    'last_checked' => time(),
                ],
                'incidents' => [],
                'maintenance' => [],
                'webhooks' => [],
            ],
        ]);
    }
}
