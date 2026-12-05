<?php

/**
 * A parsed OpenAI Chat Completions request.
 *
 * The facade accepts the OpenAI body, validates it once, and hands the
 * provider-facing half to `OpenAiRawDispatcher`. Model ids select the mode:
 *
 *  - `nvoos/<provider>/<model>` — raw mode (Flow keeps its own tools);
 *  - `nvoos/assistant/<id>`     — assistant mode (NV oOS owns the tool loop);
 *  - `<provider>/<model>`       — raw mode on the `openai`/`custom_openai`
 *                                 path, after LiteLLM strips its prefix.
 *
 * Content is normalised to plain text. Text parts are flattened, and any
 * non-text part is refused in this release: the facade is a text-chat gateway
 * before it is a multimodal one.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\OpenAi;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;

final readonly class OpenAiChatRequest
{
    public const MODE_RAW = 'raw';
    public const MODE_ASSISTANT = 'assistant';

    private const MAX_MESSAGES = 200;
    private const MAX_TOOLS = 128;
    private const MAX_CONTENT_BYTES = 400000;
    private const MAX_MODEL_LENGTH = 256;

    /**
     * @var list<string>
     */
    private const ROLES = array( 'system', 'user', 'assistant', 'tool' );

    /**
     * @param list<array<string, mixed>>        $messages        Normalised conversation.
     * @param list<array<string, mixed>>        $tools           Function schemas, forwarded unchanged.
     * @param array<string, mixed>|string|null  $toolChoice      Swift enum or a function selection.
     * @param array<string, mixed>              $providerOptions Provider options (temperature, max_tokens, …).
     * @param array<string, mixed>              $metadata        Request metadata, including `nvoos`.
     */
    private function __construct(
        public string $model,
        public string $mode,
        public string $provider,
        public string $providerModel,
        public ?int $assistantId,
        public array $messages,
        public array $tools,
        public array|string|null $toolChoice,
        public bool $stream,
        public bool $includeUsage,
        public array $providerOptions,
        public array $metadata,
    ) {
    }

    /**
     * Parse a decoded JSON body.
     *
     * @param mixed $body Decoded request body.
     *
     * @return self|mixed The request, or the host's error object.
     */
    public static function fromArray(mixed $body, ErrorFactoryInterface $errors): mixed
    {
        if (! is_array($body)) {
            return $errors->validationFailed('The request body must be a JSON object.');
        }

        try {
            return self::parse($body);
        } catch (OpenAiRequestException $error) {
            $fieldErrors = '' !== $error->field
                ? array( $error->field => array( $error->getMessage() ) )
                : array();

            return $errors->validationFailed($error->getMessage(), $fieldErrors);
        }
    }

    /**
     * @param array<mixed> $body Decoded request body.
     */
    private static function parse(array $body): self
    {
        $model = isset($body['model']) && is_string($body['model']) ? trim($body['model']) : '';

        if ('' === $model) {
            throw new OpenAiRequestException('The model field is required.', 'model');
        }

        $selector = self::parseModel($model);

        if (null === $selector) {
            throw new OpenAiRequestException(
                'The model id must be nvoos/<provider>/<model>, nvoos/assistant/<id>, or <provider>/<model>.',
                'model'
            );
        }

        $messages = self::normalizeMessages($body['messages'] ?? null);
        $tools    = self::normalizeTools($body['tools'] ?? null);

        $toolChoice = self::normalizeToolChoice($body['tool_choice'] ?? null, $tools);

        $stream       = self::boolValue($body['stream'] ?? false);
        $includeUsage = false;

        if (array_key_exists('stream_options', $body) && null !== $body['stream_options']) {
            if (! is_array($body['stream_options'])) {
                throw new OpenAiRequestException('stream_options must be an object.', 'stream_options');
            }

            $includeUsage = self::boolValue($body['stream_options']['include_usage'] ?? false);
        }

        if (isset($body['n']) && is_numeric($body['n']) && 1 !== (int) $body['n']) {
            throw new OpenAiRequestException('Only n=1 is supported.', 'n');
        }

        $providerOptions = self::normalizeProviderOptions($body);

        $metadata = array();

        if (array_key_exists('metadata', $body) && null !== $body['metadata']) {
            if (! is_array($body['metadata'])) {
                throw new OpenAiRequestException('metadata must be an object.', 'metadata');
            }

            $metadata = $body['metadata'];

            if (isset($metadata['nvoos'])) {
                if (! is_array($metadata['nvoos'])) {
                    throw new OpenAiRequestException('metadata.nvoos must be an object.', 'metadata');
                }

                self::assertOptionalString($metadata['nvoos'], 'session_id', 128, 'metadata');
                self::assertOptionalString($metadata['nvoos'], 'profile', 64, 'metadata');
            }
        }

        return new self(
            $model,
            $selector['mode'],
            $selector['provider'],
            $selector['providerModel'],
            $selector['assistantId'],
            $messages,
            $tools,
            $toolChoice,
            $stream,
            $stream && $includeUsage,
            $providerOptions,
            $metadata,
        );
    }

    /**
     * Split a model id into its mode and provider-facing parts.
     *
     * @return array{mode: string, provider: string, providerModel: string, assistantId: ?int}|null
     */
    private static function parseModel(string $model): ?array
    {
        if (strlen($model) > self::MAX_MODEL_LENGTH) {
            return null;
        }

        $selector = $model;

        if (0 === strpos($selector, 'nvoos/')) {
            $selector = substr($selector, 6);
        }

        // `assistant/<id>` is the assistant selector, bare or behind `nvoos/`.
        if (0 === strpos($selector, 'assistant/')) {
            return self::assistantSelection(substr($selector, 10));
        }

        if (1 === preg_match('/^[1-9][0-9]{0,18}$/', $selector)) {
            return self::assistantSelection($selector);
        }

        $parts = explode('/', $selector, 2);

        if (2 !== count($parts)) {
            return null;
        }

        [$provider, $providerModel] = $parts;

        if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $provider)) {
            return null;
        }

        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,190}$/', $providerModel)) {
            return null;
        }

        return array(
            'mode'          => self::MODE_RAW,
            'provider'      => $provider,
            'providerModel' => $providerModel,
            'assistantId'   => null,
        );
    }

    /**
     * @return array{mode: string, provider: string, providerModel: string, assistantId: ?int}|null
     */
    private static function assistantSelection(string $id): ?array
    {
        if (1 !== preg_match('/^[1-9][0-9]{0,18}$/', $id)) {
            return null;
        }

        return array(
            'mode'          => self::MODE_ASSISTANT,
            'provider'      => '',
            'providerModel' => '',
            'assistantId'   => (int) $id,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function normalizeMessages(mixed $raw): array
    {
        if (! is_array($raw) || array() === $raw) {
            throw new OpenAiRequestException('messages must be a non-empty array.', 'messages');
        }

        $raw = array_values($raw);

        if (count($raw) > self::MAX_MESSAGES) {
            throw new OpenAiRequestException(
                sprintf('A request may contain at most %d messages.', self::MAX_MESSAGES),
                'messages'
            );
        }

        $messages = array();
        $bytes    = 0;

        foreach ($raw as $message) {
            if (! is_array($message)) {
                throw new OpenAiRequestException('Each message must be an object.', 'messages');
            }

            $role = $message['role'] ?? null;

            if (! is_string($role) || ! in_array($role, self::ROLES, true)) {
                throw new OpenAiRequestException(
                    'Each message role must be system, user, assistant, or tool.',
                    'messages'
                );
            }

            $content = $message['content'] ?? null;

            if (is_array($content)) {
                $content = self::flattenContentParts($content);
            }

            if (null !== $content && ! is_string($content)) {
                throw new OpenAiRequestException('Message content must be a string or text parts.', 'messages');
            }

            if (null === $content && 'assistant' !== $role) {
                throw new OpenAiRequestException('Message content is required.', 'messages');
            }

            $bytes += strlen((string) $content);

            if ($bytes > self::MAX_CONTENT_BYTES) {
                throw new OpenAiRequestException('The conversation is too large.', 'messages');
            }

            $normalized = array(
                'role'    => $role,
                'content' => $content,
            );

            if ('tool' === $role) {
                $toolCallId = $message['tool_call_id'] ?? null;

                if (! is_string($toolCallId) || '' === trim($toolCallId)) {
                    throw new OpenAiRequestException('A tool message requires tool_call_id.', 'messages');
                }

                $normalized['tool_call_id'] = $toolCallId;
            }

            if (isset($message['name']) && is_string($message['name']) && '' !== $message['name']) {
                $normalized['name'] = $message['name'];
            }

            if (isset($message['tool_calls'])) {
                if ('assistant' !== $role || ! is_array($message['tool_calls'])) {
                    throw new OpenAiRequestException(
                        'tool_calls is only valid on an assistant message.',
                        'messages'
                    );
                }

                $toolCalls = self::normalizeToolCalls($message['tool_calls']);

                if (array() === $toolCalls) {
                    throw new OpenAiRequestException('tool_calls must not be empty.', 'messages');
                }

                $normalized['tool_calls'] = $toolCalls;
            }

            if (null === $content && ! isset($normalized['tool_calls'])) {
                throw new OpenAiRequestException(
                    'An assistant message needs content or tool_calls.',
                    'messages'
                );
            }

            $messages[] = $normalized;
        }

        return $messages;
    }

    /**
     * Flatten text parts into one string.
     *
     * Anthropic and Gemini clients speak string content, and this release only
     * accepts text parts, so flattening keeps every provider on one shape.
     *
     * @param array<mixed> $parts Content parts.
     */
    private static function flattenContentParts(array $parts): string
    {
        $texts = array();

        foreach (array_values($parts) as $part) {
            if (! is_array($part)) {
                throw new OpenAiRequestException('Each content part must be an object.', 'messages');
            }

            $type = $part['type'] ?? null;
            $text = $part['text'] ?? null;

            if ('text' !== $type || ! is_string($text)) {
                throw new OpenAiRequestException(
                    'Only text content parts are supported in this release.',
                    'messages'
                );
            }

            $texts[] = $text;
        }

        return implode("\n", $texts);
    }

    /**
     * @param array<mixed> $raw Tool-call history.
     *
     * @return list<array<string, mixed>>
     */
    private static function normalizeToolCalls(array $raw): array
    {
        $calls = array();

        foreach (array_values($raw) as $call) {
            if (! is_array($call)) {
                throw new OpenAiRequestException('Each tool call must be an object.', 'messages');
            }

            $id       = $call['id'] ?? null;
            $type     = $call['type'] ?? 'function';
            $function = $call['function'] ?? null;

            if (! is_string($id) || '' === trim($id) || 'function' !== $type || ! is_array($function)) {
                throw new OpenAiRequestException('Each tool call needs id, type=function, and function.', 'messages');
            }

            $name      = $function['name'] ?? null;
            $arguments = $function['arguments'] ?? null;

            if (! is_string($name) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,63}$/', $name)) {
                throw new OpenAiRequestException('A tool call has an invalid function name.', 'messages');
            }

            if (is_array($arguments)) {
                $arguments = json_encode($arguments, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            }

            if (! is_string($arguments)) {
                throw new OpenAiRequestException('A tool call needs JSON-string arguments.', 'messages');
            }

            $calls[] = array(
                'id'       => $id,
                'type'     => 'function',
                'function' => array(
                    'name'      => $name,
                    'arguments' => $arguments,
                ),
            );
        }

        return $calls;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function normalizeTools(mixed $raw): array
    {
        if (null === $raw) {
            return array();
        }

        if (! is_array($raw)) {
            throw new OpenAiRequestException('tools must be an array.', 'tools');
        }

        $raw = array_values($raw);

        if (count($raw) > self::MAX_TOOLS) {
            throw new OpenAiRequestException(
                sprintf('A request may contain at most %d tools.', self::MAX_TOOLS),
                'tools'
            );
        }

        $tools = array();
        $names = array();

        foreach ($raw as $tool) {
            if (! is_array($tool) || 'function' !== ( $tool['type'] ?? null )) {
                throw new OpenAiRequestException('Each tool must be a function definition.', 'tools');
            }

            $function = $tool['function'] ?? null;

            if (! is_array($function)) {
                throw new OpenAiRequestException('A tool requires a function object.', 'tools');
            }

            $name = $function['name'] ?? null;

            if (! is_string($name) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,63}$/', $name)) {
                throw new OpenAiRequestException('A tool has an invalid function name.', 'tools');
            }

            if (isset($names[ $name ])) {
                throw new OpenAiRequestException(
                    sprintf('The tool name "%s" is duplicated.', $name),
                    'tools'
                );
            }

            $names[ $name ] = true;

            if (isset($function['description']) && ! is_string($function['description'])) {
                throw new OpenAiRequestException('A tool description must be a string.', 'tools');
            }

            if (isset($function['parameters']) && ! is_array($function['parameters'])) {
                throw new OpenAiRequestException('Tool parameters must be an object.', 'tools');
            }

            /** @var array<string, mixed> $function */
            $tools[] = array(
                'type'     => 'function',
                'function' => $function,
            );
        }

        return $tools;
    }

    /**
     * @param list<array<string, mixed>> $tools Normalised tools.
     *
     * @return array<string, mixed>|string|null
     */
    private static function normalizeToolChoice(mixed $raw, array $tools): array|string|null
    {
        if (null === $raw) {
            return null;
        }

        if (is_string($raw)) {
            $choice = strtolower(trim($raw));

            if (! in_array($choice, array( 'auto', 'none', 'required' ), true)) {
                throw new OpenAiRequestException(
                    'tool_choice must be auto, none, required, or a function.',
                    'tool_choice'
                );
            }

            return $choice;
        }

        if (! is_array($raw) || 'function' !== ( $raw['type'] ?? null )) {
            throw new OpenAiRequestException('tool_choice must be auto, none, required, or a function.', 'tool_choice');
        }

        $function = $raw['function'] ?? null;

        if (! is_array($function)) {
            throw new OpenAiRequestException('A function tool_choice requires a function object.', 'tool_choice');
        }

        $name = $function['name'] ?? null;

        if (! is_string($name) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,63}$/', $name)) {
            throw new OpenAiRequestException('A tool_choice has an invalid function name.', 'tool_choice');
        }

        if (array() === $tools) {
            throw new OpenAiRequestException('tool_choice names a function but no tools were provided.', 'tool_choice');
        }

        $found = false;

        foreach ($tools as $tool) {
            if (
                isset($tool['function'])
                && is_array($tool['function'])
                && ( $tool['function']['name'] ?? null ) === $name
            ) {
                $found = true;
                break;
            }
        }

        if (! $found) {
            throw new OpenAiRequestException(
                sprintf('tool_choice names the unknown function "%s".', $name),
                'tool_choice'
            );
        }

        return array(
            'type'     => 'function',
            'function' => array( 'name' => $name ),
        );
    }

    /**
     * @param array<mixed> $body Decoded request body.
     *
     * @return array<string, mixed>
     */
    private static function normalizeProviderOptions(array $body): array
    {
        $options = array();

        $temperature = self::optionalNumber($body, 'temperature', 0.0, 2.0);
        if (null !== $temperature) {
            $options['temperature'] = $temperature;
        }

        $topP = self::optionalNumber($body, 'top_p', 0.0, 1.0);
        if (null !== $topP) {
            $options['top_p'] = $topP;
        }

        $maxTokens      = self::optionalPositiveInt($body, 'max_tokens');
        $maxCompletion  = self::optionalPositiveInt($body, 'max_completion_tokens');
        $resolvedTokens = self::lowerLimit($maxTokens, $maxCompletion);

        if (null !== $resolvedTokens) {
            $options['max_tokens'] = $resolvedTokens;
        }

        $presence = self::optionalNumber($body, 'presence_penalty', -2.0, 2.0);
        if (null !== $presence) {
            $options['presence_penalty'] = $presence;
        }

        $frequency = self::optionalNumber($body, 'frequency_penalty', -2.0, 2.0);
        if (null !== $frequency) {
            $options['frequency_penalty'] = $frequency;
        }

        if (isset($body['seed']) && is_numeric($body['seed'])) {
            $options['seed'] = (int) $body['seed'];
        }

        if (isset($body['stop'])) {
            $stop = $body['stop'];

            if (is_string($stop)) {
                $options['stop'] = $stop;
            } elseif (is_array($stop)) {
                $lines = array();

                foreach (array_values($stop) as $line) {
                    if (! is_string($line)) {
                        throw new OpenAiRequestException('stop must be a string or an array of strings.', 'stop');
                    }

                    $lines[] = $line;
                }

                if (count($lines) > 4) {
                    throw new OpenAiRequestException('stop accepts at most four sequences.', 'stop');
                }

                $options['stop'] = $lines;
            } else {
                throw new OpenAiRequestException('stop must be a string or an array of strings.', 'stop');
            }
        }

        if (isset($body['response_format'])) {
            if (! is_array($body['response_format'])) {
                throw new OpenAiRequestException('response_format must be an object.', 'response_format');
            }

            $options['response_format'] = $body['response_format'];
        }

        if (isset($body['parallel_tool_calls'])) {
            $options['parallel_tool_calls'] = self::boolValue($body['parallel_tool_calls']);
        }

        if (isset($body['user']) && is_string($body['user']) && '' !== $body['user']) {
            $options['user'] = $body['user'];
        }

        return $options;
    }

    /**
     * @param array<mixed> $body Decoded request body.
     */
    private static function optionalNumber(array $body, string $key, float $min, float $max): ?float
    {
        if (! array_key_exists($key, $body) || null === $body[ $key ]) {
            return null;
        }

        if (! is_numeric($body[ $key ])) {
            throw new OpenAiRequestException(sprintf('%s must be a number.', $key), $key);
        }

        $value = (float) $body[ $key ];

        if ($value < $min || $value > $max) {
            throw new OpenAiRequestException(
                sprintf('%s must be between %s and %s.', $key, (string) $min, (string) $max),
                $key
            );
        }

        return $value;
    }

    /**
     * @param array<mixed> $body Decoded request body.
     */
    private static function optionalPositiveInt(array $body, string $key): ?int
    {
        if (! array_key_exists($key, $body) || null === $body[ $key ]) {
            return null;
        }

        if (! is_numeric($body[ $key ]) || (int) $body[ $key ] < 1) {
            throw new OpenAiRequestException(sprintf('%s must be a positive integer.', $key), $key);
        }

        return (int) $body[ $key ];
    }

    private static function lowerLimit(?int $first, ?int $second): ?int
    {
        if (null === $first) {
            return $second;
        }

        if (null === $second) {
            return $first;
        }

        return min($first, $second);
    }

    /**
     * @param array<mixed> $source Source object.
     */
    private static function assertOptionalString(array $source, string $key, int $maxLength, string $field): void
    {
        if (! isset($source[ $key ])) {
            return;
        }

        if (! is_string($source[ $key ]) || strlen($source[ $key ]) > $maxLength) {
            throw new OpenAiRequestException(
                sprintf('%s.%s must be a string of at most %d characters.', $field, $key, $maxLength),
                $field
            );
        }
    }

    private static function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return 0 !== (int) $value;
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), array( '1', 'true', 'yes', 'on' ), true);
        }

        return false;
    }
}
