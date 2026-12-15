<?php

/**
 * Tool-call mapping and redaction tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Application\Acp\AcpToolCallMapper;
use PHPUnit\Framework\TestCase;

final class AcpToolCallMapperTest extends TestCase
{
    public function test_kind_mapping_covers_representative_slugs(): void
    {
        $this->assertSame('execute', AcpToolCallMapper::kindFor('run_wp_cli'));
        $this->assertSame('delete', AcpToolCallMapper::kindFor('delete_post'));
        $this->assertSame('move', AcpToolCallMapper::kindFor('rename_term'));
        $this->assertSame('edit', AcpToolCallMapper::kindFor('update_option'));
        $this->assertSame('search', AcpToolCallMapper::kindFor('search_content'));
        $this->assertSame('fetch', AcpToolCallMapper::kindFor('fetch_url'));
        $this->assertSame('think', AcpToolCallMapper::kindFor('analyze_data'));
        $this->assertSame('read', AcpToolCallMapper::kindFor('get_posts'));
        $this->assertSame('other', AcpToolCallMapper::kindFor('mystery_tool'));
    }

    public function test_title_is_humanised(): void
    {
        $this->assertSame('Create Post', AcpToolCallMapper::titleFor('create_post'));
        $this->assertSame('Mystery', AcpToolCallMapper::titleFor('mystery'));
    }

    public function test_create_call_redacts_raw_input(): void
    {
        $mapper = new AcpToolCallMapper();
        $call   = $mapper->createCall('call_1', 'send_email', 'pending', array(
            'api_key' => 'sk-secretvalue123456',
            'to'      => 'a@example.com',
            'nested'  => array('password' => 'hunter2', 'note' => 'Bearer abcdefghijklmnop'),
        ));

        $this->assertSame('tool_call', $call['sessionUpdate']);
        $this->assertSame('call_1', $call['toolCallId']);
        $this->assertSame('pending', $call['status']);
        $this->assertSame('send_email', $call['name']);
        $this->assertSame('[redacted]', $call['rawInput']['api_key']);
        $this->assertSame('[redacted]', $call['rawInput']['nested']['password']);
        $this->assertSame('Bearer [redacted]', $call['rawInput']['nested']['note']);
        $this->assertSame('a@example.com', $call['rawInput']['to']);
    }

    public function test_status_and_result_updates(): void
    {
        $mapper = new AcpToolCallMapper();

        $status = $mapper->statusUpdate('call_1', 'in_progress');
        $this->assertSame('tool_call_update', $status['sessionUpdate']);
        $this->assertSame('in_progress', $status['status']);

        $result = $mapper->resultUpdate('call_1', 'Result with sk-abcdefghijk secret', 'completed');
        $this->assertSame('completed', $result['status']);
        $this->assertSame('content', $result['content'][0]['type']);
        $this->assertStringContainsString('sk-[redacted]', $result['content'][0]['content']['text']);
        $this->assertStringNotContainsString('abcdefghijk', $result['content'][0]['content']['text']);
    }

    public function test_result_update_truncates_large_output(): void
    {
        $mapper = new AcpToolCallMapper();
        $result = $mapper->resultUpdate('call_1', \str_repeat('a', 25000), 'completed');

        $text = $result['content'][0]['content']['text'];
        $this->assertStringContainsString('[truncated]', $text);
        $this->assertLessThan(25000, \strlen($text));
    }

    public function test_credential_shapes_are_masked_in_strings(): void
    {
        $redacted = AcpToolCallMapper::redactString(
            'key sk-1234567890abc cred_abc123.secretvalue AIzaSyA1234567890ABCDEFGHIJK'
        );

        $this->assertStringNotContainsString('sk-1234567890abc', $redacted);
        $this->assertStringNotContainsString('cred_abc123.secretvalue', $redacted);
        $this->assertStringNotContainsString('AIzaSyA1234567890ABCDEFGHIJK', $redacted);
    }
}
