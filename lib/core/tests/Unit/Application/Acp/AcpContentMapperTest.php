<?php

/**
 * Content block mapping tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Application\Acp\AcpContentMapper;
use Nvoos\Core\Application\Acp\AcpProtocolException;
use PHPUnit\Framework\TestCase;

final class AcpContentMapperTest extends TestCase
{
    public function test_text_blocks_are_joined(): void
    {
        $mapped = ( new AcpContentMapper() )->fromPromptBlocks(array(
            array('type' => 'text', 'text' => 'First'),
            array('type' => 'text', 'text' => 'Second'),
        ));

        $this->assertSame("First\nSecond", $mapped['text']);
        $this->assertSame('user', $mapped['messages'][0]['role']);
        $this->assertSame("First\nSecond", $mapped['messages'][0]['content']);
    }

    public function test_resource_and_resource_link_blocks_are_mapped(): void
    {
        $mapped = ( new AcpContentMapper() )->fromPromptBlocks(array(
            array('type' => 'text', 'text' => 'Check this'),
            array(
                'type'     => 'resource',
                'resource' => array('uri' => 'file:///readme.md', 'text' => 'README body'),
            ),
            array(
                'type' => 'resource_link',
                'uri'  => 'https://example.com/doc',
                'name' => 'Docs',
            ),
        ));

        $this->assertStringContainsString('Check this', $mapped['text']);
        $this->assertStringContainsString('Attached Context: file:///readme.md', $mapped['text']);
        $this->assertStringContainsString('README body', $mapped['text']);
        $this->assertStringContainsString('[Resource: Docs https://example.com/doc]', $mapped['text']);
    }

    public function test_binary_resource_is_omitted_not_inlined(): void
    {
        $mapped = ( new AcpContentMapper() )->fromPromptBlocks(array(
            array(
                'type'     => 'resource',
                'resource' => array('uri' => 'file:///image.png', 'blob' => 'QUJD'),
            ),
        ));

        $this->assertStringContainsString('[binary resource omitted]', $mapped['text']);
        $this->assertStringNotContainsString('QUJD', $mapped['text']);
    }

    public function test_empty_prompt_is_rejected(): void
    {
        $this->expectException(AcpProtocolException::class);
        ( new AcpContentMapper() )->fromPromptBlocks(array());
    }

    public function test_unsupported_blocks_are_rejected_with_invalid_params(): void
    {
        foreach (array('image', 'audio', 'video') as $type) {
            try {
                ( new AcpContentMapper() )->fromPromptBlocks(array(array('type' => $type)));
                $this->fail('Expected AcpProtocolException for ' . $type);
            } catch (AcpProtocolException $e) {
                $this->assertSame(-32602, $e->jsonRpcCode);
            }
        }
    }

    public function test_text_extraction_from_array_content(): void
    {
        $mapper = new AcpContentMapper();

        $this->assertSame(
            "A\nB",
            $mapper->textFromMessageContent(array(
                array('type' => 'text', 'text' => 'A'),
                'B',
            ))
        );
        $this->assertSame('', $mapper->textFromMessageContent(null));
    }

    public function test_replay_builds_user_and_agent_updates_with_stable_ids(): void
    {
        $mapper  = new AcpContentMapper();
        $updates = $mapper->replayUpdates(array(
            array('role' => 'user', 'content' => 'Hi'),
            array('role' => 'assistant', 'content' => 'Hello', 'id' => 'msg_x'),
            array('role' => 'tool', 'content' => 'skip me'),
            array('role' => 'assistant', 'content' => ''),
        ));

        $this->assertCount(2, $updates);
        $this->assertSame('user_message_chunk', $updates[0]['sessionUpdate']);
        $this->assertStringStartsWith('msg_user_', $updates[0]['messageId']);
        $this->assertSame('agent_message_chunk', $updates[1]['sessionUpdate']);
        $this->assertSame('msg_x', $updates[1]['messageId']);
    }
}
