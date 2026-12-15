<?php

/**
 * List PARA Areas.
 *
 * Port of `WP_MCP_AI_Tool_PARA_List_Areas` (Proposal 164 §164.190). Reads the
 * published `mcp_ai_area` records, optionally filtered by owner or cadence,
 * ordered by title. `last_reviewed` comes back on every row, so a caller can
 * sort its own review queue without a second call.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\ProjectManagement;

use Nvoos\Core\Domain\Entity\ContentQuery;

final class ParaListAreasTool extends ParaTool
{
    private const MAX_LIMIT = 100;

    public function getSlug(): string
    {
        return 'para_list_areas';
    }

    public function getName(): string
    {
        return 'PARA: List Areas';
    }

    public function getDescription(): string
    {
        return 'Lists PARA Areas ordered by title, optionally filtered by owner or review cadence.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'owner_id'       => array(
                    'type'        => 'integer',
                    'description' => 'Only areas owned by this user ID.',
                    'minimum'     => 1,
                ),
                'review_cadence' => array(
                    'type'        => 'string',
                    'description' => 'Only areas with this review cadence.',
                    'enum'        => ParaDefinition::CADENCES,
                ),
                'limit'          => array(
                    'type'        => 'integer',
                    'description' => 'Maximum areas to return (default: 25, max: 100).',
                    'default'     => 25,
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                ),
            ),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $metaQuery = array();

        $ownerId = $this->intParam($arguments, 'owner_id');

        if ($ownerId > 0) {
            $metaQuery[] = array(
                'key'     => ParaDefinition::META_OWNER,
                'value'   => $ownerId,
                'compare' => '=',
            );
        }

        $cadence = trim($this->stringParam($arguments, 'review_cadence'));

        if ('' !== $cadence) {
            if (! in_array($cadence, ParaDefinition::CADENCES, true)) {
                return $this->errors->validationFailed(
                    sprintf('"%s" is not a supported review cadence.', $cadence),
                    array('review_cadence' => array('Choose one of: ' . implode(', ', ParaDefinition::CADENCES) . '.'))
                );
            }

            $metaQuery[] = array(
                'key'     => ParaDefinition::META_CADENCE,
                'value'   => $cadence,
                'compare' => '=',
            );
        }

        try {
            $collection = $this->content->query(
                new ContentQuery(
                    types: array(ParaDefinition::AREA_TYPE),
                    statuses: array('publish'),
                    metaQuery: $metaQuery,
                    orderBy: 'title',
                    order: 'ASC',
                    perPage: max(1, min(self::MAX_LIMIT, $this->intParam($arguments, 'limit', 25))),
                )
            );
        } catch (\Throwable $e) {
            return $this->errors->create('query_failed', $e->getMessage());
        }

        $areas = array();

        foreach ($collection->items as $item) {
            $areas[] = ParaRow::area($item);
        }

        return $this->success(
            sprintf('Found %d PARA %s.', count($areas), 1 === count($areas) ? 'area' : 'areas'),
            array('count' => count($areas), 'areas' => $areas)
        );
    }
}
