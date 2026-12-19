<?php

namespace App\Console\Commands;

use App\Support\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Nvoos\Core\Application\Acp\AcpSessionProjectorReconciler;
use Nvoos\Core\Domain\Contract\AcpProjectionStateInterface;
use Nvoos\Core\Domain\Contract\AcpSessionProjectorInterface;
use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;
use Nvoos\Laravel\Adapter\DatabaseAcpSessionStore;

/**
 * Reconcile ACP transcript projections — Proposal 209.
 *
 * Sessions project inline on every write, so this sweep only retries rows left
 * `pending` or `failed` (or `--force` retries rows recorded as `skipped`, e.g.
 * before a migration or while the transcript store was unavailable).
 *
 * The command walks every estate in the table and pins TenantContext per
 * estate, because the store and projector resolve the current estate per call.
 * The loop is bounded by `--limit` per estate and is safe to re-run.
 */
class ReconcileAcpProjections extends Command
{
    protected $signature = 'nvoos:reconcile-acp-projections
                            {--limit= : Maximum sessions per estate (default: oos.acp.reconcile_batch)}
                            {--force : Also retry sessions previously recorded as skipped}
                            {--dry-run : List candidate sessions without writing}';

    protected $description = 'Re-project pending or failed ACP sessions into the transcript store.';

    public function handle(): int
    {
        if (! Schema::hasTable(DatabaseAcpSessionStore::TABLE)) {
            $this->warn('ACP sessions table is not present; nothing to reconcile.');

            return self::SUCCESS;
        }

        if ('cache' === (string) config('oos.acp.store', 'database')) {
            $this->info('ACP sessions use the cache store; no projection state to reconcile.');

            return self::SUCCESS;
        }

        $limit = $this->option('limit');
        $limit = null === $limit || '' === $limit
            ? max(1, (int) config('oos.acp.reconcile_batch', 100))
            : max(1, (int) $limit);

        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        $tenants = DB::table(DatabaseAcpSessionStore::TABLE)
            ->distinct()
            ->pluck('tenant_id')
            ->map(static fn ($tenant): string => (string) $tenant)
            ->all();

        $totals = array(
            'scanned' => 0,
            'synced' => 0,
            'skipped' => 0,
            'failed' => 0,
        );
        $candidates = array();

        foreach ($tenants as $tenantId) {
            $result = TenantContext::runAs($tenantId, function () use ($limit, $force, $dryRun): array {
                $store = app(AcpSessionStoreInterface::class);

                if (! $store instanceof AcpProjectionStateInterface) {
                    return array(
                        'scanned' => 0,
                        'synced' => 0,
                        'skipped' => 0,
                        'failed' => 0,
                    );
                }

                $reconciler = new AcpSessionProjectorReconciler(
                    $store,
                    app(AcpSessionProjectorInterface::class),
                    static function (string $sessionId, string $operation, \Throwable $error): void {
                        Log::warning(
                            'ACP transcript projection failed',
                            array(
                                'session_id' => $sessionId,
                                'operation' => $operation,
                                'exception' => $error::class,
                            )
                        );
                    }
                );

                return $reconciler->reconcile($limit, $force, $dryRun);
            });

            foreach (array('scanned', 'synced', 'skipped', 'failed') as $key) {
                $totals[$key] += (int) ($result[$key] ?? 0);
            }

            if ($dryRun && ! empty($result['candidates']) && is_array($result['candidates'])) {
                foreach ($result['candidates'] as $sessionId) {
                    $candidates[] = ('' !== $tenantId ? $tenantId.' / ' : '').(string) $sessionId;
                }
            }
        }

        if ($dryRun) {
            if (array() === $candidates) {
                $this->info('No ACP sessions need projection.');

                return self::SUCCESS;
            }

            $this->line(sprintf('%d ACP session(s) need projection:', count($candidates)));

            foreach ($candidates as $candidate) {
                $this->line('  - '.$candidate);
            }

            return self::SUCCESS;
        }

        $this->line(sprintf(
            'Scanned: %d, synced: %d, skipped: %d, failed: %d',
            $totals['scanned'],
            $totals['synced'],
            $totals['skipped'],
            $totals['failed']
        ));

        if ($totals['failed'] > 0) {
            $this->warn('Some ACP sessions could not be projected; they will be retried on the next reconciliation run.');

            return self::FAILURE;
        }

        $this->info('ACP transcript projection reconciled.');

        return self::SUCCESS;
    }
}
