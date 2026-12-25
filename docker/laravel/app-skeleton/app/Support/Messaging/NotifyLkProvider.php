<?php

namespace App\Support\Messaging;

use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Throwable;

/**
 * SMS over the notify.lk gateway (Sri Lanka).
 *
 * Credentials travel as form fields (`user_id`, `api_key`, `sender_id`), not
 * headers — that is notify.lk's API design. The recipient is normalised to
 * digits only (`94…`, no `+`), and the gateway reports success as a `status`
 * field in the response body rather than the HTTP status code.
 */
final class NotifyLkProvider implements ChannelProvider
{
    private const ENDPOINT = 'https://app.notify.lk/api/v1/send';

    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    public function send(OutboundMessage $message, array $credentials): array
    {
        $userId = trim((string) ($credentials['user_id'] ?? ''));
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));
        $senderId = trim((string) ($credentials['sender_id'] ?? ''));

        if ('' === $userId || '' === $apiKey || '' === $senderId) {
            return [
                'success' => false,
                'message' => 'notify.lk is not fully configured (user_id, api_key and sender_id are required).',
                'provider_message_id' => null,
            ];
        }

        $to = preg_replace('/\\D/', '', $message->to);

        if ('' === $to) {
            return [
                'success' => false,
                'message' => 'A valid recipient phone number is required.',
                'provider_message_id' => null,
            ];
        }

        $form = http_build_query([
            'user_id' => $userId,
            'api_key' => $apiKey,
            'sender_id' => $senderId,
            'message' => $message->body,
            'to' => $to,
        ]);

        try {
            $response = $this->http->send('POST', self::ENDPOINT, [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Accept' => 'application/json',
            ], $form);
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Could not reach the notify.lk API: '.$e->getMessage(),
                'provider_message_id' => null,
            ];
        }

        $decoded = json_decode($response->body, true);

        if (200 !== $response->statusCode) {
            $error = is_array($decoded) && isset($decoded['error'])
                ? (string) $decoded['error']
                : 'The notify.lk API returned an error.';

            return ['success' => false, 'message' => $error, 'provider_message_id' => null];
        }

        $status = is_array($decoded) ? strtolower((string) ($decoded['status'] ?? '')) : '';

        if ('success' !== $status && 'ok' !== $status) {
            return ['success' => false, 'message' => 'notify.lk returned a non-success status.', 'provider_message_id' => null];
        }

        $messageId = is_array($decoded) && isset($decoded['message_id'])
            ? (string) $decoded['message_id']
            : null;

        return ['success' => true, 'message' => 'SMS sent via notify.lk.', 'provider_message_id' => $messageId];
    }
}
