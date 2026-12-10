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
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\EmailAddress;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;

final class BrevoClient extends AbstractEmailClient implements BrevoClientInterface
{
    public const API_ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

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
}
