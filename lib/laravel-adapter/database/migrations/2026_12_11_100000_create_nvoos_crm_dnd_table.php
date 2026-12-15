<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM do-not-disturb state — Proposal 194 P1-D.
 *
 * One row per (tenant, contact). `status` is clear/blocked; `scope` is
 * global/channel; `direction` is outbound/inbound/both. `channels` is JSON
 * because nothing queries inside it — the gate evaluates the value object.
 *
 * The unique key's leftmost column is `tenant_id`, so an estate lookup uses the
 * composite and needs no second index. Guarded so the migration replays on
 * SQLite.
 */
return new class extends Migration
{
    private const TABLE = 'nvoos_crm_dnd';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id', 64);
            $table->unsignedBigInteger('contact_id');
            $table->string('status', 20)->default('unknown');
            $table->string('scope', 20)->default('global');
            $table->string('direction', 20)->default('both');
            $table->json('channels');
            $table->string('reason_code', 64)->default('');
            $table->string('note', 500)->default('');
            $table->unsignedBigInteger('set_by')->default(0);
            $table->timestamps();

            $table->unique(array('tenant_id', 'contact_id'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
