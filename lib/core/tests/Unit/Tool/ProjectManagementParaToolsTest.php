<?php

/**
 * The seven PARA tools.
 *
 * What is pinned: areas are written with their meta and filed under Areas, an
 * unknown cadence falls back to monthly, listing filters and orders, classify
 * and archive replace the bucket rather than stacking one, promotion requires a
 * Resource and records its source, and the weekly review reports the three
 * lists from content and caches them for a day.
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
use Nvoos\Core\Tests\Support\InMemoryCacheStore;
use Nvoos\Core\Tests\Support\InMemoryContentStore;
use Nvoos\Core\Tool\ProjectManagement\ParaClassifyItemTool;
use Nvoos\Core\Tool\ProjectManagement\ParaCreateAreaTool;
use Nvoos\Core\Tool\ProjectManagement\ParaListAreasTool;
use Nvoos\Core\Tool\ProjectManagement\ParaMoveToArchivesTool;
use Nvoos\Core\Tool\ProjectManagement\ParaPromoteResourceToProjectTool;
use Nvoos\Core\Tool\ProjectManagement\ParaUpdateAreaTool;
use Nvoos\Core\Tool\ProjectManagement\ParaWeeklyReviewTool;
use PHPUnit\Framework\TestCase;

final class ProjectManagementParaToolsTest extends TestCase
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

    public function test_create_files_the_area_under_areas_with_its_meta(): void
    {
        $store = new InMemoryContentStore();
        $tool  = new ParaCreateAreaTool($this->errors, $store);

        $result = $tool->execute(
            array(
                'title'          => 'Health',
                'description'    => 'Sleep, training and food.',
                'standard'       => 'Eight hours of sleep.',
                'review_cadence' => 'weekly',
                'owner_id'       => 7,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('Health', $result['data']['data']['title']);
        $this->assertSame('weekly', $result['data']['data']['review_cadence']);
        $this->assertSame(7, $result['data']['data']['owner_id']);

        $item = $store->find($result['data']['area_id']);
        $this->assertSame('mcp_ai_area', $item->type);
        $this->assertSame(array('Areas'), $item->taxonomy['mcp_ai_para']);
        $this->assertSame('Eight hours of sleep.', $item->meta['_para_standard']);
    }

    public function test_an_unknown_cadence_falls_back_to_monthly(): void
    {
        $store = new InMemoryContentStore();
        $tool  = new ParaCreateAreaTool($this->errors, $store);

        $result = $tool->execute(array('title' => 'Finance', 'review_cadence' => 'hourly'), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertSame('monthly', $result['data']['data']['review_cadence']);
    }

    public function test_create_requires_a_title(): void
    {
        $tool = new ParaCreateAreaTool($this->errors, new InMemoryContentStore());

        $result = $tool->execute(array('description' => 'No title'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('title', $result['error']['data']);
    }

    public function test_create_dry_run_writes_nothing(): void
    {
        $store = new InMemoryContentStore();
        $tool  = new ParaCreateAreaTool($this->errors, $store);

        $result = $tool->execute(array('title' => 'Health', 'dry_run' => true), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dry_run']);
        $this->assertSame(array(), $store->all());
    }

    public function test_update_stamps_the_review_and_changes_the_standard(): void
    {
        $store = new InMemoryContentStore(array($this->area(10, 'Health')));
        $tool  = new ParaUpdateAreaTool($this->errors, $store);

        $result = $tool->execute(
            array('area_id' => 10, 'standard' => 'Ten thousand steps.', 'mark_reviewed' => true),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('Ten thousand steps.', $result['data']['data']['standard']);
        $this->assertNotSame('', $result['data']['data']['last_reviewed']);
    }

    public function test_update_of_a_missing_area_is_not_found(): void
    {
        $tool = new ParaUpdateAreaTool($this->errors, new InMemoryContentStore());

        $result = $tool->execute(array('area_id' => 99, 'standard' => 'x'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('not_found', $result['error']['code']);
    }

    public function test_list_filters_by_owner_and_orders_by_title(): void
    {
        $store = new InMemoryContentStore(array(
            $this->area(1, 'Zebra', array('_para_owner' => 2)),
            $this->area(2, 'Alpha', array('_para_owner' => 2)),
            $this->area(3, 'Beta', array('_para_owner' => 3)),
        ));
        $tool = new ParaListAreasTool($this->errors, $store);

        $result = $tool->execute(array('owner_id' => 2), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertSame('Alpha', $result['data']['areas'][0]['title']);
        $this->assertSame('Zebra', $result['data']['areas'][1]['title']);
    }

    public function test_list_refuses_an_unknown_cadence(): void
    {
        $tool = new ParaListAreasTool($this->errors, new InMemoryContentStore());

        $result = $tool->execute(array('review_cadence' => 'hourly'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('review_cadence', $result['error']['data']);
    }

    public function test_classify_replaces_the_previous_bucket(): void
    {
        $store = new InMemoryContentStore(array(
            $this->task(5, 'Ship the site', array(), array('mcp_ai_para' => array('Projects'))),
        ));
        $tool = new ParaClassifyItemTool($this->errors, $store);

        $result = $tool->execute(
            array('post_id' => 5, 'bucket' => 'resources', 'reason' => 'Reference only now.'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('resources', $result['data']['bucket']);
        $this->assertSame(array('Resources'), $store->find(5)->taxonomy['mcp_ai_para']);
    }

    public function test_classify_accepts_a_term_id(): void
    {
        $store = new InMemoryContentStore(array($this->task(5, 'Notes')));
        $termId = $store->seedTerm('mcp_ai_para', 'Archives');
        $tool  = new ParaClassifyItemTool($this->errors, $store);

        $result = $tool->execute(array('post_id' => 5, 'term_id' => $termId), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertSame('archives', $result['data']['bucket']);
    }

    public function test_classify_requires_a_destination(): void
    {
        $store = new InMemoryContentStore(array($this->task(5, 'Notes')));
        $tool  = new ParaClassifyItemTool($this->errors, $store);

        $result = $tool->execute(array('post_id' => 5), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('bucket', $result['error']['data']);
    }

    public function test_archive_requires_a_reason(): void
    {
        $store = new InMemoryContentStore(array($this->task(5, 'Notes')));
        $tool  = new ParaMoveToArchivesTool($this->errors, $store);

        $result = $tool->execute(array('post_id' => 5), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('reason', $result['error']['data']);
    }

    public function test_archive_files_the_item_under_archives(): void
    {
        $store = new InMemoryContentStore(array(
            $this->task(5, 'Notes', array(), array('mcp_ai_para' => array('Areas'))),
        ));
        $tool = new ParaMoveToArchivesTool($this->errors, $store);

        $result = $tool->execute(
            array('post_id' => 5, 'reason' => 'Superseded.'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('archives', $result['data']['bucket']);
        $this->assertSame(array('Archives'), $store->find(5)->taxonomy['mcp_ai_para']);
    }

    public function test_promote_refuses_an_item_that_is_not_a_resource(): void
    {
        $store = new InMemoryContentStore(array(
            $this->task(5, 'Notes', array(), array('mcp_ai_para' => array('Areas'))),
        ));
        $tool = new ParaPromoteResourceToProjectTool($this->errors, $store);

        $result = $tool->execute(array('resource_post_id' => 5), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('not_resource', $result['error']['code']);
        $this->assertSame(422, $result['error']['data']['status']);
    }

    public function test_promote_creates_a_project_and_records_the_source(): void
    {
        $store = new InMemoryContentStore(array(
            $this->task(5, 'Design system notes', array(), array('mcp_ai_para' => array('Resources'))),
        ));
        $tool = new ParaPromoteResourceToProjectTool($this->errors, $store);

        $result = $tool->execute(
            array('resource_post_id' => 5, 'project_status' => 'active', 'end_date' => '2026-03-31'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(5, $result['data']['resource_id']);

        $project = $store->find($result['data']['project_id']);
        $this->assertSame('mcp_ai_project', $project->type);
        $this->assertSame('Project: Design system notes', $project->title);
        $this->assertSame('active', $project->meta['_project_status']);
        $this->assertSame('2026-03-31', $project->meta['_project_end_date']);
        $this->assertSame(5, $project->meta['_para_source_resource_id']);
        $this->assertSame(array('Projects'), $project->taxonomy['mcp_ai_para']);
    }

    public function test_weekly_review_reports_the_three_lists(): void
    {
        $store = new InMemoryContentStore(array(
            // Dormant: untouched for 40 days.
            $this->area(1, 'Dormant area', array(), array('mcp_ai_para' => array('Areas')), '-40 days'),
            // Reviewed yesterday: not dormant.
            $this->area(2, 'Reviewed area', array('_para_last_reviewed' => gmdate('Y-m-d H:i:s')), array('mcp_ai_para' => array('Areas')), '-40 days'),
            // A resource untouched for 100 days.
            $this->task(3, 'Old reference', array(), array('mcp_ai_para' => array('Resources')), '-100 days'),
            // A completed project still filed under Projects.
            $this->project(4, 'Finished', 'completed', array('mcp_ai_para' => array('Projects'))),
            // A completed project already archived.
            $this->project(5, 'Archived', 'cancelled', array('mcp_ai_para' => array('Archives'))),
        ));

        $tool = new ParaWeeklyReviewTool($this->errors, $store, new InMemoryCacheStore());

        $result = $tool->execute(array(), self::CONTEXT);

        $this->assertTrue($result['success']);

        $summary = $result['data']['summary'];

        $this->assertSame(array(1), array_column($summary['dormant_areas'], 'id'));
        $this->assertSame(array(3), array_column($summary['dormant_resources'], 'id'));
        $this->assertSame(array(4), array_column($summary['archive_candidates'], 'id'));
    }

    public function test_weekly_review_caches_until_forced(): void
    {
        $store = new InMemoryContentStore(array($this->area(1, 'Dormant', array(), array('mcp_ai_para' => array('Areas')), '-40 days')));
        $cache = new InMemoryCacheStore();
        $tool  = new ParaWeeklyReviewTool($this->errors, $store, $cache);

        $tool->execute(array(), self::CONTEXT);
        $this->assertSame(1, $cache->calls);

        $tool->execute(array(), self::CONTEXT);
        $this->assertSame(1, $cache->calls);

        $tool->execute(array('force_refresh' => true), self::CONTEXT);
        $this->assertSame(2, $cache->calls);
    }

    /**
     * @param array<string, mixed>              $meta
     * @param array<string, list<string>>       $taxonomy
     */
    private function area(int $id, string $title, array $meta = array(), array $taxonomy = array('mcp_ai_para' => array('Areas')), string $updated = '-1 day'): ContentItem
    {
        return new ContentItem(
            id: $id,
            title: $title,
            content: '',
            status: 'publish',
            type: 'mcp_ai_area',
            authorId: 1,
            createdAt: new \DateTimeImmutable($updated),
            updatedAt: new \DateTimeImmutable($updated),
            meta: $meta,
            taxonomy: $taxonomy,
        );
    }

    /**
     * @param array<string, mixed>        $meta
     * @param array<string, list<string>> $taxonomy
     */
    private function task(int $id, string $title, array $meta = array(), array $taxonomy = array(), string $updated = '-1 day'): ContentItem
    {
        return new ContentItem(
            id: $id,
            title: $title,
            content: '',
            status: 'publish',
            type: 'mcp_ai_task',
            authorId: 1,
            createdAt: new \DateTimeImmutable($updated),
            updatedAt: new \DateTimeImmutable($updated),
            meta: $meta,
            taxonomy: $taxonomy,
        );
    }

    /**
     * @param array<string, list<string>> $taxonomy
     */
    private function project(int $id, string $title, string $status, array $taxonomy): ContentItem
    {
        return new ContentItem(
            id: $id,
            title: $title,
            content: '',
            status: 'publish',
            type: 'mcp_ai_project',
            authorId: 1,
            createdAt: new \DateTimeImmutable('-2 days'),
            updatedAt: new \DateTimeImmutable('-2 days'),
            meta: array('_project_status' => $status),
            taxonomy: $taxonomy,
        );
    }
}
