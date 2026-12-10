<?php

/**
 * Campaign lifecycle transitions.
 *
 * The legal graph is deliberately small:
 *
 *     draft → scheduled → running → completed
 *       │        │           │
 *       │        ├→ cancelled├→ cancelled
 *       │        └→ paused ──┘
 *       └→ cancelled
 *     paused → running | cancelled
 *
 * Every other transition is refused, so a caller cannot move a completed
 * campaign back to running or resume a cancelled one.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use InvalidArgumentException;

final class CampaignStateMachine
{
    public const DRAFT     = 'draft';
    public const SCHEDULED = 'scheduled';
    public const RUNNING   = 'running';
    public const PAUSED    = 'paused';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';

    public const STATES = array(
        self::DRAFT,
        self::SCHEDULED,
        self::RUNNING,
        self::PAUSED,
        self::COMPLETED,
        self::CANCELLED,
    );

    public const TRANSITIONS = array(
        self::DRAFT     => array( self::SCHEDULED, self::CANCELLED ),
        self::SCHEDULED => array( self::RUNNING, self::PAUSED, self::CANCELLED ),
        self::RUNNING   => array( self::COMPLETED, self::PAUSED, self::CANCELLED ),
        self::PAUSED    => array( self::RUNNING, self::CANCELLED ),
        self::COMPLETED => array(),
        self::CANCELLED => array(),
    );

    public static function normalise(string $state): string
    {
        $state = strtolower( trim( $state ) );

        return in_array( $state, self::STATES, true ) ? $state : self::DRAFT;
    }

    public function canTransition(string $from, string $to): bool
    {
        $from = self::normalise( $from );
        $to   = self::normalise( $to );

        return in_array( $to, self::TRANSITIONS[ $from ] ?? array(), true );
    }

    /**
     * @throws InvalidArgumentException When the transition is illegal.
     */
    public function assertTransition(string $from, string $to): void
    {
        if (! $this->canTransition( $from, $to )) {
            throw new InvalidArgumentException(
                sprintf( 'A campaign cannot move from %s to %s.', self::normalise( $from ), self::normalise( $to ) )
            );
        }
    }

    /**
     * @return list<string>
     */
    public function nextStates(string $from): array
    {
        $from = self::normalise( $from );

        return self::TRANSITIONS[ $from ] ?? array();
    }

    public function isTerminal(string $state): bool
    {
        return in_array( self::normalise( $state ), array( self::COMPLETED, self::CANCELLED ), true );
    }
}
