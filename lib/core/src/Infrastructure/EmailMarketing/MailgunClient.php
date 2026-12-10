<?php

/**
 * Mailgun transactional email over `POST /v3/{domain}/messages`.
 *
 * Mailgun takes a form-encoded body and Basic auth with the literal username
 * `api`. The sending domain is part of the path, so it is validated as one
 * path segment before the request — a caller-supplied domain must not be able
 * to climb out of it.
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
use Nvoos\Core\Domain\Contract\MailgunClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\EmailAddress;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class MailgunClient extends AbstractEmailClient implements MailgunClientInterface
{
    public const API_BASE_US = 'https://api.mailgun.net/v3';

    public const API_BASE_EU = 'https://api.eu.mailgun.net/v3';

    public const API_KEY = 'mailgun_api_key';

    public const DOMAIN = 'mailgun_domain';

    public const REGION = 'mailgun_region';

    public const FROM_EMAIL = 'mailgun_from_email';

    public const FROM_NAME = 'mailgun_from_name';

    public function __construct(
        SettingsStoreInterface $settings,
        HttpClientInterface $http,
        private readonly ?string $baseUrl = null,
    ) {
        parent::__construct($settings, $http);
    }

    public function provider(): string
    {
        return 'mailgun';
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
        return $this->dispatch($email, $this->setting(self::DOMAIN));
    }

    public function sendViaDomain(TransactionalEmail $email, string $domain): EmailSendResult
    {
        return $this->dispatch($email, $domain);
    }

    private function dispatch(TransactionalEmail $email, string $domain): EmailSendResult
    {
        $apiKey = $this->setting(self::API_KEY);

        if ('' === $apiKey) {
            throw $this->missingCredential('mailgun', 'API key');
        }

        $domain = strtolower(trim($domain));

        if ('' === $domain) {
            throw new EmailMarketingApiException(
                'A Mailgun sending domain must be configured.',
                'mailgun_missing_domain',
                400
            );
        }

        if (1 !== preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $domain)) {
            throw new EmailMarketingApiException(
                'The Mailgun sending domain is not a valid hostname.',
                'mailgun_invalid_domain',
                400
            );
        }

        $fields = array(
            'from'    => $email->from->toMailbox(),
            'to'      => $this->mailboxes($email->to),
            'subject' => $email->subject,
        );

        if (array() !== $email->cc) {
            $fields['cc'] = $this->mailboxes($email->cc);
        }

        if (array() !== $email->bcc) {
            $fields['bcc'] = $this->mailboxes($email->bcc);
        }

        if ('' !== $email->text) {
            $fields['text'] = $email->text;
        }

        if ('' !== $email->html) {
            $fields['html'] = $email->html;
        }

        if (null !== $email->replyTo) {
            $fields['h:Reply-To'] = $email->replyTo->toMailbox();
        }

        $url = rtrim($this->resolveBaseUrl(), '/') . '/' . $domain . '/messages';

        $response = $this->http->send(
            'POST',
            $url,
            array(
                'accept'       => 'application/json',
                'content-type' => 'application/x-www-form-urlencoded',
                'authorization' => 'Basic ' . base64_encode('api:' . $apiKey),
            ),
            http_build_query($fields, '', '&', PHP_QUERY_RFC3986)
        );
        $decoded = $this->decode($response);

        if ($response->statusCode < 200 || $response->statusCode >= 300) {
            throw $this->refusal('mailgun', $response, $decoded);
        }

        $messageId = isset($decoded['id']) && is_scalar($decoded['id']) ? (string) $decoded['id'] : '';

        return new EmailSendResult(
            'mailgun',
            $messageId,
            array_map(static fn (EmailAddress $address): string => $address->email, $email->to),
            array(),
            $decoded
        );
    }

    private function resolveBaseUrl(): string
    {
        if (null !== $this->baseUrl && '' !== trim($this->baseUrl)) {
            return trim($this->baseUrl);
        }

        return 'eu' === strtolower($this->setting(self::REGION, 'us'))
            ? self::API_BASE_EU
            : self::API_BASE_US;
    }

    /**
     * @param list<EmailAddress> $addresses
     */
    private function mailboxes(array $addresses): string
    {
        return implode(', ', array_map(
            static fn (EmailAddress $address): string => $address->toMailbox(),
            $addresses
        ));
    }
}
