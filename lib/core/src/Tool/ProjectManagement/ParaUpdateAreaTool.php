<?php

/**
 * Update a PARA Area.
 *
 * Port of `WP_MCP_AI_Tool_PARA_Update_Area` (Proposal 164 §164.190). Only the
 * supplied fields change; `mark_reviewed` stamps `_para_last_reviewed` with the
 * current UTC time, which is what the dormancy sweep reads.
 *
 * The reference returns success when nothing was supplied — the area is simply
 * unchanged — and the port keeps that: a no-op update is not an error.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\ProjectManagement;

use Nvoos\Core\Domain\Entity\UpdateContentCommand;
use Nvoos\Core\Domain\Error\AccessDeniedException;

final class ParaUpdateAreaTool extends ParaTool
{
    public function getSlug(): string
    {
        return 'para_update_area';
    }

    public function getName(): string
    {
        return 'PARA: Update Area';
    }

    public function getDescription(): string
    {
        return 'Updates a PARA Area: title, description, standard, owner, review cadence, or marks it reviewed (which resets its dormancy clock).';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'area_id'        => array(
                    'type'        => 'integer',
                    'description' => 'ID of the area to update.',
                    'minimum'     => 1,
                ),
                'title'          => array(
                    'type'        => 'string',
                    'description' => 'New title.',
                    'maxLength'   => 200,
                ),
                'description'    => array(
                    'type'        => 'string',
                    'description' => 'New description.',
                    'maxLength'   => 5000,
                ),
                'standard'       => array(
                    'type'        => 'string',
                    'description' => 'New standard to maintain.',
                    'maxLength'   => 1000,
                ),
                'owner_id'       => array(
                    'type'        => 'integer',
                    'description' => 'New owner user ID.',
                    'minimum'     => 1,
                ),
                'review_cadence' => array(
                    'type'        => 'string',
                    'description' => 'New review cadence.',
                    'enum'        => ParaDefinition::CADENCES,
                ),
                'mark_reviewed'  => array(
                    'type'        => 'boolean',
                    'description' => 'Stamp the area as reviewed now.',
                    'default'     => false,
                ),
                'dry_run'        => array(
                    'type'        => 'boolean',
                    'description' => 'Describe the update without applying it.',
                    'default'     => false,
                ),
            ),
            'required'             => array('area_id'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $areaId = $this->intParam($arguments, 'area_id');
        $area   = $this->item($areaId);

        if (null === $area || ParaDefinition::AREA_TYPE !== $area->type) {
            return $this->errors->notFound('Area not found.');
        }

        $meta    = array();
        $changes = array();

        if (array_key_exists('standard', $arguments)) {
            $meta[ ParaDefinition::META_STANDARD ] = trim($this->stringParam($arguments, 'standard'));
            $changes[]                             = 'standard';
        }

        if (array_key_exists('owner_id', $arguments)) {
            $meta[ ParaDefinition::META_OWNER ] = $this->intParam($arguments, 'owner_id');
            $changes[]                          = 'owner_id';
        }

        if (array_key_exists('review_cadence', $arguments)) {
            $meta[ ParaDefinition::META_CADENCE ] = ParaDefinition::cadence($this->stringParam($arguments, 'review_cadence'));
            $changes[]                            = 'review_cadence';
        }

        if ($this->boolParam($arguments, 'mark_reviewed')) {
            $meta[ ParaDefinition::META_LAST_REVIEWED ] = gmdate('Y-m-d H:i:s');
            $changes[]                                  = 'last_reviewed';
        }

        $title       = array_key_exists('title', $arguments) ? trim($this->stringParam($arguments, 'title')) : null;
        $description = array_key_exists('description', $arguments) ? $this->stringParam($arguments, 'description') : null;

        if (null !== $title) {
            $changes[] = 'title';
        }

        if (null !== $description) {
            $changes[] = 'description';
        }

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'update',
                $areaId,
                array('fields' => $changes, 'meta_keys' => array_keys($meta)),
                array() === $changes
                    ? 'Dry run: nothing would change.'
                    : 'Dry run: the area would be updated.'
            );
        }

        if (array() !== $changes) {
            try {
                $area = $this->content->update(
                    $areaId,
                    new UpdateContentCommand(
                        userId: $this->userId($context),
                        title: null === $title ? null : $title,
                        content: $description,
                        meta: $meta,
                    )
                );
            } catch (AccessDeniedException $e) {
                return $this->errors->forbidden($e->getMessage());
            } catch (\Throwable $e) {
                return $this->errors->create('update_failed', $e->getMessage());
            }
        }

        return $this->success(
            'Area updated.',
            array('area_id' => $areaId, 'data' => ParaRow::area($area))
        );
    }
}
