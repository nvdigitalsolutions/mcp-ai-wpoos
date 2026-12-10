<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM typed associations — Proposal 194 P2-B.
 *
 * One row per (tenant, from, to, relation). The unique key makes `link()`
 * idempotent at the storage level; the service enforces cardinality before the
 * insert. Indexes cover both directions because the console reads outgoing
 * edges on a record and incoming edges on the related record.
 *
 * Guarded so the migration replays on SQLite.
 */
return new class extends Migration
{
    private const TABLE = 'nvoos_crm_associations';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id', 64);
            $table->string('from_type', 32);
            $table->unsignedBigInteger('from_id');
            $table->string('to_type', 32);
            $table->unsignedBigInteger('to_id');
            $table->string('relation', 64);
            $table->json('meta');
            $table->timestamps();

            $table->unique(
                array('tenant_id', 'from_type', 'from_id', 'to_type', 'to_id', 'relation'),
                'assoc_edge'
            );
            $table->index(array('tenant_id', 'from_type', 'from_id', 'relation'), 'assoc_source');
            $table->index(array('tenant_id', 'to_type', 'to_id', 'relation'), 'assoc_target');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
