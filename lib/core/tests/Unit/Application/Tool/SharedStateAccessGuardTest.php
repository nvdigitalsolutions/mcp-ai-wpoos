<?php

/**
 * SharedStateAccessGuard tests.
 *
 * The acceptance bar: a tainted turn denies a shared-state write, a declared
 * trusted bridge is allowed, and the static read+write shape is refused with or
 * without taint.
 *
 * @package Nvoos\Core\Tests
 * @since   3.6.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Tool;

use Nvoos\Core\Application\Chat\TurnTrustTracker;
use Nvoos\Core\Application\Tool\SharedStateAccessGuard;
use Nvoos\Core\Domain\Contract\ToolResolverInterface;
use Nvoos\Core\Domain\ValueObject\ContentTrust;
use PHPUnit\Framework\TestCase;

final class SharedStateAccessGuardTest extends TestCase
{
    public function test_a_clean_turn_may_write_shared_state(): void
    {
        $guard = new SharedStateAccessGuard(
            self::resolver(array('paper_write' => array(SharedStateAccessGuard::FLAG_SHARED_WRITE)))
        );

        $this->assertNull(
            $guard->evaluate('paper_write', array(), array(SharedStateAccessGuard::CONTEXT_KEY => new TurnTrustTracker()))
        );
    }

    public function test_a_tainted_turn_may_not_write_shared_state(): void
    {
        $guard   = new SharedStateAccessGuard(
            self::resolver(array('paper_write' => array(SharedStateAccessGuard::FLAG_SHARED_WRITE)))
        );
        $tracker = self::tainted();

        $reason = $guard->evaluate('paper_write', array(), array(SharedStateAccessGuard::CONTEXT_KEY => $tracker));

        $this->assertNotNull($reason);
        $this->assertStringContainsString('untrusted content', $reason);
        $this->assertStringContainsString('trusted-bridge', $reason);
    }

    public function test_a_trusted_bridge_may_write_on_a_tainted_turn(): void
    {
        $guard = new SharedStateAccessGuard(
            self::resolver(
                array(
                    'bridge_write' => array(
                        SharedStateAccessGuard::FLAG_SHARED_WRITE,
                        SharedStateAccessGuard::FLAG_TRUSTED_BRIDGE,
                    ),
                )
            )
        );

        $this->assertNull(
            $guard->evaluate('bridge_write', array(), array(SharedStateAccessGuard::CONTEXT_KEY => self::tainted()))
        );
    }

    public function test_reads_remain_available_on_a_tainted_turn(): void
    {
        $guard = new SharedStateAccessGuard(
            self::resolver(array('paper_read' => array(SharedStateAccessGuard::FLAG_SHARED_READ)))
        );

        $this->assertNull(
            $guard->evaluate('paper_read', array(), array(SharedStateAccessGuard::CONTEXT_KEY => self::tainted()))
        );
    }

    public function test_a_read_write_tool_without_a_bridge_is_always_refused(): void
    {
        $guard = new SharedStateAccessGuard(
            self::resolver(
                array(
                    'paper_crud' => array(
                        SharedStateAccessGuard::FLAG_SHARED_READ,
                        SharedStateAccessGuard::FLAG_SHARED_WRITE,
                    ),
                )
            )
        );

        $reason = $guard->evaluate('paper_crud', array(), array());

        $this->assertNotNull($reason);
        $this->assertStringContainsString('declares both', $reason);
    }

    public function test_a_read_write_bridge_is_allowed(): void
    {
        $guard = new SharedStateAccessGuard(
            self::resolver(
                array(
                    'paper_sync' => array(
                        SharedStateAccessGuard::FLAG_SHARED_READ,
                        SharedStateAccessGuard::FLAG_SHARED_WRITE,
                        SharedStateAccessGuard::FLAG_TRUSTED_BRIDGE,
                    ),
                )
            )
        );

        $this->assertNull($guard->evaluate('paper_sync', array(), array()));
    }

    public function test_no_tracker_is_a_no_op(): void
    {
        $guard = new SharedStateAccessGuard(
            self::resolver(array('paper_write' => array(SharedStateAccessGuard::FLAG_SHARED_WRITE)))
        );

        $this->assertNull($guard->evaluate('paper_write', array(), array()));
    }

    public function test_an_undeclared_tool_is_allowed_by_default_on_a_tainted_turn(): void
    {
        $guard = new SharedStateAccessGuard(self::resolver(array('legacy' => null)));

        $this->assertNull(
            $guard->evaluate('legacy', array(), array(SharedStateAccessGuard::CONTEXT_KEY => self::tainted()))
        );
    }

    public function test_an_undeclared_tool_can_be_blocked_explicitly(): void
    {
        $guard = new SharedStateAccessGuard(self::resolver(array('legacy' => null)), true);

        $reason = $guard->evaluate('legacy', array(), array(SharedStateAccessGuard::CONTEXT_KEY => self::tainted()));

        $this->assertNotNull($reason);
        $this->assertStringContainsString('declares no capability flags', $reason);
    }

    public function test_an_unknown_slug_is_left_to_the_registry(): void
    {
        $guard = new SharedStateAccessGuard(self::resolver(array()));

        $this->assertNull(
            $guard->evaluate('does_not_exist', array(), array(SharedStateAccessGuard::CONTEXT_KEY => self::tainted()))
        );
    }

    public function test_the_tracker_raises_to_blocked_and_never_lowers(): void
    {
        $tracker = new TurnTrustTracker();

        $this->assertFalse($tracker->isTainted());

        $tracker->observe(ContentTrust::tool('a'), array('action' => 'allow', 'reason' => 'clean'));
        $this->assertSame(TurnTrustTracker::LEVEL_UNTRUSTED, $tracker->level());

        $tracker->observe(ContentTrust::tool('b'), array('action' => 'block', 'reason' => 'injection_blocked'));
        $this->assertSame(TurnTrustTracker::LEVEL_BLOCKED, $tracker->level());

        $tracker->observe(ContentTrust::user('chat'));
        $this->assertSame(TurnTrustTracker::LEVEL_BLOCKED, $tracker->level());

        $summary = $tracker->summary();
        $this->assertSame(2, $summary['sources'][ContentTrust::SOURCE_TOOL]);
        $this->assertSame(2, $summary['verdicts']);
        $this->assertSame(array('a', 'b'), $summary['origins']);
    }

    private static function tainted(): TurnTrustTracker
    {
        $tracker = new TurnTrustTracker();
        $tracker->observe(ContentTrust::tool('poisoned_read'));

        return $tracker;
    }

    /**
     * @param array<string, list<string>|null> $flagsBySlug Flag map.
     */
    private static function resolver(array $flagsBySlug): ToolResolverInterface
    {
        $tools = array();

        foreach ($flagsBySlug as $slug => $flags) {
            $tools[ $slug ] = null === $flags
                ? new SharedStateUndeclaredTool($slug)
                : new SharedStateFlaggedTool($slug, $flags);
        }

        return new SharedStateResolver($tools);
    }
}
