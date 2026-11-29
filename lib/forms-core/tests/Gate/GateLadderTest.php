<?php

/**
 * GateLadder — order, short circuit and fail-closed behaviour.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Tests\Gate;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Gate\GateLadder;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * The ladder itself.
 */
final class GateLadderTest extends TestCase
{
    /**
     * A minimal request; the ladder tests do not inspect it.
     *
     * @return RequestSnapshot
     */
    private static function request(): RequestSnapshot
    {
        return RequestSnapshot::fromArray(['method' => 'POST']);
    }

    /**
     * An empty ladder allows — an adapter with no gates is a valid adapter.
     *
     * @return void
     */
    public function test_empty_ladder_allows(): void
    {
        $ladder = new GateLadder([]);

        self::assertTrue($ladder->evaluate(self::request(), IngressConfig::fromArray([]))->isAllowed());
    }

    /**
     * The first non-allow verdict wins, and later gates never run.
     *
     * Short-circuiting is a security property, not an optimisation: a
     * rate-limit bucket must not be charged for a cross-site request, and a
     * captcha must not be solved for one.
     *
     * @return void
     */
    public function test_first_failure_wins_and_short_circuits(): void
    {
        $calls = [];

        $ladder = new GateLadder(
            [
                'first' => static function () use (&$calls) {
                    $calls[] = 'first';

                    return Verdict::reject('bad_origin', 403);
                },
                'second' => static function () use (&$calls) {
                    $calls[] = 'second';

                    return Verdict::reject('rate_limited', 429);
                },
            ]
        );

        $verdict = $ladder->evaluate(self::request(), IngressConfig::fromArray([]));

        self::assertSame('bad_origin', $verdict->reason());
        self::assertSame(['first'], $calls);
    }

    /**
     * Allows pass through to the next gate.
     *
     * @return void
     */
    public function test_allow_continues(): void
    {
        $calls = [];

        $ladder = new GateLadder(
            [
                'a' => static function () use (&$calls) {
                    $calls[] = 'a';

                    return Verdict::allow();
                },
                'b' => static function () use (&$calls) {
                    $calls[] = 'b';

                    return Verdict::discard();
                },
                'c' => static function () use (&$calls) {
                    $calls[] = 'c';

                    return Verdict::allow();
                },
            ]
        );

        $verdict = $ladder->evaluate(self::request(), IngressConfig::fromArray([]));

        self::assertSame(Verdict::DISCARD, $verdict->kind());
        self::assertSame(['a', 'b'], $calls);
    }

    /**
     * A gate returning a non-Verdict fails closed.
     *
     * A programming error must never become an open door, so the ladder turns
     * it into a 500 rather than continuing.
     *
     * @return void
     */
    public function test_non_verdict_result_fails_closed(): void
    {
        $ladder = new GateLadder(
            [
                'broken' => static function () {
                    return true;
                },
            ]
        );

        $verdict = $ladder->evaluate(self::request(), IngressConfig::fromArray([]));

        self::assertSame(Verdict::REJECT, $verdict->kind());
        self::assertSame('gate_error', $verdict->reason());
        self::assertSame(500, $verdict->status());
    }

    /**
     * A non-callable gate is rejected at construction.
     *
     * @return void
     */
    public function test_non_callable_gate_throws(): void
    {
        $this->expectException(UnexpectedValueException::class);
        new GateLadder(['nope' => 'not-a-function-name-that-exists']);
    }

    /**
     * Names are returned in evaluation order.
     *
     * @return void
     */
    public function test_names_are_ordered(): void
    {
        $ladder = new GateLadder(
            [
                'origin' => static function () {
                    return Verdict::allow();
                },
                'rate' => static function () {
                    return Verdict::allow();
                },
            ]
        );

        self::assertSame(['origin', 'rate'], $ladder->names());
    }
}
