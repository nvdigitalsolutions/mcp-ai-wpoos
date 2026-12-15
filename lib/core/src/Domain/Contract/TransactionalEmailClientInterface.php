<?php

/**
 * The send seam every transactional provider implements.
 *
 * A tool depends on this and never on a provider client, so the wire format
 * (JSON body, form body, Basic auth, api-key header) stays inside
 * `Infrastructure/EmailMarketing`.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Entity\EmailAddress;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

interface TransactionalEmailClientInterface
{
    /**
     * The provider slug used in results and error codes.
     */
    public function provider(): string;

    /**
     * The configured sender, or null when no from address is set.
     *
     * The address belongs to the credential set: Brevo, Mailjet and Mailgun all
     * validate a sender per API key (per subaccount on Mailjet), so the tool must
     * not invent one from a site-wide identity.
     */
    public function defaultSender(): ?EmailAddress;

    /**
     * Send one message.
     *
     * @throws EmailMarketingApiException When the provider refuses the request
     *                                    or the response cannot be read.
     */
    public function send(TransactionalEmail $email): EmailSendResult;
}
