<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM workspace snapshots — Proposal 194 P2-A.
 *
 * One row per (tenant, workspace): the applied section map and the unknown
 * sections a newer bundle carried. JSON because nothing queries inside it; the
 * unique key's leftmost column is tenant_id, so an estate lookup uses the
 * composite and needs no second index.
 *
 * Guarded so the migration replays, including on SQLite.
 */
return new class extends Migration
{
    private const TABLE = 'nvoos_crm_workspace_snapshots';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id', 64);
            $table->string('workspace_id', 100);
            $table->json('sections');
            $table->json('unknown');
            $table->timestamps();

            $table->unique(array('tenant_id', 'workspace_id'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
