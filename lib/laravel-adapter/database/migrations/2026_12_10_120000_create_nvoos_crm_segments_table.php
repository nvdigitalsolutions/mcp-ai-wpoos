<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM segments — Proposal 195 S5.
 *
 * A segment is a saved `SegmentRule` with a name. The rule is JSON because the
 * vocabulary is closed and code-owned (`SegmentCondition::FIELDS`); the
 * evaluator validates it on save and again on read, so a stored rule that no
 * longer parses is refused rather than silently matching nobody.
 *
 * `slug` is the segment id the tools and the console speak — the same choice
 * the WordPress store makes (a post slug), because a numeric primary key is a
 * storage detail and the console routes on the id string.
 *
 * The unique key is `(tenant_id, slug)`; its leftmost column is `tenant_id`, so
 * an estate-only lookup uses the composite and needs no second index.
 *
 * Guarded so the migration replays, including on SQLite.
 */
return new class extends Migration
{
    private const TABLE = 'nvoos_crm_segments';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id', 64);
            $table->string('slug', 100);
            $table->string('name', 200);
            $table->string('description', 500)->default('');
            $table->json('rule');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(array('tenant_id', 'slug'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
