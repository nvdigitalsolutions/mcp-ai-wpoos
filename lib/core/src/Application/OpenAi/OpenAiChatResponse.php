<?php

/**
 * Normalise a provider response into an OpenAI `chat.completion`.
 *
 * Raw mode returns the provider's answer, not an NV oOS envelope. The one thing
 * this class owns is the contract the caller asked for: the requested model id,
 * a stable response id, OpenAI finish reasons, and a usage block that is either
 * real or explicitly marked unavailable.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\OpenAi;

final class OpenAiChatResponse
{
    public const OBJECT = 'chat.completion';

    /**
     * @param array<string, mixed> $providerResponse Provider-native (or client-normalised) response.
     *
     * @return array<string, mixed>
     */
    public static function fromProviderResponse(array $providerResponse, OpenAiChatRequest $request): array
    {
        $usage     = self::normalizeUsage($providerResponse['usage'] ?? null);
        $available = self::usageAvailable($providerResponse['usage'] ?? null);

        $response = array(
            'id'                 => self::responseId($providerResponse['id'] ?? null),
            'object'             => self::OBJECT,
            'created'            => self::createdAt($providerResponse['created'] ?? null),
            'model'              => $request->model,
            'choices'            => self::normalizeChoices($providerResponse['choices'] ?? null),
            'usage'              => $usage,
            'system_fingerprint' => self::fingerprint($providerResponse['system_fingerprint'] ?? null),
        );

        if (! $available) {
            $response['nvoos'] = array( 'usage_unavailable' => true );
        }

        return $response;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function normalizeChoices(mixed $raw): array
    {
        $choices = array();

        if (is_array($raw)) {
            $position = 0;

            foreach (array_values($raw) as $choice) {
                if (! is_array($choice)) {
                    continue;
                }

                $hasToolCalls = false;
                $message      = self::normalizeMessage($choice['message'] ?? array(), $hasToolCalls);

                /** @var array<string, mixed> $normalized */
                $normalized = $choice;

                $normalized['index'] = isset($choice['index']) && is_int($choice['index'])
                    ? $choice['index']
                    : $position;
                $normalized['message']       = $message;
                $normalized['finish_reason'] = self::normalizeFinishReason(
                    $choice['finish_reason'] ?? null,
                    $hasToolCalls
                );
                // The OpenAI response schema marks `logprobs` required (nullable).
                // Prompting it as null keeps generated clients strict-schema-clean.
                $normalized['logprobs'] = $choice['logprobs'] ?? null;

                $choices[] = $normalized;
                $position++;
            }
        }

        if (array() === $choices) {
            $choices[] = array(
                'index'         => 0,
                'message'       => array(
                    'role'    => 'assistant',
                    'content' => null,
                ),
                'finish_reason' => 'stop',
                'logprobs'      => null,
            );
        }

        return $choices;
    }

    /**
     * @param mixed $raw Message payload.
     *
     * @return array<string, mixed>
     */
    private static function normalizeMessage(mixed $raw, bool &$hasToolCalls): array
    {
        $message = is_array($raw) ? $raw : array();

        /** @var array<string, mixed> $message */
        $role = $message['role'] ?? null;

        $message['role'] = is_string($role) && in_array($role, array( 'assistant', 'system', 'tool' ), true)
            ? $role
            : 'assistant';

        $content = $message['content'] ?? null;

        if (null !== $content && ! is_string($content)) {
            $content = is_scalar($content) ? (string) $content : null;
        }

        $message['content'] = $content;

        $toolCalls = $message['tool_calls'] ?? null;

        if (is_array($toolCalls)) {
            $normalizedCalls = self::normalizeToolCalls($toolCalls);

            if (array() !== $normalizedCalls) {
                $message['tool_calls'] = $normalizedCalls;
                $hasToolCalls          = true;
            } else {
                unset($message['tool_calls']);
            }
        } else {
            unset($message['tool_calls']);
        }

        return $message;
    }

    /**
     * @param array<mixed> $raw Provider tool calls.
     *
     * @return list<array<string, mixed>>
     */
    private static function normalizeToolCalls(array $raw): array
    {
        $calls = array();

        foreach (array_values($raw) as $call) {
            if (! is_array($call)) {
                continue;
            }

            $function = $call['function'] ?? null;

            if (! is_array($function)) {
                continue;
            }

            $name = $function['name'] ?? null;

            if (! is_string($name) || '' === $name) {
                continue;
            }

            $arguments = $function['arguments'] ?? null;

            if (is_array($arguments)) {
                $arguments = json_encode($arguments, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            }

            $id = $call['id'] ?? null;

            $calls[] = array(
                'id'       => is_string($id) && '' !== $id ? $id : self::toolCallId(),
                'type'     => 'function',
                'function' => array(
                    'name'      => $name,
                    'arguments' => is_string($arguments) ? $arguments : '{}',
                ),
            );
        }

        return $calls;
    }

    private static function normalizeFinishReason(mixed $raw, bool $hasToolCalls): string
    {
        $reason = is_string($raw) ? strtolower($raw) : '';

        $mapped = 'stop';

        if (in_array($reason, array( 'tool_calls', 'tool_use' ), true)) {
            $mapped = 'tool_calls';
        } elseif (in_array($reason, array( 'length', 'max_tokens' ), true)) {
            $mapped = 'length';
        } elseif (in_array($reason, array( 'content_filter', 'safety', 'recitation' ), true)) {
            $mapped = 'content_filter';
        }

        if ($hasToolCalls && 'stop' === $mapped) {
            return 'tool_calls';
        }

        return $mapped;
    }

    /**
     * @return array<string, mixed>
     */
    private static function normalizeUsage(mixed $raw): array
    {
        /** @var array<string, mixed> $usage */
        $usage = is_array($raw) ? $raw : array();

        $prompt     = self::integerValue($usage['prompt_tokens'] ?? null);
        $completion = self::integerValue($usage['completion_tokens'] ?? null);
        $hasTotal   = isset($usage['total_tokens']) && is_numeric($usage['total_tokens']);

        $usage['prompt_tokens']     = $prompt;
        $usage['completion_tokens'] = $completion;
        $usage['total_tokens']      = $hasTotal ? (int) $usage['total_tokens'] : $prompt + $completion;

        return $usage;
    }

    private static function usageAvailable(mixed $raw): bool
    {
        if (! is_array($raw)) {
            return false;
        }

        foreach (array( 'prompt_tokens', 'completion_tokens', 'total_tokens' ) as $key) {
            if (isset($raw[ $key ]) && is_numeric($raw[ $key ])) {
                return true;
            }
        }

        return false;
    }

    private static function integerValue(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function responseId(mixed $raw): string
    {
        return is_string($raw) && '' !== $raw ? $raw : 'chatcmpl-' . bin2hex(random_bytes(12));
    }

    private static function toolCallId(): string
    {
        return 'call_' . bin2hex(random_bytes(12));
    }

    private static function createdAt(mixed $raw): int
    {
        return is_numeric($raw) ? (int) $raw : time();
    }

    private static function fingerprint(mixed $raw): ?string
    {
        return is_string($raw) && '' !== $raw ? $raw : null;
    }
}
