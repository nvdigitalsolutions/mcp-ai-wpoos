<?php

/**
 * Read one Frappe Wiki page as Markdown.
 *
 * A page can be addressed by its document name (a hash) or by its unique
 * `route`. The route lookup uses one list call, then the document read returns
 * the Markdown `content`, so a caller never has to know the hash.
 *
 * The document is `Wiki Document`, the current v3.6 model. The older
 * `Wiki Page` doctype is deprecated and refuses inserts, so it is not a target.
 *
 * Content is truncated at `max_chars` and the payload says so; the default
 * (20,000 characters) is comfortably inside the response cap while still
 * carrying a normal page.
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

final class FrappeWikiReadPageTool extends FrappeTool
{
    private const MAX_CHARS = 100000;
    private const DEFAULT_CHARS = 20000;
    private const MAX_ROUTE = 200;

    /**
     * The Wiki Document projection.
     *
     * @var list<string>
     */
    private const FIELDS = array(
        'name',
        'title',
        'route',
        'slug',
        'is_published',
        'is_group',
        'wiki_space',
        'parent_wiki_document',
        'content',
        'modified',
    );

    public function getSlug(): string
    {
        return 'frappe_wiki_read_page';
    }

    public function getName(): string
    {
        return 'Frappe Wiki Read Page';
    }

    public function getDescription(): string
    {
        return 'Read one Frappe Wiki page as Markdown. Address it by `page` (the document name) or '
            . 'by `route` (the unique public path); provide exactly one. Returns the title, route, '
            . 'slug, published flag, space, parent document and the Markdown content, truncated at '
            . '`max_chars` (default 20,000) with `truncated_content` set when it is cut. Read-only; '
            . 'runs as the configured Frappe user, so DocPerms stay the ceiling.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'page'      => array(
                    'type'        => 'string',
                    'description' => 'The Wiki Page document name.',
                    'maxLength'   => 140,
                ),
                'route'     => array(
                    'type'        => 'string',
                    'description' => 'The unique page route, e.g. "erp/stock/warehouse".',
                    'maxLength'   => self::MAX_ROUTE,
                ),
                'max_chars' => array(
                    'type'        => 'integer',
                    'description' => 'Maximum Markdown characters to return. Default 20000.',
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

        $page  = $this->documentName($arguments['page'] ?? null);
        $route = isset($arguments['route']) && is_scalar($arguments['route'])
            ? trim((string) $arguments['route'])
            : '';

        if (('' === $page && '' === $route) || ('' !== $page && '' !== $route)) {
            return $this->errors->validationFailed(
                'Provide exactly one of `page` or `route`.',
                array(
                    'page'  => array( 'The page document name, or omit it and use `route`.' ),
                    'route' => array( 'The unique page route, or omit it and use `page`.' ),
                )
            );
        }

        if (strlen($route) > self::MAX_ROUTE) {
            return $this->errors->validationFailed(
                'The route is too long.',
                array( 'route' => array( 'Use at most 200 characters.' ) )
            );
        }

        $maxChars = $this->intArg($arguments, 'max_chars', self::DEFAULT_CHARS, 1, self::MAX_CHARS);

        try {
            if ('' !== $route) {
                $lookup = $this->client->listDocuments(
                    'Wiki Document',
                    array( 'name' ),
                    array( 'route' => $route ),
                    '',
                    1
                );

                $row  = is_array($lookup['documents'][0] ?? null) ? $lookup['documents'][0] : array();
                $page = is_scalar($row['name'] ?? null) ? trim((string) $row['name']) : '';

                if ('' === $page) {
                    return $this->errors->create(
                        'frappe_not_found',
                        sprintf('Wiki page with route "%s" was not found.', $route)
                    );
                }
            }

            $document = $this->client->getDocument('Wiki Document', $page, self::FIELDS);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        if (array() === $document) {
            return $this->errors->create(
                'frappe_not_found',
                sprintf('Wiki page %s was not found.', '' === $page ? $route : $page)
            );
        }

        $content  = is_string($document['content'] ?? null) ? $document['content'] : '';
        $length   = function_exists('mb_strlen') ? mb_strlen($content, 'UTF-8') : strlen($content);
        $truncated = $length > $maxChars;

        if ($truncated) {
            $content = function_exists('mb_substr')
                ? mb_substr($content, 0, $maxChars, 'UTF-8')
                : substr($content, 0, $maxChars);
        }

        $safe            = $this->redact($document);
        $safe['content'] = $content;

        $payload = array(
            'doctype'          => 'Wiki Document',
            'site'             => $this->site(),
            'page'             => $safe,
            'content_length'   => $length,
            'truncated_content' => $truncated,
            'max_chars'        => $maxChars,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf(
                'Wiki page "%s" (%s): %d characters%s.',
                is_scalar($document['title'] ?? null) ? (string) $document['title'] : $page,
                is_scalar($document['route'] ?? null) ? (string) $document['route'] : $route,
                $length,
                $truncated ? ' (truncated)' : ''
            ),
            $payload
        );
    }
}
