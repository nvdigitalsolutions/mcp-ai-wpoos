<?php

/**
 * The PARA weekly review.
 *
 * Port of `WP_MCP_AI_Tool_PARA_Weekly_Review` (Proposal 164 §164.190).
 *
 * Three advisory lists, computed from content rather than stored state:
 *
 * - **Dormant areas** — no edit and no `_para_last_reviewed` stamp for 30 days.
 *   PARA's own guidance is a weekly pass over projects and a monthly or
 *   quarterly pass over areas, so an area untouched for a month is the signal.
 * - **Dormant resources** — reference material untouched for 90 days.
 * - **Archive candidates** — projects whose status is completed or cancelled
 *   but that are still filed outside Archives.
 *
 * Nothing is auto-archived: the reference only surfaces candidates (its
 * auto-archive runs on a status-change hook, which this runtime does not have),
 * and a review that silently moved records would not be a review.
 *
 * The sweep is cached for a day; `force_refresh` clears the entry first. The
 * reference's sweep is a daily cron; here the first caller after expiry pays
 * for it, which is the same amortisation without a scheduler.
 *
 * **Bound.** Both queries cap at 100 rows, as the reference does. They are
 * ordered oldest-modified first so the cap keeps the likeliest candidates
 * rather than the newest records.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\ProjectManagement;

use Nvoos\Core\Domain\Contract\CacheStoreInterface;
use Nvoos\Core\Domain\Contract\ContentStoreInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Entity\ContentQuery;

final class ParaWeeklyReviewTool extends ParaTool
{
    private const CACHE_KEY = 'para_review_summary';

    private const CACHE_TTL = 86400;

    private const SWEEP_LIMIT = 100;

    private const DORMANT_AREA_DAYS = 30;

    private const DORMANT_RESOURCE_DAYS = 90;

    public function __construct(
        ErrorFactoryInterface $errors,
        ContentStoreInterface $content,
        private readonly CacheStoreInterface $cache,
    ) {
        parent::__construct($errors, $content);
    }

    public function getSlug(): string
    {
        return 'para_weekly_review';
    }

    public function getName(): string
    {
        return 'PARA: Weekly Review';
    }

    public function getDescription(): string
    {
        return 'Reports dormant Areas, dormant Resources and unarchived completed projects for a PARA review. Advisory only: nothing is moved or archived.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'force_refresh' => array(
                    'type'        => 'boolean',
                    'description' => 'Recompute the sweep instead of using the cached daily summary.',
                    'default'     => false,
                ),
            ),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        if ($this->boolParam($arguments, 'force_refresh')) {
            $this->cache->deleteValue(self::CACHE_KEY);
        }

        try {
            $summary = $this->cache->remember(
                self::CACHE_KEY,
                self::CACHE_TTL,
                fn (): array => $this->sweep()
            );
        } catch (\Throwable $e) {
            return $this->errors->create('review_failed', $e->getMessage());
        }

        if (! is_array($summary)) {
            return $this->errors->create('review_failed', 'The review summary could not be produced.');
        }

        return $this->success(
            sprintf(
                'The review found %d dormant areas, %d dormant resources and %d archive candidates.',
                count((array) ( $summary['dormant_areas'] ?? array() )),
                count((array) ( $summary['dormant_resources'] ?? array() )),
                count((array) ( $summary['archive_candidates'] ?? array() ))
            ),
            array('summary' => $summary)
        );
    }

    /**
     * @return array{generated_at: int, dormant_areas: list<array<string, mixed>>, dormant_resources: list<array<string, mixed>>, archive_candidates: list<array<string, mixed>>}
     */
    private function sweep(): array
    {
        $now = time();

        return array(
            'generated_at'       => $now,
            'dormant_areas'      => $this->dormantAreas($now),
            'dormant_resources'  => $this->dormantResources($now),
            'archive_candidates' => $this->archiveCandidates(),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function dormantAreas(int $now): array
    {
        $threshold = $now - ( self::DORMANT_AREA_DAYS * 86400 );

        $collection = $this->content->query(
            new ContentQuery(
                types: array(ParaDefinition::AREA_TYPE),
                statuses: array('publish'),
                orderBy: 'modified',
                order: 'ASC',
                perPage: self::SWEEP_LIMIT,
            )
        );

        $dormant = array();

        foreach ($collection->items as $item) {
            $lastReviewed = (string) ( $item->meta[ ParaDefinition::META_LAST_REVIEWED ] ?? '' );
            $activity     = $item->updatedAt->getTimestamp();

            if ('' !== $lastReviewed) {
                $parsed = strtotime($lastReviewed . ' UTC');

                if (false !== $parsed) {
                    $activity = max($activity, $parsed);
                }
            }

            if ($activity >= $threshold) {
                continue;
            }

            $dormant[] = array(
                'id'            => $item->id,
                'title'         => $item->title,
                'last_activity' => gmdate('Y-m-d H:i:s', $activity),
            );
        }

        return $dormant;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function dormantResources(int $now): array
    {
        $threshold = $now - ( self::DORMANT_RESOURCE_DAYS * 86400 );

        $collection = $this->content->query(
            new ContentQuery(
                types: ParaDefinition::OBJECT_TYPES,
                statuses: array('publish'),
                taxQuery: array(
                    array(
                        'taxonomy' => ParaDefinition::TAXONOMY,
                        'field'    => 'name',
                        'terms'    => array(ParaDefinition::termFor('resources')),
                        'operator' => 'IN',
                    ),
                ),
                orderBy: 'modified',
                order: 'ASC',
                perPage: self::SWEEP_LIMIT,
            )
        );

        $dormant = array();

        foreach ($collection->items as $item) {
            if ($item->updatedAt->getTimestamp() >= $threshold) {
                continue;
            }

            $dormant[] = array(
                'id'            => $item->id,
                'title'         => $item->title,
                'last_modified' => gmdate('Y-m-d H:i:s', $item->updatedAt->getTimestamp()),
            );
        }

        return $dormant;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function archiveCandidates(): array
    {
        $collection = $this->content->query(
            new ContentQuery(
                types: array(ParaDefinition::PROJECT_TYPE),
                statuses: array('publish'),
                metaQuery: array(
                    array(
                        'key'     => ParaDefinition::META_PROJECT_STATUS,
                        'value'   => array('completed', 'cancelled'),
                        'compare' => 'IN',
                    ),
                ),
                perPage: self::SWEEP_LIMIT,
            )
        );

        $candidates = array();

        foreach ($collection->items as $item) {
            if ('archives' === ParaDefinition::bucketOf($item)) {
                continue;
            }

            $candidates[] = array(
                'id'     => $item->id,
                'title'  => $item->title,
                'reason' => 'Project completed/cancelled but not archived.',
            );
        }

        return $candidates;
    }
}
