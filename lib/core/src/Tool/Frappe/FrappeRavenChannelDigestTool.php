<?php

/**
 * Summarise Raven channels or read one channel's recent messages.
 *
 * Raven Channel names are slugs built from the workspace and the channel name
 * (`workspace-channel-name`), so the digest accepts a `query` against
 * `channel_name` to resolve a human title to the name the send tool needs.
 *
 * Messages carry both the rendered HTML (`text`) and its plain-text projection
 * (`content`). The digest projects `content`, because that is what a reader
 * wants and it keeps the payload small.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

final class FrappeRavenChannelDigestTool extends FrappeTool
{
    private const MAX_LIMIT = 100;
    private const MAX_MESSAGES = 200;
    private const MAX_QUERY = 120;

    /**
     * The Raven Channel projection.
     *
     * @var list<string>
     */
    private const CHANNEL_FIELDS = array(
        'name',
        'channel_name',
        'type',
        'workspace',
        'is_direct_message',
        'is_archived',
        'last_message_timestamp',
        'creation',
        'modified',
    );

    /**
     * The Raven Message projection.
     *
     * @var list<string>
     */
    private const MESSAGE_FIELDS = array(
        'name',
        'content',
        'owner',
        'creation',
        'message_type',
        'is_bot_message',
        'is_reply',
        'linked_message',
    );

    public function getSlug(): string
    {
        return 'frappe_raven_channel_digest';
    }

    public function getName(): string
    {
        return 'Frappe Raven Channel Digest';
    }

    public function getDescription(): string
    {
        return 'Summarise Raven channels, or read one channel. Without `channel` it lists '
            . 'channels by `last_message_timestamp`, optionally filtered by a `query` matched '
            . 'against the channel name and excluding archived channels unless '
            . '`include_archived` is true. With `channel` (the Raven Channel name, a '
            . 'workspace-channel slug) it returns the channel header and its most recent '
            . 'messages as plain text. Bounded scans report `truncated`; totals come from an '
            . 'exact count. Read-only; runs as the configured Frappe user, so channel '
            . 'membership and DocPerms stay the ceiling.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'channel'          => array(
                    'type'        => 'string',
                    'description' => 'The Raven Channel name, e.g. "raven-engineering".',
                    'maxLength'   => 140,
                ),
                'query'            => array(
                    'type'        => 'string',
                    'description' => 'When listing, match this text in the channel name.',
                    'maxLength'   => self::MAX_QUERY,
                ),
                'include_archived' => array(
                    'type'        => 'boolean',
                    'description' => 'Include archived channels when listing. Default false.',
                    'default'     => false,
                ),
                'limit'            => array(
                    'type'        => 'integer',
                    'description' => 'Maximum channels to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => 20,
                ),
                'message_limit'    => array(
                    'type'        => 'integer',
                    'description' => 'Maximum messages in the detail view. Default 50.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_MESSAGES,
                    'default'     => 50,
                ),
            ),
            'required'             => array(),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $guard = $this->guard();

        if (null !== $guard) {
            return $guard;
        }

        $channel = $this->documentName($arguments['channel'] ?? null);
        $query   = isset($arguments['query']) && is_scalar($arguments['query'])
            ? trim((string) $arguments['query'])
            : '';

        if (strlen($query) > self::MAX_QUERY) {
            return $this->errors->validationFailed(
                'The channel query is too long.',
                array( 'query' => array( 'Use at most 120 characters.' ) )
            );
        }

        if ('' !== $channel) {
            return $this->detail($channel, $arguments);
        }

        return $this->listing($query, $arguments);
    }

    /**
     * List channels, optionally filtered by a name match.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function listing(string $query, array $arguments): mixed
    {
        $limit = $this->limitArg($arguments, 20, self::MAX_LIMIT);
        $scan  = min($limit + 1, self::MAX_LIMIT + 1);

        $filters = array();

        if ('' !== $query) {
            $filters['channel_name'] = array( 'like', '%' . $this->escapeLike($query) . '%' );
        }

        if (! $this->boolArg($arguments, 'include_archived', false)) {
            $filters['is_archived'] = 0;
        }

        try {
            $result = $this->client->listDocuments(
                'Raven Channel',
                self::CHANNEL_FIELDS,
                $filters,
                'last_message_timestamp desc',
                $scan
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows      = is_array($result['documents'] ?? null) ? $result['documents'] : array();
        $truncated = count($rows) >= $scan || ! empty($result['has_next_page']);

        $items = array();

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (is_array($row)) {
                $items[] = $this->redact($row);
            }
        }

        $payload = array(
            'doctype'   => 'Raven Channel',
            'site'      => $this->site(),
            'query'     => '' === $query ? null : $query,
            'channels'  => $items,
            'count'     => count($items),
            'truncated' => $truncated,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'Listed %d Raven channel%s%s%s.',
            count($items),
            1 === count($items) ? '' : 's',
            '' === $query ? '' : ' for "' . $query . '"',
            $truncated ? ' (truncated)' : ''
        );

        return $this->success($sentence, $payload);
    }

    /**
     * One channel with its recent messages.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function detail(string $channel, array $arguments): mixed
    {
        $limit = $this->intArg($arguments, 'message_limit', 50, 1, self::MAX_MESSAGES);
        $scan  = min($limit + 1, self::MAX_MESSAGES + 1);

        try {
            $document = $this->client->getDocument('Raven Channel', $channel, self::CHANNEL_FIELDS);

            $messages = $this->client->listDocuments(
                'Raven Message',
                self::MESSAGE_FIELDS,
                array( 'channel_id' => $channel ),
                'creation desc',
                $scan
            );

            $total = $this->client->countDocuments(
                'Raven Message',
                array( 'channel_id' => $channel )
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows = is_array($messages['documents'] ?? null) ? $messages['documents'] : array();

        $items = array();

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (is_array($row)) {
                $items[] = $this->redact($row);
            }
        }

        $payload = array(
            'doctype'   => 'Raven Channel',
            'site'      => $this->site(),
            'channel'   => $this->redact($document),
            'messages'  => array(
                'total'     => $total,
                'truncated' => count($rows) >= $scan || ! empty($messages['has_next_page']),
                'items'     => $items,
            ),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $name = $this->scalarString($document['channel_name'] ?? null);

        $sentence = sprintf(
            'Channel %s has %d message%s; returning the %d most recent.',
            '' === $name ? $channel : '#' . $name,
            $total,
            1 === $total ? '' : 's',
            count($items)
        );

        return $this->success($sentence, $payload);
    }

    /**
     * A scalar document field as a string.
     */
    private function scalarString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * Escape LIKE wildcards so a query matches literally.
     */
    private function escapeLike(string $term): string
    {
        return str_replace(
            array( '\\', '%', '_' ),
            array( '\\\\', '\\%', '\\_' ),
            $term
        );
    }
}
