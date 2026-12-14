<?php

/**
 * ACP ContentBlock ↔ NV oOS chat message mapping.
 *
 * MVP supports `text`, embedded `resource` (embeddedContext), and `resource_link`.
 * Images and audio are rejected with -32602 because the capability is not
 * advertised. The mapping lives here and nowhere else.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

final class AcpContentMapper
{
    /**
     * Convert an ACP prompt block list into a single user message.
     *
     * @param list<mixed> $blocks
     * @return array{text: string, messages: list<array{role: string, content: string}>}
     */
    public function fromPromptBlocks(array $blocks): array
    {
        if (array() === $blocks) {
            throw AcpProtocolException::invalidParams('Invalid params: prompt requires at least one content block');
        }

        $parts = array();

        foreach ($blocks as $block) {
            if (! is_array($block) || ! isset($block['type']) || ! is_string($block['type'])) {
                throw AcpProtocolException::invalidParams('Invalid params: malformed content block');
            }

            switch ($block['type']) {
                case 'text':
                    if (! isset($block['text']) || ! is_string($block['text'])) {
                        throw AcpProtocolException::invalidParams('Invalid params: text block requires a string text field');
                    }
                    $parts[] = $block['text'];
                    break;

                case 'resource':
                    $resource = $block['resource'] ?? null;

                    if (! is_array($resource)) {
                        throw AcpProtocolException::invalidParams('Invalid params: resource block requires a resource object');
                    }

                    $uri  = isset($resource['uri']) && is_string($resource['uri']) ? $resource['uri'] : 'unknown_resource';
                    $text = "\n--- Attached Context: " . $uri . " ---\n";

                    if (isset($resource['text']) && is_string($resource['text'])) {
                        $text .= $resource['text'];
                    } elseif (isset($resource['blob']) && is_string($resource['blob'])) {
                        $text .= '[binary resource omitted]';
                    }

                    $parts[] = $text;
                    break;

                case 'resource_link':
                    $uri  = isset($block['uri']) && is_string($block['uri']) ? $block['uri'] : '';
                    $name = isset($block['name']) && is_string($block['name']) ? $block['name'] : $uri;

                    if ('' === $uri) {
                        throw AcpProtocolException::invalidParams('Invalid params: resource_link requires a uri');
                    }

                    $parts[] = '[Resource: ' . $name . ' ' . $uri . ']';
                    break;

                case 'image':
                case 'audio':
                    throw AcpProtocolException::invalidParams('Unsupported content block type: ' . $block['type']);

                default:
                    throw AcpProtocolException::invalidParams('Unsupported content block type: ' . $block['type']);
            }
        }

        $text = trim(implode("\n", $parts));

        if ('' === $text) {
            throw AcpProtocolException::invalidParams('Invalid params: prompt content is empty');
        }

        return array(
            'text'     => $text,
            'messages' => array(
                array(
                    'role'    => 'user',
                    'content' => $text,
                ),
            ),
        );
    }

    /**
     * Extract plain text from a stored message content value.
     *
     * @param mixed $content
     */
    public function textFromMessageContent(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }

        if (is_array($content)) {
            $parts = array();

            foreach ($content as $item) {
                if (is_string($item)) {
                    $parts[] = $item;
                    continue;
                }

                if (is_array($item) && isset($item['type']) && 'text' === $item['type'] && isset($item['text']) && is_string($item['text'])) {
                    $parts[] = $item['text'];
                }
            }

            return implode("\n", $parts);
        }

        return '';
    }

    /**
     * @return array<string, mixed>
     */
    public function agentMessageUpdate(string $messageId, string $text): array
    {
        return array(
            'sessionUpdate' => 'agent_message_chunk',
            'messageId'     => $messageId,
            'content'       => array(
                'type' => 'text',
                'text' => $text,
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function userMessageUpdate(string $messageId, string $text): array
    {
        return array(
            'sessionUpdate' => 'user_message_chunk',
            'messageId'     => $messageId,
            'content'       => array(
                'type' => 'text',
                'text' => $text,
            ),
        );
    }

    /**
     * Build `session/update` payloads that replay stored history for session/load.
     *
     * @param list<array<string, mixed>> $messages
     * @return list<array<string, mixed>>
     */
    public function replayUpdates(array $messages): array
    {
        $updates = array();

        foreach ($messages as $index => $message) {
            if (! is_array($message)) {
                continue;
            }

            $role = isset($message['role']) && is_string($message['role']) ? $message['role'] : '';

            if ('user' !== $role && 'assistant' !== $role) {
                continue;
            }

            $text = $this->textFromMessageContent($message['content'] ?? '');

            if ('' === trim($text)) {
                continue;
            }

            $messageId = isset($message['id']) && is_string($message['id']) && '' !== $message['id']
                ? $message['id']
                : 'msg_' . $role . '_' . substr(hash('sha256', $role . '|' . $index . '|' . $text), 0, 16);

            $updates[] = 'user' === $role
                ? $this->userMessageUpdate($messageId, $text)
                : $this->agentMessageUpdate($messageId, $text);
        }

        return $updates;
    }
}
