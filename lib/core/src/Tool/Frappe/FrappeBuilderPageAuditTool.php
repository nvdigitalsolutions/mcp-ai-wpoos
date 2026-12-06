<?php

/**
 * Audit Frappe Builder pages for SEO and publication hygiene.
 *
 * Builder stores pages as `Builder Page` rows with a JSON `blocks` body that
 * this audit never reads. What matters for an estate review is the small
 * metadata surface: publication state, route, meta description, meta image and
 * the indexing switch.
 *
 * The audit flags a published page without a meta description or meta image,
 * a published page left in staging, and a published page with indexing
 * disabled. Draft pages are excluded unless `published_only` is false.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

final class FrappeBuilderPageAuditTool extends FrappeTool
{
    private const MAX_LIMIT = 200;
    private const MAX_QUERY = 120;

    /**
     * The Builder Page projection (never the blocks blob).
     *
     * @var list<string>
     */
    private const FIELDS = array(
        'name',
        'page_name',
        'page_title',
        'route',
        'published',
        'staging',
        'meta_description',
        'meta_image',
        'disable_indexing',
        'language',
        'modified',
    );

    public function getSlug(): string
    {
        return 'frappe_builder_page_audit';
    }

    public function getName(): string
    {
        return 'Frappe Builder Page Audit';
    }

    public function getDescription(): string
    {
        return 'Audit Frappe Builder pages for publication and SEO hygiene. Returns each page\'s '
            . 'name, title, route, publication and staging state, meta description and image, '
            . 'and flags: a published page missing a meta description, one missing a meta image, '
            . 'one left in staging, or one with indexing disabled. Published pages only unless '
            . '`published_only` is false; `query` matches the page title. The blocks blob is '
            . 'never read. Bounded scan, so `truncated` means more pages exist. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'query'          => array(
                    'type'        => 'string',
                    'description' => 'Text to match in the page title.',
                    'maxLength'   => self::MAX_QUERY,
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

        $query = isset($arguments['query']) && is_scalar($arguments['query'])
            ? trim((string) $arguments['query'])
            : '';

        if (strlen($query) > self::MAX_QUERY) {
            return $this->errors->validationFailed(
                'The page query is too long.',
                array( 'query' => array( 'Use at most 120 characters.' ) )
            );
        }

        $publishedOnly = $this->boolArg($arguments, 'published_only', true);
        $limit         = $this->limitArg($arguments, 50, self::MAX_LIMIT);
        $scan          = min($limit + 1, self::MAX_LIMIT + 1);

        $filters = array();

        if ($publishedOnly) {
            $filters['published'] = 1;
        }

        if ('' !== $query) {
            $filters['page_title'] = array( 'like', '%' . $this->escapeLike($query) . '%' );
        }

        try {
            $result = $this->client->listDocuments(
                'Builder Page',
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

        $items  = array();
        $counts = array(
            'missing_meta_description' => 0,
            'missing_meta_image'       => 0,
            'published_in_staging'     => 0,
            'indexing_disabled'        => 0,
        );

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $published = ! empty($row['published']);
            $missingDesc = $published && '' === $this->scalarString($row['meta_description'] ?? null);
            $missingImage = $published && '' === $this->scalarString($row['meta_image'] ?? null);
            $inStaging = $published && ! empty($row['staging']);
            $noIndex = ! empty($row['disable_indexing']);

            if ($missingDesc) {
                ++$counts['missing_meta_description'];
            }

            if ($missingImage) {
                ++$counts['missing_meta_image'];
            }

            if ($inStaging) {
                ++$counts['published_in_staging'];
            }

            if ($noIndex) {
                ++$counts['indexing_disabled'];
            }

            $row['flags'] = array(
                'missing_meta_description' => $missingDesc,
                'missing_meta_image'       => $missingImage,
                'published_in_staging'     => $inStaging,
                'indexing_disabled'        => $noIndex,
            );

            $items[] = $this->redact($row);
        }

        $issues = 0;

        foreach ($counts as $count) {
            $issues += $count;
        }

        $payload = array(
            'doctype'        => 'Builder Page',
            'site'           => $this->site(),
            'query'          => '' === $query ? null : $query,
            'published_only' => $publishedOnly,
            'pages'          => $items,
            'count'          => count($items),
            'issues'         => $issues,
            'by_issue'       => $counts,
            'truncated'      => $truncated,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'Audited %d Builder page%s: %d missing a meta description, %d missing a meta image, '
            . '%d published in staging, %d with indexing disabled%s.',
            count($items),
            1 === count($items) ? '' : 's',
            $counts['missing_meta_description'],
            $counts['missing_meta_image'],
            $counts['published_in_staging'],
            $counts['indexing_disabled'],
            $truncated ? ' (truncated)' : ''
        );

        return $this->success($sentence, $payload);
    }

    /**
     * A scalar field as a trimmed string.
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
