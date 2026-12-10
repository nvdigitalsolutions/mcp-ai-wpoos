<?php

/**
 * Shared ground for the transactional-email send tools.
 *
 * The three providers differ only in transport, so the whole argument contract,
 * validation and envelope live here once. A subclass supplies its provider slug
 * and one `deliver()` call; it cannot forget to validate a recipient or to turn
 * a refused request into the canonical error.
 *
 * **Capability.** The WordPress tools declare `edit_posts` but every `execute()`
 * enforces a `manage_options` default through a filter. Declaring the value that
 * is not enforced would make the registry's gate weaker than the reference, so
 * the port enforces what the reference actually enforces (Proposal 164 §164.186).
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\EmailMarketing;

use Nvoos\Core\Domain\Contract\TransactionalEmailClientInterface;
use Nvoos\Core\Domain\Entity\EmailAddress;
use Nvoos\Core\Domain\Entity\EmailSendResult;
use Nvoos\Core\Domain\Entity\TransactionalEmail;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;
use Nvoos\Core\Tool\AbstractTool;

abstract class EmailMarketingTool extends AbstractTool
{
    /**
     * The provider slug (`brevo`, `mailjet`, `mailgun`).
     */
    abstract protected function provider(): string;

    /**
     * The client this tool sends through.
     */
    abstract protected function client(): TransactionalEmailClientInterface;

    /**
     * Provider-specific arguments (a domain, a connection id).
     *
     * @return array<string, mixed>
     */
    protected function extraProperties(): array
    {
        return array();
    }

    /**
     * A provider-specific refusal evaluated before the message is built.
     *
     * Return null to continue; return the canonical error to stop.
     *
     * @param ToolArgs $arguments Tool arguments.
     */
    protected function preflight(array $arguments): mixed
    {
        return null;
    }

    public function getRequiredCapability(): string
    {
        return 'manage_options';
    }

    public function getParametersSchema(): array
    {
        $address = array(
            'anyOf' => array(
                array('type' => 'string'),
                array(
                    'type'                 => 'object',
                    'properties'           => array(
                        'email' => array('type' => 'string'),
                        'name'  => array('type' => 'string'),
                    ),
                    'required'             => array('email'),
                    'additionalProperties' => true,
                ),
            ),
        );

        return array(
            'type'                 => 'object',
            'properties'           => array_merge(
                array(
                    'subject'        => array(
                        'type'        => 'string',
                        'description' => 'Subject line for the outgoing message.',
                    ),
                    'text'           => array(
                        'type'        => 'string',
                        'description' => 'Optional plain-text body for the message.',
                    ),
                    'html'           => array(
                        'type'        => 'string',
                        'description' => 'Optional HTML body for the message.',
                    ),
                    'to'             => array(
                        'type'        => 'array',
                        'description' => 'List of primary recipients. Each entry may be an email string or an object with email and name fields.',
                        'items'       => $address,
                        'minItems'    => 1,
                    ),
                    'cc'             => array(
                        'type'        => 'array',
                        'description' => 'Optional CC recipients formatted like the "to" field.',
                        'items'       => $address,
                    ),
                    'bcc'            => array(
                        'type'        => 'array',
                        'description' => 'Optional BCC recipients formatted like the "to" field.',
                        'items'       => $address,
                    ),
                    'from_email'     => array(
                        'type'        => 'string',
                        'description' => 'Optional sender email override. Defaults to the configured sender for this provider.',
                    ),
                    'from_name'      => array(
                        'type'        => 'string',
                        'description' => 'Optional sender name override.',
                    ),
                    'reply_to_email' => array(
                        'type'        => 'string',
                        'description' => 'Optional reply-to email address.',
                    ),
                    'reply_to_name'  => array(
                        'type'        => 'string',
                        'description' => 'Optional reply-to display name.',
                    ),
                    'tags'           => array(
                        'type'        => 'array',
                        'description' => 'Optional tags for categorising the email. At most ten are kept.',
                        'items'       => array('type' => 'string'),
                        'maxItems'    => 10,
                    ),
                ),
                $this->extraProperties()
            ),
            'required'             => array('subject', 'to'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $preflight = $this->preflight($arguments);

        if (null !== $preflight) {
            return $preflight;
        }

        $sender = null;
        $fromEmail = trim($this->stringParam($arguments, 'from_email'));

        if ('' !== $fromEmail) {
            $sender = EmailAddress::fromValue(
                array(
                    'email' => $fromEmail,
                    'name'  => $this->stringParam($arguments, 'from_name'),
                )
            );

            if (null === $sender) {
                return $this->errors->validationFailed(
                    'The from email address is not valid.',
                    array('from_email' => array('Enter a valid email address.'))
                );
            }
        } else {
            $sender = $this->client()->defaultSender();

            if (null === $sender) {
                return $this->errors->create(
                    $this->provider() . '_missing_sender',
                    'A from email address must be configured before sending.',
                    array('status' => 400)
                );
            }
        }

        $to = $this->addresses($arguments['to'] ?? array());

        if (array() !== $to['invalid']) {
            return $this->invalidAddresses('to', $to['invalid']);
        }

        if (array() === $to['list']) {
            return $this->errors->validationFailed(
                'At least one valid recipient must be supplied.',
                array('to' => array('Enter at least one email address.'))
            );
        }

        $cc = $this->addresses($arguments['cc'] ?? array());

        if (array() !== $cc['invalid']) {
            return $this->invalidAddresses('cc', $cc['invalid']);
        }

        $bcc = $this->addresses($arguments['bcc'] ?? array());

        if (array() !== $bcc['invalid']) {
            return $this->invalidAddresses('bcc', $bcc['invalid']);
        }

        $subject = trim($this->stringParam($arguments, 'subject'));

        if ('' === $subject) {
            return $this->errors->validationFailed(
                'An email subject must be provided.',
                array('subject' => array('This field is required.'))
            );
        }

        $text = $this->body($arguments['text'] ?? '');
        $html = $this->body($arguments['html'] ?? '');

        if ('' === $text && '' === $html) {
            return $this->errors->validationFailed(
                'Provide either a text or HTML message body.',
                array('text' => array('A text or HTML body is required.'))
            );
        }

        $replyTo = null;
        $replyToEmail = trim($this->stringParam($arguments, 'reply_to_email'));

        if ('' !== $replyToEmail) {
            $replyTo = EmailAddress::fromValue(
                array(
                    'email' => $replyToEmail,
                    'name'  => $this->stringParam($arguments, 'reply_to_name'),
                )
            );

            if (null === $replyTo) {
                return $this->errors->validationFailed(
                    'The reply-to email address is not valid.',
                    array('reply_to_email' => array('Enter a valid email address.'))
                );
            }
        }

        try {
            $message = TransactionalEmail::create(
                $sender,
                $to['list'],
                $subject,
                $text,
                $html,
                $cc['list'],
                $bcc['list'],
                $replyTo,
                $this->stringListParam($arguments, 'tags')
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errors->validationFailed($e->getMessage());
        }

        try {
            $result = $this->deliver($message, $arguments);
        } catch (EmailMarketingApiException $e) {
            return $this->failure($e);
        }

        $count = count($result->accepted);

        return $this->success(
            sprintf(
                '%s accepted the message for %d %s.',
                ucfirst($this->provider()),
                $count,
                1 === $count ? 'recipient' : 'recipients'
            ),
            array_merge($result->toArray(), array('subject' => $subject))
        );
    }

    /**
     * Hand the validated message to the provider.
     *
     * @param array<string, mixed> $arguments Original arguments, for a
     *                                        provider-specific override.
     */
    abstract protected function deliver(TransactionalEmail $email, array $arguments): EmailSendResult;

    /**
     * Parse an address list and name the entries that are not addresses.
     *
     * @return array{list: list<EmailAddress>, invalid: list<string>}
     */
    private function addresses(mixed $value): array
    {
        if (is_string($value)) {
            $value = array($value);
        }

        if (! is_array($value)) {
            return array('list' => array(), 'invalid' => array());
        }

        $list    = array();
        $invalid = array();

        foreach ($value as $entry) {
            $address = EmailAddress::fromValue($entry);

            if (null === $address) {
                $invalid[] = is_scalar($entry) ? (string) $entry : 'object';
                continue;
            }

            $list[] = $address;
        }

        return array('list' => $list, 'invalid' => $invalid);
    }

    /**
     * @param list<string> $invalid Invalid addresses, as supplied.
     */
    private function invalidAddresses(string $field, array $invalid): mixed
    {
        return $this->errors->validationFailed(
            sprintf('One or more %s addresses are not valid.', strtoupper($field)),
            array($field => array_slice($invalid, 0, 10))
        );
    }

    /**
     * A body part with control characters removed but markup preserved.
     */
    private function body(mixed $value): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value);

        return trim($text);
    }

    private function failure(EmailMarketingApiException $e): mixed
    {
        $data = $e->statusCode > 0 ? array('status' => $e->statusCode) : array();

        return $this->errors->create($e->errorCode, $e->getMessage(), $data);
    }
}
