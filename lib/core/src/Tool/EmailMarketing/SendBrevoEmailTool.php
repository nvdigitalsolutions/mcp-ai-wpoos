<?php

/**
 * Send a transactional email through Brevo.
 *
 * Port of `WP_MCP_AI_Pro_Tool_Send_Brevo_Email` (Proposal 164 §164.186).
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\EmailMarketing;

use Nvoos\Core\Domain\Contract\BrevoClientInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\TransactionalEmailClientInterface;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;

final class SendBrevoEmailTool extends EmailMarketingTool
{
    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly BrevoClientInterface $brevo,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'send_brevo_email';
    }

    public function getName(): string
    {
        return 'Send Brevo Email';
    }

    public function getDescription(): string
    {
        return 'Sends a transactional email through Brevo with a required subject, at least one recipient, and a text or HTML body.';
    }

    protected function provider(): string
    {
        return 'brevo';
    }

    protected function client(): TransactionalEmailClientInterface
    {
        return $this->brevo;
    }

    protected function deliver(TransactionalEmail $email, array $arguments): EmailSendResult
    {
        return $this->brevo->send($email);
    }
}
