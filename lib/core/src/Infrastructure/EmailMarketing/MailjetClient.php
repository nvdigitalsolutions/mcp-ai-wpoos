<?php

/**
 * Mailjet transactional email and contact operations.
 *
 * Basic authentication carries the key pair. A send response is per message
 * and, inside it, per recipient: Mailjet can accept a request and still refuse
 * one address, so the result separates `accepted` from `rejected` instead of
 * reporting the whole call as a success.
 *
 * The payload keys are capitalised (`Email`, `Name`, `From`, `To`, `Limit`,
 * `Data`) — that is Mailjet's wire shape, not a style choice. Brevo's is
 * lowercase, which is why the two clients map the shared message themselves.
 *
 * **Region.** Mailjet runs a second, EU-resident API host. The reference
 * resolves a region per named connection and defaults to `us`; this runtime has
 * no connection store, so the region comes from an optional `mailjet_region`
 * setting and falls back to `us` exactly as the reference does.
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
use Nvoos\Core\Domain\Contract\MailjetContactsClientInterface;
use Nvoos\Core\Domain\Contract\MailjetStatisticsClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\EmailAddress;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class MailjetClient extends AbstractEmailClient implements MailjetClientInterface, MailjetContactsClientInterface, MailjetStatisticsClientInterface
{
    public const API_ENDPOINT = 'https://api.mailjet.com/v3.1/send';

    public const API_BASE_REST = 'https://api.mailjet.com/v3/REST';

    public const API_BASE_REST_EU = 'https://api.eu.mailjet.com/v3/REST';

    public const API_KEY = 'mailjet_api_key';

    public const API_SECRET = 'mailjet_api_secret';

    public const FROM_EMAIL = 'mailjet_from_email';

    public const FROM_NAME = 'mailjet_from_name';

    public const REGION = 'mailjet_region';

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

    public function listContacts(int $limit): array
    {
        return $this->restRequest(
            'GET',
            '/contact?' . http_build_query(array('Limit' => max(1, min(1000, $limit))))
        );
    }

    /**
     * Create the contact, then enrol it in `$listId` when one is named.
     *
     * The enrolment is a second call because Mailjet models it as a join row
     * rather than a field on the contact. A refusal there is propagated: a
     * contact created but not enrolled is not the result the caller asked for.
     */
    public function createContact(string $email, string $name, bool $isExcluded, ?int $listId): array
    {
        $payload = array(
            'Email'      => $email,
            'IsExcluded' => $isExcluded,
        );

        if ('' !== trim($name)) {
            $payload['Name'] = trim($name);
        }

        $decoded = $this->restRequest('POST', '/contact', $payload);

        $contactId = isset($decoded['Data'][0]['ID']) ? (int) $decoded['Data'][0]['ID'] : 0;

        if (null !== $listId && $listId > 0 && $contactId > 0) {
            $this->restRequest(
                'POST',
                '/contactslist/' . $listId . '/managecontact',
                array(
                    'ContactID' => $contactId,
                    'ListID'    => $listId,
                    'IsActive'  => true,
                )
            );
        }

        return $decoded;
    }

    public function deleteContactByEmail(string $email): array
    {
        $lookup = $this->restRequest(
            'GET',
            '/contact?' . http_build_query(array('Email' => $email))
        );

        $contactId = isset($lookup['Data'][0]['ID']) ? (int) $lookup['Data'][0]['ID'] : 0;

        if ($contactId <= 0) {
            throw new EmailMarketingApiException(
                'Mailjet has no contact with that email address.',
                'mailjet_contact_not_found',
                404
            );
        }

        $this->restRequest('DELETE', '/contact/' . $contactId);

        return array(
            'contact_id' => $contactId,
            'message'    => 'Contact removed successfully.',
        );
    }

    public function listContactLists(int $limit): array
    {
        return $this->restRequest(
            'GET',
            '/contactslist?' . http_build_query(array('Limit' => max(1, min(1000, $limit))))
        );
    }

    public function getCounters(string $source, string $timing, string $fromTs, string $toTs): array
    {
        $query = array(
            'CounterSource' => $source,
            'CounterTiming' => $timing,
        );

        if ('' !== $fromTs) {
            $query['FromTS'] = $fromTs;
        }

        if ('' !== $toTs) {
            $query['ToTS'] = $toTs;
        }

        return $this->restRequest('GET', '/statcounters?' . http_build_query($query));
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

    /**
     * The REST host for the configured region.
     */
    private function restBase(): string
    {
        return 'eu' === strtolower($this->setting(self::REGION, 'us'))
            ? self::API_BASE_REST_EU
            : self::API_BASE_REST;
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array<string, mixed>
     */
    private function restRequest(string $method, string $path, ?array $payload = null): array
    {
        $key    = $this->setting(self::API_KEY);
        $secret = $this->setting(self::API_SECRET);

        if ('' === $key || '' === $secret) {
            throw $this->missingCredential('mailjet', 'API key and secret');
        }

        $headers = $this->jsonHeaders() + array(
            'authorization' => 'Basic ' . base64_encode($key . ':' . $secret),
        );

        $response = $this->http->send(
            $method,
            rtrim($this->restBase(), '/') . $path,
            $headers,
            null === $payload ? null : $this->jsonBody($payload)
        );
        $decoded = $this->decode($response);

        if ($response->statusCode < 200 || $response->statusCode >= 300) {
            throw $this->refusal('mailjet', $response, $decoded);
        }

        return $decoded;
    }
}
