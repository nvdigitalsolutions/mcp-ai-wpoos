<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RemoteSites\RemoteSiteTypes;
use App\Support\RemoteSites\RemoteSiteVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakeHttpClient;
use Tests\TestCase;

/**
 * `whatsapp` — the messaging connection type.
 *
 * The rules worth pinning:
 *
 *  1. The access token (and the webhook/verify secrets) are sealed, like every
 *     other credential.
 *  2. A WhatsApp connection has no operator-supplied URL — verification probes
 *     the Meta Graph API from the phone number ID, so the "no URL" guard must
 *     not swallow it.
 *  3. An App Access Token ({app_id}|{hash}) cannot use the Cloud API and is
 *     rejected before the round trip.
 */
final class RemoteSitesWhatsappTest extends TestCase
{
    use RefreshDatabase;

    private function actAsAdmin(): User
    {
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function createWhatsapp(array $overrides = []): array
    {
        return $this->postJson('/api/v1/pro/remote-sites', array_merge([
            'name' => 'CourtMatch WhatsApp',
            'connection_type' => 'whatsapp',
            'phone_number_id' => '123456789012345',
            'access_token' => 'wa-token',
        ], $overrides))->assertCreated()->json('item');
    }

    public function test_the_type_is_registered_with_the_token_secret(): void
    {
        $definition = RemoteSiteTypes::find('whatsapp');

        $this->assertNotNull($definition);

        $byKey = collect($definition['fields'])->keyBy('key');

        $this->assertTrue($byKey['access_token']['secret']);
        $this->assertTrue($byKey['webhook_secret']['secret']);
        $this->assertTrue($byKey['verify_token']['secret']);
        $this->assertFalse((bool) ($byKey['phone_number_id']['secret'] ?? false));
        $this->assertFalse((bool) ($byKey['display_phone_number']['secret'] ?? false));
    }

    public function test_create_seals_the_token_and_derives_bearer_auth(): void
    {
        $this->actAsAdmin();

        $item = $this->createWhatsapp();

        $this->assertSame('whatsapp', $item['connection_type']);
        $this->assertSame('bearer', $item['auth_type']);
        $this->assertTrue($item['has_credentials']);
        $this->assertTrue($item['enabled']);
        $this->assertSame('123456789012345', $item['phone_number_id']);

        $this->assertArrayNotHasKey('access_token', $item);
        $this->assertStringNotContainsString('wa-token', (string) json_encode($item));

        $sealed = (string) DB::table('nvoos_remote_sites')->value('credentials');
        $this->assertStringNotContainsString('wa-token', $sealed);
    }

    public function test_verification_probes_the_graph_api(): void
    {
        $http = (new FakeHttpClient())->queue(200, ['display_phone_number' => '+1 555 000 1234']);

        $result = (new RemoteSiteVerifier($http))->verify('whatsapp', '', [
            'phone_number_id' => '123456789012345',
            'access_token' => 'wa-token',
        ]);

        $this->assertTrue($result['success']);
        $this->assertCount(1, $http->requests);
        $this->assertSame('GET', $http->requests[0]['method']);
        $this->assertSame(
            'https://graph.facebook.com/v21.0/123456789012345?fields=display_phone_number,verified_name',
            $http->requests[0]['url'],
        );
        $this->assertSame('Bearer wa-token', $http->requests[0]['headers']['Authorization']);
    }

    public function test_rejected_token_reports_the_scope(): void
    {
        $http = (new FakeHttpClient())->queue(401, ['error' => ['message' => 'Unauthorized']]);

        $result = (new RemoteSiteVerifier($http))->verify('whatsapp', '', [
            'phone_number_id' => '123456789012345',
            'access_token' => 'bad',
        ]);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('whatsapp_business_messaging', $result['message']);
    }

    public function test_missing_token_is_a_message_not_a_call(): void
    {
        $http = new FakeHttpClient();

        $result = (new RemoteSiteVerifier($http))->verify('whatsapp', '', [
            'phone_number_id' => '123456789012345',
        ]);

        $this->assertFalse($result['success']);
        $this->assertSame([], $http->requests);
    }

    public function test_an_app_access_token_is_rejected_without_a_call(): void
    {
        $http = new FakeHttpClient();

        $result = (new RemoteSiteVerifier($http))->verify('whatsapp', '', [
            'phone_number_id' => '123456789012345',
            'access_token' => '123456|abcdef',
        ]);

        $this->assertFalse($result['success']);
        $this->assertSame([], $http->requests);
    }

    public function test_the_api_surface_accepts_a_whatsapp_connection(): void
    {
        $this->actAsAdmin();

        $id = (string) $this->createWhatsapp()['id'];

        $this->getJson('/api/v1/pro/remote-sites')
            ->assertOk()
            ->assertJsonPath('items.0.connection_type', 'whatsapp')
            ->assertJsonPath('items.0.id', $id);

        $this->deleteJson('/api/v1/pro/remote-sites/'.$id)->assertOk();
    }
}
