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
 * `brevo` (email) and `notify_lk` (SMS) — the two channel types ported from
 * the WordPress Pro email-marketing / CRM toolkits onto the Remote Sites store.
 *
 * The rules worth pinning:
 *
 *  1. The secret is sealed and never echoed, like every other credential. For
 *     Brevo that is the API key; for notify.lk the API key (the user ID and
 *     sender ID are not secret).
 *  2. Both types have a fixed, provider-owned endpoint, so the "no URL" guard
 *     must not swallow them.
 *  3. Brevo authenticates with an `api-key` header (derived `custom_header`).
 *  4. notify.lk reports validity in the response body (`status: "success"`),
 *     not the HTTP status code, so the verifier decodes the body.
 */
final class RemoteSitesBrevoNotifyLkTest extends TestCase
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
    private function createBrevo(array $overrides = []): array
    {
        return $this->postJson('/api/v1/pro/remote-sites', array_merge([
            'name' => 'Brevo transactional',
            'connection_type' => 'brevo',
            'api_key' => 'xkeysib-secret',
            'from_email' => 'game@example.com',
            'from_name' => 'CourtMatch',
        ], $overrides))->assertCreated()->json('item');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function createNotifyLk(array $overrides = []): array
    {
        return $this->postJson('/api/v1/pro/remote-sites', array_merge([
            'name' => 'notify.lk SMS',
            'connection_type' => 'notify_lk',
            'user_id' => '12345',
            'api_key' => 'nlk-secret',
            'sender_id' => 'NotifyDEMO',
        ], $overrides))->assertCreated()->json('item');
    }

    public function test_both_types_are_registered_with_the_right_secrets(): void
    {
        $brevo = collect(RemoteSiteTypes::find('brevo')['fields'])->keyBy('key');
        $notifyLk = collect(RemoteSiteTypes::find('notify_lk')['fields'])->keyBy('key');

        $this->assertTrue($brevo['api_key']['secret']);
        $this->assertFalse((bool) ($brevo['from_email']['secret'] ?? false));

        $this->assertTrue($notifyLk['api_key']['secret']);
        $this->assertFalse((bool) ($notifyLk['user_id']['secret'] ?? false));
        $this->assertFalse((bool) ($notifyLk['sender_id']['secret'] ?? false));
    }

    public function test_create_seals_the_secret_and_derives_the_auth_type(): void
    {
        $this->actAsAdmin();

        $brevo = $this->createBrevo();
        $this->assertSame('brevo', $brevo['connection_type']);
        $this->assertSame('custom_header', $brevo['auth_type']);
        $this->assertTrue($brevo['has_credentials']);
        $this->assertSame('game@example.com', $brevo['from_email']);
        $this->assertArrayNotHasKey('api_key', $brevo);
        $this->assertStringNotContainsString('xkeysib-secret', (string) json_encode($brevo));

        $notifyLk = $this->createNotifyLk();
        $this->assertSame('notify_lk', $notifyLk['connection_type']);
        $this->assertSame('none', $notifyLk['auth_type']);
        $this->assertTrue($notifyLk['has_credentials']);
        $this->assertSame('12345', $notifyLk['user_id']);
        $this->assertSame('NotifyDEMO', $notifyLk['sender_id']);
        $this->assertArrayNotHasKey('api_key', $notifyLk);
        $this->assertStringNotContainsString('nlk-secret', (string) json_encode($notifyLk));

        $sealed = DB::table('nvoos_remote_sites')->pluck('credentials')->map(
            static fn ($row) => (string) $row
        )->implode("\n");
        $this->assertStringNotContainsString('xkeysib-secret', $sealed);
        $this->assertStringNotContainsString('nlk-secret', $sealed);
    }

    public function test_brevo_verification_probes_the_account_with_the_api_key_header(): void
    {
        $http = (new FakeHttpClient())->queue(200, ['email' => 'game@example.com']);

        $result = (new RemoteSiteVerifier($http))->verify('brevo', '', [
            'api_key' => 'xkeysib-secret',
        ]);

        $this->assertTrue($result['success']);
        $this->assertCount(1, $http->requests);
        $this->assertSame('GET', $http->requests[0]['method']);
        $this->assertSame('https://api.brevo.com/v3/account', $http->requests[0]['url']);
        $this->assertSame('xkeysib-secret', $http->requests[0]['headers']['api-key']);
    }

    public function test_brevo_rejection_names_the_key(): void
    {
        $http = (new FakeHttpClient())->queue(401, ['message' => 'Key not found']);

        $result = (new RemoteSiteVerifier($http))->verify('brevo', '', [
            'api_key' => 'wrong',
        ]);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('401', $result['message']);
    }

    public function test_brevo_missing_key_is_a_message_not_a_call(): void
    {
        $http = new FakeHttpClient();

        $result = (new RemoteSiteVerifier($http))->verify('brevo', '', []);

        $this->assertFalse($result['success']);
        $this->assertSame([], $http->requests);
    }

    public function test_notifylk_verification_decodes_the_status_body(): void
    {
        $http = (new FakeHttpClient())->queue(200, ['status' => 'success', 'data' => ['active' => true]]);

        $result = (new RemoteSiteVerifier($http))->verify('notify_lk', '', [
            'user_id' => '12345',
            'api_key' => 'nlk-secret',
        ]);

        $this->assertTrue($result['success']);
        $this->assertCount(1, $http->requests);
        $this->assertSame('GET', $http->requests[0]['method']);
        $this->assertStringStartsWith('https://app.notify.lk/api/v1/status?', $http->requests[0]['url']);
        $this->assertStringContainsString('user_id=12345', $http->requests[0]['url']);
        $this->assertStringContainsString('api_key=nlk-secret', $http->requests[0]['url']);
    }

    public function test_notifylk_rejects_a_non_success_status_body(): void
    {
        $http = (new FakeHttpClient())->queue(200, ['status' => 'error', 'data' => 'Invalid credentials']);

        $result = (new RemoteSiteVerifier($http))->verify('notify_lk', '', [
            'user_id' => '12345',
            'api_key' => 'wrong',
        ]);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('rejected', $result['message']);
    }

    public function test_notifylk_missing_credentials_is_a_message_not_a_call(): void
    {
        $http = new FakeHttpClient();

        $result = (new RemoteSiteVerifier($http))->verify('notify_lk', '', [
            'user_id' => '12345',
        ]);

        $this->assertFalse($result['success']);
        $this->assertSame([], $http->requests);
    }

    public function test_the_api_surface_accepts_both_channel_types(): void
    {
        $this->actAsAdmin();

        $brevoId = (string) $this->createBrevo()['id'];
        $notifyLkId = (string) $this->createNotifyLk()['id'];

        $types = $this->getJson('/api/v1/pro/remote-sites')
            ->assertOk()
            ->json('items');

        $byType = collect($types)->keyBy('connection_type');
        $this->assertSame($brevoId, $byType['brevo']['id']);
        $this->assertSame($notifyLkId, $byType['notify_lk']['id']);

        $this->deleteJson('/api/v1/pro/remote-sites/'.$brevoId)->assertOk();
        $this->deleteJson('/api/v1/pro/remote-sites/'.$notifyLkId)->assertOk();
    }
}
