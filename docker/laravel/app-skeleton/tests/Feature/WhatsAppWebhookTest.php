<?php

namespace Tests\Feature;

use App\Events\WhatsAppWebhookReceived;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The inbound WhatsApp webhook (`/api/v1/webhooks/whatsapp/{connectionId}`).
 *
 * The rules worth pinning:
 *
 *  1. GET echoes `hub.challenge` as plain text only after a constant-time
 *     `hub.verify_token` comparison (Meta's subscription handshake).
 *  2. POST validates the `X-Hub-Signature-256` HMAC over the raw body before
 *     anything is parsed, using the connection's app secret — not the access
 *     token.
 *  3. Everything fails closed with a uniform 403; there is no enumeration
 *     oracle (an unknown id and a missing secret answer the same way).
 *  4. A valid, verified POST dispatches `WhatsAppWebhookReceived` and
 *     acknowledges with a 200 so Meta does not retry.
 */
final class WhatsAppWebhookTest extends TestCase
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
        $this->actAsAdmin();

        return $this->postJson('/api/v1/pro/remote-sites', array_merge([
            'name' => 'CourtMatch WhatsApp',
            'connection_type' => 'whatsapp',
            'phone_number_id' => '123456789012345',
            'access_token' => 'wa-token',
            'webhook_secret' => 'app-secret',
            'verify_token' => 'verify-token-123',
        ], $overrides))->assertCreated()->json('item');
    }

    private function signature(string $raw, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $raw, $secret);
    }

    public function test_verify_echoes_the_challenge_as_plain_text(): void
    {
        $id = (string) $this->createWhatsapp()['id'];

        $response = $this->get(
            '/api/v1/webhooks/whatsapp/'.$id.'?hub.mode=subscribe&hub.verify_token=verify-token-123&hub.challenge=challenge-abc'
        );

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->assertSame('challenge-abc', $response->getContent());
    }

    public function test_verify_rejects_a_wrong_token(): void
    {
        $id = (string) $this->createWhatsapp()['id'];

        $this->get(
            '/api/v1/webhooks/whatsapp/'.$id.'?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=challenge-abc'
        )->assertForbidden();
    }

    public function test_verify_rejects_missing_parameters(): void
    {
        $id = (string) $this->createWhatsapp()['id'];

        $this->get('/api/v1/webhooks/whatsapp/'.$id.'?hub.mode=subscribe')
            ->assertForbidden();
    }

    public function test_verify_rejects_an_unknown_connection(): void
    {
        $this->actAsAdmin();

        $this->get(
            '/api/v1/webhooks/whatsapp/01J0000000000000000000000?hub.mode=subscribe&hub.verify_token=verify-token-123&hub.challenge=challenge-abc'
        )->assertForbidden();
    }

    public function test_handle_accepts_a_valid_signature_and_dispatches_the_event(): void
    {
        Event::fake();

        $id = (string) $this->createWhatsapp()['id'];

        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'waba-id',
                'changes' => [[
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'messages' => [['id' => 'wamid.1', 'from' => '94771234567', 'type' => 'text', 'text' => ['body' => 'YES']]],
                    ],
                ]],
            ]],
        ];

        $raw = (string) json_encode($payload);
        $sig = $this->signature($raw, 'app-secret');

        $response = $this->call('POST', '/api/v1/webhooks/whatsapp/'.$id, [], [], [], [
            'HTTP_X_Hub_Signature_256' => $sig,
            'CONTENT_TYPE' => 'application/json',
        ], $raw);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        Event::assertDispatched(WhatsAppWebhookReceived::class, function (WhatsAppWebhookReceived $event) use ($id): bool {
            return $event->connectionId === $id
                && 'whatsapp_business_account' === ($event->payload['object'] ?? null);
        });
    }

    public function test_handle_rejects_a_tampered_signature(): void
    {
        Event::fake();

        $id = (string) $this->createWhatsapp()['id'];
        $raw = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => []]);
        $sig = $this->signature($raw, 'wrong-secret');

        $this->call('POST', '/api/v1/webhooks/whatsapp/'.$id, [], [], [], [
            'HTTP_X_Hub_Signature_256' => $sig,
            'CONTENT_TYPE' => 'application/json',
        ], $raw)->assertForbidden();

        Event::assertNotDispatched(WhatsAppWebhookReceived::class);
    }

    public function test_handle_rejects_a_missing_signature(): void
    {
        $id = (string) $this->createWhatsapp()['id'];
        $raw = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => []]);

        $this->call('POST', '/api/v1/webhooks/whatsapp/'.$id, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $raw)->assertForbidden();
    }

    public function test_handle_rejects_when_no_webhook_secret_is_configured(): void
    {
        Event::fake();

        // Passing null omits the field, so the connection stores no webhook secret.
        $id = (string) $this->createWhatsapp(['webhook_secret' => null])['id'];

        $raw = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => []]);
        $sig = $this->signature($raw, 'app-secret');

        $this->call('POST', '/api/v1/webhooks/whatsapp/'.$id, [], [], [], [
            'HTTP_X_Hub_Signature_256' => $sig,
            'CONTENT_TYPE' => 'application/json',
        ], $raw)->assertForbidden();

        Event::assertNotDispatched(WhatsAppWebhookReceived::class);
    }
}
