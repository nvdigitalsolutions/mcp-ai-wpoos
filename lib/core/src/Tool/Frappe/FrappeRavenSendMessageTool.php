<?php

/**
 * Send a Raven message.
 *
 * `Raven Message.text` is HTML; Raven derives the plain-text `content` from it
 * on save, so both plain text and simple markup work. A message may be a reply
 * to another message and may link to one document; both are optional and both
 * are validated as pairs.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

final class FrappeRavenSendMessageTool extends FrappeCreateTool
{
    private const DOCTYPE = 'Raven Message';

    public function getSlug(): string
    {
        return 'frappe_raven_send_message';
    }

    public function getName(): string
    {
        return 'Frappe Raven Send Message';
    }

    public function getDescription(): string
    {
        return 'Send a message to a Raven channel (a Raven Message of type Text). `channel` and '
            . '`text` are required; `channel` is the Raven Channel name, so resolve a title with '
            . 'frappe_raven_channel_digest first. `text` is HTML, though plain text is fine — '
            . 'Raven derives the plain-text content on save. Optionally set `reply_to` (a Raven '
            . 'Message name) and a `link_doctype`/`link_document` pair. Set `dry_run` to preview '
            . 'the exact payload without writing. Requires the manage_options capability, and '
            . 'the configured Frappe user must be a channel member with create permission on '
            . 'Raven Message.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'channel'       => array(
                    'type'        => 'string',
                    'description' => 'The Raven Channel name, e.g. "raven-engineering".',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'text'          => array(
                    'type'        => 'string',
                    'description' => 'The message body. HTML is accepted; plain text works too.',
                    'minLength'   => 1,
                    'maxLength'   => 20000,
                ),
                'reply_to'      => array(
                    'type'        => 'string',
                    'description' => 'Raven Message name to reply to.',
                    'maxLength'   => 140,
                ),
                'link_doctype'  => array(
                    'type'        => 'string',
                    'description' => 'DocType of a document to link. Requires link_document.',
                    'maxLength'   => 100,
                ),
                'link_document' => array(
                    'type'        => 'string',
                    'description' => 'Name of the document to link. Requires link_doctype.',
                    'maxLength'   => 140,
                ),
                'dry_run'       => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without sending the message.',
                ),
            ),
            'required'             => array( 'channel', 'text' ),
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

        $channel = $this->documentName($arguments['channel'] ?? null);

        if ('' === $channel) {
            return $this->errors->validationFailed(
                'A Raven channel is required.',
                array( 'channel' => array( 'Use the Raven Channel name from the channel digest.' ) )
            );
        }

        $text = $this->textArg($arguments, 'text', 20000);

        if (! is_string($text)) {
            return $this->errors->validationFailed(
                'A message body is required.',
                array( 'text' => array( 'Use 1 to 20,000 characters without control bytes.' ) )
            );
        }

        $replyTo = $this->documentName($arguments['reply_to'] ?? null);

        if (array_key_exists('reply_to', $arguments) && '' === $replyTo) {
            return $this->errors->validationFailed(
                'The replied-to message is invalid.',
                array( 'reply_to' => array( 'Use a Raven Message name without control characters.' ) )
            );
        }

        $hasType = array_key_exists('link_doctype', $arguments);
        $hasName = array_key_exists('link_document', $arguments);

        if ($hasType !== $hasName) {
            return $this->errors->validationFailed(
                'A document link needs both link_doctype and link_document.',
                array( 'link_doctype' => array( 'Provide both keys, or neither.' ) )
            );
        }

        $linkType = null;
        $linkName = null;

        if ($hasType) {
            $linkType = $this->documentName($arguments['link_doctype'] ?? null);
            $linkName = $this->documentName($arguments['link_document'] ?? null);

            if (
                '' === $linkType
                || 1 !== preg_match('/^[A-Za-z][A-Za-z0-9 _-]{0,99}$/', $linkType)
                || '' === $linkName
            ) {
                return $this->errors->validationFailed(
                    'The document link is invalid.',
                    array(
                        'link_doctype'  => array( 'Use a plain DocType name.' ),
                        'link_document' => array( 'Use a document name without control characters.' ),
                    )
                );
            }
        }

        $values = array(
            'channel_id'   => $channel,
            'text'         => $text,
            'message_type' => 'Text',
        );

        if ('' !== $replyTo) {
            $values['is_reply']       = 1;
            $values['linked_message'] = $replyTo;
        }

        if (is_string($linkType) && is_string($linkName)) {
            $values['link_doctype']  = $linkType;
            $values['link_document'] = $linkName;
        }

        return $this->createDraft(self::DOCTYPE, $arguments, $values);
    }
}
