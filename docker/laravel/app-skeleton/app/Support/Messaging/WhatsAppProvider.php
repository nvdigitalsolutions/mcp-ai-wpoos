<?php

namespace App\Support\Messaging;

use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Throwable;

/**
 * WhatsApp text messages over the Meta Cloud API.
 *
 * The endpoint is derived from the phone number ID and Graph API version, so
 * the connection has no operator-supplied URL. The recipient is normalised to
 * digits only (no `+`), matching the Cloud API's `to` format.
 */
final class WhatsAppProvider implements ChannelProvider
{
    private const DEFAULT_GRAPH_API_VERSION = 'v21.0';

    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    public function send(OutboundMessage $message, array $credentials): array
    {
        $token = trim((string) ($credentials['access_token'] ?? ''));
        $phoneNumberId = trim((string) ($credentials['phone_number_id'] ?? ''));

        if ('' === $token || '' === $phoneNumberId) {
            return [
                'success' => false,
                'message' => 'A WhatsApp access token and phone number ID are required to send.',
                'provider_message_id' => null,
            ];
        }

        $version = trim((string) ($credentials['graph_api_version'] ?? ''));

        if ('' === $version || 1 !== preg_match('/^v\\d+\\.\\d+$/', $version)) {
            $version = self::DEFAULT_GRAPH_API_VERSION;
        }

        $to = preg_replace('/\\D/', '', $message->to);

        if ('' === $to) {
            return [
                'success' => false,
                'message' => 'A valid recipient phone number is required.',
                'provider_message_id' => null,
            ];
        }

        if (null !== $message->template && '' === trim((string) ($message->template['name'] ?? ''))) {
            return [
                'success' => false,
                'message' => 'A WhatsApp template name is required.',
                'provider_message_id' => null,
            ];
        }

        $payload = null !== $message->template
            ? $this->templatePayload($to, $message->template)
            : [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'text',
                'text' => ['body' => $message->body, 'preview_url' => true],
            ];

        $endpoint = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            $version,
            rawurlencode($phoneNumberId),
        );

        try {
            $response = $this->http->send('POST', $endpoint, [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer '.$token,
            ], (string) json_encode($payload));
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Could not reach the WhatsApp API: '.$e->getMessage(),
                'provider_message_id' => null,
            ];
        }

        $decoded = json_decode($response->body, true);

        if (200 !== $response->statusCode || (is_array($decoded) && isset($decoded['error']))) {
            $error = is_array($decoded) && isset($decoded['error']['message'])
                ? (string) $decoded['error']['message']
                : 'The WhatsApp API returned an error.';

            return ['success' => false, 'message' => $error, 'provider_message_id' => null];
        }

        $messageId = is_array($decoded) && isset($decoded['messages'][0]['id'])
            ? (string) $decoded['messages'][0]['id']
            : null;

        return ['success' => true, 'message' => 'WhatsApp message sent.', 'provider_message_id' => $messageId];
    }

    /**
     * Build a Meta-approved template message.
     *
     * Templates are how a business re-engages a customer outside the 24-hour
     * customer-service window (free-form text would return error 131047).
     *
     * @param array{name: string, language: string, components?: list<array<string, mixed>>} $template
     *
     * @return array<string, mixed>
     */
    private function templatePayload(string $to, array $template): array
    {
        $data = [
            'name' => (string) ($template['name'] ?? ''),
            'language' => ['code' => (string) ($template['language'] ?? 'en_US')],
        ];

        if (! empty($template['components']) && is_array($template['components'])) {
            $data['components'] = $template['components'];
        }

        return [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $data,
        ];
    }
}
