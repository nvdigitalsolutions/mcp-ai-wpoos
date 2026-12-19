<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Durable ACP session table — Proposal 209.
 *
 * ACP sessions and their message history previously lived only in Laravel's
 * cache (`CacheAcpSessionStore`). A cache flush — deploy, Redis eviction,
 * `php artisan cache:clear` — silently deleted every conversation and
 * `session/load` answered `-32002`. This table gives ACP sessions the same
 * durability as `nvoos_transcripts`, which also receive the best-effort
 * projection rows.
 *
 * `projection_state`/`projected_at` mirror the WordPress schema (v2) so the
 * shared `AcpSessionProjectorReconciler` can sweep both hosts identically.
 *
 * Guarded so the migration replays, including on SQLite.
 */
return new class extends Migration
{
    public const TABLE = 'nvoos_acp_sessions';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->string('session_id', 64)->primary();
            $table->string('principal_id', 191)->default('');
            $table->string('tenant_id', 64)->default('');
            $table->unsignedBigInteger('assistant_id')->default(0);
            $table->text('cwd')->nullable();
            $table->text('title')->nullable();
            $table->longText('record');
            $table->longText('history');
            $table->unsignedBigInteger('created_at')->default(0);
            $table->unsignedBigInteger('updated_at')->default(0);
            $table->string('projection_state', 16)->default('pending');
            $table->unsignedBigInteger('projected_at')->default(0);

            $table->index(
                array('tenant_id', 'principal_id', 'updated_at'),
                'nvoos_acp_sessions_tenant_principal_updated_index'
            );
            $table->index(
                array('tenant_id', 'updated_at'),
                'nvoos_acp_sessions_tenant_updated_index'
            );
            $table->index(
                array('projection_state', 'updated_at'),
                'nvoos_acp_sessions_projection_state_updated_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
