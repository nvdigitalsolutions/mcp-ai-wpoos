<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM campaigns — Proposal 195 S5.
 *
 * A campaign is a one-off send to a frozen audience, not a sequence. The row
 * owns identity, copy and counters; `CampaignStateMachine` owns which
 * transitions are legal, so `status` is only ever written by the store.
 *
 * `snapshot` and `audience` are JSON because they are frozen evidence, not
 * queryable state: the snapshot is the rule hash and the bounded sample the
 * send planned against, and the audience is the recipient id list. `counters`
 * is a per-outcome tally the performance tool reads; `audience_count` is
 * denormalised because every list row renders it.
 *
 * `slug` is the campaign id the tools and the console speak, matching the
 * WordPress store. The unique key is `(tenant_id, slug)`.
 *
 * Guarded so the migration replays, including on SQLite.
 */
return new class extends Migration
{
    private const TABLE = 'nvoos_crm_campaigns';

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
            $table->string('segment_id', 100)->default('');
            $table->json('channels');
            $table->string('subject', 500)->default('');
            $table->longText('body')->nullable();
            $table->string('scheduled_at', 40)->nullable();
            $table->string('status', 20)->default('draft');
            $table->json('counters')->nullable();
            $table->unsignedInteger('audience_count')->default(0);
            $table->string('last_run_at', 40)->nullable();
            $table->json('snapshot')->nullable();
            $table->json('audience')->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->timestamps();

            $table->unique(array('tenant_id', 'slug'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
