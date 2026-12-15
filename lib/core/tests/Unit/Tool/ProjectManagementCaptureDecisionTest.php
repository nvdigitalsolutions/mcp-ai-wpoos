<?php

/**
 * The project-management decision capture.
 *
 * What is pinned: the record lands in the project wing with the reference's
 * tier, importance, TTL and tags; the capture policy and temporal provenance go
 * into the metadata map; the room and tier vocabularies are enforced; the agent
 * falls back through context and arguments; and a dry run stores nothing.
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
use Nvoos\Core\Tests\Support\InMemoryMemoryStore;
use Nvoos\Core\Tool\ProjectManagement\PmCaptureDecisionTool;
use PHPUnit\Framework\TestCase;

final class ProjectManagementCaptureDecisionTest extends TestCase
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
    }

    public function test_a_decision_lands_in_the_project_wing_with_decision_defaults(): void
    {
        $memory = new InMemoryMemoryStore();
        $tool   = new PmCaptureDecisionTool($this->errors, $memory);

        $result = $tool->execute(
            array(
                'project_id'   => '42',
                'room'         => 'decisions',
                'content'      => 'We will ship the Laravel port first.',
                'title'        => 'Sequencing',
                'tags'         => array('release'),
                'subject_refs' => array('https://example.com/adr/7'),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('mem-1', $result['data']['memory_id']);
        $this->assertSame('project/42', $result['data']['wing']);

        $record = $memory->records[0];

        $this->assertSame('project/42', $record['wing']);
        $this->assertSame('decisions', $record['room']);
        $this->assertSame('core', $record['tier']);
        $this->assertSame(0.85, $record['importance']);
        $this->assertSame(157680000, $record['ttl']);
        $this->assertSame(array('pm', 'decision', 'release'), $record['tags']);
        $this->assertSame('pm_capture_decision', $record['metadata']['source']);
        $this->assertTrue($record['metadata']['verbatim']);
        $this->assertSame('internal', $record['metadata']['sensitivity']);
        $this->assertSame('legitimate_interest', $record['metadata']['consent_basis']);
        $this->assertSame(array('https://example.com/adr/7'), $record['metadata']['subject_refs']);
    }

    public function test_an_invalid_room_is_refused_with_the_vocabulary(): void
    {
        $tool = new PmCaptureDecisionTool($this->errors, new InMemoryMemoryStore());

        $result = $tool->execute(
            array('project_id' => '42', 'room' => 'gossip', 'content' => 'x'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('room', $result['error']['data']);
        $this->assertStringContainsString('decisions', $result['error']['message']);
    }

    public function test_a_project_id_is_required(): void
    {
        $tool = new PmCaptureDecisionTool($this->errors, new InMemoryMemoryStore());

        $result = $tool->execute(array('room' => 'adr', 'content' => 'x'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('project_id', $result['error']['data']);
    }

    public function test_the_agent_falls_back_through_context_then_argument(): void
    {
        $memory = new InMemoryMemoryStore();
        $tool   = new PmCaptureDecisionTool($this->errors, $memory);

        $tool->execute(
            array('project_id' => '7', 'room' => 'status', 'content' => 'x'),
            array('user_id' => 1, 'assistant_id' => 12)
        );

        $tool->execute(
            array('project_id' => '7', 'room' => 'status', 'content' => 'x', 'agent_id' => 'agent-9'),
            self::CONTEXT
        );

        $tool->execute(
            array('project_id' => '7', 'room' => 'status', 'content' => 'x'),
            self::CONTEXT
        );

        $this->assertSame('12', $memory->records[0]['agent_id']);
        $this->assertSame('agent-9', $memory->records[1]['agent_id']);
        $this->assertSame('capture:pm_capture_decision', $memory->records[2]['agent_id']);
    }

    public function test_a_dry_run_stores_nothing(): void
    {
        $memory = new InMemoryMemoryStore();
        $tool   = new PmCaptureDecisionTool($this->errors, $memory);

        $result = $tool->execute(
            array('project_id' => '42', 'room' => 'adr', 'content' => 'x', 'dry_run' => true),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dry_run']);
        $this->assertSame(array(), $memory->records);
    }

    public function test_a_store_refusal_is_reported(): void
    {
        $memory         = new InMemoryMemoryStore();
        $memory->refuse = true;
        $tool           = new PmCaptureDecisionTool($this->errors, $memory);

        $result = $tool->execute(
            array('project_id' => '42', 'room' => 'decisions', 'content' => 'x'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('store_failed', $result['error']['code']);
    }

    public function test_the_tool_requires_edit_posts(): void
    {
        $this->assertSame(
            'edit_posts',
            (new PmCaptureDecisionTool($this->errors, new InMemoryMemoryStore()))->getRequiredCapability()
        );
    }
}
