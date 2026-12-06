<?php

/**
 * Summarise Frappe Suite Meet rooms, or read one room's recordings and transcriptions.
 *
 * `Meet Room` is the room header; its four participant tables (`members`,
 * `co_hosts`, `waiting_room`, `banned_users`) are child tables without DocPerms,
 * so they cannot be counted with a bare list query. The room is read once
 * through `get_document` and the child rows are counted in PHP — the addresses
 * themselves are never returned.
 *
 * Recordings and transcription jobs are standalone doctypes with their own
 * read permission, so they are projected with explicit field lists. Their
 * upload ids, grants, keys, manifests and segment blobs are never selected.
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

final class FrappeSuiteMeetRoomDigestTool extends FrappeTool
{
    private const MAX_ROOMS     = 50;
    private const DEFAULT_ROOMS = 20;
    private const MAX_ITEMS     = 50;
    private const DEFAULT_ITEMS = 10;
    private const MAX_QUERY     = 120;

    /**
     * The Meet Room projection for the list view.
     *
     * @var list<string>
     */
    private const ROOM_FIELDS = array(
        'name',
        'title',
        'meeting_type',
        'owner',
        'allow_guest',
        'host_only_chat',
        'e2ee_enabled',
        'calendar_event',
        'creation',
        'modified',
    );

    /**
     * The Meet Recording projection (never the grant, key or upload state).
     *
     * @var list<string>
     */
    private const RECORDING_FIELDS = array(
        'name',
        'status',
        'started_at',
        'ended_at',
        'artifact',
        'artifact_size',
        'artifact_duration',
        'end_reason',
        'failure_code',
        'video_enabled',
        'transcription_enabled',
        'initiated_by',
        'creation',
    );

    /**
     * The Meet Transcription Job projection (never the manifest or segments).
     *
     * @var list<string>
     */
    private const JOB_FIELDS = array(
        'name',
        'meet_room',
        'room_title',
        'status',
        'capture_started_at',
        'audio_seconds',
        'artifact',
        'failure_code',
        'queued_at',
        'processing_started_at',
        'ready_at',
        'retention_deadline',
        'creation',
    );

    /**
     * The four participant child tables on Meet Room.
     *
     * @var list<string>
     */
    private const PARTICIPANT_TABLES = array(
        'members',
        'co_hosts',
        'waiting_room',
        'banned_users',
    );

    public function getSlug(): string
    {
        return 'frappe_suite_meet_room_digest';
    }

    public function getName(): string
    {
        return 'Frappe Suite Meet Room Digest';
    }

    public function getDescription(): string
    {
        return 'Summarise Frappe Suite Meet rooms, or read one room. Without `room` it lists '
            . 'recent rooms by `modified`, optionally filtered by a `query` matched against the '
            . 'title. With `room` (the Meet Room name, a room code like "abcd-efgh-ijkl") it '
            . 'returns the room header, participant counts (members, co-hosts, waiting room, '
            . 'banned), and the most recent recordings and transcription jobs with their status, '
            . 'timestamps, artifact size and duration. Participant addresses, upload grants and '
            . 'transcription manifests are never returned. Bounded scans report `truncated`; '
            . 'totals come from exact counts. Read-only; runs as the configured Frappe user, so '
            . 'DocPerms stay the ceiling.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'room'       => array(
                    'type'        => 'string',
                    'description' => 'The Meet Room name, e.g. "abcd-efgh-ijkl".',
                    'maxLength'   => 140,
                ),
                'query'      => array(
                    'type'        => 'string',
                    'description' => 'When listing, match this text in the room title.',
                    'maxLength'   => self::MAX_QUERY,
                ),
                'limit'      => array(
                    'type'        => 'integer',
                    'description' => 'Maximum rooms to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_ROOMS,
                    'default'     => self::DEFAULT_ROOMS,
                ),
                'item_limit' => array(
                    'type'        => 'integer',
                    'description' => 'Maximum recordings and jobs to return per room. Default 10.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_ITEMS,
                    'default'     => self::DEFAULT_ITEMS,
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

        $room  = $this->documentName($arguments['room'] ?? null);
        $query = isset($arguments['query']) && is_scalar($arguments['query'])
            ? trim((string) $arguments['query'])
            : '';

        if (strlen($query) > self::MAX_QUERY) {
            return $this->errors->validationFailed(
                'The room query is too long.',
                array( 'query' => array( 'Use at most 120 characters.' ) )
            );
        }

        if ('' !== $room) {
            return $this->detail($room, $arguments);
        }

        return $this->listing($query, $arguments);
    }

    /**
     * List rooms, optionally filtered by a title match.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function listing(string $query, array $arguments): mixed
    {
        $limit = $this->limitArg($arguments, self::DEFAULT_ROOMS, self::MAX_ROOMS);
        $scan  = min($limit + 1, self::MAX_ROOMS + 1);

        $filters = array();

        if ('' !== $query) {
            $filters['title'] = array( 'like', '%' . $this->escapeLike($query) . '%' );
        }

        try {
            $result = $this->client->listDocuments(
                'Meet Room',
                self::ROOM_FIELDS,
                $filters,
                'modified desc',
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
            'doctype'   => 'Meet Room',
            'site'      => $this->site(),
            'query'     => '' === $query ? null : $query,
            'rooms'     => $items,
            'count'     => count($items),
            'truncated' => $truncated,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'Listed %d Meet room%s%s%s.',
            count($items),
            1 === count($items) ? '' : 's',
            '' === $query ? '' : ' for "' . $query . '"',
            $truncated ? ' (truncated)' : ''
        );

        return $this->success($sentence, $payload);
    }

    /**
     * One room with participant counts, recordings and transcription jobs.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function detail(string $room, array $arguments): mixed
    {
        $limit = $this->intArg($arguments, 'item_limit', self::DEFAULT_ITEMS, 1, self::MAX_ITEMS);
        $scan  = min($limit + 1, self::MAX_ITEMS + 1);

        try {
            $document = $this->client->getDocument('Meet Room', $room);

            if (array() === $document) {
                return $this->errors->create(
                    'frappe_not_found',
                    sprintf('Meet room %s was not found.', $room),
                    array( 'room' => $room )
                );
            }

            $participants = array();

            foreach (self::PARTICIPANT_TABLES as $table) {
                $participants[ $table ] = is_array($document[ $table ] ?? null)
                    ? count($document[ $table ])
                    : 0;
            }

            $recordings = $this->client->listDocuments(
                'Meet Recording',
                self::RECORDING_FIELDS,
                array( 'meet_room' => $room ),
                'creation desc',
                $scan
            );

            $recordingTotal = $this->client->countDocuments(
                'Meet Recording',
                array( 'meet_room' => $room )
            );

            $jobs = $this->client->listDocuments(
                'Meet Transcription Job',
                self::JOB_FIELDS,
                array( 'meet_room' => $room ),
                'creation desc',
                $scan
            );

            $jobTotal = $this->client->countDocuments(
                'Meet Transcription Job',
                array( 'meet_room' => $room )
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $recordingRows = is_array($recordings['documents'] ?? null) ? $recordings['documents'] : array();
        $jobRows       = is_array($jobs['documents'] ?? null) ? $jobs['documents'] : array();

        $payload = array(
            'doctype'        => 'Meet Room',
            'site'           => $this->site(),
            'room'           => $this->roomHeader($document),
            'participants'   => $participants,
            'recordings'     => array(
                'total'     => $recordingTotal,
                'truncated' => count($recordingRows) >= $scan || ! empty($recordings['has_next_page']),
                'items'     => $this->items($recordingRows, $limit),
            ),
            'transcriptions' => array(
                'total'     => $jobTotal,
                'truncated' => count($jobRows) >= $scan || ! empty($jobs['has_next_page']),
                'items'     => $this->items($jobRows, $limit),
            ),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $title = is_scalar($document['title'] ?? null) ? trim((string) $document['title']) : '';

        $sentence = sprintf(
            'Meet room %s%s has %d member%s, %d co-host%s, %d recording%s and %d transcription%s; '
            . 'returning %d recording%s and %d job%s.',
            $room,
            '' === $title ? '' : ' "' . $title . '"',
            $participants['members'],
            1 === $participants['members'] ? '' : 's',
            $participants['co_hosts'],
            1 === $participants['co_hosts'] ? '' : 's',
            $recordingTotal,
            1 === $recordingTotal ? '' : 's',
            $jobTotal,
            1 === $jobTotal ? '' : 's',
            count($payload['recordings']['items']),
            1 === count($payload['recordings']['items']) ? '' : 's',
            count($payload['transcriptions']['items']),
            1 === count($payload['transcriptions']['items']) ? '' : 's'
        );

        return $this->success($sentence, $payload);
    }

    /**
     * The allowlisted room header.
     *
     * @param array<string, mixed> $document The Meet Room document.
     * @return array<string, mixed>
     */
    private function roomHeader(array $document): array
    {
        $header = array();

        foreach (self::ROOM_FIELDS as $field) {
            if ('allow_guest' === $field || 'host_only_chat' === $field || 'e2ee_enabled' === $field) {
                $header[ $field ] = $this->isFlagSet($document[ $field ] ?? false);
                continue;
            }

            $header[ $field ] = is_scalar($document[ $field ] ?? null)
                ? (string) $document[ $field ]
                : null;
        }

        return $header;
    }

    /**
     * Redact and bound a list of rows.
     *
     * @param array<mixed> $rows Rows from a list call.
     * @return list<array<mixed, mixed>>
     */
    private function items(array $rows, int $limit): array
    {
        $items = array();

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (is_array($row)) {
                $items[] = $this->redact($row);
            }
        }

        return $items;
    }

    /**
     * Whether a Check field is set, whichever shape the transport returns.
     */
    private function isFlagSet(mixed $value): bool
    {
        return $this->boolArg(array( 'flag' => $value ), 'flag');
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
