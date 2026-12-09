<?php

/**
 * List stale Frappe Wiki pages.
 *
 * "Stale" is age since the last save, not link activity: the page's `modified`
 * timestamp is compared with a cutoff derived from `days`. That is the honest
 * signal the wiki itself stores; link-activity scoring would need a search
 * index this bridge does not read.
 *
 * The document is `Wiki Document`, the current v3.6 model; group documents are
 * excluded because they are tree scaffolding, not pages.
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

final class FrappeWikiStalePagesTool extends FrappeTool
{
    private const MAX_LIMIT = 500;
    private const MAX_DAYS = 3650;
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
        'is_published',
        'is_group',
        'wiki_space',
        'modified',
    );

    public function getSlug(): string
    {
        return 'frappe_wiki_stale_pages';
    }

    public function getName(): string
    {
        return 'Frappe Wiki Stale Pages';
    }

    public function getDescription(): string
    {
        return 'List Frappe Wiki pages that have not been modified for at least `days` days '
            . '(default 180), oldest first. Optionally restrict to a route prefix and to published '
            . 'pages (the default). Each row carries `days_stale`. The response includes the '
            . 'cutoff timestamp and `truncated` when more pages match than `limit`. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'days'           => array(
                    'type'        => 'integer',
                    'description' => 'Minimum days since the last edit. Default 180.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_DAYS,
                    'default'     => 180,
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
                    'description' => 'Maximum pages to return. Default 50.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => 50,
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

        $days = $this->intArg($arguments, 'days', 180, 1, self::MAX_DAYS);

        $prefix = isset($arguments['route_prefix']) && is_scalar($arguments['route_prefix'])
            ? trim((string) $arguments['route_prefix'])
            : '';

        if (strlen($prefix) > self::MAX_ROUTE) {
            return $this->errors->validationFailed(
                'The route prefix is too long.',
                array( 'route_prefix' => array( 'Use at most 140 characters.' ) )
            );
        }

        $publishedOnly = $this->boolArg($arguments, 'published_only', true);
        $limit         = $this->limitArg($arguments, 50, self::MAX_LIMIT);

        $cutoff = gmdate('Y-m-d', time() - $days * 86400) . ' 00:00:00';

        $filters = array(
            'modified' => array( '<', $cutoff ),
            'is_group' => 0,
        );

        if ($publishedOnly) {
            $filters['is_published'] = 1;
        }

        if ('' !== $prefix) {
            $filters['route'] = array( 'like', $prefix . '%' );
        }

        try {
            $result   = $this->client->listDocuments(
                'Wiki Document',
                self::FIELDS,
                $filters,
                'modified asc',
                $limit
            );
            $matching = $this->client->countDocuments('Wiki Document', $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $items   = array();
        $scanned = 0;
        $now     = time();

        foreach ($result['documents'] as $row) {
            ++$scanned;

            if (! is_array($row)) {
                continue;
            }

            $modified = is_scalar($row['modified'] ?? null) ? trim((string) $row['modified']) : '';
            $stamp    = '' === $modified ? false : strtotime($modified);

            $row['days_stale'] = false === $stamp ? null : (int) floor(($now - $stamp) / 86400);

            $items[] = $this->redact($row);
        }

        $payload = array(
            'doctype'        => 'Wiki Document',
            'site'           => $this->site(),
            'days'           => $days,
            'cutoff'         => $cutoff,
            'route_prefix'   => '' === $prefix ? null : $prefix,
            'published_only' => $publishedOnly,
            'items'          => $items,
            'count'          => count($items),
            'scanned'        => $scanned,
            'matching'       => $matching,
            'truncated'      => $scanned < $matching || ! empty($result['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf(
                '%d wiki page%s not modified since %s%s.',
                count($items),
                1 === count($items) ? '' : 's',
                $cutoff,
                '' === $prefix ? '' : ' under ' . $prefix
            ),
            $payload
        );
    }
}
