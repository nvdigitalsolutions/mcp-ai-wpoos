<?php

/**
 * Shared ground for the two task-dependency writers.
 *
 * The edges live in `_task_depends_on` / `_task_blocks` on the task content
 * item — the same keys `get_task_dependencies` already reads — and are kept in
 * step from one place, so an add and a remove cannot disagree about which side
 * of an edge carries which id.
 *
 * ## Cycle detection
 *
 * Adding `blocked → depends on blocking` closes a loop exactly when `blocked`
 * is already reachable from `blocking` through existing `depends_on` edges, so
 * the check is a reachability walk from `blocking`. This is the standard
 * formulation for testing one candidate edge in a DAG; the walk keeps a visited
 * set, which bounds it by the number of tasks.
 *
 * The reference caps the walk at 50 dequeued nodes. A cap that large is safe on
 * small graphs but silently answers "no cycle" on a big one, which writes the
 * cycle it was meant to prevent. The visited set already guarantees
 * termination, so the port does not cap.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\ProjectManagement;

use Nvoos\Core\Domain\Contract\ContentStoreInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Entity\ContentItem;
use Nvoos\Core\Domain\Entity\UpdateContentCommand;
use Nvoos\Core\Tool\AbstractTool;

abstract class TaskDependencyTool extends AbstractTool
{
    protected const TASK_TYPE = 'mcp_ai_task';

    protected const META_DEPENDS_ON = '_task_depends_on';

    protected const META_BLOCKS = '_task_blocks';

    public function __construct(
        ErrorFactoryInterface $errors,
        protected readonly ContentStoreInterface $content,
    ) {
        parent::__construct($errors);
    }

    public function getRequiredCapability(): string
    {
        return 'edit_posts';
    }

    /**
     * The task with this id, or null when it is missing or another type.
     */
    protected function task(int $taskId): ?ContentItem
    {
        if ($taskId <= 0) {
            return null;
        }

        $item = $this->content->find($taskId);

        return null !== $item && self::TASK_TYPE === $item->type ? $item : null;
    }

    /**
     * A stored id list, normalised (strings cast, duplicates and zeros dropped).
     *
     * @return list<int>
     */
    protected function idList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return array();
        }

        $ids = array();

        foreach ($raw as $value) {
            $id = (int) $value;

            if ($id > 0) {
                $ids[ $id ] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Whether `blocking` already depends, directly or transitively, on `blocked`.
     */
    protected function wouldCreateCycle(int $blockingId, int $blockedId): bool
    {
        $visited = array();
        $queue   = array($blockingId);

        while (array() !== $queue) {
            $current = array_shift($queue);

            if (isset($visited[ $current ])) {
                continue;
            }

            $visited[ $current ] = true;

            if ($current === $blockedId) {
                return true;
            }

            $task = $this->task($current);

            if (null === $task) {
                continue;
            }

            foreach ($this->idList($task->meta[ self::META_DEPENDS_ON ] ?? array()) as $upstream) {
                if (! isset($visited[ $upstream ])) {
                    $queue[] = $upstream;
                }
            }
        }

        return false;
    }

    /**
     * Replace one side of the edge list on a task.
     *
     * @param list<int> $ids
     *
     * @throws \Nvoos\Core\Domain\Error\AccessDeniedException
     * @throws \Nvoos\Core\Domain\Error\NotFoundException
     */
    protected function writeIds(ContentItem $task, string $metaKey, array $ids, int $userId): ContentItem
    {
        return $this->content->update(
            $task->id,
            new UpdateContentCommand(
                userId: $userId,
                meta: array($metaKey => array_values($ids)),
            )
        );
    }

    /**
     * @param ToolContext $context Execution context.
     */
    protected function userId(array $context): int
    {
        return isset($context['user_id']) ? (int) $context['user_id'] : 0;
    }
}
