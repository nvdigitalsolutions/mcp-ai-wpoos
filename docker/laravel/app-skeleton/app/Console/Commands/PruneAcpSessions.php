<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Nvoos\Laravel\Adapter\DatabaseAcpSessionStore;

/**
 * Prune expired ACP sessions — Proposal 209.
 *
 * The store removes an expired session lazily on read; the daily sweep bounds
 * the table for sessions nobody opens again. Transcript projections are left in
 * place, matching the WordPress host: the transcript read model does not depend
 * on the ACP session row.
 */
class PruneAcpSessions extends Command
{
    protected $signature = 'nvoos:prune-acp-sessions
                            {--days= : Days to keep (default: oos.acp.session_ttl in days)}
                            {--dry-run : Count what would be deleted without deleting}';

    protected $description = 'Delete ACP sessions older than the retention window.';

    public function handle(): int
    {
        $ttl = max(1, (int) config('oos.acp.session_ttl', 2592000));
        $days = $this->option('days');
        $days = null === $days || '' === $days
            ? (int) ceil($ttl / 86400)
            : (int) $days;

        if ($days <= 0) {
            $this->info('ACP session retention is disabled; nothing pruned.');

            return self::SUCCESS;
        }

        if (! Schema::hasTable(DatabaseAcpSessionStore::TABLE)) {
            $this->warn('ACP sessions table is not present; nothing to prune.');

            return self::SUCCESS;
        }

        $cutoff = time() - ($days * 86400);
        $query = DB::table(DatabaseAcpSessionStore::TABLE)->where('updated_at', '<', $cutoff);
        $count = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->line(sprintf(
                '%d ACP session(s) older than %s would be deleted (keeping %d days).',
                $count,
                gmdate('Y-m-d H:i:s', $cutoff),
                $days
            ));

            return self::SUCCESS;
        }

        $deleted = $query->delete();

        $this->info(sprintf(
            '%d ACP session(s) deleted; kept the last %d days.',
            $deleted,
            $days
        ));

        return self::SUCCESS;
    }
}
