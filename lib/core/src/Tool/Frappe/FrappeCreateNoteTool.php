<?php

/**
 * Create a Frappe Note draft.
 *
 * `Note` ships with Frappe itself, so the tool works on any site without an
 * extra app. The field set is fixed; the document is always `docstatus` 0.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

class FrappeCreateNoteTool extends FrappeCreateTool
{
    private const DOCTYPE = 'Note';

    public function getSlug(): string
    {
        return 'frappe_create_note';
    }

    public function getName(): string
    {
        return 'Frappe Create Note';
    }

    public function getDescription(): string
    {
        return 'Create a Note draft on the connected Frappe site (docstatus 0, never submitted). '
            . '`title` is required; `content`, `public` and `notify_on_login` are optional. '
            . 'Set `dry_run` to preview the exact payload without writing. Requires the '
            . 'manage_options capability and a Frappe user with create permission on Note.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'title'           => array(
                    'type'        => 'string',
                    'description' => 'The note title.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'content'         => array(
                    'type'        => 'string',
                    'description' => 'The note body. Newlines and tabs are allowed.',
                    'maxLength'   => 20000,
                ),
                'public'          => array(
                    'type'        => 'boolean',
                    'description' => 'Share the note with every site user. Default false.',
                ),
                'notify_on_login' => array(
                    'type'        => 'boolean',
                    'description' => 'Show the note as a popup when a user logs in. Default false.',
                ),
                'dry_run'         => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the note.',
                ),
            ),
            'required'             => array( 'title' ),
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

        $title = $this->textArg($arguments, 'title', 140);

        if (! is_string($title)) {
            return $this->errors->validationFailed(
                'A note title is required.',
                array( 'title' => array( 'Use 1 to 140 characters without control bytes.' ) )
            );
        }

        $values = array( 'title' => $title );

        $content = $this->textArg($arguments, 'content', 20000);

        if (false === $content) {
            return $this->errors->validationFailed(
                'The note content is invalid.',
                array(
                    'content' => array(
                        'Use at most 20,000 characters without control bytes other than newlines and tabs.',
                    ),
                )
            );
        }

        if (is_string($content)) {
            $values['content'] = $content;
        }

        $values['public']          = $this->boolArg($arguments, 'public') ? 1 : 0;
        $values['notify_on_login'] = $this->boolArg($arguments, 'notify_on_login') ? 1 : 0;

        return $this->createDraft(self::DOCTYPE, $arguments, $values);
    }
}
