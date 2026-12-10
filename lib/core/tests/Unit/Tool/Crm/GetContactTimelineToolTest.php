<?php

/**
 * The `get_contact_timeline` tool surface.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool\Crm;

use DateTimeImmutable;
use Nvoos\Core\Application\Crm\ContactTimeline;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\TimelineSourceInterface;
use Nvoos\Core\Domain\Crm\TimelineEntry;
use Nvoos\Core\Tool\Crm\GetContactTimelineTool;
use PHPUnit\Framework\TestCase;

final class GetContactTimelineToolTest extends TestCase
{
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

    public function test_it_keeps_the_timeline_surface(): void
    {
        $tool = $this->tool(new ToolFakeTimelineSource(array()));

        $this->assertSame('get_contact_timeline', $tool->getSlug());
        $this->assertSame('read', $tool->getRequiredCapability());

        $schema = $tool->getParametersSchema();

        $this->assertSame(array('contact_id'), $schema['required']);
        $this->assertSame(50, $schema['properties']['limit']['default']);
        $this->assertSame(100, $schema['properties']['limit']['maximum']);
        $this->assertSame('all', $schema['properties']['direction']['default']);
        $this->assertContains('whatsapp', $schema['properties']['types']['items']['enum']);
    }

    public function test_a_contact_id_is_required(): void
    {
        $result = $this->tool(new ToolFakeTimelineSource(array()))->execute(array(), array('user_id' => 7));

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('contact_id', $result['error']['data']);
    }

    public function test_a_date_that_does_not_exist_is_refused(): void
    {
        $result = $this->tool(new ToolFakeTimelineSource(array()))->execute(
            array('contact_id' => 1, 'date_from' => '2026-02-31'),
            array('user_id' => 7)
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('date_from', $result['error']['data']);
    }

    public function test_it_returns_the_merged_page(): void
    {
        $source = new ToolFakeTimelineSource(
            array(
                TimelineEntry::fromArray(
                    array(
                        'id'          => 'm1',
                        'contact_id'  => 1,
                        'occurred_at' => '2026-12-10T11:00:00Z',
                        'type'        => 'email',
                        'direction'   => 'inbound',
                        'channel'     => 'email',
                        'summary'     => 'Hello',
                        'source'      => 'message',
                        'source_id'   => 'm1',
                    )
                ),
            )
        );

        $result = $this->tool($source)->execute(array('contact_id' => 1), array('user_id' => 7));

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['contact_id']);
        $this->assertCount(1, $result['data']['entries']);
        $this->assertSame('m1', $result['data']['entries'][0]['source_id']);
        $this->assertSame('email', $result['data']['entries'][0]['type']);
        $this->assertSame(array('message' => 1), $result['data']['source_counts']);
    }

    public function test_types_can_arrive_as_a_comma_separated_string(): void
    {
        $source = new ToolFakeTimelineSource(array());
        $result = $this->tool($source)->execute(
            array('contact_id' => 1, 'types' => 'email,call'),
            array('user_id' => 7)
        );

        $this->assertTrue($result['success']);
        $this->assertSame(array('email', 'call'), $source->calls[0]['types']);
    }

    private function tool(ToolFakeTimelineSource $source): GetContactTimelineTool
    {
        return new GetContactTimelineTool(
            $this->errors,
            new ContactTimeline(array($source))
        );
    }
}

/**
 * A minimal timeline source for the tool contract tests.
 */
final class ToolFakeTimelineSource implements TimelineSourceInterface
{
    /** @var list<array<string, mixed>> */
    public array $calls = array();

    /**
     * @param list<TimelineEntry> $entries
     */
    public function __construct(private readonly array $entries)
    {
    }

    public function query(int $contactId, array $arguments = array()): array
    {
        $this->calls[] = $arguments;

        $entries = array_values(
            array_filter(
                $this->entries,
                static function (TimelineEntry $entry) use ($arguments): bool {
                    $before = $arguments['before'] ?? null;

                    return ! ( is_string($before) && $entry->occurredAt >= new DateTimeImmutable($before) );
                }
            )
        );

        $limit = max(1, (int) ( $arguments['limit'] ?? 50 ));

        return array(
            'entries'  => array_slice($entries, 0, $limit),
            'has_more' => count($entries) > $limit,
        );
    }
}
