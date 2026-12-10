<?php

/**
 * Remove a dependency edge between two tasks.
 *
 * Port of `WP_MCP_AI_Tool_Remove_Task_Dependency` (Proposal 164 §164.190).
 * Removes the id from both sides of the edge. Removing an edge that does not
 * exist succeeds with `was_removed: false` — the reference's contract, and the
 * idempotent one: a retry after a dropped response is not an error.
 *
 * No cycle check: removal cannot create one.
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

final class RemoveTaskDependencyTool extends TaskDependencyTool
{
    public function getSlug(): string
    {
        return 'remove_task_dependency';
    }

    public function getName(): string
    {
        return 'Remove Task Dependency';
    }

    public function getDescription(): string
    {
        return 'Removes a blocking relationship between two tasks. Succeeds with was_removed=false when no such dependency existed, so a retry is safe.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'blocking_task_id' => array(
                    'type'        => 'integer',
                    'description' => 'ID of the task acting as the blocker.',
                ),
                'blocked_task_id'  => array(
                    'type'        => 'integer',
                    'description' => 'ID of the task that was being blocked.',
                ),
                'dry_run'          => array(
                    'type'        => 'boolean',
                    'description' => 'Describe the removal without writing it.',
                    'default'     => false,
                ),
            ),
            'required'             => array('blocking_task_id', 'blocked_task_id'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $blockingId = $this->intParam($arguments, 'blocking_task_id');
        $blockedId  = $this->intParam($arguments, 'blocked_task_id');

        if ($blockingId <= 0 || $blockedId <= 0) {
            return $this->errors->validationFailed(
                'Both blocking_task_id and blocked_task_id are required.',
                array(
                    'blocking_task_id' => array('Provide the blocking task ID.'),
                    'blocked_task_id'  => array('Provide the blocked task ID.'),
                )
            );
        }

        $blocking = $this->task($blockingId);

        if (null === $blocking) {
            return $this->errors->notFound('Blocking task not found.');
        }

        $blocked = $this->task($blockedId);

        if (null === $blocked) {
            return $this->errors->notFound('Blocked task not found.');
        }

        $dependsOn = $this->idList($blocked->meta[ self::META_DEPENDS_ON ] ?? array());
        $blocks    = $this->idList($blocking->meta[ self::META_BLOCKS ] ?? array());

        $wasEdge = in_array($blockingId, $dependsOn, true);

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'update',
                $blockedId,
                array(
                    'blocking_task_id'   => $blockingId,
                    'blocked_task_id'    => $blockedId,
                    'blocked_depends_on' => $this->without($dependsOn, $blockingId),
                    'blocking_blocks'    => $this->without($blocks, $blockedId),
                    'was_removed'        => $wasEdge,
                ),
                $wasEdge
                    ? sprintf('Dry run: "%s" would stop blocking "%s".', $blocking->title, $blocked->title)
                    : 'Dry run: no such dependency exists; nothing would change.'
            );
        }

        $userId = $this->userId($context);

        try {
            // Write the blockers list only when the edge was present on that
            // side: the reference unconditionally rewrote it, which is harmless
            // but turns a no-op retry into a write.
            if ($wasEdge) {
                $this->writeIds($blocked, self::META_DEPENDS_ON, $this->without($dependsOn, $blockingId), $userId);
            }

            if (in_array($blockedId, $blocks, true)) {
                $this->writeIds($blocking, self::META_BLOCKS, $this->without($blocks, $blockedId), $userId);
            }
        } catch (AccessDeniedException $e) {
            return $this->errors->forbidden($e->getMessage());
        } catch (\Throwable $e) {
            return $this->errors->create('update_failed', $e->getMessage());
        }

        if (! $wasEdge) {
            return $this->success(
                'No such dependency existed. Nothing was changed.',
                array(
                    'blocking_task_id' => $blockingId,
                    'blocked_task_id'  => $blockedId,
                    'was_removed'      => false,
                )
            );
        }

        return $this->success(
            sprintf('Dependency removed: "%1$s" no longer blocks "%2$s".', $blocking->title, $blocked->title),
            array(
                'blocking_task_id' => $blockingId,
                'blocked_task_id'  => $blockedId,
                'was_removed'      => true,
            )
        );
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function without(array $ids, int $remove): array
    {
        return array_values(array_filter($ids, static fn (int $id): bool => $id !== $remove));
    }
}
