<?php

/**
 * Summarise a Frappe Suite Calendar, or read one event.
 *
 * `Calendar Event` is a virtual JMAP-backed doctype. Its `get_list` accepts a
 * small, app-specific equality filter set — `account` (required), `title`,
 * `calendar`, `after`, `before` — and returns fully formatted events whose
 * participant rows carry every attendee address. The tool therefore projects
 * each event in PHP: calendars and location names are kept, participants are
 * reduced to counts by response status, and the recurrence rule JSON, links and
 * alerts are dropped.
 *
 * When the event sets `hide_attendees`, the participant counts are withheld too,
 * honouring the calendar's own privacy switch.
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

final class FrappeSuiteCalendarAgendaTool extends FrappeTool
{
    private const MAX_LIMIT     = 50;
    private const DEFAULT_LIMIT = 20;
    private const MAX_CHARS     = 20000;
    private const DEFAULT_CHARS = 4000;
    private const MAX_QUERY     = 200;
    private const MAX_CALENDAR  = 200;
    private const MAX_DATE      = 40;

    /**
     * The Calendar Event projection requested from the list.
     *
     * @var list<string>
     */
    private const EVENT_FIELDS = array(
        'name',
        'title',
        'start',
        'duration',
        'time_zone',
        'status',
        'privacy',
        'free_busy_status',
        'draft',
        'organizer',
        'show_without_time',
        'hide_attendees',
        'calendars',
        'locations',
        'participants',
        'recurrence_rule',
        'created_utc',
        'updated_utc',
    );

    /**
     * The JMAP Account projection used to resolve a default account.
     *
     * @var list<string>
     */
    private const ACCOUNT_FIELDS = array(
        'name',
        '_name',
        'is_personal',
        'is_readonly',
    );

    public function getSlug(): string
    {
        return 'frappe_suite_calendar_agenda';
    }

    public function getName(): string
    {
        return 'Frappe Suite Calendar Agenda';
    }

    public function getDescription(): string
    {
        return 'Summarise a Frappe Suite Calendar, or read one event. Without `event` it lists '
            . 'events in a JMAP account between `after` and `before` (after defaults to now, so a '
            . 'bare call is the upcoming agenda), optionally filtered by a title `query` or a '
            . '`calendar` (`account|calendar_id`). Each event carries its start, duration, time '
            . 'zone, status, privacy, organizer, calendar and location names, recurrence flag and '
            . 'participant counts by response status. With `event` (the name from the agenda) it '
            . 'adds the description capped at `max_chars`. Attendee addresses, links, alerts and '
            . 'the recurrence-rule JSON are never returned; when an event hides attendees, its '
            . 'counts are withheld too. `account` is the JMAP Account name; when omitted and '
            . 'exactly one exists it is used. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'event'    => array(
                    'type'        => 'string',
                    'description' => 'The Calendar Event name from the agenda (account|event_id).',
                    'maxLength'   => 140,
                ),
                'account'  => array(
                    'type'        => 'string',
                    'description' => 'The JMAP Account name. Optional when the user has exactly one.',
                    'maxLength'   => 140,
                ),
                'query'    => array(
                    'type'        => 'string',
                    'description' => 'Text to match in the event title.',
                    'maxLength'   => self::MAX_QUERY,
                ),
                'calendar' => array(
                    'type'        => 'string',
                    'description' => 'Restrict to one calendar, as `account|calendar_id`.',
                    'maxLength'   => self::MAX_CALENDAR,
                ),
                'after'    => array(
                    'type'        => 'string',
                    'description' => 'Start of the window, ISO 8601. Defaults to now (UTC).',
                    'maxLength'   => self::MAX_DATE,
                ),
                'before'   => array(
                    'type'        => 'string',
                    'description' => 'End of the window, ISO 8601.',
                    'maxLength'   => self::MAX_DATE,
                ),
                'limit'    => array(
                    'type'        => 'integer',
                    'description' => 'Maximum events to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => self::DEFAULT_LIMIT,
                ),
                'max_chars' => array(
                    'type'        => 'integer',
                    'description' => 'Maximum description characters in the detail view. Default 4000.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_CHARS,
                    'default'     => self::DEFAULT_CHARS,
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

        $event = $this->documentName($arguments['event'] ?? null);

        if ('' !== $event) {
            return $this->readEvent($event, $arguments);
        }

        return $this->agenda($arguments);
    }

    /**
     * List events in the window.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function agenda(array $arguments): mixed
    {
        $query = isset($arguments['query']) && is_scalar($arguments['query'])
            ? trim((string) $arguments['query'])
            : '';

        if (strlen($query) > self::MAX_QUERY) {
            return $this->errors->validationFailed(
                'The title query is too long.',
                array( 'query' => array( 'Use at most 200 characters.' ) )
            );
        }

        $calendar = isset($arguments['calendar']) && is_scalar($arguments['calendar'])
            ? trim((string) $arguments['calendar'])
            : '';

        if (strlen($calendar) > self::MAX_CALENDAR) {
            return $this->errors->validationFailed(
                'The calendar filter is too long.',
                array( 'calendar' => array( 'Use an account|calendar_id value of at most 200 characters.' ) )
            );
        }

        $after  = $this->dateArg($arguments, 'after');
        $before = $this->dateArg($arguments, 'before');

        if (false === $after || false === $before) {
            return $this->errors->validationFailed(
                'The date bound is too long.',
                array( 'after' => array( 'Use an ISO 8601 time of at most 40 characters.' ) )
            );
        }

        if ('' === $after) {
            $after = gmdate('Y-m-d\TH:i:s\Z');
        }

        $account = $this->resolveAccount($arguments['account'] ?? null);

        if (! is_string($account)) {
            return $account;
        }

        $limit = $this->limitArg($arguments, self::DEFAULT_LIMIT, self::MAX_LIMIT);
        $scan  = min($limit + 1, self::MAX_LIMIT + 1);

        $filters = array(
            'account' => $account,
            'after'   => $after,
        );

        if ('' !== $before) {
            $filters['before'] = $before;
        }

        if ('' !== $query) {
            $filters['title'] = $query;
        }

        if ('' !== $calendar) {
            $filters['calendar'] = $calendar;
        }

        try {
            $result = $this->client->listDocuments(
                'Calendar Event',
                self::EVENT_FIELDS,
                $filters,
                'start asc',
                $scan
            );

            $total = $this->client->countDocuments('Calendar Event', array( 'account' => $account ));
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows = is_array($result['documents'] ?? null) ? $result['documents'] : array();

        $items = array();

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (is_array($row)) {
                $items[] = $this->eventRow($row);
            }
        }

        $payload = array(
            'doctype'   => 'Calendar Event',
            'site'      => $this->site(),
            'account'   => $account,
            'after'     => $after,
            'before'    => '' === $before ? null : $before,
            'query'     => '' === $query ? null : $query,
            'events'    => $items,
            'count'     => count($items),
            'total'     => $total,
            'truncated' => $total > count($items)
                || count($rows) >= $scan
                || ! empty($result['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'Account %s has %d calendar event%s in the window%s; returning %d of %d.',
            $account,
            $total,
            1 === $total ? '' : 's',
            '' === $query ? '' : ' for "' . $query . '"',
            count($items),
            $total
        );

        return $this->success($sentence, $payload);
    }

    /**
     * Read one event, with a capped description.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function readEvent(string $event, array $arguments): mixed
    {
        $maxChars = $this->intArg($arguments, 'max_chars', self::DEFAULT_CHARS, 1, self::MAX_CHARS);

        try {
            $document = $this->client->getDocument('Calendar Event', $event);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        if (array() === $document) {
            return $this->errors->create(
                'frappe_not_found',
                sprintf('Calendar event %s was not found.', $event),
                array( 'event' => $event )
            );
        }

        $description = is_string($document['description'] ?? null) ? $document['description'] : '';
        $length      = function_exists('mb_strlen') ? mb_strlen($description, 'UTF-8') : strlen($description);
        $truncated   = $length > $maxChars;
        $body        = $description;

        if ($truncated) {
            $body = function_exists('mb_substr')
                ? mb_substr($description, 0, $maxChars, 'UTF-8')
                : substr($description, 0, $maxChars);
        }

        $row = $this->eventRow($document);

        $payload = array(
            'doctype'           => 'Calendar Event',
            'site'              => $this->site(),
            'account'           => is_scalar($document['account'] ?? null)
                ? (string) $document['account']
                : null,
            'event'             => $row,
            'description'       => '' === $description ? null : $body,
            'description_chars' => $length,
            'truncated_content' => $truncated,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $title    = is_scalar($row['title'] ?? null) ? (string) $row['title'] : '';
        $start    = is_scalar($row['start'] ?? null) ? (string) $row['start'] : '';
        $duration = is_scalar($row['duration'] ?? null) ? (string) $row['duration'] : '';
        $status   = is_scalar($row['status'] ?? null) ? (string) $row['status'] : '';
        $hidden   = true === ($row['participants_hidden'] ?? false);
        $count    = $hidden ? null : (int) ( $row['participant_count'] ?? 0 );

        if (null === $count) {
            $attendance = '; attendee counts are hidden by the event';
        } else {
            $attendance = '; ' . $count . ' participant' . (1 === $count ? '' : 's');
        }

        $sentence = sprintf(
            'Event %s starts %s (%s) with status %s%s.',
            '' === $title ? $event : '"' . $title . '"',
            '' === $start ? 'at an unknown time' : '"' . $start . '"',
            '' === $duration ? 'no duration' : $duration,
            '' === $status ? 'unknown' : $status,
            $attendance
        );

        return $this->success($sentence, $payload);
    }

    /**
     * Resolve an explicit account, or the user's only account.
     *
     * @return mixed The account name, or an error envelope.
     */
    private function resolveAccount(mixed $value): mixed
    {
        $account = $this->documentName($value);

        if ('' !== $account) {
            return $account;
        }

        try {
            $result = $this->client->listDocuments(
                'JMAP Account',
                self::ACCOUNT_FIELDS,
                array(),
                '',
                2
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows  = is_array($result['documents'] ?? null) ? $result['documents'] : array();
        $names = array();

        foreach ($rows as $row) {
            if (is_array($row) && is_scalar($row['name'] ?? null)) {
                $name = trim((string) $row['name']);

                if ('' !== $name) {
                    $names[] = $name;
                }
            }
        }

        if (array() === $names) {
            return $this->errors->create(
                'frappe_not_found',
                'No JMAP account is configured for the Frappe user.'
            );
        }

        if (1 === count($names)) {
            return $names[0];
        }

        return $this->errors->validationFailed(
            'More than one JMAP account is available; pass `account`.',
            array( 'account' => $names )
        );
    }

    /**
     * The allowlisted event projection.
     *
     * @param array<string, mixed> $row A formatted Calendar Event row or document.
     * @return array<string, mixed>
     */
    private function eventRow(array $row): array
    {
        $hide         = $this->isFlagSet($row['hide_attendees'] ?? false);
        $participants = is_array($row['participants'] ?? null) ? $row['participants'] : array();
        $statuses     = array();

        foreach ($participants as $participant) {
            if (! is_array($participant)) {
                continue;
            }

            $status = is_scalar($participant['participation_status'] ?? null)
                ? strtoupper(trim((string) $participant['participation_status']))
                : '';

            if ('' === $status) {
                $status = 'UNKNOWN';
            }

            $statuses[ $status ] = ( $statuses[ $status ] ?? 0 ) + 1;
        }

        ksort($statuses);

        $calendars = array();

        foreach (is_array($row['calendars'] ?? null) ? $row['calendars'] : array() as $calendar) {
            if (is_array($calendar) && is_scalar($calendar['calendar_name'] ?? null)) {
                $name = trim((string) $calendar['calendar_name']);

                if ('' !== $name) {
                    $calendars[] = $name;
                }
            }
        }

        $locations = array();

        foreach (is_array($row['locations'] ?? null) ? $row['locations'] : array() as $location) {
            if (is_array($location) && is_scalar($location['_name'] ?? null)) {
                $name = trim((string) $location['_name']);

                if ('' !== $name) {
                    $locations[] = $name;
                }
            }
        }

        return array(
            'name'                     => is_scalar($row['name'] ?? null) ? (string) $row['name'] : null,
            'uid'                      => is_scalar($row['uid'] ?? null) ? (string) $row['uid'] : null,
            'title'                    => is_scalar($row['title'] ?? null) ? (string) $row['title'] : '',
            'start'                    => is_scalar($row['start'] ?? null) ? (string) $row['start'] : '',
            'duration'                 => is_scalar($row['duration'] ?? null) ? (string) $row['duration'] : '',
            'time_zone'                => is_scalar($row['time_zone'] ?? null) ? (string) $row['time_zone'] : '',
            'status'                   => is_scalar($row['status'] ?? null) ? (string) $row['status'] : '',
            'privacy'                  => is_scalar($row['privacy'] ?? null) ? (string) $row['privacy'] : '',
            'free_busy_status'         => is_scalar($row['free_busy_status'] ?? null)
                ? (string) $row['free_busy_status']
                : '',
            'organizer'                => is_scalar($row['organizer'] ?? null) ? (string) $row['organizer'] : '',
            'show_without_time'        => $this->isFlagSet($row['show_without_time'] ?? false),
            'draft'                    => $this->isFlagSet($row['draft'] ?? false),
            'created_utc'              => is_scalar($row['created_utc'] ?? null) ? (string) $row['created_utc'] : '',
            'updated_utc'              => is_scalar($row['updated_utc'] ?? null) ? (string) $row['updated_utc'] : '',
            'calendars'                => $calendars,
            'locations'                => $locations,
            'recurring'                => $this->isRecurring($row['recurrence_rule'] ?? null),
            'participants_hidden'      => $hide,
            'participant_count'        => $hide ? null : count($participants),
            'participant_status_counts' => $hide ? null : $statuses,
        );
    }

    /**
     * Whether a recurrence-rule value holds a rule rather than an empty object.
     */
    private function isRecurring(mixed $rule): bool
    {
        if (is_array($rule)) {
            return array() !== $rule;
        }

        if (! is_string($rule) || '' === trim($rule)) {
            return false;
        }

        $decoded = json_decode($rule, true);

        return is_array($decoded) && array() !== $decoded;
    }

    /**
     * A bounded ISO date argument, '' when absent, or false when invalid.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function dateArg(array $arguments, string $key): string|false
    {
        if (! isset($arguments[ $key ]) || ! is_scalar($arguments[ $key ])) {
            return '';
        }

        $value = trim((string) $arguments[ $key ]);

        if ('' === $value) {
            return '';
        }

        return strlen($value) <= self::MAX_DATE ? $value : false;
    }

    /**
     * Whether a Check field is set, whichever shape the transport returns.
     */
    private function isFlagSet(mixed $value): bool
    {
        return $this->boolArg(array( 'flag' => $value ), 'flag');
    }
}
