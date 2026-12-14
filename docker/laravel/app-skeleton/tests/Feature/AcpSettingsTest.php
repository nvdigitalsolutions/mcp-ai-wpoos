<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ACP settings gate and catalogue parity — Proposal 208.
 *
 * `enable_acp_server` hides the routes with 404 and `acp_require_approval` is
 * read by the prompt stream. Both must be present and writable through the
 * settings service, and the coverage map must classify both as enforced.
 */
class AcpSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_enable_acp_server_defaults_on_and_disabling_hides_the_routes(): void
    {
        $user = $this->administrator();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => array('protocolVersion' => 1),
        ))->assertOk()->assertJsonPath('result.protocolVersion', 1);

        $applied = $this->app->make(SettingsService::class)->write(
            array('enable_acp_server' => false),
            SettingsService::SURFACE_ADMIN
        );

        $this->assertSame(array('enable_acp_server'), $applied);

        $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'initialize',
            'params' => array('protocolVersion' => 1),
        ))->assertStatus(404)->assertJsonPath('code', 'acp_disabled');

        $this->postJson('/api/v1/acp/prompt', array(
            'sessionId' => 'sess_x',
            'prompt' => array(array('type' => 'text', 'text' => 'hi')),
        ))->assertStatus(404)->assertJsonPath('code', 'acp_disabled');

        $this->postJson('/api/v1/acp/permission', array())->assertStatus(404)->assertJsonPath('code', 'acp_disabled');

        $this->getJson('/api/v1/acp/sse')->assertStatus(404)->assertJsonPath('code', 'acp_disabled');
    }

    public function test_acp_require_approval_is_writable_and_defaults_on(): void
    {
        $settings = $this->app->make(SettingsService::class);

        $this->assertTrue((bool) $settings->value('acp_require_approval'));

        $applied = $settings->write(
            array('acp_require_approval' => false),
            SettingsService::SURFACE_ADMIN
        );

        $this->assertSame(array('acp_require_approval'), $applied);
        $this->assertFalse((bool) $settings->value('acp_require_approval'));
    }

    public function test_catalogue_and_coverage_agree_on_the_acp_settings(): void
    {
        $catalogue = json_decode((string) file_get_contents(resource_path('settings/catalogue.json')), true);
        $fields = array_column($catalogue['fields'] ?? array(), null, 'key');

        $this->assertArrayHasKey('enable_acp_server', $fields);
        $this->assertArrayHasKey('acp_require_approval', $fields);
        $this->assertSame('tenant', $fields['enable_acp_server']['scope']);
        $this->assertSame('tenant', $fields['acp_require_approval']['scope']);
        $this->assertTrue($fields['enable_acp_server']['default']);
        $this->assertTrue($fields['acp_require_approval']['default']);

        $coverage = json_decode((string) file_get_contents(resource_path('settings/coverage.json')), true);
        $rows = array_column($coverage['fields'] ?? array(), null, 'key');

        $this->assertSame('enforced', $rows['enable_acp_server']['bucket']);
        $this->assertSame('enforced', $rows['acp_require_approval']['bucket']);
    }

    private function administrator(): User
    {
        return User::factory()->admin()->create();
    }
}
