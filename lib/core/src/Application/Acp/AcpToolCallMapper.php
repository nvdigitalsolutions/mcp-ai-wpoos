<?php

/**
 * Maps NV oOS tool executions to ACP v1 tool_call / tool_call_update updates.
 *
 * Also owns the redaction policy for rawInput/rawOutput and result content so
 * credentials never reach the client.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

final class AcpToolCallMapper
{
    private const MAX_TEXT = 20000;

    /**
     * Derive an ACP ToolKind from the tool slug.
     */
    public static function kindFor(string $slug): string
    {
        $slug = strtolower($slug);

        $rules = array(
            'execute' => array('run_', 'execute_', 'shell', 'terminal', 'command', 'cli_'),
            'delete'  => array('delete_', 'remove_', 'purge_', 'destroy_', 'trash_'),
            'move'    => array('move_', 'rename_'),
            'edit'    => array('create_', 'update_', 'write_', 'save_', 'edit_', 'set_', 'add_', 'insert_', 'upload_'),
            'search'  => array('search_', 'find_', 'lookup_', 'list_', 'query_', 'discover_'),
            'fetch'   => array('fetch_', 'http_', 'crawl_', 'scrape_', 'web_', 'download_', 'url_'),
            'think'   => array('plan_', 'reason_', 'decide_', 'analyze_', 'classify_'),
            'read'    => array('get_', 'read_', 'inspect_', 'describe_', 'status', 'health', 'summary'),
        );

        foreach ($rules as $kind => $prefixes) {
            foreach ($prefixes as $prefix) {
                if (0 === strpos($slug, $prefix) || false !== strpos($slug, '_' . $prefix)) {
                    return $kind;
                }
            }
        }

        return 'other';
    }

    /**
     * Human-readable title from a tool slug.
     */
    public static function titleFor(string $slug): string
    {
        $words = preg_split('/[_\-\s]+/', trim($slug));
        $words = is_array($words) ? array_filter($words, static fn ($w) => '' !== $w) : array();

        if (array() === $words) {
            return $slug;
        }

        return ucwords(implode(' ', $words));
    }

    /**
     * @param array<string, mixed> $rawInput
     * @return array<string, mixed>
     */
    public function createCall(string $toolCallId, string $slug, string $status = 'pending', array $rawInput = array()): array
    {
        $call = array(
            'sessionUpdate' => 'tool_call',
            'toolCallId'    => '' !== $toolCallId ? $toolCallId : 'call_' . substr(hash('sha256', $slug . '|' . microtime(true)), 0, 12),
            'title'         => self::titleFor($slug),
            'name'          => $slug,
            'kind'          => self::kindFor($slug),
            'status'        => $status,
        );

        if (array() !== $rawInput) {
            $call['rawInput'] = self::redactValue($rawInput);
        }

        return $call;
    }

    /**
     * @return array<string, mixed>
     */
    public function statusUpdate(string $toolCallId, string $status): array
    {
        return array(
            'sessionUpdate' => 'tool_call_update',
            'toolCallId'    => $toolCallId,
            'status'        => $status,
        );
    }

    /**
     * @param mixed $rawOutput
     * @return array<string, mixed>
     */
    public function resultUpdate(string $toolCallId, string $resultText, string $status = 'completed', mixed $rawOutput = null): array
    {
        $update = array(
            'sessionUpdate' => 'tool_call_update',
            'toolCallId'    => $toolCallId,
            'status'        => $status,
        );

        $text = self::redactString($resultText);

        if ('' !== $text) {
            $update['content'] = array(
                array(
                    'type'    => 'content',
                    'content' => array(
                        'type' => 'text',
                        'text' => self::truncate($text, self::MAX_TEXT),
                    ),
                ),
            );
        }

        if (null !== $rawOutput) {
            $update['rawOutput'] = self::redactValue($rawOutput);
        }

        return $update;
    }

    /**
     * Recursively redact sensitive keys and credential-shaped strings.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function redactValue(mixed $value): mixed
    {
        if (is_array($value)) {
            $redacted = array();

            foreach ($value as $key => $item) {
                if (is_string($key) && preg_match('/token|secret|password|passwd|api[_-]?key|authorization|credential|cookie/i', $key)) {
                    $redacted[ $key ] = '[redacted]';
                    continue;
                }

                $redacted[ $key ] = self::redactValue($item);
            }

            return $redacted;
        }

        if (is_string($value)) {
            return self::redactString($value);
        }

        return $value;
    }

    /**
     * Mask credential-shaped substrings in prose.
     */
    public static function redactString(string $text): string
    {
        $patterns = array(
            '/\bsk-[A-Za-z0-9_\-]{8,}/'             => 'sk-[redacted]',
            '/\bAIza[0-9A-Za-z_\-]{20,}/'           => '[redacted]',
            '/\bcred_[A-Za-z0-9]+\.[A-Za-z0-9_\-\.]+/' => 'cred_[redacted]',
            '/(\bBearer\s+)[A-Za-z0-9._\-]{8,}/i'   => '$1[redacted]',
        );

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $text);
    }

    public static function truncate(string $text, int $max): string
    {
        if ($max <= 0 || strlen($text) <= $max) {
            return $text;
        }

        return substr($text, 0, $max) . '… [truncated]';
    }
}
