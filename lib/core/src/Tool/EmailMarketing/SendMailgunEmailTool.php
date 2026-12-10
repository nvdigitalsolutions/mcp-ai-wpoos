<?php

/**
 * Send a transactional email through Mailgun.
 *
 * Port of `WP_MCP_AI_Pro_Tool_Send_Mailgun_Email` (Proposal 164 §164.186). The
 * `domain` argument overrides the configured sending domain for one call, which
 * is why the Mailgun client exposes `sendViaDomain()` rather than reading a
 * domain from the message.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\EmailMarketing;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\MailgunClientInterface;
use Nvoos\Core\Domain\Contract\TransactionalEmailClientInterface;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;

final class SendMailgunEmailTool extends EmailMarketingTool
{
    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly MailgunClientInterface $mailgun,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'send_mailgun_email';
    }

    public function getName(): string
    {
        return 'Send Mailgun Email';
    }

    public function getDescription(): string
    {
        return 'Sends a transactional email through Mailgun with a required subject, at least one recipient, and a text or HTML body.';
    }

    protected function provider(): string
    {
        return 'mailgun';
    }

    protected function client(): TransactionalEmailClientInterface
    {
        return $this->mailgun;
    }

    protected function extraProperties(): array
    {
        return array(
            'domain' => array(
                'type'        => 'string',
                'description' => 'Optional sending domain override. Defaults to the configured Mailgun domain.',
            ),
        );
    }

    protected function deliver(TransactionalEmail $email, array $arguments): EmailSendResult
    {
        $domain = isset($arguments['domain']) && is_scalar($arguments['domain'])
            ? trim((string) $arguments['domain'])
            : '';

        return '' !== $domain
            ? $this->mailgun->sendViaDomain($email, $domain)
            : $this->mailgun->send($email);
    }
}
