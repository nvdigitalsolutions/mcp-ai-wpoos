<?php

/**
 * Propose an edit to a Frappe Wiki page.
 *
 * A proposal is a `Wiki Page Patch`, the same document the Wiki UI's "suggest
 * an edit" flow creates: the current body, the proposed body and a message.
 * Nothing on the page changes; a reviewer approves or rejects the patch.
 *
 * The current body is read first so the patch carries a real diff base. If the
 * page is larger than the content cap the tool refuses instead of proposing a
 * patch against a truncated original, because that diff would be wrong.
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

final class FrappeWikiProposeEditTool extends FrappeCreateTool
{
    private const DOCTYPE = 'Wiki Page Patch';

    private const MAX_CONTENT = 100000;
    private const MAX_MESSAGE = 5000;
    private const MAX_TITLE = 200;

    public function getSlug(): string
    {
        return 'frappe_wiki_propose_edit';
    }

    public function getName(): string
    {
        return 'Frappe Wiki Propose Edit';
    }

    public function getDescription(): string
    {
        return 'Propose an edit to an existing Frappe Wiki page as a Wiki Page Patch. '
            . '`page`, `content` (the proposed Markdown) and `message` (why) are required. '
            . 'The tool reads the current page body first and stores it as the diff base; if '
            . 'the page is larger than 100,000 characters it refuses rather than propose '
            . 'against a truncated original. Optionally set `title` to propose a retitle. The '
            . 'patch starts in Under Review and changes nothing on the page. Set `dry_run` to '
            . 'preview the payload. Requires the manage_options capability and a Frappe user '
            . 'with create permission on Wiki Page Patch.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'page'    => array(
                    'type'        => 'string',
                    'description' => 'The Wiki Page document name or route-resolved name.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'content' => array(
                    'type'        => 'string',
                    'description' => 'The proposed page body in Markdown.',
                    'minLength'   => 1,
                    'maxLength'   => self::MAX_CONTENT,
                ),
                'message' => array(
                    'type'        => 'string',
                    'description' => 'Why the edit is needed, for the reviewer.',
                    'minLength'   => 1,
                    'maxLength'   => self::MAX_MESSAGE,
                ),
                'title'   => array(
                    'type'        => 'string',
                    'description' => 'Optional proposed new page title.',
                    'maxLength'   => self::MAX_TITLE,
                ),
                'dry_run' => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the patch.',
                ),
            ),
            'required'             => array( 'page', 'content', 'message' ),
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

        $page = $this->documentName($arguments['page'] ?? null);

        if ('' === $page) {
            return $this->errors->validationFailed(
                'A wiki page is required.',
                array( 'page' => array( 'Use the Wiki Page name from frappe_wiki_search.' ) )
            );
        }

        $content = $this->textArg($arguments, 'content', self::MAX_CONTENT);

        if (! is_string($content)) {
            return $this->errors->validationFailed(
                'The proposed content is required.',
                array( 'content' => array( 'Use 1 to 100,000 characters without control bytes.' ) )
            );
        }

        $message = $this->textArg($arguments, 'message', self::MAX_MESSAGE);

        if (! is_string($message)) {
            return $this->errors->validationFailed(
                'A proposal message is required.',
                array( 'message' => array( 'Explain why the edit is needed, without control bytes.' ) )
            );
        }

        $title = $this->textArg($arguments, 'title', self::MAX_TITLE);

        if (false === $title) {
            return $this->errors->validationFailed(
                'The proposed title is invalid.',
                array( 'title' => array( 'Use at most 200 characters without control bytes.' ) )
            );
        }

        try {
            $document = $this->client->getDocument('Wiki Page', $page, array( 'name', 'title', 'content' ));
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $original = is_scalar($document['content'] ?? null) ? (string) $document['content'] : '';

        if (strlen($original) > self::MAX_CONTENT) {
            return $this->errors->validationFailed(
                'The page is too large to propose an edit against.',
                array(
                    'page' => array(
                        'Split the page into smaller pages first; the current body exceeds 100,000 characters.',
                    ),
                )
            );
        }

        if ($original === $content) {
            return $this->errors->validationFailed(
                'The proposed content is identical to the current page.',
                array( 'content' => array( 'Change at least one character, or read the page again.' ) )
            );
        }

        $values = array(
            'wiki_page'     => $page,
            'new_code'      => $content,
            'orignal_code'  => $original,
            'message'       => $message,
            'status'        => 'Under Review',
            'new'           => 0,
        );

        if (is_string($title)) {
            $values['new_title'] = $title;
        }

        if ($this->boolArg($arguments, 'dry_run')) {
            $payload = array(
                'dry_run'           => true,
                'doctype'           => self::DOCTYPE,
                'site'              => $this->site(),
                'page'              => $page,
                'proposed_chars'    => strlen($content),
                'original_chars'    => strlen($original),
                'would_create'      => array(
                    'wiki_page' => $page,
                    'status'    => 'Under Review',
                    'message'   => $message,
                    'new_title' => is_string($title) ? $title : null,
                ),
            );

            $cap = $this->enforceOutputCap($payload);

            if (null !== $cap) {
                return $cap;
            }

            return $this->success('Dry run: would propose a Wiki Page Patch.', $payload);
        }

        try {
            $created = $this->client->createDocument(self::DOCTYPE, $values);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $name = is_scalar($created['name'] ?? null) ? (string) $created['name'] : '';

        $payload = array(
            'doctype'  => self::DOCTYPE,
            'site'     => $this->site(),
            'patch'    => array(
                'name'      => $name,
                'wiki_page' => $page,
                'status'    => is_scalar($created['status'] ?? null) ? (string) $created['status'] : 'Under Review',
                'raised_by' => is_scalar($created['raised_by'] ?? null) ? (string) $created['raised_by'] : null,
            ),
            'proposed_chars' => strlen($content),
            'original_chars' => strlen($original),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            '' === $name
                ? 'Proposed a Wiki Page Patch.'
                : sprintf('Proposed Wiki Page Patch %s for page %s.', $name, $page),
            $payload
        );
    }
}
