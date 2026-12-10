<?php

/**
 * Mailgun transactional email client.
 *
 * Mailgun addresses a sending domain in the path, and the WordPress tool lets a
 * caller override the configured domain per call. That override is part of the
 * interface rather than the message, because the domain is not a property of an
 * email.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;

interface MailgunClientInterface extends TransactionalEmailClientInterface
{
    /**
     * Send one message through a named sending domain.
     */
    public function sendViaDomain(TransactionalEmail $email, string $domain): EmailSendResult;
}
