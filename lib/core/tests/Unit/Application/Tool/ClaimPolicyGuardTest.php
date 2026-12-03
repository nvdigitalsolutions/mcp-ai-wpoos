<?php

/**
 * Tests for the claim policy guard.
 *
 * These pin the properties that make the guard safe to put in front of a pilot:
 * an incomplete identity is denied, undeclared flags are denied when the
 * profile depends on them, and a `require_approval` decision can never run
 * without a ticket being recorded or spent.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Tool;

use Nvoos\Core\Application\Tool\ClaimPolicyGuard;
use Nvoos\Core\Domain\Contract\ToolResolverInterface;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyProfile;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyRule;
use PHPUnit\Framework\TestCase;

final class ClaimPolicyGuardTest extends TestCase
{
    public function test_a_matching_allow_rule_returns_null(): void
    {
        $guard = new ClaimPolicyGuard(
            self::profile(
                array(
                    new PolicyRule(
                        'allow_demo_read',
                        10,
                        PolicyRule::EFFECT_ALLOW,
                        array('resource.id' => array('in' => array('demo.read')))
                    ),
                )
            )
        );

        $this->assertNull($guard->evaluate('demo.read', array(), array('user_id' => 7)));
    }

    public function test_a_matching_deny_rule_returns_a_reason(): void
    {
        $guard = new ClaimPolicyGuard(
            self::profile(
                array(
                    new PolicyRule(
                        'deny_demo_write',
                        10,
                        PolicyRule::EFFECT_DENY,
                        array('resource.id' => array('in' => array('demo.write'))),
                        'Writing is not allowed for this pilot.'
                    ),
                )
            )
        );

        $reason = $guard->evaluate('demo.write', array(), array('user_id' => 7));

        $this->assertNotNull($reason);
        $this->assertStringContainsString('denied by policy', $reason);
        $this->assertStringContainsString('Writing is not allowed for this pilot.', $reason);
        $this->assertStringContainsString('deny_demo_write', $reason);
    }

    public function test_an_unauthenticated_call_is_denied(): void
    {
        $guard = new ClaimPolicyGuard(self::profile(array(), PolicyProfile::DEFAULT_ALLOW));

        $reason = $guard->evaluate('demo.read', array(), array());

        $this->assertNotNull($reason);
        $this->assertStringContainsString('no authenticated subject', $reason);
    }

    public function test_an_explicit_authenticated_false_is_denied(): void
    {
        $guard = new ClaimPolicyGuard(self::profile(array(), PolicyProfile::DEFAULT_ALLOW));

        $reason = $guard->evaluate('demo.read', array(), array('authenticated' => false, 'user_id' => 7));

        $this->assertNotNull($reason);
        $this->assertStringContainsString('no authenticated subject', $reason);
    }

    public function test_a_tenant_scoped_call_without_a_verified_tenant_is_denied(): void
    {
        $guard = new ClaimPolicyGuard(self::profile(array(), PolicyProfile::DEFAULT_ALLOW));

        $reason = $guard->evaluate(
            'demo.read',
            array(),
            array('user_id' => 7, 'tenant_scoped' => true)
        );

        $this->assertNotNull($reason);
        $this->assertStringContainsString('no verified tenant claim', $reason);
    }

    public function test_a_tenant_scoped_call_with_a_verified_tenant_is_evaluated(): void
    {
        $guard = new ClaimPolicyGuard(self::profile(array(), PolicyProfile::DEFAULT_ALLOW));

        $this->assertNull(
            $guard->evaluate(
                'demo.read',
                array(),
                array('user_id' => 7, 'tenant_scoped' => true, 'tenant_id' => 'acme')
            )
        );
    }

    public function test_tenant_fail_closed_can_be_relaxed_for_a_single_tenant_host(): void
    {
        $guard = new ClaimPolicyGuard(
            self::profile(array(), PolicyProfile::DEFAULT_ALLOW),
            failClosedOnIncompleteSubject: false,
        );

        $this->assertNull(
            $guard->evaluate('demo.read', array(), array('user_id' => 7, 'tenant_scoped' => true))
        );
    }

    public function test_undeclared_flags_are_denied_when_the_profile_reads_them(): void
    {
        $guard = new ClaimPolicyGuard(
            self::profile(
                array(
                    new PolicyRule(
                        'deny_write_flags',
                        10,
                        PolicyRule::EFFECT_DENY,
                        array('resource.capability_flags' => array('any' => array('write')))
                    ),
                ),
                PolicyProfile::DEFAULT_ALLOW
            ),
            self::resolver(array('claim_guard_probe' => null))
        );

        $reason = $guard->evaluate('claim_guard_probe', array(), array('user_id' => 7));

        $this->assertNotNull($reason);
        $this->assertStringContainsString('declares none', $reason);
    }

    public function test_an_unknown_slug_with_a_flag_reading_profile_is_denied(): void
    {
        $guard = new ClaimPolicyGuard(
            self::profile(
                array(
                    new PolicyRule(
                        'deny_write_flags',
                        10,
                        PolicyRule::EFFECT_DENY,
                        array('resource.capability_flags' => array('any' => array('write')))
                    ),
                ),
                PolicyProfile::DEFAULT_ALLOW
            ),
            self::resolver(array())
        );

        $this->assertNotNull($guard->evaluate('not_registered_anywhere', array(), array('user_id' => 7)));
    }

    public function test_declared_flags_reach_the_evaluator(): void
    {
        $guard = new ClaimPolicyGuard(
            self::profile(
                array(
                    new PolicyRule(
                        'deny_write_flags',
                        10,
                        PolicyRule::EFFECT_DENY,
                        array('resource.capability_flags' => array('any' => array('write')))
                    ),
                ),
                PolicyProfile::DEFAULT_ALLOW
            ),
            self::resolver(array('claim_guard_writer' => array('write')))
        );

        $reason = $guard->evaluate('claim_guard_writer', array(), array('user_id' => 7));

        $this->assertNotNull($reason);
        $this->assertStringContainsString('deny_write_flags', $reason);
    }

    public function test_a_flag_reading_profile_does_not_block_a_read_only_tool(): void
    {
        $guard = new ClaimPolicyGuard(
            self::profile(
                array(
                    new PolicyRule(
                        'deny_write_flags',
                        10,
                        PolicyRule::EFFECT_DENY,
                        array('resource.capability_flags' => array('any' => array('write')))
                    ),
                ),
                PolicyProfile::DEFAULT_ALLOW
            ),
            self::resolver(array('claim_guard_reader' => array('read-only')))
        );

        $this->assertNull($guard->evaluate('claim_guard_reader', array(), array('user_id' => 7)));
    }

    public function test_context_flags_are_used_when_no_resolver_is_bound(): void
    {
        $guard = new ClaimPolicyGuard(
            self::profile(
                array(
                    new PolicyRule(
                        'deny_write_flags',
                        10,
                        PolicyRule::EFFECT_DENY,
                        array('resource.capability_flags' => array('any' => array('write')))
                    ),
                ),
                PolicyProfile::DEFAULT_ALLOW
            )
        );

        $reason = $guard->evaluate(
            'claim_guard_context_tool',
            array(),
            array('user_id' => 7, 'capability_flags' => array('write'))
        );

        $this->assertNotNull($reason);
        $this->assertStringContainsString('deny_write_flags', $reason);
    }

    public function test_require_approval_without_a_store_is_denied(): void
    {
        $guard = new ClaimPolicyGuard(self::approvalProfile('demo.write'));

        $reason = $guard->evaluate('demo.write', array('id' => 1), array('user_id' => 7));

        $this->assertNotNull($reason);
        $this->assertStringContainsString('approval_required', $reason);
        $this->assertStringContainsString('no approval ticket store', $reason);
    }

    public function test_require_approval_records_a_ticket_and_denies_with_its_id(): void
    {
        $store = new ClaimGuardTicketStore('tkt-9');
        $guard = new ClaimPolicyGuard(self::approvalProfile('demo.write'), null, $store);

        $reason = $guard->evaluate('demo.write', array('id' => 1), array('user_id' => 7, 'session_id' => 's-1'));

        $this->assertNotNull($reason);
        $this->assertStringContainsString('approval_required', $reason);
        $this->assertStringContainsString('tkt-9', $reason);
        $this->assertSame(1, $store->requested);

        $request = $store->requests[0];
        $this->assertSame('demo.write', $request->tool);
        $this->assertSame(array('id' => 1), $request->arguments);
        $this->assertSame(7, $request->requesterId);
        $this->assertSame('s-1', $request->sessionId);
    }

    public function test_require_approval_consumes_an_existing_ticket_and_allows(): void
    {
        $store = new ClaimGuardTicketStore('tkt-9', true);
        $guard = new ClaimPolicyGuard(self::approvalProfile('demo.write'), null, $store);

        $this->assertNull($guard->evaluate('demo.write', array('id' => 1), array('user_id' => 7)));
        $this->assertSame(0, $store->requested);
    }

    public function test_the_profile_default_applies_when_no_rule_matches(): void
    {
        $guard = new ClaimPolicyGuard(self::profile(array(), PolicyProfile::DEFAULT_DENY));

        $reason = $guard->evaluate('demo.read', array(), array('user_id' => 7));

        $this->assertNotNull($reason);
        $this->assertStringContainsString('default deny', $reason);
    }

    public function test_the_resource_type_defaults_to_tool(): void
    {
        $guard = new ClaimPolicyGuard(
            self::profile(
                array(
                    new PolicyRule(
                        'allow_tools',
                        10,
                        PolicyRule::EFFECT_ALLOW,
                        array('resource.type' => array('in' => array('tool')))
                    ),
                )
            )
        );

        $this->assertNull($guard->evaluate('demo.read', array(), array('user_id' => 7)));
    }

    /**
     * @param list<PolicyRule> $rules Rules in document order.
     */
    private static function profile(array $rules, string $default = PolicyProfile::DEFAULT_DENY): PolicyProfile
    {
        return new PolicyProfile(1, 'pilot', $default, $rules);
    }

    private static function approvalProfile(string $slug): PolicyProfile
    {
        return self::profile(
            array(
                new PolicyRule(
                    'human_approves',
                    10,
                    PolicyRule::EFFECT_REQUIRE_APPROVAL,
                    array('resource.id' => array('in' => array($slug))),
                    'This action changes state.'
                ),
            )
        );
    }

    /**
     * @param array<string, list<string>|null> $flagsBySlug Null means no declaration.
     */
    private static function resolver(array $flagsBySlug): ToolResolverInterface
    {
        $tools = array();

        foreach ($flagsBySlug as $slug => $flags) {
            $tools[ $slug ] = null === $flags
                ? new ClaimGuardUndeclaredTool($slug)
                : new ClaimGuardFlaggedTool($slug, $flags);
        }

        return new ClaimGuardResolver($tools);
    }
}
