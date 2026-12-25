<?php

namespace App\Support\Messaging;

use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Throwable;

/**
 * Transactional email over the Brevo (Sendinblue) API.
 *
 * Brevo authenticates with an `api-key` header (not bearer/basic). The sender
 * falls back to the connection's `from_email` / `from_name` when the message
 * does not override it.
 */
final class BrevoProvider implements ChannelProvider
{
    private const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    public function send(OutboundMessage $message, array $credentials): array
    {
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));

        if ('' === $apiKey) {
            return [
                'success' => false,
                'message' => 'A Brevo API key is required to send email.',
                'provider_message_id' => null,
            ];
        }

        $to = trim($message->to);

        if ('' === $to || false === filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'A valid recipient email address is required.',
                'provider_message_id' => null,
            ];
        }

        if ('' === trim($message->subject)) {
            return [
                'success' => false,
                'message' => 'An email subject is required.',
                'provider_message_id' => null,
            ];
        }

        if ('' === trim($message->body) && null === $message->htmlBody) {
            return [
                'success' => false,
                'message' => 'An email body (text or HTML) is required.',
                'provider_message_id' => null,
            ];
        }

        $fromEmail = trim((string) ($message->fromEmail ?? ''));

        if ('' === $fromEmail) {
            $fromEmail = trim((string) ($credentials['from_email'] ?? ''));
        }

        if ('' === $fromEmail || false === filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'A sender email address is required. Set from_email on the connection or pass one with the message.',
                'provider_message_id' => null,
            ];
        }

        $fromName = trim((string) ($message->fromName ?? ''));

        if ('' === $fromName) {
            $fromName = trim((string) ($credentials['from_name'] ?? ''));
        }

        $sender = ['email' => $fromEmail];

        if ('' !== $fromName) {
            $sender['name'] = $fromName;
        }

        $payload = [
            'sender' => $sender,
            'to' => [['email' => $to]],
            'subject' => $message->subject,
        ];

        if ('' !== trim($message->body)) {
            $payload['textContent'] = $message->body;
        }

        if (null !== $message->htmlBody && '' !== trim($message->htmlBody)) {
            $payload['htmlContent'] = $message->htmlBody;
        }

        try {
            $response = $this->http->send('POST', self::ENDPOINT, [
                'api-key' => $apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ], (string) json_encode($payload));
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Could not reach the Brevo API: '.$e->getMessage(),
                'provider_message_id' => null,
            ];
        }

        $decoded = json_decode($response->body, true);

        if (201 !== $response->statusCode) {
            $error = is_array($decoded) && isset($decoded['message'])
                ? (string) $decoded['message']
                : 'The Brevo API returned an unexpected status code.';

            return ['success' => false, 'message' => $error, 'provider_message_id' => null];
        }

        $messageId = is_array($decoded) && isset($decoded['messageId'])
            ? (string) $decoded['messageId']
            : null;

        return ['success' => true, 'message' => 'Email sent via Brevo.', 'provider_message_id' => $messageId];
    }
}
