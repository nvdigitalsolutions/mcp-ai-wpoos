<?php

/**
 * Mailjet transactional email over `POST /v3.1/send`.
 *
 * Basic authentication carries the key pair. The response is per message and,
 * inside it, per recipient: Mailjet can accept a request and still refuse one
 * address, so the result separates `accepted` from `rejected` instead of
 * reporting the whole call as a success.
 *
 * The payload keys are capitalised (`Email`, `Name`, `From`, `To`) — that is
 * Mailjet's wire shape, not a style choice. Brevo's is lowercase, which is why
 * the two clients map the shared message themselves.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\EmailMarketing;

use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\MailjetClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\EmailAddress;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class MailjetClient extends AbstractEmailClient implements MailjetClientInterface
{
    public const API_ENDPOINT = 'https://api.mailjet.com/v3.1/send';

    public const API_KEY = 'mailjet_api_key';

    public const API_SECRET = 'mailjet_api_secret';

    public const FROM_EMAIL = 'mailjet_from_email';

    public const FROM_NAME = 'mailjet_from_name';

    public function __construct(
        SettingsStoreInterface $settings,
        HttpClientInterface $http,
        private readonly string $endpoint = self::API_ENDPOINT,
    ) {
        parent::__construct($settings, $http);
    }

    public function provider(): string
    {
        return 'mailjet';
    }

    public function defaultSender(): ?EmailAddress
    {
        return EmailAddress::fromValue(
            array(
                'email' => $this->setting(self::FROM_EMAIL),
                'name'  => $this->setting(self::FROM_NAME),
            )
        );
    }

    public function send(TransactionalEmail $email): EmailSendResult
    {
        $key    = $this->setting(self::API_KEY);
        $secret = $this->setting(self::API_SECRET);

        if ('' === $key || '' === $secret) {
            throw $this->missingCredential('mailjet', 'API key and secret');
        }

        $message = array(
            'From'    => $this->identity($email->from),
            'To'      => array_map(array($this, 'identity'), $email->to),
            'Subject' => $email->subject,
        );

        if (array() !== $email->cc) {
            $message['Cc'] = array_map(array($this, 'identity'), $email->cc);
        }

        if (array() !== $email->bcc) {
            $message['Bcc'] = array_map(array($this, 'identity'), $email->bcc);
        }

        if ('' !== $email->text) {
            $message['TextPart'] = $email->text;
        }

        if ('' !== $email->html) {
            $message['HTMLPart'] = $email->html;
        }

        if (null !== $email->replyTo) {
            $message['ReplyTo'] = $this->identity($email->replyTo);
        }

        $headers = $this->jsonHeaders() + array(
            'authorization' => 'Basic ' . base64_encode($key . ':' . $secret),
        );

        $response = $this->http->send(
            'POST',
            $this->endpoint,
            $headers,
            $this->jsonBody(array('Messages' => array($message)))
        );
        $decoded = $this->decode($response);

        if ($response->statusCode < 200 || $response->statusCode >= 300) {
            throw $this->refusal('mailjet', $response, $decoded);
        }

        $messages = isset($decoded['Messages']) && is_array($decoded['Messages'])
            ? $decoded['Messages']
            : array();
        $first = isset($messages[0]) && is_array($messages[0]) ? $messages[0] : array();

        $status = isset($first['Status']) && is_scalar($first['Status'])
            ? strtolower((string) $first['Status'])
            : '';

        if ('error' === $status) {
            $errors = isset($first['Errors']) && is_array($first['Errors']) ? $first['Errors'] : array();

            throw new EmailMarketingApiException(
                'Mailjet rejected the message: ' . (string) json_encode($errors),
                'mailjet_send_failed',
                0,
                array('Messages' => $messages)
            );
        }

        $accepted  = array();
        $rejected  = array();
        $messageId = '';

        $recipients = isset($first['To']) && is_array($first['To']) ? $first['To'] : array();

        foreach ($recipients as $recipient) {
            if (! is_array($recipient)) {
                continue;
            }

            $address = isset($recipient['Email']) && is_scalar($recipient['Email'])
                ? (string) $recipient['Email']
                : '';

            if ('' === $address) {
                continue;
            }

            if (isset($recipient['Errors']) && is_array($recipient['Errors']) && array() !== $recipient['Errors']) {
                $rejected[] = array(
                    'email'  => $address,
                    'reason' => (string) json_encode($recipient['Errors']),
                );
                continue;
            }

            $accepted[] = $address;

            foreach (array('MessageID', 'MessageUUID') as $keyName) {
                if ('' === $messageId && isset($recipient[ $keyName ]) && is_scalar($recipient[ $keyName ])) {
                    $messageId = (string) $recipient[ $keyName ];
                }
            }
        }

        if ('' === $messageId && isset($first['MessageID']) && is_scalar($first['MessageID'])) {
            $messageId = (string) $first['MessageID'];
        }

        return new EmailSendResult('mailjet', $messageId, $accepted, $rejected, $decoded);
    }

    /**
     * The `Email` / `Name` identity Mailjet expects.
     *
     * @return array{Email: string, Name?: string}
     */
    private function identity(EmailAddress $address): array
    {
        $row = array('Email' => $address->email);

        if ('' !== $address->name) {
            $row['Name'] = $address->name;
        }

        return $row;
    }
}
