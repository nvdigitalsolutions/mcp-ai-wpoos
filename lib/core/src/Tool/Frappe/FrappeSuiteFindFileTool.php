<?php

/**
 * Find files and folders in Frappe Suite Drive.
 *
 * Drive stores every item, folder or file, as a `Drive Node` with a `kind`.
 * A file may be an uploaded blob or a link to a document in another app
 * (`document` kind), which is how Writer, Sheets and Slides files appear.
 *
 * Trashed nodes are excluded by default because they are invisible in the UI,
 * and the scan is bounded so `truncated` is explicit.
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

final class FrappeSuiteFindFileTool extends FrappeTool
{
    private const MAX_LIMIT = 100;
    private const MAX_QUERY = 120;

    private const KINDS = array( 'root', 'folder', 'file', 'link', 'document' );

    /**
     * The Drive Node projection.
     *
     * @var list<string>
     */
    private const FIELDS = array(
        'name',
        'title',
        'kind',
        'mime',
        'size',
        'path',
        'parent_node',
        'content_doctype',
        'content_docname',
        'content_modified',
        'modified',
    );

    public function getSlug(): string
    {
        return 'frappe_suite_find_file';
    }

    public function getName(): string
    {
        return 'Frappe Suite Find File';
    }

    public function getDescription(): string
    {
        return 'Search Frappe Suite Drive for files and folders by title. Returns the node name, '
            . 'title, kind (folder, file, link or document), MIME type, size, path, the linked '
            . 'document for Writer/Sheets/Slides files, and the modified timestamp. Trashed '
            . 'nodes are excluded unless `include_trashed` is true. `kind` narrows the result. '
            . 'The scan is bounded, so `truncated` means more matches exist. Read-only; runs '
            . 'as the configured Frappe user, so Drive permissions stay the ceiling.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'query'          => array(
                    'type'        => 'string',
                    'description' => 'Text to match in the file or folder title.',
                    'maxLength'   => self::MAX_QUERY,
                ),
                'kind'           => array(
                    'type'        => 'string',
                    'description' => 'Restrict to one node kind.',
                    'enum'        => self::KINDS,
                ),
                'include_trashed' => array(
                    'type'        => 'boolean',
                    'description' => 'Include nodes in the trash. Default false.',
                    'default'     => false,
                ),
                'limit'          => array(
                    'type'        => 'integer',
                    'description' => 'Maximum nodes to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => 20,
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

        $query = isset($arguments['query']) && is_scalar($arguments['query'])
            ? trim((string) $arguments['query'])
            : '';

        if (strlen($query) > self::MAX_QUERY) {
            return $this->errors->validationFailed(
                'The search text is too long.',
                array( 'query' => array( 'Use at most 120 characters.' ) )
            );
        }

        $kind = null;

        if (array_key_exists('kind', $arguments)) {
            $kind = is_string($arguments['kind']) ? trim($arguments['kind']) : '';

            if (! in_array($kind, self::KINDS, true)) {
                return $this->errors->validationFailed(
                    'The node kind is invalid.',
                    array( 'kind' => array( 'Use root, folder, file, link or document.' ) )
                );
            }
        }

        $limit = $this->limitArg($arguments, 20, self::MAX_LIMIT);
        $scan  = min($limit + 1, self::MAX_LIMIT + 1);

        $filters = array();

        if ('' !== $query) {
            $filters['title'] = array( 'like', '%' . $this->escapeLike($query) . '%' );
        }

        if (is_string($kind)) {
            $filters['kind'] = $kind;
        }

        if (! $this->boolArg($arguments, 'include_trashed', false)) {
            $filters['state'] = 'Active';
        }

        try {
            $result = $this->client->listDocuments(
                'Drive Node',
                self::FIELDS,
                $filters,
                'modified desc',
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
                $items[] = $this->redact($row);
            }
        }

        $payload = array(
            'doctype'   => 'Drive Node',
            'site'      => $this->site(),
            'query'     => '' === $query ? null : $query,
            'kind'      => $kind,
            'items'     => $items,
            'count'     => count($items),
            'truncated' => $truncated,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'Found %d Drive node%s%s%s.',
            count($items),
            1 === count($items) ? '' : 's',
            '' === $query ? '' : ' for "' . $query . '"',
            $truncated ? ' (truncated)' : ''
        );

        return $this->success($sentence, $payload);
    }

    /**
     * Escape LIKE wildcards so a query matches literally.
     */
    private function escapeLike(string $term): string
    {
        return str_replace(
            array( '\\', '%', '_' ),
            array( '\\\\', '\\%', '\\_' ),
            $term
        );
    }
}
