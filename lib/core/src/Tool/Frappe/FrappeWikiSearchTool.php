<?php

/**
 * Search the Frappe Wiki by title and route.
 *
 * Wiki pages are named by a hash, so discovery is by `title` or `route`.
 * Both are matched with `like` filters; a route prefix doubles as the space or
 * path filter, because a Wiki v3 space is a route tree even though the space
 * itself is a separate DocType.
 *
 * The current v3.6 model is `Wiki Document`; the older `Wiki Page` doctype is
 * deprecated and refuses inserts. Group documents carry the tree structure and
 * are excluded from search.
 *
 * The two scans are capped at `limit + 1`, so `truncated` is a fact about the
 * result set rather than a guess.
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

final class FrappeWikiSearchTool extends FrappeTool
{
    private const MAX_LIMIT = 100;
    private const MAX_QUERY = 120;
    private const MAX_ROUTE = 140;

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
        'modified',
    );

    public function getSlug(): string
    {
        return 'frappe_wiki_search';
    }

    public function getName(): string
    {
        return 'Frappe Wiki Search';
    }

    public function getDescription(): string
    {
        return 'Search Frappe Wiki pages by title and route, optionally restricted to a route prefix '
            . '(a space or path). Returns the document name, title, route, slug, published flag, '
            . 'space and last-modified timestamp. Provide `query`, `route_prefix`, or both; with '
            . 'only a prefix the tool browses that path. Published pages only unless '
            . '`published_only` is false; group documents are excluded. The tool scans a bounded '
            . 'window, so `truncated` means more matches exist. Read-only; runs as the configured '
            . 'Frappe user, so DocPerms stay the ceiling.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'query'          => array(
                    'type'        => 'string',
                    'description' => 'Text to match in the page title or route.',
                    'maxLength'   => self::MAX_QUERY,
                ),
                'route_prefix'   => array(
                    'type'        => 'string',
                    'description' => 'Restrict to routes starting with this prefix, e.g. "erp/".',
                    'maxLength'   => self::MAX_ROUTE,
                ),
                'published_only' => array(
                    'type'        => 'boolean',
                    'description' => 'Only published pages. Default true.',
                    'default'     => true,
                ),
                'limit'          => array(
                    'type'        => 'integer',
                    'description' => 'Maximum pages to return. Default 20.',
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

        $query  = $this->stringArg($arguments, 'query');
        $prefix = $this->stringArg($arguments, 'route_prefix');

        if ('' === $query && '' === $prefix) {
            return $this->errors->validationFailed(
                'Provide `query` or `route_prefix`.',
                array(
                    'query'        => array( 'Search text, or set a route prefix to browse a path.' ),
                    'route_prefix' => array( 'A route prefix such as "erp/".' ),
                )
            );
        }

        if (strlen($query) > self::MAX_QUERY || strlen($prefix) > self::MAX_ROUTE) {
            return $this->errors->validationFailed(
                'The search text is too long.',
                array(
                    'query'        => array( 'Use at most 120 characters.' ),
                    'route_prefix' => array( 'Use at most 140 characters.' ),
                )
            );
        }

        $publishedOnly = $this->boolArg($arguments, 'published_only', true);
        $limit         = $this->limitArg($arguments, 20, self::MAX_LIMIT);
        $scan          = min($limit + 1, self::MAX_LIMIT + 1);

        $base = array( 'is_group' => 0 );

        if ($publishedOnly) {
            $base['is_published'] = 1;
        }

        $scans = array();

        try {
            if ('' !== $query) {
                $byTitle          = $base;
                $byTitle['title'] = array( 'like', '%' . $this->escapeLike($query) . '%' );
                $scans[]          = $this->client->listDocuments('Wiki Document', self::FIELDS, $byTitle, 'title asc', $scan);

                $byRoute = $base;

                if ('' !== $prefix) {
                    $byRoute['route'] = array( 'like', $this->escapeLike($prefix) . '%' );
                } else {
                    $byRoute['route'] = array( 'like', '%' . $this->escapeLike($query) . '%' );
                }

                $scans[] = $this->client->listDocuments('Wiki Document', self::FIELDS, $byRoute, 'route asc', $scan);
            } else {
                $byRoute          = $base;
                $byRoute['route'] = array( 'like', $this->escapeLike($prefix) . '%' );
                $scans[]          = $this->client->listDocuments('Wiki Document', self::FIELDS, $byRoute, 'route asc', $scan);
            }
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $items     = array();
        $scanned   = 0;
        $truncated = false;

        foreach ($scans as $result) {
            $rows = is_array($result['documents'] ?? null) ? $result['documents'] : array();

            if (count($rows) >= $scan || ! empty($result['has_next_page'])) {
                $truncated = true;
            }

            foreach ($rows as $row) {
                ++$scanned;

                if (! is_array($row)) {
                    continue;
                }

                $name = $this->scalarString($row['name'] ?? null);

                if ('' === $name) {
                    continue;
                }

                $title = $this->scalarString($row['title'] ?? null);
                $route = $this->scalarString($row['route'] ?? null);

                if ('' !== $prefix && 0 !== strpos($route, $prefix)) {
                    continue;
                }

                if ('' !== $query) {
                    $haystack = strtolower($title . ' ' . $route);

                    if (false === strpos($haystack, strtolower($query))) {
                        continue;
                    }
                }

                $items[ $name ] = $this->redact($row);
            }
        }

        uasort(
            $items,
            static function (array $left, array $right): int {
                return strcmp(
                    (string) ( $left['title'] ?? '' ),
                    (string) ( $right['title'] ?? '' )
                );
            }
        );

        $matched = count($items);

        if ($matched > $limit) {
            $truncated = true;
        }

        $items = array_slice(array_values($items), 0, $limit);

        $payload = array(
            'doctype'        => 'Wiki Document',
            'site'           => $this->site(),
            'query'          => '' === $query ? null : $query,
            'route_prefix'   => '' === $prefix ? null : $prefix,
            'published_only' => $publishedOnly,
            'items'          => $items,
            'count'          => count($items),
            'scanned'        => $scanned,
            'truncated'      => $truncated,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        if ('' !== $query) {
            $sentence = sprintf(
                'Found %d wiki page%s for "%s"%s%s.',
                count($items),
                1 === count($items) ? '' : 's',
                $query,
                '' === $prefix ? '' : ' under ' . $prefix,
                $truncated ? ' (truncated)' : ''
            );
        } else {
            $sentence = sprintf(
                'Listed %d wiki page%s under %s%s.',
                count($items),
                1 === count($items) ? '' : 's',
                $prefix,
                $truncated ? ' (truncated)' : ''
            );
        }

        return $this->success($sentence, $payload);
    }

    /**
     * A trimmed scalar argument, or '' when absent.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function stringArg(array $arguments, string $key): string
    {
        return isset($arguments[ $key ]) && is_scalar($arguments[ $key ])
            ? trim((string) $arguments[ $key ])
            : '';
    }

    /**
     * A scalar document field as a string.
     */
    private function scalarString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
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
