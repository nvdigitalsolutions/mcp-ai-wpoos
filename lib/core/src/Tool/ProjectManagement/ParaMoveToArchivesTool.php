<?php

/**
 * Move an item to the PARA archives.
 *
 * Port of `WP_MCP_AI_Tool_PARA_Move_To_Archives` (Proposal 164 §164.190). The
 * reason is required — the reference refuses without one so the move is never
 * unexplained — but it is not persisted here; see the note in `ParaTool`.
 *
 * Archiving does not delete or unpublish the item: it changes its PARA bucket.
 * Restoring is the same tool family's `para_classify_item` with another bucket.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\ProjectManagement;

use Nvoos\Core\Domain\Error\AccessDeniedException;

final class ParaMoveToArchivesTool extends ParaTool
{
    public function getSlug(): string
    {
        return 'para_move_to_archives';
    }

    public function getName(): string
    {
        return 'PARA: Move To Archives';
    }

    public function getDescription(): string
    {
        return 'Files an item under the PARA Archives bucket with a required reason. The item is not deleted or unpublished.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'post_id' => array(
                    'type'        => 'integer',
                    'description' => 'ID of the item to archive.',
                    'minimum'     => 1,
                ),
                'reason'  => array(
                    'type'        => 'string',
                    'description' => 'Why the item is being archived (required).',
                    'minLength'   => 1,
                    'maxLength'   => 500,
                ),
                'dry_run' => array(
                    'type'        => 'boolean',
                    'description' => 'Describe the move without applying it.',
                    'default'     => false,
                ),
            ),
            'required'             => array('post_id', 'reason'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $postId = $this->intParam($arguments, 'post_id');
        $reason = trim($this->stringParam($arguments, 'reason'));

        if ($postId <= 0 || '' === $reason) {
            return $this->errors->validationFailed(
                'post_id and reason are required.',
                array(
                    'post_id' => array('Provide the item ID.'),
                    'reason'  => array('Explain why the item is being archived.'),
                )
            );
        }

        $item = $this->item($postId);

        if (null === $item) {
            return $this->errors->notFound('Item not found.');
        }

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'update',
                $postId,
                array(
                    'post_id'  => $postId,
                    'previous' => ParaDefinition::bucketOf($item),
                    'bucket'   => 'archives',
                    'reason'   => $reason,
                ),
                'Dry run: the item would be filed under Archives.'
            );
        }

        try {
            $this->assignBucket($item, 'archives', $this->userId($context));
        } catch (AccessDeniedException $e) {
            return $this->errors->forbidden($e->getMessage());
        } catch (\Throwable $e) {
            return $this->errors->create('update_failed', $e->getMessage());
        }

        return $this->success(
            'Item archived: ' . $reason,
            array('post_id' => $postId, 'bucket' => 'archives', 'reason' => $reason)
        );
    }
}
