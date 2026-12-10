<?php

/**
 * Send a transactional email through Mailjet.
 *
 * Port of `WP_MCP_AI_Pro_Tool_Send_Mailjet_Email` (Proposal 164 §164.186).
 *
 * The reference resolves a named Mailjet connection when `connection_id` is
 * passed. This runtime has no connection store yet, so a named connection is a
 * **named refusal** rather than a silent fallback to the site-wide credentials —
 * sending from an account the caller did not name is worse than not sending.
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
use Nvoos\Core\Domain\Contract\MailjetClientInterface;
use Nvoos\Core\Domain\Contract\TransactionalEmailClientInterface;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;

final class SendMailjetEmailTool extends EmailMarketingTool
{
    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly MailjetClientInterface $mailjet,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'send_mailjet_email';
    }

    public function getName(): string
    {
        return 'Send Mailjet Email';
    }

    public function getDescription(): string
    {
        return 'Sends a transactional email through Mailjet with a required subject, at least one recipient, and a text or HTML body.';
    }

    protected function provider(): string
    {
        return 'mailjet';
    }

    protected function client(): TransactionalEmailClientInterface
    {
        return $this->mailjet;
    }

    protected function extraProperties(): array
    {
        return array(
            'connection_id' => array(
                'type'        => 'string',
                'description' => 'Named Mailjet connection. Not available on this runtime; omitted means the configured credentials.',
            ),
        );
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    protected function preflight(array $arguments): mixed
    {
        $connection = isset($arguments['connection_id']) && is_scalar($arguments['connection_id'])
            ? trim((string) $arguments['connection_id'])
            : '';

        if ('' === $connection) {
            return null;
        }

        return $this->errors->create(
            'mailjet_connections_unsupported',
            'Named Mailjet connections are not available on this runtime. Configure the site-wide Mailjet credentials instead; list_mailjet_connections is deferred until a connection store exists.',
            array('status' => 501)
        );
    }

    protected function deliver(TransactionalEmail $email, array $arguments): EmailSendResult
    {
        return $this->mailjet->send($email);
    }
}
