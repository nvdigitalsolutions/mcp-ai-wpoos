<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Nvoos\Core\Domain\Contract\CampaignStoreInterface;
use Nvoos\Core\Domain\Contract\SegmentStoreInterface;
use Tests\TestCase;

/**
 * Proposal 195 S5 — segments and campaigns are per-estate.
 *
 * The two new tables carry `tenant_id` and their models scope every read, so
 * the same slug may exist in two estates with different definitions and
 * different results. The test proves that through the HTTP surface, not by
 * reading the models: a resolver bug would survive a model-level assertion.
 *
 * Content rows (`nvoos_posts`) are deliberately not tenant-scoped on this
 * runtime — the table predates the tenancy seam and carries no `tenant_id`.
 * That is a runtime-wide limitation, not a CRM choice; the isolation guarantee
 * here is that a *definition* is never read across estates. The preview
 * assertions pin exactly that: two same-slug segments evaluate their own rule
 * against the shared contact set.
 */
class CrmTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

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

        $this->admin = User::factory()->admin()->create();

        Tenant::query()->create(array(
            'id' => 'estate-b',
            'name' => 'Estate B',
            'slug' => 'estate-b',
            'is_operator' => false,
        ));

        // One principal in both estates, selected per request by the header, so
        // the test exercises the real tenancy seam rather than two sessions.
        $this->admin->tenants()->attach('estate-b');

        Sanctum::actingAs($this->admin);

        DB::table('nvoos_posts')->insert(array(
            'title' => 'Grace Hopper',
            'content' => '',
            'status' => 'publish',
            'type' => 'lead',
            'slug' => 'grace-hopper',
            'meta' => json_encode(array('lead_score' => 80)),
            'created_at' => now(),
            'updated_at' => now(),
        ));
    }

    public function test_a_segment_definition_never_crosses_estates(): void
    {
        		$this->postJson('/api/v1/crm/segments', $this->segmentPayload(90), $this->estateHeader('default'))
            			->assertOk()
            			->assertJsonPath('data.segment.id', 'hot');

        $this->postJson('/api/v1/crm/segments', $this->segmentPayload(50), $this->estateHeader('estate-b'))
            ->assertOk()
            ->assertJsonPath('data.segment.id', 'hot');

        		$this->getJson('/api/v1/crm/segments/hot', $this->estateHeader('default'))
            			->assertOk()
            			->assertJsonPath('data.segment.rule.groups.0.conditions.0.value', 90);

        $this->getJson('/api/v1/crm/segments/hot', $this->estateHeader('estate-b'))
            ->assertOk()
            ->assertJsonPath('data.segment.rule.groups.0.conditions.0.value', 50);

        // Each definition is previewed against the shared contact set: the
        // count proves which rule ran, not merely which row was returned.
        		$this->getJson('/api/v1/crm/segments/hot/preview', $this->estateHeader('default'))
            			->assertOk()
            			->assertJsonPath('data.count', 0);

        $this->getJson('/api/v1/crm/segments/hot/preview', $this->estateHeader('estate-b'))
            ->assertOk()
            ->assertJsonPath('data.count', 1);

        		$this->getJson('/api/v1/crm/segments', $this->estateHeader('default'))
            			->assertOk()
            			->assertJsonPath('data.total', 1);

        $this->getJson('/api/v1/crm/segments', $this->estateHeader('estate-b'))
            ->assertOk()
            ->assertJsonPath('data.total', 1);
    }

    public function test_a_campaign_and_its_results_never_cross_estates(): void
    {
        		$this->postJson('/api/v1/crm/campaigns', array(
        			'name' => 'Spring',
        			'channels' => array('email'),
        		), $this->estateHeader('default'))->assertOk();

        // Same slug in the other estate is a new row, because the unique key
        // is (tenant_id, slug) rather than slug alone.
        $this->getJson('/api/v1/crm/campaigns/spring', $this->estateHeader('estate-b'))->assertNotFound();

        		$this->postJson(
        			'/api/v1/crm/campaigns',
        			array('id' => 'spring', 'name' => 'Spring B', 'channels' => array('email')),
        			$this->estateHeader('estate-b')
        		)
            ->assertOk()
            ->assertJsonPath('data.campaign.id', 'spring')
            ->assertJsonPath('data.campaign.name', 'Spring B');

        		$this->getJson('/api/v1/crm/campaigns/spring', $this->estateHeader('default'))
            			->assertOk()
            			->assertJsonPath('data.campaign.name', 'Spring');

        $this->getJson('/api/v1/crm/campaigns/spring', $this->estateHeader('estate-b'))
            ->assertOk()
            ->assertJsonPath('data.campaign.name', 'Spring B');

        app(CampaignStoreInterface::class)->recordResult(
            'spring',
            array('outcome' => 'sent', 'channel' => 'email', 'recipient_id' => 1)
        );

        		$this->getJson('/api/v1/crm/campaigns/spring/performance', $this->estateHeader('default'))
            			->assertOk()
            			->assertJsonPath('data.performance.sent', 1);

        $this->getJson('/api/v1/crm/campaigns/spring/performance', $this->estateHeader('estate-b'))
            ->assertOk()
            ->assertJsonPath('data.performance.sent', 0);
    }

    	public function test_the_store_contract_is_estate_scoped_outside_a_request(): void
    	{
    		$rule = array(
    			'match' => 'all',
    			'groups' => array(
    				array(
    					'match' => 'all',
    					'conditions' => array(
    						array('field' => 'lead_score', 'operator' => 'gte', 'value' => 50),
    					),
    				),
    			),
    		);

    		TenantContext::runAs('estate-b', function () use ($rule): void {
    			$saved = app(SegmentStoreInterface::class)->saveSegment(array(
    				'id' => 'run-as',
    				'name' => 'Run as',
    				'rule' => $rule,
    			));

    			$this->assertIsArray($saved);
    			$this->assertSame('run-as', $saved['id']);
    		});

    		$this->assertNull(
    			app(SegmentStoreInterface::class)->getSegment('run-as'),
    			'A segment written into estate-b must not be visible from the default estate.'
    		);

    		TenantContext::runAs('estate-b', function (): void {
    			$this->assertNotNull(app(SegmentStoreInterface::class)->getSegment('run-as'));
    		});
    	}

    /**
     * A payload with one score condition.
     *
     * @return array<string, mixed>
     */
    private function segmentPayload(int $score): array
    {
        return array(
            'id' => 'hot',
            'name' => 'Hot',
            'match' => 'all',
            'groups' => array(
                array(
                    'match' => 'all',
                    'conditions' => array(
                        array('field' => 'lead_score', 'operator' => 'gte', 'value' => $score),
                    ),
                ),
            ),
        );
    }

    /**
     * Request headers selecting an estate.
     *
     * @return array<string, string>
     */
    private function estateHeader(string $estate): array
    {
        return array('X-Tenant-Id' => $estate);
    }
}
