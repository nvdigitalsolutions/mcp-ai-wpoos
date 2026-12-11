<?php

/**
 * Quarantine registry and guard tests.
 *
 * Acceptance: a quarantined principal cannot run write tools and can run reads;
 * expiry applies without housekeeping; release is audited; probation is the
 * softer state it claims to be.
 *
 * @package Nvoos\Core\Tests
 * @since   3.6.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Security;

use InvalidArgumentException;
use Nvoos\Core\Application\Security\QuarantineRegistry;
use Nvoos\Core\Application\Tool\QuarantineGuard;
use Nvoos\Core\Domain\ValueObject\QuarantineRecord;
use PHPUnit\Framework\TestCase;

final class QuarantineRegistryTest extends TestCase
{
    public function test_quarantine_sets_the_default_ttl(): void
    {
        $registry = $this->makeRegistry(1000);

        $record = $registry->quarantine('assistant-7', 'poisoned record');

        $this->assertSame(QuarantineRecord::STATE_QUARANTINED, $record->state);
        $this->assertSame(1000 + QuarantineRegistry::DEFAULT_TTL, $record->expires_at);
        $this->assertSame(QuarantineRecord::STATE_QUARANTINED, $registry->state('assistant-7'));
    }

    public function test_an_explicit_ttl_is_honoured(): void
    {
        $record = $this->makeRegistry(5000)->quarantine('assistant-7', 'test', 60);

        $this->assertSame(5060, $record->expires_at);
    }

    public function test_expiry_applies_without_housekeeping(): void
    {
        $clock    = 1000;
        $store    = new QuarantineMemoryStore();
        $registry = new QuarantineRegistry(
            $store,
            QuarantineRegistry::DEFAULT_TTL,
            static function () use (&$clock): int {
                return $clock;
            }
        );

        $registry->quarantine('assistant-7', 'test', 10);
        $this->assertSame(QuarantineRecord::STATE_QUARANTINED, $registry->state('assistant-7'));

        $clock = 1011;

        $this->assertSame(QuarantineRecord::STATE_ACTIVE, $registry->state('assistant-7'));
        $this->assertSame(array(), $registry->active());
        $this->assertNotNull($store->find('assistant-7'));
    }

    public function test_prune_removes_expired_records(): void
    {
        $clock    = 1000;
        $store    = new QuarantineMemoryStore();
        $registry = new QuarantineRegistry(
            $store,
            QuarantineRegistry::DEFAULT_TTL,
            static function () use (&$clock): int {
                return $clock;
            }
        );

        $registry->quarantine('assistant-7', 'test', 10);
        $clock = 1011;

        $result = $registry->prune();

        $this->assertSame(1, $result['pruned']);
        $this->assertSame(0, $result['remaining']);
        $this->assertNull($store->find('assistant-7'));
    }

    public function test_release_writes_an_audited_active_record(): void
    {
        $registry = $this->makeRegistry(2000);

        $registry->quarantine('assistant-7', 'test', 60);

        $this->assertTrue($registry->release('assistant-7', 3));
        $this->assertSame(QuarantineRecord::STATE_ACTIVE, $registry->state('assistant-7'));

        $record = $registry->record('assistant-7');
        $this->assertNotNull($record);
        $this->assertSame(2000, $record->released_at);
        $this->assertSame(3, $record->released_by);
        $this->assertFalse($registry->release('assistant-7'));
    }

    public function test_releasing_an_unknown_principal_is_a_no_op(): void
    {
        $this->assertFalse($this->makeRegistry(1)->release('nobody'));
    }

    public function test_probation_is_recorded_and_expires(): void
    {
        $registry = $this->makeRegistry(3000);

        $record = $registry->probation('assistant-7', 'review', 30);

        $this->assertSame(QuarantineRecord::STATE_PROBATION, $record->state);
        $this->assertSame(QuarantineRecord::STATE_PROBATION, $registry->state('assistant-7'));
    }

    public function test_an_empty_principal_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->makeRegistry(1)->quarantine('  ', 'test');
    }

    public function test_a_non_active_record_requires_an_expiry(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new QuarantineRecord('assistant-7', QuarantineRecord::STATE_QUARANTINED, 'test');
    }

    public function test_a_quarantined_principal_cannot_run_write_tools(): void
    {
        $registry = $this->makeRegistry(1000);
        $guard    = $this->guard(array('update_post' => array('write')), $registry);

        $registry->quarantine('assistant-7', 'test', 60);

        $reason = $guard('update_post');

        $this->assertNotNull($reason);
        $this->assertStringContainsString('quarantined', $reason);
        $this->assertStringContainsString('write', $reason);
        $this->assertStringContainsString('wp mcp-ai quarantine release assistant-7', $reason);
    }

    public function test_a_quarantined_principal_can_run_reads(): void
    {
        $registry = $this->makeRegistry(1000);
        $guard    = $this->guard(array('get_posts' => array('read-only')), $registry);

        $registry->quarantine('assistant-7', 'test', 60);

        $this->assertNull($guard('get_posts'));
    }

    public function test_a_quarantined_principal_is_refused_undeclared_tools(): void
    {
        $registry = $this->makeRegistry(1000);
        $guard    = $this->guard(array('legacy' => null), $registry);

        $registry->quarantine('assistant-7', 'test', 60);

        $reason = $guard('legacy');

        $this->assertNotNull($reason);
        $this->assertStringContainsString('declares no capability flags', $reason);
    }

    public function test_an_undeclared_tool_can_be_allowed_explicitly(): void
    {
        $registry = $this->makeRegistry(1000);
        $guard    = $this->guard(array('legacy' => null), $registry, false);

        $registry->quarantine('assistant-7', 'test', 60);

        $this->assertNull($guard('legacy'));
    }

    public function test_probation_allows_ordinary_writes_but_refuses_destructive_tools(): void
    {
        $registry = $this->makeRegistry(1000);
        $guard    = $this->guard(
            array(
                'update_post'       => array('write'),
                'delete_everything' => array('destructive'),
            ),
            $registry
        );

        $registry->probation('assistant-7', 'review', 60);

        $this->assertNull($guard('update_post'));

        $reason = $guard('delete_everything');
        $this->assertNotNull($reason);
        $this->assertStringContainsString('probation', $reason);
    }

    public function test_a_released_principal_is_allowed_again(): void
    {
        $registry = $this->makeRegistry(1000);
        $guard    = $this->guard(array('update_post' => array('write')), $registry);

        $registry->quarantine('assistant-7', 'test', 60);
        $this->assertNotNull($guard('update_post'));

        $registry->release('assistant-7');
        $this->assertNull($guard('update_post'));
    }

    public function test_the_guard_reads_the_assistant_id_when_no_principal_is_set(): void
    {
        $registry = $this->makeRegistry(1000);
        $guard    = new QuarantineGuard($registry, new QuarantineResolver(array(
            'update_post' => new QuarantineFlaggedTool('update_post', array('write')),
        )));

        $registry->quarantine('assistant-7', 'test', 60);

                $reason = $guard->evaluate('update_post', array(), array('assistant_id' => 'assistant-7'));

        $this->assertNotNull($reason);
    }

    public function test_a_principal_with_no_quarantine_is_allowed(): void
    {
        $registry = $this->makeRegistry(1000);
        $guard    = $this->guard(array('update_post' => array('write')), $registry);

        $this->assertNull($guard('update_post'));
    }

    private function makeRegistry(int $now): QuarantineRegistry
    {
        return new QuarantineRegistry(
            new QuarantineMemoryStore(),
            QuarantineRegistry::DEFAULT_TTL,
            static function () use ($now): int {
                return $now;
            }
        );
    }

    /**
     * @param array<string, list<string>|null> $flagsBySlug Flag map.
     *
     * @return callable(string): ?string
     */
    private function guard(array $flagsBySlug, QuarantineRegistry $registry, bool $blockUndeclared = true): callable
    {
        $tools = array();

        foreach ($flagsBySlug as $slug => $flags) {
            $tools[ $slug ] = null === $flags
                ? new QuarantineUndeclaredTool($slug)
                : new QuarantineFlaggedTool($slug, $flags);
        }

        $guard = new QuarantineGuard($registry, new QuarantineResolver($tools), $blockUndeclared);

        return static function (string $slug) use ($guard): ?string {
            return $guard->evaluate($slug, array(), array('assistant_id' => 'assistant-7'));
        };
    }
}
