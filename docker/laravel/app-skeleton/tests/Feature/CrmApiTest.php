<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Nvoos\Core\Application\Tool\ToolRegistry;
use Nvoos\Core\Domain\Contract\CampaignStoreInterface;
use Tests\TestCase;

/**
 * Proposal 195 S5 — the CRM surface on the Laravel runtime.
 *
 * The SPA is the contract, so every assertion here is about a shape the
 * console's `#/crm` clients parse: bare page envelopes for the three
 * collections, bare rows for single records, tool envelopes for segments and
 * campaigns, and a bare array for the pipeline.
 *
 * The seeded rows use the same `nvoos_posts` types and meta names the toolkit's
 * writers use (`lead`, `deal`, `company`, `crm_activity`, `crm_message`), so a
 * green test means a real ingestion lands on a working surface.
 */
class CrmApiTest extends TestCase
{
    use RefreshDatabase;

    private int $contactId;

    private int $companyId;

    private int $dealId;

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

        $this->seedContent();
    }

    // ── Contacts ──────────────────────────────────────────────────────────

    public function test_contacts_are_a_page_envelope_with_the_console_shape(): void
    {
        $response = $this->getJson('/api/v1/crm/contacts');

        $response->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('page', 1)
            ->assertJsonPath('per_page', 25)
            ->assertJsonPath('items.0.id', $this->contactId)
            ->assertJsonPath('items.0.full_name', 'Ada Lovelace')
            ->assertJsonPath('items.0.email', 'ada@example.test')
            ->assertJsonPath('items.0.stage', 'qualified')
            ->assertJsonPath('items.0.lifecycle_stage', 'lead')
            ->assertJsonPath('items.0.lead_score', 80)
            ->assertJsonPath('items.0.tags', array('vip', 'webinar'));
    }

    public function test_a_contact_can_be_read_and_searched(): void
    {
        $this->getJson('/api/v1/crm/contacts/'.$this->contactId)
            ->assertOk()
            ->assertJsonPath('id', $this->contactId)
            ->assertJsonPath('phone', '+15550001111');

        $this->getJson('/api/v1/crm/contacts?search=Ada')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->getJson('/api/v1/crm/contacts?search=missing')
            ->assertOk()
            ->assertJsonPath('total', 0);

        $this->getJson('/api/v1/crm/contacts/999999')->assertNotFound();
    }

    // ── Companies ─────────────────────────────────────────────────────────

    public function test_companies_and_single_company(): void
    {
        $this->getJson('/api/v1/crm/companies')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.name', 'Analytical Engines Ltd')
            ->assertJsonPath('items.0.industry', 'Computing')
            ->assertJsonPath('items.0.contact_count', 2);

        $this->getJson('/api/v1/crm/companies/'.$this->companyId)
            ->assertOk()
            ->assertJsonPath('website', 'https://example.test');
    }

    // ── Deals ─────────────────────────────────────────────────────────────

    public function test_deals_single_deal_and_pipeline(): void
    {
        $this->getJson('/api/v1/crm/deals')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.title', 'Renewal 2027')
            ->assertJsonPath('items.0.amount', 5000)
            ->assertJsonPath('items.0.stage', 'proposal')
            ->assertJsonPath('items.0.lead_id', $this->contactId);

        $this->getJson('/api/v1/crm/deals/'.$this->dealId)
            ->assertOk()
            ->assertJsonPath('stage_history.0.from', 'negotiation')
            ->assertJsonPath('stage_history.0.to', 'proposal');

        $pipeline = $this->getJson('/api/v1/crm/pipeline')->assertOk()->json();

        $this->assertIsArray($pipeline);
        $this->assertSame('prospecting', $pipeline[0]['stage']);

        $proposal = array_values(array_filter($pipeline, static fn (array $row): bool => 'proposal' === $row['stage']));
        $this->assertCount(1, $proposal);
        $this->assertSame(1, $proposal[0]['count']);
        $this->assertEqualsWithDelta(5000.0, $proposal[0]['value'], 0.01);
    }

    public function test_moving_a_deal_appends_history_and_cascades_a_won(): void
    {
        $this->postJson('/api/v1/crm/deals/'.$this->dealId.'/stage', array('stage' => 'closed_won'))
            ->assertOk()
            ->assertJsonPath('stage', 'closed_won')
            ->assertJsonPath('probability', 1)
            ->assertJsonPath('stage_history.1.to', 'closed_won');

        $contact = $this->getJson('/api/v1/crm/contacts/'.$this->contactId)->assertOk()->json();
        $this->assertSame('customer', $contact['lifecycle_stage'], 'A won deal must cascade the contact lifecycle.');

        $this->postJson('/api/v1/crm/deals/'.$this->dealId.'/stage', array('stage' => 'not_a_stage'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_stage');
    }

    public function test_contact_deals_are_scoped_to_the_contact(): void
    {
        $this->getJson('/api/v1/crm/contacts/'.$this->contactId.'/deals')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.lead_id', $this->contactId);
    }

    // ── Timeline and attribution ──────────────────────────────────────────

    public function test_the_timeline_merges_activities_and_messages(): void
    {
        $page = $this->getJson('/api/v1/crm/contacts/'.$this->contactId.'/timeline')
            ->assertOk()
            ->json();

        $this->assertSame($this->contactId, $page['contact_id']);
        $this->assertArrayHasKey('activity', $page['source_counts']);
        $this->assertArrayHasKey('message', $page['source_counts']);
        $this->assertNotEmpty($page['entries']);

        $types = array_column($page['entries'], 'type');
        $this->assertContains('call', $types);
        $this->assertContains('email', $types);
        $this->assertSame(array(), $page['source_errors']);
    }

    public function test_attribution_returns_stored_touches_or_nulls(): void
    {
        $this->getJson('/api/v1/crm/contacts/'.$this->contactId.'/attribution')
            ->assertOk()
            ->assertJsonPath('contact_id', $this->contactId)
            ->assertJsonPath('first.utm_source', 'newsletter')
            ->assertJsonPath('last.utm_source', 'retargeting');
    }

    // ── Inbox ─────────────────────────────────────────────────────────────

    public function test_conversations_group_messages_and_seen_clears_unread(): void
    {
        $this->getJson('/api/v1/crm/conversations')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.id', $this->contactId.':email')
            ->assertJsonPath('items.0.contact_name', 'Ada Lovelace')
            ->assertJsonPath('items.0.message_count', 1)
            ->assertJsonPath('unread', 1);

        $this->getJson('/api/v1/crm/conversations/'.$this->contactId.'/messages')
            ->assertOk()
            ->assertJsonPath('contact_id', $this->contactId)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.subject', 'Hello from Ada');

        $this->getJson('/api/v1/crm/inbox/unread')->assertOk()->assertJsonPath('unread', 1);

        $this->postJson('/api/v1/crm/conversations/'.$this->contactId.'/seen', array('channel' => 'email'))
            ->assertOk()
            ->assertJsonPath('unread', 0);
    }

    public function test_a_reply_refuses_with_a_capability_error(): void
    {
        $this->postJson(
            '/api/v1/crm/conversations/'.$this->contactId.'/reply',
            array('channel' => 'email', 'message' => 'Thanks!')
        )
            ->assertStatus(501)
            ->assertJsonPath('code', 'channel_transport_unavailable')
            ->assertJsonPath('data.gate.code', 'channel_transport_unavailable');
    }

    // ── Segments ──────────────────────────────────────────────────────────

    public function test_segments_round_trip_in_the_tool_envelope(): void
    {
        $saved = $this->postJson(
            '/api/v1/crm/segments',
            array(
                'name' => 'Hot lead',
                'description' => 'Score at least 50',
                'match' => 'all',
                'groups' => array(
                    array(
                        'match' => 'all',
                        'conditions' => array(
                            array('field' => 'lead_score', 'operator' => 'gte', 'value' => 50),
                        ),
                    ),
                ),
            )
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.segment.id', 'hot-lead')
            ->assertJsonPath('data.segment.rule.groups.0.conditions.0.field', 'lead_score')
            ->json();

        $this->assertSame('hot-lead', $saved['data']['segment']['id']);

        $this->getJson('/api/v1/crm/segments')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', 'hot-lead');

        $this->getJson('/api/v1/crm/segments/hot-lead')
            ->assertOk()
            ->assertJsonPath('data.segment.name', 'Hot lead');

        $this->getJson('/api/v1/crm/segments/hot-lead/preview')
            ->assertOk()
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.scanned', 1)
            ->assertJsonPath('data.truncated', false)
            ->assertJsonPath('data.segment_id', 'hot-lead');
    }

    public function test_an_empty_segment_rule_is_refused(): void
    {
        $this->postJson('/api/v1/crm/segments', array('name' => 'Everyone'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'empty_rule');
    }

    // ── Campaigns ─────────────────────────────────────────────────────────

    public function test_campaigns_round_trip_with_transitions_and_results(): void
    {
        $this->postJson('/api/v1/crm/segments', array(
            'id' => 'hot',
            'name' => 'Hot',
            'match' => 'all',
            'groups' => array(
                array(
                    'match' => 'all',
                    'conditions' => array(
                        array('field' => 'lead_score', 'operator' => 'gte', 'value' => 50),
                    ),
                ),
            ),
        ))->assertOk();

        $this->postJson('/api/v1/crm/campaigns', array(
            'name' => 'Spring launch',
            'segment_id' => 'hot',
            'channels' => array('email'),
            'subject' => 'Hello',
            'body' => 'Body',
        ))
            ->assertOk()
            ->assertJsonPath('data.campaign.id', 'spring-launch')
            ->assertJsonPath('data.campaign.status', 'draft');

        $this->getJson('/api/v1/crm/campaigns')
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $this->postJson('/api/v1/crm/campaigns/spring-launch/transition', array('to' => 'scheduled'))
            ->assertOk()
            ->assertJsonPath('data.campaign.status', 'scheduled');

        app(CampaignStoreInterface::class)->recordResult(
            'spring-launch',
            array('outcome' => 'sent', 'channel' => 'email', 'recipient_id' => $this->contactId)
        );

        $this->getJson('/api/v1/crm/campaigns/spring-launch/performance?include_snapshot=1')
            ->assertOk()
            ->assertJsonPath('data.performance.sent', 1)
            ->assertJsonPath('data.performance.by_channel.email.sent', 1);

        $this->getJson('/api/v1/crm/campaigns/capabilities')
            ->assertOk()
            ->assertJsonPath('runner', false)
            ->assertJsonPath('scheduling', false);
    }

    public function test_a_campaign_refuses_an_illegal_transition_and_a_missing_segment(): void
    {
        $this->postJson('/api/v1/crm/campaigns', array(
            'name' => 'Solo',
            'channels' => array('email'),
        ))->assertOk();

        $this->postJson('/api/v1/crm/campaigns/solo/transition', array('to' => 'completed'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_transition');

        $this->postJson('/api/v1/crm/campaigns', array(
            'name' => 'Broken',
            'segment_id' => 'missing',
            'channels' => array('email'),
        ))
            ->assertStatus(422)
            ->assertJsonPath('code', 'segment_not_found');
    }

    // ── Readiness ─────────────────────────────────────────────────────────

    public function test_the_four_crm_tools_are_servable_on_this_runtime(): void
    {
        $registry = app(ToolRegistry::class);

        foreach (array('manage_crm_segment', 'manage_crm_campaign', 'get_crm_campaign_performance', 'get_contact_timeline') as $slug) {
            $this->assertTrue($registry->has($slug), sprintf('The `%s` tool is not registered.', $slug));
        }
    }

    	// ── Overview ─────────────────────────────────────────────────────────

    	public function test_the_overview_aggregates_every_card(): void
    	{
    		$old = now()->subDays(20);

    		DB::table('nvoos_posts')->insert(array(
    			'title' => 'Stale renewal',
    			'content' => '',
    			'status' => 'publish',
    			'type' => 'deal',
    			'slug' => 'stale-renewal',
    			'meta' => json_encode(array(
    				'lead_id' => $this->contactId,
    				'pipeline_stage' => 'proposal',
    				'deal_amount' => 5000,
    				'deal_probability' => 0.6,
    			)),
    			'created_at' => $old,
    			'updated_at' => $old,
    		));

    		DB::table('nvoos_posts')->insert(array(
    			'title' => 'Closed deal',
    			'content' => '',
    			'status' => 'publish',
    			'type' => 'deal',
    			'slug' => 'closed-deal',
    			'meta' => json_encode(array(
    				'pipeline_stage' => 'closed_won',
    				'deal_amount' => 9000,
    				'deal_probability' => 1,
    			)),
    			'created_at' => now(),
    			'updated_at' => now(),
    		));

    		$this->task('Call Ada back', now()->subDay()->toDateString(), '');
    		$this->task('Send the quote', now()->addDays(2)->toDateString(), '');
    		$this->task('Quarterly review', now()->addDays(30)->toDateString(), '');
    		$this->task('Done already', now()->subDays(3)->toDateString(), '1');

    		$this->postJson('/api/v1/crm/campaigns', array(
    			'name' => 'Spring',
    			'channels' => array( 'email' ),
    		))->assertOk();

    		app(CampaignStoreInterface::class)->recordResult(
    			'spring',
    			array( 'outcome' => 'failed', 'channel' => 'email', 'recipient_id' => $this->contactId )
    		);

    		$data = $this->getJson('/api/v1/crm/overview?stale_days=14&window_days=7')->assertOk()->json();

    		$this->assertSame(1, $data['unread']);
    		$this->assertSame(2, $data['tasks']['due']);
    		$this->assertSame(1, $data['tasks']['overdue']);
    		$this->assertSame(1, $data['tasks']['due_soon']);
    		$this->assertSame('Call Ada back', $data['tasks']['items'][0]['title']);

    		$this->assertSame(2, $data['deals']['open']);
    		$this->assertEqualsWithDelta(10000.0, $data['deals']['pipeline_value'], 0.01);
    		// 5000 * 0.65 (seed) + 5000 * 0.6 (stale).
    		$this->assertEqualsWithDelta(6250.0, $data['deals']['weighted_value'], 0.01);
    		$this->assertSame(1, $data['deals']['stale']);
    		$this->assertSame('Stale renewal', $data['deals']['stale_items'][0]['title']);
    		$this->assertGreaterThanOrEqual(19, $data['deals']['stale_items'][0]['unchanged_for_days']);

    		$this->assertSame(1, $data['campaigns']['draft']);
    		$this->assertSame(1, $data['campaigns']['failed_sends']);
    		$this->assertSame(1, $data['campaigns']['attention_count']);
    		$this->assertSame('spring', $data['campaigns']['attention'][0]['id']);

    		$this->assertNotEmpty($data['recent']);
    		$this->assertMatchesRegularExpression('/^(activity|message):\d+$/', (string) $data['recent'][0]['id']);
    	}

    	public function test_the_deal_views_reconcile_with_the_overview(): void
    	{
    		$old = now()->subDays(20);

    		DB::table('nvoos_posts')->insert(array(
    			'title' => 'Stale renewal',
    			'content' => '',
    			'status' => 'publish',
    			'type' => 'deal',
    			'slug' => 'stale-renewal',
    			'meta' => json_encode(array(
    				'lead_id' => $this->contactId,
    				'pipeline_stage' => 'proposal',
    				'deal_amount' => 5000,
    			)),
    			'created_at' => $old,
    			'updated_at' => $old,
    		));

    		$overview = $this->getJson('/api/v1/crm/overview?stale_days=14')->assertOk()->json();

    		$open = $this->getJson('/api/v1/crm/deals?view=open')->assertOk()->json();
    		$this->assertSame($overview['deals']['open'], $open['total']);

    		$stale = $this->getJson('/api/v1/crm/deals?view=stale&stale_days=14')->assertOk()->json();
    		$this->assertSame($overview['deals']['stale'], $stale['total']);
    		$this->assertSame('Stale renewal', $stale['items'][0]['title']);
    		$this->assertArrayHasKey('unchanged_for_days', $stale['items'][0]);
    	}

    	public function test_the_pipeline_counts_each_deal_once_and_reports_weight(): void
    	{
    		DB::table('nvoos_posts')->insert(array(
    			'title' => 'Conflicted',
    			'content' => '',
    			'status' => 'publish',
    			'type' => 'deal',
    			'slug' => 'conflicted',
    			'meta' => json_encode(array(
    				'deal_stage' => 'negotiation',
    				'pipeline_stage' => 'proposal',
    				'deal_amount' => 2000,
    			)),
    			'created_at' => now(),
    			'updated_at' => now(),
    		));

    		$rows = $this->getJson('/api/v1/crm/pipeline')->assertOk()->json();

    		$byStage = array();
    		foreach ( $rows as $row ) {
    			$byStage[ $row['stage'] ] = $row;
    		}

    		$this->assertSame(1, $byStage['negotiation']['count']);
    		$this->assertSame(1, $byStage['proposal']['count']);
    		$this->assertEqualsWithDelta(2000.0 * 0.8, $byStage['negotiation']['weighted'], 0.01);

    		$this->assertSame(2, array_sum(array_column($rows, 'count')));
    	}

    	// ── Fixtures ──────────────────────────────────────────────────────────

    	/**
    	 * Seed one CRM task.
    	 */
    	private function task(string $title, string $due, string $completed): int
    	{
    		return DB::table('nvoos_posts')->insertGetId(array(
    			'title' => $title,
    			'content' => '',
    			'status' => 'publish',
    			'type' => 'crm_activity',
    			'slug' => 'task-' . md5($title),
    			'meta' => json_encode(array(
    				'activity_type' => 'task',
    				'contact_id' => $this->contactId,
    				'due_date' => $due,
    				'completed' => $completed,
    			)),
    			'created_at' => now(),
    			'updated_at' => now(),
    		));
    	}

    private function seedContent(): void
    {
        $now = now();

        $this->contactId = DB::table('nvoos_posts')->insertGetId(array(
            'title' => 'Ada Lovelace',
            'content' => '',
            'status' => 'publish',
            'type' => 'lead',
            'slug' => 'ada-lovelace',
            'meta' => json_encode(array(
                'email' => 'ada@example.test',
                'phone' => '+15550001111',
                'company' => 'Analytical Engines Ltd',
                'lead_status' => 'qualified',
                'lifecycle_stage' => 'lead',
                'lead_score' => 80,
                'tags' => array('vip', 'webinar'),
                '_crm_attribution_first' => array('touch' => 'first', 'utm_source' => 'newsletter'),
                '_crm_attribution_last' => array('touch' => 'last', 'utm_source' => 'retargeting'),
            )),
            'created_at' => $now,
            'updated_at' => $now,
        ));

        $this->companyId = DB::table('nvoos_posts')->insertGetId(array(
            'title' => 'Analytical Engines Ltd',
            'content' => '',
            'status' => 'publish',
            'type' => 'company',
            'slug' => 'analytical-engines',
            'meta' => json_encode(array(
                '_company_website' => 'https://example.test',
                '_company_industry' => 'Computing',
                '_company_contacts' => array($this->contactId, 2),
            )),
            'created_at' => $now,
            'updated_at' => $now,
        ));

        $this->dealId = DB::table('nvoos_posts')->insertGetId(array(
            'title' => 'Renewal 2027',
            'content' => 'Renewal notes.',
            'status' => 'publish',
            'type' => 'deal',
            'slug' => 'renewal-2027',
            'meta' => json_encode(array(
                'lead_id' => $this->contactId,
                'pipeline_stage' => 'proposal',
                'deal_amount' => 5000,
                'deal_currency' => 'USD',
                'deal_probability' => 0.65,
                'stage_history' => array(
                    array('from' => 'negotiation', 'to' => 'proposal', 'at' => '2026-12-01T10:00:00Z', 'source' => 'tool'),
                ),
            )),
            'created_at' => $now,
            'updated_at' => $now,
        ));

        DB::table('nvoos_posts')->insert(array(
            'title' => 'Discovery call',
            'content' => 'Talked through the renewal scope.',
            'status' => 'publish',
            'type' => 'crm_activity',
            'slug' => 'activity-discovery-call',
            'meta' => json_encode(array(
                'contact_id' => $this->contactId,
                'activity_type' => 'call',
                'direction' => 'internal',
            )),
            'created_at' => $now->copy()->subHour(),
            'updated_at' => $now->copy()->subHour(),
        ));

        DB::table('nvoos_posts')->insert(array(
            'title' => 'Hello from Ada',
            'content' => 'Could you send the renewal quote?',
            'status' => 'publish',
            'type' => 'crm_message',
            'slug' => 'message-hello-from-ada',
            'meta' => json_encode(array(
                'contact_id' => $this->contactId,
                'channel' => 'email',
                'direction' => 'inbound',
                'sender_email' => 'ada@example.test',
                'subject' => 'Hello from Ada',
                'logged_at' => $now->copy()->toIso8601ZuluString(),
            )),
            'created_at' => $now,
            'updated_at' => $now,
        ));
    }
}
