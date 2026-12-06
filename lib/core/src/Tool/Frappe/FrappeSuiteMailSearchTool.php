<?php

/**
 * Search Frappe Suite Mail, or read one message's plain-text body.
 *
 * `Mail Message` is a virtual JMAP-backed doctype. Its `get_list` accepts a
 * small, app-specific equality filter set (`account`, `subject`, `from`,
 * `in_mailbox`, `not_keyword`, `has_attachment`, `after`, `before`) and strips
 * bodies, recipients, attachments and keywords from every list row before it
 * returns them. The tool therefore projects headers in the list view and only
 * reads a full message on request.
 *
 * The body is returned as `text_body` only: the HTML body can carry tracking
 * pixels and scripts, so it is never returned. Recipients are To/Cc only —
 * Bcc is counted, not disclosed — and attachments are names, types and sizes,
 * never their blob ids or file URLs.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

final class FrappeSuiteMailSearchTool extends FrappeTool
{
    private const MAX_LIMIT     = 50;
    private const DEFAULT_LIMIT = 20;
    private const MAX_CHARS     = 100000;
    private const DEFAULT_CHARS = 20000;
    private const MAX_QUERY     = 200;
    private const MAX_EMAIL     = 254;
    private const MAX_MAILBOX   = 140;
    private const MAX_DATE      = 40;

    /**
     * The list projection. Bodies, recipients and attachments are stripped by
     * the virtual doctype on list; this allowlist trims what remains.
     *
     * @var list<string>
     */
    private const MESSAGE_FIELDS = array(
        'name',
        'subject',
        'from_name',
        'from_email',
        'sender_name',
        'sender_email',
        'received_at',
        'sent_at',
        'seen',
        'flagged',
        'answered',
        'forwarded',
        'draft',
        'has_attachment',
        'size',
        'thread_id',
        'in_reply_to',
    );

    /**
     * The JMAP Account projection used to resolve a default account.
     *
     * @var list<string>
     */
    private const ACCOUNT_FIELDS = array(
        'name',
        '_name',
        'is_personal',
        'is_readonly',
    );

    public function getSlug(): string
    {
        return 'frappe_suite_mail_search';
    }

    public function getName(): string
    {
        return 'Frappe Suite Mail Search';
    }

    public function getDescription(): string
    {
        return 'Search Frappe Suite Mail, or read one message. Without `message` it searches '
            . '`Mail Message` headers in a JMAP account by subject, sender, mailbox id, unread '
            . 'state, attachment flag and a received `after`/`before` range, returning subject, '
            . 'from, timestamps, flags and size. `account` is the JMAP Account name; when omitted '
            . 'and exactly one account exists it is used. With `message` (the name from a search) '
            . 'it returns the header, the To/Cc recipients, attachment names/sizes and the '
            . 'plain-text body capped at `max_chars`. Bcc is counted but never disclosed; the '
            . 'HTML body, blob ids and file URLs are never returned. The window is bounded, so '
            . '`total` is exact only when the window holds every match; the virtual Mail Message '
            . 'doctype has no count endpoint. Read-only; runs as the '
            . 'configured Frappe user, so account access and DocPerms stay the ceiling.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'message'        => array(
                    'type'        => 'string',
                    'description' => 'The Mail Message name from a search (account|uuid).',
                    'maxLength'   => 140,
                ),
                'account'        => array(
                    'type'        => 'string',
                    'description' => 'The JMAP Account name. Optional when the user has exactly one.',
                    'maxLength'   => 140,
                ),
                'query'          => array(
                    'type'        => 'string',
                    'description' => 'Text to match in the subject.',
                    'maxLength'   => self::MAX_QUERY,
                ),
                'from'           => array(
                    'type'        => 'string',
                    'description' => 'Match the From address.',
                    'maxLength'   => self::MAX_EMAIL,
                ),
                'mailbox'        => array(
                    'type'        => 'string',
                    'description' => 'The JMAP mailbox id (not the display name).',
                    'maxLength'   => self::MAX_MAILBOX,
                ),
                'unread'         => array(
                    'type'        => 'boolean',
                    'description' => 'Only messages without the $seen keyword.',
                    'default'     => false,
                ),
                'has_attachment' => array(
                    'type'        => 'boolean',
                    'description' => 'Only messages with an attachment.',
                    'default'     => false,
                ),
                'after'          => array(
                    'type'        => 'string',
                    'description' => 'Only messages received at or after this ISO 8601 time.',
                    'maxLength'   => self::MAX_DATE,
                ),
                'before'         => array(
                    'type'        => 'string',
                    'description' => 'Only messages received before this ISO 8601 time.',
                    'maxLength'   => self::MAX_DATE,
                ),
                'limit'          => array(
                    'type'        => 'integer',
                    'description' => 'Maximum messages to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => self::DEFAULT_LIMIT,
                ),
                'max_chars'      => array(
                    'type'        => 'integer',
                    'description' => 'Maximum plain-text body characters to return. Default 20000.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_CHARS,
                    'default'     => self::DEFAULT_CHARS,
                ),
            ),
            'required'             => array(),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $guard = $this->guard();

        if (null !== $guard) {
            return $guard;
        }

        $message = $this->documentName($arguments['message'] ?? null);

        if ('' !== $message) {
            return $this->readMessage($message, $arguments);
        }

        return $this->search($arguments);
    }

    /**
     * Search message headers.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function search(array $arguments): mixed
    {
        $query = isset($arguments['query']) && is_scalar($arguments['query'])
            ? trim((string) $arguments['query'])
            : '';

        if (strlen($query) > self::MAX_QUERY) {
            return $this->errors->validationFailed(
                'The subject query is too long.',
                array( 'query' => array( 'Use at most 200 characters.' ) )
            );
        }

        $from = isset($arguments['from']) && is_scalar($arguments['from'])
            ? trim((string) $arguments['from'])
            : '';

        if (strlen($from) > self::MAX_EMAIL) {
            return $this->errors->validationFailed(
                'The sender filter is too long.',
                array( 'from' => array( 'Use an email address of at most 254 characters.' ) )
            );
        }

        $mailbox = isset($arguments['mailbox']) && is_scalar($arguments['mailbox'])
            ? trim((string) $arguments['mailbox'])
            : '';

        if (strlen($mailbox) > self::MAX_MAILBOX) {
            return $this->errors->validationFailed(
                'The mailbox id is too long.',
                array( 'mailbox' => array( 'Use at most 140 characters.' ) )
            );
        }

        $after  = $this->dateArg($arguments, 'after');
        $before = $this->dateArg($arguments, 'before');

        if (false === $after || false === $before) {
            return $this->errors->validationFailed(
                'The date bound is too long.',
                array( 'after' => array( 'Use an ISO 8601 time of at most 40 characters.' ) )
            );
        }

        $account = $this->resolveAccount($arguments['account'] ?? null);

        if (! is_string($account)) {
            return $account;
        }

        $limit = $this->limitArg($arguments, self::DEFAULT_LIMIT, self::MAX_LIMIT);
        $scan  = min($limit + 1, self::MAX_LIMIT + 1);

        $filters = array( 'account' => $account );

        if ('' !== $query) {
            $filters['subject'] = $query;
        }

        if ('' !== $from) {
            $filters['from'] = $from;
        }

        if ('' !== $mailbox) {
            $filters['in_mailbox'] = $mailbox;
        }

        if ($this->boolArg($arguments, 'unread', false)) {
            $filters['not_keyword'] = '$seen';
        }

        if ($this->boolArg($arguments, 'has_attachment', false)) {
            $filters['has_attachment'] = 1;
        }

        if ('' !== $after) {
            $filters['after'] = $after;
        }

        if ('' !== $before) {
            $filters['before'] = $before;
        }

        try {
            $result = $this->client->listDocuments(
                'Mail Message',
                self::MESSAGE_FIELDS,
                $filters,
                'received_at desc',
                $scan
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows      = is_array($result['documents'] ?? null) ? $result['documents'] : array();
        $truncated = count($rows) >= $scan || ! empty($result['has_next_page']);

        $items = array();

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (is_array($row)) {
                $items[] = $this->messageRow($row);
            }
        }

        $payload = array(
            'doctype'   => 'Mail Message',
            'site'      => $this->site(),
            'account'   => $account,
            'query'     => '' === $query ? null : $query,
            'from'      => '' === $from ? null : $from,
            'messages'  => $items,
            'count'     => count($items),
            'total'     => $truncated ? null : count($items),
            'truncated' => $truncated,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'Account %s matched %s Mail message%s%s; returning %d.',
            $account,
            $truncated ? 'at least ' . $scan : (string) count($items),
            1 === count($items) && ! $truncated ? '' : 's',
            '' === $query ? '' : ' for "' . $query . '"',
            count($items)
        );

        return $this->success($sentence, $payload);
    }

    /**
     * Read one message's header, recipients, attachments and text body.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function readMessage(string $message, array $arguments): mixed
    {
        $maxChars = $this->intArg($arguments, 'max_chars', self::DEFAULT_CHARS, 1, self::MAX_CHARS);

        try {
            $document = $this->client->getDocument('Mail Message', $message);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        if (array() === $document) {
            return $this->errors->create(
                'frappe_not_found',
                sprintf('Mail message %s was not found.', $message),
                array( 'message' => $message )
            );
        }

        $text      = is_string($document['text_body'] ?? null) ? $document['text_body'] : '';
        $length    = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
        $truncated = $length > $maxChars;
        $body      = $text;

        if ($truncated) {
            $body = function_exists('mb_substr')
                ? mb_substr($text, 0, $maxChars, 'UTF-8')
                : substr($text, 0, $maxChars);
        }

        $recipients = $this->recipients($document['recipients'] ?? null);
        $attachments = $this->attachments($document['attachments'] ?? null);

        $payload = array(
            'doctype'           => 'Mail Message',
            'site'              => $this->site(),
            'message'           => $this->messageRow($document),
            'recipients'        => $recipients,
            'attachments'       => $attachments,
            'attachment_count'  => count($attachments),
            'body_format'       => 'text',
            'body_available'    => '' !== $text,
            'body'              => '' === $text ? null : $body,
            'body_chars'        => $length,
            'returned_chars'    => '' === $text
                ? 0
                : ( function_exists('mb_strlen') ? mb_strlen($body, 'UTF-8') : strlen($body) ),
            'truncated_content' => $truncated,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $subject  = is_scalar($document['subject'] ?? null) ? trim((string) $document['subject']) : '';
        $sender   = is_scalar($document['from_email'] ?? null) ? trim((string) $document['from_email']) : '';
        $toCount  = count($recipients['to']);
        $ccCount  = count($recipients['cc']);
        $bccCount = $recipients['bcc_count'];

        $sentence = sprintf(
            'Mail message %s from %s has %d To, %d Cc and %d Bcc recipients and %d attachment%s%s.',
            '' === $subject ? $message : '"' . $subject . '"',
            '' === $sender ? 'an unknown sender' : $sender,
            $toCount,
            $ccCount,
            $bccCount,
            count($attachments),
            1 === count($attachments) ? '' : 's',
            '' === $text ? '; no plain-text body is stored and the HTML body is never returned' : ''
        );

        return $this->success($sentence, $payload);
    }

    /**
     * Resolve an explicit account, or the user's only account.
     *
     * @return mixed The account name, or an error envelope.
     */
    private function resolveAccount(mixed $value): mixed
    {
        $account = $this->documentName($value);

        if ('' !== $account) {
            return $account;
        }

        try {
            $result = $this->client->listDocuments(
                'JMAP Account',
                self::ACCOUNT_FIELDS,
                array(),
                '',
                2
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows  = is_array($result['documents'] ?? null) ? $result['documents'] : array();
        $names = array();

        foreach ($rows as $row) {
            if (is_array($row) && is_scalar($row['name'] ?? null)) {
                $name = trim((string) $row['name']);

                if ('' !== $name) {
                    $names[] = $name;
                }
            }
        }

        if (array() === $names) {
            return $this->errors->create(
                'frappe_not_found',
                'No JMAP account is configured for the Frappe user.'
            );
        }

        if (1 === count($names)) {
            return $names[0];
        }

        return $this->errors->validationFailed(
            'More than one JMAP account is available; pass `account`.',
            array( 'account' => $names )
        );
    }

    /**
     * The allowlisted message header.
     *
     * @param array<string, mixed> $row A Mail Message row or document.
     * @return array<string, mixed>
     */
    private function messageRow(array $row): array
    {
        $message = array();

        foreach (self::MESSAGE_FIELDS as $field) {
            $message[ $field ] = is_scalar($row[ $field ] ?? null) ? $row[ $field ] : null;
        }

        foreach (array( 'seen', 'flagged', 'answered', 'forwarded', 'draft', 'has_attachment' ) as $field) {
            $message[ $field ] = $this->isFlagSet($row[ $field ] ?? false);
        }

        return $message;
    }

    /**
     * To and Cc recipients, with Bcc reduced to a count.
     *
     * @param mixed $rows The Mail Message Recipient child rows.
     * @return array{to: list<array<string, mixed>>, cc: list<array<string, mixed>>, bcc_count: int}
     */
    private function recipients(mixed $rows): array
    {
        $to       = array();
        $cc       = array();
        $bccCount = 0;

        foreach (is_array($rows) ? $rows : array() as $row) {
            if (! is_array($row)) {
                continue;
            }

            $type = is_scalar($row['type'] ?? null) ? strtolower(trim((string) $row['type'])) : '';

            if ('bcc' === $type) {
                ++$bccCount;
                continue;
            }

            if ('to' !== $type && 'cc' !== $type) {
                continue;
            }

            $recipient = array(
                'display_name' => is_scalar($row['display_name'] ?? null) ? (string) $row['display_name'] : null,
                'email'        => is_scalar($row['email'] ?? null) ? (string) $row['email'] : null,
            );

            if ('to' === $type) {
                $to[] = $recipient;
                continue;
            }

            $cc[] = $recipient;
        }

        return array(
            'to'        => $to,
            'cc'        => $cc,
            'bcc_count' => $bccCount,
        );
    }

    /**
     * Attachment names, types and sizes only.
     *
     * @param mixed $rows The Mail Message Part child rows.
     * @return list<array<string, mixed>>
     */
    private function attachments(mixed $rows): array
    {
        $items = array();

        foreach (is_array($rows) ? $rows : array() as $row) {
            if (! is_array($row)) {
                continue;
            }

            $items[] = array(
                'filename'    => is_scalar($row['filename'] ?? null) ? (string) $row['filename'] : null,
                'type'        => is_scalar($row['type'] ?? null) ? (string) $row['type'] : null,
                'size'        => is_numeric($row['size'] ?? null) ? (int) $row['size'] : null,
                'disposition' => is_scalar($row['disposition'] ?? null) ? (string) $row['disposition'] : null,
            );
        }

        return $items;
    }

    /**
     * A bounded ISO date argument, '' when absent, or false when invalid.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function dateArg(array $arguments, string $key): string|false
    {
        if (! isset($arguments[ $key ]) || ! is_scalar($arguments[ $key ])) {
            return '';
        }

        $value = trim((string) $arguments[ $key ]);

        if ('' === $value) {
            return '';
        }

        return strlen($value) <= self::MAX_DATE ? $value : false;
    }

    /**
     * Whether a Check field is set, whichever shape the transport returns.
     */
    private function isFlagSet(mixed $value): bool
    {
        return $this->boolArg(array( 'flag' => $value ), 'flag');
    }
}
