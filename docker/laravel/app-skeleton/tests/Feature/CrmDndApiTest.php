<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Proposal 194 P1-D — the do-not-disturb surface.
 *
 * The state is one row per (tenant, contact); a missing record reads as clear,
 * an unreadable record reads as unknown, a channel block names its channels,
 * clear writes a clear row and a second estate's row is invisible.
 */
class CrmDndApiTest extends TestCase
{
    use RefreshDatabase;

    private int $contactId;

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

        $now = now();

        $this->contactId = DB::table('nvoos_posts')->insertGetId(array(
            'title' => 'Ada Lovelace',
            'content' => '',
            'status' => 'publish',
            'type' => 'lead',
            'slug' => 'ada-lovelace',
            'meta' => json_encode(array('email' => 'ada@example.test')),
            'created_at' => $now,
            'updated_at' => $now,
        ));
    }

    public function test_a_contact_without_a_record_reads_clear(): void
    {
        $this->getJson('/api/v1/crm/contacts/'.$this->contactId.'/dnd')
            ->assertOk()
            ->assertJsonPath('contact_id', $this->contactId)
            ->assertJsonPath('record_exists', false)
            ->assertJsonPath('status', 'clear')
            ->assertJsonPath('is_unknown', false)
            ->assertJsonPath('is_blocked', false)
            ->assertJsonPath('updated_at', null);
    }

    public function test_a_channel_block_round_trips(): void
    {
        $this->putJson('/api/v1/crm/contacts/'.$this->contactId.'/dnd', array(
            'scope' => 'channel',
            'direction' => 'outbound',
            'channels' => array('WhatsApp', 'sms'),
            'reason_code' => 'customer_request',
            'note' => 'Asked us to stop.',
        ))
            ->assertOk()
            ->assertJsonPath('status', 'blocked')
            ->assertJsonPath('scope', 'channel')
            ->assertJsonPath('channels.0', 'whatsapp')
            ->assertJsonPath('channels.1', 'sms')
            ->assertJsonPath('is_blocked', true);

        $row = DB::table('nvoos_crm_dnd')->where('contact_id', $this->contactId)->first();

        $this->assertNotNull($row);
        $this->assertSame('customer_request', $row->reason_code);
        $this->assertSame('outbound', $row->direction);

        $this->getJson('/api/v1/crm/contacts/'.$this->contactId.'/dnd')
            ->assertOk()
            ->assertJsonPath('is_blocked', true);
    }

    public function test_a_channel_block_without_channels_is_refused(): void
    {
        $this->putJson('/api/v1/crm/contacts/'.$this->contactId.'/dnd', array(
            'scope' => 'channel',
            'reason_code' => 'manual',
        ))->assertStatus(422);
    }

    public function test_a_reason_outside_the_pack_is_refused(): void
    {
        $this->putJson('/api/v1/crm/contacts/'.$this->contactId.'/dnd', array(
            'reason_code' => 'because',
        ))->assertStatus(422);
    }

    public function test_clear_writes_a_clear_row(): void
    {
        $this->putJson('/api/v1/crm/contacts/'.$this->contactId.'/dnd', array(
            'reason_code' => 'complaint',
        ))->assertOk();

        $this->deleteJson('/api/v1/crm/contacts/'.$this->contactId.'/dnd')
            ->assertOk()
            ->assertJsonPath('status', 'clear')
            ->assertJsonPath('is_blocked', false);

        $this->getJson('/api/v1/crm/contacts/'.$this->contactId.'/dnd')
            ->assertOk()
            ->assertJsonPath('record_exists', true)
            ->assertJsonPath('status', 'clear');

        $this->assertSame(
            'clear',
            DB::table('nvoos_crm_dnd')->where('contact_id', $this->contactId)->value('status')
        );
    }

    public function test_another_estates_row_is_invisible(): void
    {
        DB::table('nvoos_crm_dnd')->insert(array(
            'tenant_id' => 'estate-b',
            'contact_id' => $this->contactId,
            'status' => 'blocked',
            'scope' => 'global',
            'direction' => 'both',
            'channels' => json_encode(array()),
            'reason_code' => 'legal',
            'note' => '',
            'set_by' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ));

        $this->getJson('/api/v1/crm/contacts/'.$this->contactId.'/dnd')
            ->assertOk()
            ->assertJsonPath('record_exists', false)
            ->assertJsonPath('status', 'clear')
            ->assertJsonPath('is_unknown', false);
    }
}
