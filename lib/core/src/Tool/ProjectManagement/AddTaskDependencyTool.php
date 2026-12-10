<?php

/**
 * Add a dependency edge between two tasks.
 *
 * Port of `WP_MCP_AI_Tool_Add_Task_Dependency` (Proposal 164 §164.190). After a
 * successful call `blocked_task_id` is blocked by `blocking_task_id`: the
 * blocked task's `_task_depends_on` gains the blocker, and the blocker's
 * `_task_blocks` gains the blocked task, so both sides of the edge exist for
 * `get_task_dependencies` to read.
 *
 * Self-edges and cycles are refused; repeating an existing edge is a success
 * carrying `already_existed: true` rather than an error, as in the reference.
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

final class AddTaskDependencyTool extends TaskDependencyTool
{
    public function getSlug(): string
    {
        return 'add_task_dependency';
    }

    public function getName(): string
    {
        return 'Add Task Dependency';
    }

    public function getDescription(): string
    {
        return 'Creates a dependency between two tasks so that the blocking task must be completed before the blocked task can start. Self-links and circular chains are refused; repeating an existing link reports already_existed.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'blocking_task_id' => array(
                    'type'        => 'integer',
                    'description' => 'ID of the task that must be completed first (the blocker).',
                ),
                'blocked_task_id'  => array(
                    'type'        => 'integer',
                    'description' => 'ID of the task that cannot start until the blocking task is done.',
                ),
                'dry_run'          => array(
                    'type'        => 'boolean',
                    'description' => 'Describe the edge that would be written without writing it.',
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

        if ($blockingId === $blockedId) {
            return $this->errors->create(
                'self_dependency',
                'A task cannot depend on itself.',
                array('status' => 422)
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

        if ($this->wouldCreateCycle($blockingId, $blockedId)) {
            return $this->errors->create(
                'dependency_cycle',
                'Cannot add this dependency because it would create a circular dependency chain.',
                array('status' => 409)
            );
        }

        $dependsOn = $this->idList($blocked->meta[ self::META_DEPENDS_ON ] ?? array());
        $blocks    = $this->idList($blocking->meta[ self::META_BLOCKS ] ?? array());

        if (in_array($blockingId, $dependsOn, true)) {
            return $this->success(
                'Dependency already exists.',
                array(
                    'blocking_task_id' => $blockingId,
                    'blocked_task_id'  => $blockedId,
                    'already_existed'  => true,
                )
            );
        }

        if ($this->isDryRun($arguments)) {
            return $this->dryRunPlan(
                'update',
                $blockedId,
                array(
                    'blocking_task_id'   => $blockingId,
                    'blocked_task_id'    => $blockedId,
                    'blocked_depends_on' => array_merge($dependsOn, array($blockingId)),
                    'blocking_blocks'    => array_merge($blocks, array($blockedId)),
                ),
                sprintf(
                    'Dry run: "%s" would be added as a blocker of "%s".',
                    $blocking->title,
                    $blocked->title
                )
            );
        }

        $userId = $this->userId($context);

        try {
            $this->writeIds($blocked, self::META_DEPENDS_ON, array_merge($dependsOn, array($blockingId)), $userId);
            $this->writeIds($blocking, self::META_BLOCKS, array_merge($blocks, array($blockedId)), $userId);
        } catch (AccessDeniedException $e) {
            return $this->errors->forbidden($e->getMessage());
        } catch (\Throwable $e) {
            return $this->errors->create('update_failed', $e->getMessage());
        }

        return $this->success(
            sprintf('Dependency added: "%1$s" must be completed before "%2$s".', $blocking->title, $blocked->title),
            array(
                'blocking_task_id' => $blockingId,
                'blocked_task_id'  => $blockedId,
                'already_existed'  => false,
            )
        );
    }
}
