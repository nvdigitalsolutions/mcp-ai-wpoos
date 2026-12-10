<?php

/**
 * The two task-dependency writers.
 *
 * What is pinned: both sides of an edge are written, a repeat is a success
 * carrying already_existed, self-edges and cycles are refused by name, the
 * cycle walk sees chains deeper than one hop, removal is idempotent, and a dry
 * run leaves the store untouched.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Entity\ContentItem;
use Nvoos\Core\Tests\Support\InMemoryContentStore;
use Nvoos\Core\Tool\ProjectManagement\AddTaskDependencyTool;
use Nvoos\Core\Tool\ProjectManagement\RemoveTaskDependencyTool;
use PHPUnit\Framework\TestCase;

final class ProjectManagementDependencyToolsTest extends TestCase
{
    private const CONTEXT = array('user_id' => 1);

    private ErrorFactoryInterface $errors;

    protected function setUp(): void
    {
        $this->errors = $this->createMock(ErrorFactoryInterface::class);

        $this->errors->method('create')->willReturnCallback(
            static fn (string $code, string $message, array $data = array()): array => array(
                'success' => false,
                'error'   => array('code' => $code, 'message' => $message, 'data' => $data),
            )
        );

        $this->errors->method('validationFailed')->willReturnCallback(
            static fn (string $message, array $fields = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'validation_failed', 'message' => $message, 'data' => $fields),
            )
        );

        $this->errors->method('notFound')->willReturnCallback(
            static fn (string $message = 'Not found.', array $data = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'not_found', 'message' => $message, 'data' => $data),
            )
        );

        $this->errors->method('forbidden')->willReturnCallback(
            static fn (string $message = 'Forbidden.', array $data = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'forbidden', 'message' => $message, 'data' => $data),
            )
        );
    }

    public function test_add_writes_both_sides_of_the_edge(): void
    {
        $store = new InMemoryContentStore(array($this->task(1, 'Design'), $this->task(2, 'Build')));
        $tool  = new AddTaskDependencyTool($this->errors, $store);

        $result = $tool->execute(
            array('blocking_task_id' => 1, 'blocked_task_id' => 2),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['already_existed']);
        $this->assertSame(array(1), $store->find(2)->meta['_task_depends_on']);
        $this->assertSame(array(2), $store->find(1)->meta['_task_blocks']);
    }

    public function test_repeating_an_edge_reports_already_existed(): void
    {
        $blocked = $this->task(2, 'Build', array('_task_depends_on' => array(1)));
        $store   = new InMemoryContentStore(array($this->task(1, 'Design'), $blocked));
        $tool    = new AddTaskDependencyTool($this->errors, $store);

        $result = $tool->execute(
            array('blocking_task_id' => 1, 'blocked_task_id' => 2),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['already_existed']);
        $this->assertSame(array(1), $store->find(2)->meta['_task_depends_on']);
    }

    public function test_a_self_edge_is_refused(): void
    {
        $store = new InMemoryContentStore(array($this->task(1, 'Design')));
        $tool  = new AddTaskDependencyTool($this->errors, $store);

        $result = $tool->execute(
            array('blocking_task_id' => 1, 'blocked_task_id' => 1),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('self_dependency', $result['error']['code']);
        $this->assertSame(422, $result['error']['data']['status']);
    }

    public function test_missing_ids_are_a_validation_error(): void
    {
        $tool = new AddTaskDependencyTool($this->errors, new InMemoryContentStore());

        $result = $tool->execute(array('blocking_task_id' => 1), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('blocked_task_id', $result['error']['data']);
    }

    public function test_a_missing_task_is_not_found(): void
    {
        $store = new InMemoryContentStore(array($this->task(1, 'Design')));
        $tool  = new AddTaskDependencyTool($this->errors, $store);

        $result = $tool->execute(
            array('blocking_task_id' => 1, 'blocked_task_id' => 99),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('not_found', $result['error']['code']);
        $this->assertSame('Blocked task not found.', $result['error']['message']);
    }

    public function test_a_direct_cycle_is_refused(): void
    {
        // 1 already depends on 2; making 2 depend on 1 closes the loop.
        $store = new InMemoryContentStore(array(
            $this->task(1, 'Design', array('_task_depends_on' => array(2))),
            $this->task(2, 'Build'),
        ));
        $tool = new AddTaskDependencyTool($this->errors, $store);

        $result = $tool->execute(
            array('blocking_task_id' => 1, 'blocked_task_id' => 2),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('dependency_cycle', $result['error']['code']);
        $this->assertSame(409, $result['error']['data']['status']);
        $this->assertSame(array(), $store->find(2)->meta['_task_blocks'] ?? array());
    }

    public function test_a_transitive_cycle_is_refused(): void
    {
        // 1 -> 2 -> 3. Making 3 depend on 1 closes a three-hop loop.
        $store = new InMemoryContentStore(array(
            $this->task(1, 'One', array('_task_depends_on' => array(2))),
            $this->task(2, 'Two', array('_task_depends_on' => array(3))),
            $this->task(3, 'Three'),
        ));
        $tool = new AddTaskDependencyTool($this->errors, $store);

        $result = $tool->execute(
            array('blocking_task_id' => 1, 'blocked_task_id' => 3),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('dependency_cycle', $result['error']['code']);
    }

    public function test_unrelated_tasks_are_not_a_cycle(): void
    {
        $store = new InMemoryContentStore(array(
            $this->task(1, 'One', array('_task_depends_on' => array(2))),
            $this->task(2, 'Two'),
            $this->task(3, 'Three'),
        ));
        $tool = new AddTaskDependencyTool($this->errors, $store);

        $result = $tool->execute(
            array('blocking_task_id' => 3, 'blocked_task_id' => 1),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(array(2, 3), $store->find(1)->meta['_task_depends_on']);
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $store = new InMemoryContentStore(array($this->task(1, 'Design'), $this->task(2, 'Build')));
        $tool  = new AddTaskDependencyTool($this->errors, $store);

        $result = $tool->execute(
            array('blocking_task_id' => 1, 'blocked_task_id' => 2, 'dry_run' => true),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dry_run']);
        $this->assertFalse($result['data']['writes']);
        $this->assertSame(array(), $store->find(2)->meta['_task_depends_on'] ?? array());
    }

    public function test_remove_clears_both_sides(): void
    {
        $store = new InMemoryContentStore(array(
            $this->task(1, 'Design', array('_task_blocks' => array(2))),
            $this->task(2, 'Build', array('_task_depends_on' => array(1))),
        ));
        $tool = new RemoveTaskDependencyTool($this->errors, $store);

        $result = $tool->execute(
            array('blocking_task_id' => 1, 'blocked_task_id' => 2),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['was_removed']);
        $this->assertSame(array(), $store->find(2)->meta['_task_depends_on']);
        $this->assertSame(array(), $store->find(1)->meta['_task_blocks']);
    }

    public function test_removing_an_absent_edge_is_a_no_op_success(): void
    {
        $store = new InMemoryContentStore(array($this->task(1, 'Design'), $this->task(2, 'Build')));
        $tool  = new RemoveTaskDependencyTool($this->errors, $store);

        $result = $tool->execute(
            array('blocking_task_id' => 1, 'blocked_task_id' => 2),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['was_removed']);
    }

    public function test_both_tools_require_edit_posts(): void
    {
        $store = new InMemoryContentStore();

        $this->assertSame('edit_posts', (new AddTaskDependencyTool($this->errors, $store))->getRequiredCapability());
        $this->assertSame('edit_posts', (new RemoveTaskDependencyTool($this->errors, $store))->getRequiredCapability());
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function task(int $id, string $title, array $meta = array()): ContentItem
    {
        return new ContentItem(
            id: $id,
            title: $title,
            content: '',
            status: 'publish',
            type: 'mcp_ai_task',
            authorId: 1,
            createdAt: new \DateTimeImmutable('-1 day'),
            updatedAt: new \DateTimeImmutable('-1 day'),
            meta: $meta,
        );
    }
}
