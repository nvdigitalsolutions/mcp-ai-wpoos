<?php

/**
 * Read the comment thread on a Frappe document.
 *
 * The read half of `frappe_add_comment`: `Comment` ships with Frappe, so the
 * same tool reads a Helpdesk ticket thread, a CRM record's notes, or an
 * ERPNext document's discussion. Oldest first, so a conversation reads in
 * order; paging uses the client's hard row cap.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

class FrappeListCommentsTool extends FrappeTool
{
    private const DOCTYPE = 'Comment';

    private const FIELDS = array( 'name', 'comment_type', 'comment_by', 'creation', 'content' );

    public function getSlug(): string
    {
        return 'frappe_list_comments';
    }

    public function getName(): string
    {
        return 'Frappe List Comments';
    }

    public function getDescription(): string
    {
        return 'Read the comment thread on a Frappe document, oldest first. `reference_doctype` '
            . 'and `reference_name` identify the document. Works for Helpdesk tickets, CRM '
            . 'records and ERPNext documents because Comment ships with Frappe. Use `limit` and '
            . '`start` to page. Secret-like fields are removed before the result.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'reference_doctype' => array(
                    'type'        => 'string',
                    'description' => 'The DocType of the document whose thread to read.',
                    'minLength'   => 1,
                    'maxLength'   => 100,
                ),
                'reference_name'    => array(
                    'type'        => 'string',
                    'description' => 'The name (id) of the document whose thread to read.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'limit'             => array(
                    'type'        => 'integer',
                    'description' => 'Maximum comments to return. Default 20, maximum 100.',
                    'minimum'     => 1,
                    'maximum'     => 100,
                ),
                'start'             => array(
                    'type'        => 'integer',
                    'description' => 'Offset for paging. Default 0.',
                    'minimum'     => 0,
                ),
            ),
            'required'             => array( 'reference_doctype', 'reference_name' ),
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

        $limit = $this->limitArg($arguments, 20, 100);
        $start = $this->startArg($arguments);

        try {
            $result = $this->client->listDocuments(
                self::DOCTYPE,
                self::FIELDS,
                array(
                    'reference_doctype' => $referenceType,
                    'reference_name'    => $referenceName,
                ),
                'creation asc',
                $limit,
                $start
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $items = array();

        foreach ($result['documents'] as $document) {
            $items[] = $this->redact($document);
        }

        $payload = array(
            'doctype'       => self::DOCTYPE,
            'reference'     => array(
                'doctype' => $referenceType,
                'name'    => $referenceName,
            ),
            'site'          => $this->site(),
            'items'         => $items,
            'count'         => count($items),
            'has_next_page' => (bool) $result['has_next_page'],
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf('Read %d comment(s) on %s %s.', count($items), $referenceType, $referenceName),
            $payload
        );
    }
}
