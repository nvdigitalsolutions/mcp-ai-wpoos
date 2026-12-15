<?php

/**
 * Turn trust tracker — the highest taint level seen in one turn.
 *
 * Taint has to survive the turn, not just the message. A poisoned tool result
 * read at iteration 1 is still in the model's context at iteration 4, when the
 * model decides to call a write tool. The tracker is what lets the policy
 * pipeline answer "has this turn handled untrusted content yet?" without
 * re-inspecting the conversation.
 *
 * Levels are ordered and monotonic within a turn:
 *
 *  - `clean`     — nothing untrusted has been observed.
 *  - `untrusted` — untrusted content entered the context.
 *  - `blocked`   — the guard withheld something, so the turn is known-hostile
 *                  rather than merely exposed.
 *
 * A tracker is created per turn and passed to guards through the tool-call
 * context. It is not a singleton and holds no content, only counts and labels,
 * so it is safe to log.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Chat;

use Nvoos\Core\Domain\ValueObject\ContentTrust;

final class TurnTrustTracker
{
    public const LEVEL_CLEAN     = 'clean';
    public const LEVEL_UNTRUSTED = 'untrusted';
    public const LEVEL_BLOCKED   = 'blocked';

    /** @var list<string> */
    public const LEVELS = array( self::LEVEL_CLEAN, self::LEVEL_UNTRUSTED, self::LEVEL_BLOCKED );

    /** Cap on distinct origins retained, so a turn cannot grow unbounded. */
    private const MAX_ORIGINS = 20;

    private string $level = self::LEVEL_CLEAN;

    /** @var array<string,int> */
    private array $sources = array();

    /** @var list<string> */
    private array $origins = array();

    /** @var list<array{source:string,action:string,reason:string}> */
    private array $verdicts = array();

    /**
     * Record one observed label, and the guard's action when known.
     *
     * @param ContentTrust        $trust   Label of the content that entered the turn.
     * @param array<string,mixed> $verdict Guard report, when one was produced.
     */
    public function observe(ContentTrust $trust, array $verdict = array()): void
    {
        if (! $trust->isTainted()) {
            return;
        }

        $this->raise(self::LEVEL_UNTRUSTED);

        $this->sources[ $trust->source ] = ( $this->sources[ $trust->source ] ?? 0 ) + 1;

        if ('' !== $trust->origin && ! in_array($trust->origin, $this->origins, true)) {
            if (count($this->origins) < self::MAX_ORIGINS) {
                $this->origins[] = $trust->origin;
            }
        }

        $action = isset($verdict['action']) && is_string($verdict['action']) ? $verdict['action'] : '';

        if ('' !== $action) {
            $this->verdicts[] = array(
                'source' => $trust->source,
                'action' => $action,
                'reason' => isset($verdict['reason']) && is_string($verdict['reason']) ? $verdict['reason'] : '',
            );

            if ('block' === $action) {
                $this->raise(self::LEVEL_BLOCKED);
            }
        }
    }

    public function isTainted(): bool
    {
        return self::LEVEL_CLEAN !== $this->level;
    }

    public function level(): string
    {
        return $this->level;
    }

    /** @return array<string,int> */
    public function sources(): array
    {
        return $this->sources;
    }

    /** @return list<string> */
    public function origins(): array
    {
        return $this->origins;
    }

    /** @return list<array{source:string,action:string,reason:string}> */
    public function verdicts(): array
    {
        return $this->verdicts;
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        return array(
            'level'    => $this->level,
            'sources'  => $this->sources,
            'origins'  => $this->origins,
            'verdicts' => count($this->verdicts),
        );
    }

    private function raise(string $level): void
    {
        $current = array_search($this->level, self::LEVELS, true);
        $next    = array_search($level, self::LEVELS, true);

        if (false !== $next && ( false === $current || $next > $current )) {
            $this->level = $level;
        }
    }
}
