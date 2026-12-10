<?php

/**
 * Brevo transactional email over `POST /v3/smtp/email`.
 *
 * The API key travels in an `api-key` header, not a bearer token. Credentials
 * and the default sender use the WordPress option keys, so a site connected
 * through either runtime is connected for both.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\EmailMarketing;

use Nvoos\Core\Domain\Contract\BrevoClientInterface;
use Nvoos\Core\Domain\Contract\BrevoContactsClientInterface;
use Nvoos\Core\Domain\Contract\BrevoStatisticsClientInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\EmailAddress;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class BrevoClient extends AbstractEmailClient implements BrevoClientInterface, BrevoContactsClientInterface, BrevoStatisticsClientInterface
{
    public const API_ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

    public const API_BASE = 'https://api.brevo.com/v3';

    public const API_KEY = 'brevo_api_key';

    public const FROM_EMAIL = 'brevo_from_email';

    public const FROM_NAME = 'brevo_from_name';

    public function __construct(
        SettingsStoreInterface $settings,
        HttpClientInterface $http,
        private readonly string $endpoint = self::API_ENDPOINT,
    ) {
        parent::__construct($settings, $http);
    }

    public function provider(): string
    {
        return 'brevo';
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
        $apiKey = $this->setting(self::API_KEY);

        if ('' === $apiKey) {
            throw $this->missingCredential('brevo', 'API key');
        }

        $payload = array(
            'sender'  => $email->from->toArray(),
            'to'      => $email->recipients(),
            'subject' => $email->subject,
        );

        if (array() !== $email->cc) {
            $payload['cc'] = array_map(
                static fn (EmailAddress $address): array => $address->toArray(),
                $email->cc
            );
        }

        if (array() !== $email->bcc) {
            $payload['bcc'] = array_map(
                static fn (EmailAddress $address): array => $address->toArray(),
                $email->bcc
            );
        }

        if ('' !== $email->text) {
            $payload['textContent'] = $email->text;
        }

        if ('' !== $email->html) {
            $payload['htmlContent'] = $email->html;
        }

        if (null !== $email->replyTo) {
            $payload['replyTo'] = $email->replyTo->toArray();
        }

        if (array() !== $email->tags) {
            $payload['tags'] = $email->tags;
        }

        $headers = $this->jsonHeaders() + array('api-key' => $apiKey);

        $response = $this->http->send('POST', $this->endpoint, $headers, $this->jsonBody($payload));
        $decoded  = $this->decode($response);

        if ($response->statusCode < 200 || $response->statusCode >= 300) {
            throw $this->refusal('brevo', $response, $decoded);
        }

        $messageId = isset($decoded['messageId']) && is_scalar($decoded['messageId'])
            ? (string) $decoded['messageId']
            : '';

        return new EmailSendResult(
            'brevo',
            $messageId,
            array_map(static fn (EmailAddress $address): string => $address->email, $email->to),
            array(),
            $decoded
        );
    }

    public function listContacts(int $limit, int $offset): array
    {
        return $this->request(
            'GET',
            '/contacts?' . http_build_query(
                array(
                    'limit'  => max(1, min(500, $limit)),
                    'offset' => max(0, $offset),
                )
            )
        );
    }

    public function getContact(string $email): array
    {
        return $this->request('GET', '/contacts/' . rawurlencode($email));
    }

    public function createContact(
        string $email,
        string $firstName,
        string $lastName,
        array $attributes,
        array $listIds
    ): array {
        return $this->request('POST', '/contacts', $this->contactPayload($email, $firstName, $lastName, $attributes, $listIds));
    }

    public function updateContact(
        string $email,
        string $firstName,
        string $lastName,
        array $attributes,
        array $listIds
    ): array {
        $payload = $this->contactPayload('', $firstName, $lastName, $attributes, $listIds);

        if (array() === $payload) {
            throw new EmailMarketingApiException(
                'At least one field must be provided to update a contact.',
                'brevo_missing_update_data',
                422
            );
        }

        return $this->request('PUT', '/contacts/' . rawurlencode($email), $payload);
    }

    public function deleteContact(string $email): array
    {
        return $this->request('DELETE', '/contacts/' . rawurlencode($email));
    }

    public function listContactLists(int $limit, int $offset): array
    {
        return $this->request(
            'GET',
            '/contacts/lists?' . http_build_query(
                array(
                    'limit'  => max(1, min(500, $limit)),
                    'offset' => max(0, $offset),
                )
            )
        );
    }

    public function addContactToList(int $listId, string $email): array
    {
        return $this->request(
            'POST',
            '/contacts/lists/' . max(0, $listId) . '/contacts/add',
            array('emails' => array($email))
        );
    }

    public function removeContactFromList(int $listId, string $email): array
    {
        return $this->request(
            'POST',
            '/contacts/lists/' . max(0, $listId) . '/contacts/remove',
            array('emails' => array($email))
        );
    }

    public function listCampaigns(int $limit): array
    {
        return $this->request(
            'GET',
            '/emailCampaigns?' . http_build_query(
                array(
                    'type'  => 'classic',
                    'limit' => max(1, min(500, $limit)),
                )
            )
        );
    }

    public function getCampaignReport(int $campaignId): array
    {
        return $this->request('GET', '/emailCampaigns/' . max(0, $campaignId) . '/sendReport');
    }

    public function getAggregatedStatistics(string $startDate, string $endDate): array
    {
        $query = array();

        if ('' !== $startDate) {
            $query['startDate'] = $startDate;
        }

        if ('' !== $endDate) {
            $query['endDate'] = $endDate;
        }

        $path = '/smtp/statistics/aggregatedReport';

        return $this->request('GET', array() === $query ? $path : $path . '?' . http_build_query($query));
    }

    /**
     * The Brevo contact body, with its uppercase attribute keys.
     *
     * @param array<string, mixed> $attributes
     * @param list<int>            $listIds
     *
     * @return array<string, mixed>
     */
    private function contactPayload(
        string $email,
        string $firstName,
        string $lastName,
        array $attributes,
        array $listIds
    ): array {
        $payload = array();

        if ('' !== $email) {
            $payload['email'] = $email;
        }

        $attrs = array();

        if ('' !== trim($firstName)) {
            $attrs['FIRSTNAME'] = trim($firstName);
        }

        if ('' !== trim($lastName)) {
            $attrs['LASTNAME'] = trim($lastName);
        }

        foreach ($attributes as $key => $value) {
            if (! is_string($key) && ! is_int($key)) {
                continue;
            }

            $clean = strtoupper((string) preg_replace('/[^a-z0-9_]/i', '', (string) $key));

            if ('' !== $clean && (is_scalar($value) || null === $value)) {
                $attrs[ $clean ] = $value;
            }
        }

        if (array() !== $attrs) {
            $payload['attributes'] = $attrs;
        }

        $ids = array_values(array_filter(array_map('intval', $listIds), static fn (int $id): bool => $id > 0));

        if (array() !== $ids) {
            $payload['listIds'] = $ids;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $apiKey = $this->setting(self::API_KEY);

        if ('' === $apiKey) {
            throw $this->missingCredential('brevo', 'API key');
        }

        $headers = $this->jsonHeaders() + array('api-key' => $apiKey);

        $response = $this->http->send(
            $method,
            rtrim(self::API_BASE, '/') . $path,
            $headers,
            null === $payload ? null : $this->jsonBody($payload)
        );
        $decoded = $this->decode($response);

        if ($response->statusCode < 200 || $response->statusCode >= 300) {
            throw $this->refusal('brevo', $response, $decoded);
        }

        return $decoded;
    }
}
