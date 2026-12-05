<?php

/**
 * Add a comment (a reply) to a Frappe document.
 *
 * `Comment` ships with Frappe itself, so this is the reply primitive for every
 * app: a Helpdesk ticket, a CRM record, an ERPNext document. It creates a
 * normal comment (`comment_type` Comment), never an Info or workflow entry, and
 * the parent document is always addressed by an explicit DocType/name pair.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

class FrappeAddCommentTool extends FrappeCreateTool
{
    private const DOCTYPE = 'Comment';

    public function getSlug(): string
    {
        return 'frappe_add_comment';
    }

    public function getName(): string
    {
        return 'Frappe Add Comment';
    }

    public function getDescription(): string
    {
        return 'Add a comment (a reply) to any Frappe document, for example a Helpdesk ticket, '
            . 'a CRM record, or an ERPNext document. `reference_doctype` and `reference_name` '
            . 'identify the document and `content` is required. The comment is a normal Comment, '
            . 'not an Info or workflow entry. Set `dry_run` to preview the exact payload without '
            . 'writing. Requires the manage_options capability and a Frappe user with create '
            . 'permission on Comment.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'reference_doctype' => array(
                    'type'        => 'string',
                    'description' => 'The DocType of the document to comment on.',
                    'minLength'   => 1,
                    'maxLength'   => 100,
                ),
                'reference_name'    => array(
                    'type'        => 'string',
                    'description' => 'The name (id) of the document to comment on.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'content'           => array(
                    'type'        => 'string',
                    'description' => 'The comment body. Newlines and tabs are allowed.',
                    'minLength'   => 1,
                    'maxLength'   => 20000,
                ),
                'dry_run'           => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the comment.',
                ),
            ),
            'required'             => array( 'reference_doctype', 'reference_name', 'content' ),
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

        $referenceType = $this->documentName($arguments['reference_doctype'] ?? null);
        $referenceName = $this->documentName($arguments['reference_name'] ?? null);

        if (
            '' === $referenceType
            || 1 !== preg_match('/^[A-Za-z][A-Za-z0-9 _-]{0,99}$/', $referenceType)
            || '' === $referenceName
        ) {
            return $this->errors->validationFailed(
                'A valid document reference is required.',
                array(
                    'reference_doctype' => array( 'Use a plain DocType name.' ),
                    'reference_name'    => array( 'Use a document name without control characters.' ),
                )
            );
        }

        $content = $this->textArg($arguments, 'content', 20000);

        if (! is_string($content)) {
            return $this->errors->validationFailed(
                'The comment content is required.',
                array(
                    'content' => array(
                        'Use 1 to 20,000 characters without control bytes other than newlines and tabs.',
                    ),
                )
            );
        }

        $values = array(
            'comment_type'       => 'Comment',
            'reference_doctype'  => $referenceType,
            'reference_name'     => $referenceName,
            'content'            => $content,
        );

        return $this->createDraft(self::DOCTYPE, $arguments, $values);
    }
}
