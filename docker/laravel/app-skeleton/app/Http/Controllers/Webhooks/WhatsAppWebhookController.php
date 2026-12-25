<?php

namespace App\Http\Controllers\Webhooks;

use App\Events\WhatsAppWebhookReceived;
use App\Support\RemoteSites\RemoteSiteStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inbound WhatsApp webhooks (`/api/v1/webhooks/whatsapp/{connectionId}`).
 *
 * Public by necessity — Meta calls the URL with no session — so the two things
 * that must be right are:
 *
 *  - **GET** echoes `hub.challenge` as plain text after a constant-time
 *    `hub.verify_token` comparison (Meta's subscription handshake).
 *  - **POST** validates the `X-Hub-Signature-256` HMAC over the raw body with
 *    the connection's app secret, constant-time, before anything is parsed.
 *
 * Both resolve their secret through {@see RemoteSiteStore::webhookSecretsFor()},
 * the tenant-agnostic, ULID-keyed, fail-closed accessor — the only place this
 * controller touches a secret. Every failure is a uniform 403.
 */
final class WhatsAppWebhookController
{
    /**
     * GET — the Meta subscription handshake.
     */
    public function verify(string $connectionId, Request $request, RemoteSiteStore $sites): Response
    {
        // Meta sends hub.mode / hub.verify_token / hub.challenge with dots;
        // PHP (and some proxies) map dots to underscores, so accept both.
        $mode = $this->param($request, 'hub.mode', 'hub_mode');
        $verifyToken = $this->param($request, 'hub.verify_token', 'hub_verify_token');
        $challenge = $this->param($request, 'hub.challenge', 'hub_challenge');

        if ('' === $mode || '' === $verifyToken || '' === $challenge) {
            return $this->forbidden('WhatsApp webhook verification failed.');
        }

        $secrets = $sites->webhookSecretsFor($connectionId);

        if ('' === $secrets['verify_token']) {
            return $this->forbidden('WhatsApp webhook verify token is not configured.');
        }

        if ('subscribe' !== $mode || ! hash_equals($secrets['verify_token'], $verifyToken)) {
            return $this->forbidden('WhatsApp webhook verification failed.');
        }

        // Meta requires the challenge echoed as plain text, never JSON.
        return response($challenge, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /**
     * POST — a signed event.
     */
    public function handle(string $connectionId, Request $request, RemoteSiteStore $sites): JsonResponse
    {
        $secrets = $sites->webhookSecretsFor($connectionId);

        if ('' === $secrets['webhook_secret']) {
            return $this->forbidden('WhatsApp webhook authentication is not configured.');
        }

        $signature = trim((string) $request->header('X-Hub-Signature-256', ''));

        if ('' === $signature) {
            return $this->forbidden('WhatsApp webhook signature is missing.');
        }

        $raw = (string) $request->getContent();
        $expected = 'sha256='.hash_hmac('sha256', $raw, $secrets['webhook_secret']);

        if (! hash_equals($expected, $signature)) {
            return $this->forbidden('WhatsApp webhook signature is invalid.');
        }

        $payload = json_decode($raw, true);

        if (! is_array($payload) || 'whatsapp_business_account' !== ($payload['object'] ?? '')) {
            // Ack malformed/foreign payloads with a 200 so Meta does not retry them.
            return response()->json(['success' => false, 'message' => 'Invalid object type'], 200);
        }

        WhatsAppWebhookReceived::dispatch($connectionId, $payload);

        // Acknowledge immediately; processing happens in a listener so the
        // provider is not kept waiting.
        return response()->json(['success' => true, 'message' => 'Webhook processed'], 200);
    }

    private function param(Request $request, string $dotted, string $underscored): string
    {
        return trim((string) ($request->query($dotted) ?? $request->query($underscored) ?? ''));
    }

    private function forbidden(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], 403);
    }
}
