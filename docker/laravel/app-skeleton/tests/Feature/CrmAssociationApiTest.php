<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Proposal 194 P2-B — typed association edges.
 *
 * Link is idempotent, cardinality is enforced, both directions read back, a
 * neighbour estate's edge is invisible, and unlink reports whether a row went.
 */
class CrmAssociationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'oos.pro_entitlement.driver' => 'allow',
            'oos.pro_entitlement.server_url' => '',
            'oos.pro_entitlement.license_key' => '',
            'oos.pro_entitlement.features' => array(),
        ]);

        app()->forgetScopedInstances();
        TenantContext::forget();

        Sanctum::actingAs(User::factory()->admin()->create());
    }

    public function test_link_is_idempotent_and_reads_back_both_directions(): void
    {
        $first = $this->postJson('/api/v1/crm/associations', array(
            'from_type' => 'contact',
            'from_id' => 1,
            'to_type' => 'deal',
            'to_id' => 2,
            'relation' => 'associated_with',
            'meta' => array('role' => 'champion'),
        ))->assertOk()->json('association');

        $second = $this->postJson('/api/v1/crm/associations', array(
            'from_type' => 'contact',
            'from_id' => 1,
            'to_type' => 'deal',
            'to_id' => 2,
            'relation' => 'associated_with',
        ))->assertOk()->json('association');

        $this->assertSame($first['id'], $second['id']);
        $this->assertSame(1, DB::table('nvoos_crm_associations')->count());

        $this->getJson('/api/v1/crm/contact/1/associations')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.to_type', 'deal')
            ->assertJsonPath('items.0.meta.role', 'champion');

        $this->getJson('/api/v1/crm/deal/2/associations')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('incoming.0.from_type', 'contact');
    }

    public function test_one_to_many_refuses_a_second_company(): void
    {
        $this->postJson('/api/v1/crm/associations', array(
            'from_type' => 'contact',
            'from_id' => 1,
            'to_type' => 'company',
            'to_id' => 10,
            'relation' => 'works_for',
        ))->assertOk();

        $this->postJson('/api/v1/crm/associations', array(
            'from_type' => 'contact',
            'from_id' => 1,
            'to_type' => 'company',
            'to_id' => 11,
            'relation' => 'works_for',
        ))->assertStatus(422);
    }

    public function test_an_unregistered_relation_is_refused(): void
    {
        $this->postJson('/api/v1/crm/associations', array(
            'from_type' => 'contact',
            'from_id' => 1,
            'to_type' => 'company',
            'to_id' => 2,
            'relation' => 'invented',
        ))->assertStatus(422);
    }

    public function test_unlink_reports_whether_a_row_was_removed(): void
    {
        $this->postJson('/api/v1/crm/associations', array(
            'from_type' => 'contact',
            'from_id' => 1,
            'to_type' => 'deal',
            'to_id' => 2,
            'relation' => 'associated_with',
        ))->assertOk();

        $this->postJson('/api/v1/crm/associations/unlink', array(
            'from_type' => 'contact',
            'from_id' => 1,
            'to_type' => 'deal',
            'to_id' => 2,
            'relation' => 'associated_with',
        ))->assertOk()->assertJsonPath('deleted', true);

        $this->postJson('/api/v1/crm/associations/unlink', array(
            'from_type' => 'contact',
            'from_id' => 1,
            'to_type' => 'deal',
            'to_id' => 2,
            'relation' => 'associated_with',
        ))->assertOk()->assertJsonPath('deleted', false);
    }

    public function test_another_estates_edge_is_invisible(): void
    {
        DB::table('nvoos_crm_associations')->insert(array(
            'tenant_id' => 'estate-b',
            'from_type' => 'contact',
            'from_id' => 1,
            'to_type' => 'deal',
            'to_id' => 2,
            'relation' => 'associated_with',
            'meta' => json_encode(array()),
            'created_at' => now(),
            'updated_at' => now(),
        ));

        $this->getJson('/api/v1/crm/contact/1/associations')
            ->assertOk()
            ->assertJsonPath('total', 0);
    }
}
