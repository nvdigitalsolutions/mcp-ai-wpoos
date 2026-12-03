<?php

/**
 * Tests for the deterministic policy evaluator.
 *
 * The cases mirror the pilot profile: viewer writes, read tools, tenant DB
 * reads, raw SQL, approval-gated writes, the default, and determinism.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Policy;

use Nvoos\Core\Domain\Service\Policy\PolicyEvaluator;
use Nvoos\Core\Domain\Service\Policy\PolicyProfileLoader;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyDecision;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyProfile;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyResource;
use Nvoos\Core\Domain\ValueObject\Policy\PolicySubject;
use PHPUnit\Framework\TestCase;

final class PolicyEvaluatorTest extends TestCase
{
    /** @var list<string> */
    private const WRITE_FLAGS = array(
        'write',
        'state-changing',
        'data-destruction',
        'irreversible',
        'financial-impact',
        'access-control-change',
    );

    private PolicyEvaluator $evaluator;

    protected function setUp(): void
    {
        $this->evaluator = new PolicyEvaluator();
    }

    public function test_a_viewer_cannot_run_a_write_tool(): void
    {
        $decision = $this->evaluator->evaluate(
            $this->profile(),
            $this->subject(array('viewer')),
            new PolicyResource('tool', 'update_record', null, array('write', 'state-changing')),
            'execute'
        );

        $this->assertTrue($decision->isDenied());
        $this->assertSame('deny-viewer-writes', $decision->ruleId);
    }

    public function test_a_viewer_can_run_a_read_tool(): void
    {
        $decision = $this->evaluator->evaluate(
            $this->profile(),
            $this->subject(array('viewer')),
            new PolicyResource('tool', 'search_posts', null, array('read-only')),
            'execute'
        );

        $this->assertTrue($decision->isAllowed());
        $this->assertSame('allow-read-tools', $decision->ruleId);
    }

    public function test_an_editor_can_read_a_tenant_database_with_an_obligation(): void
    {
        $decision = $this->evaluator->evaluate(
            $this->profile(),
            $this->subject(array('editor'), array('db:read')),
            new PolicyResource('db', 'orders', 'read', array(), 'client-reporting', true),
            'read'
        );

        $this->assertTrue($decision->isAllowed());
        $this->assertSame('allow-tenant-db-read', $decision->ruleId);
        $this->assertSame(array('tenant_filter' => 'subject.tenant_id'), $decision->obligations);
    }

    public function test_raw_sql_on_a_tenant_resource_is_denied(): void
    {
        $decision = $this->evaluator->evaluate(
            $this->profile(),
            $this->subject(array('administrator'), array('db:read')),
            new PolicyResource('db', 'orders', 'raw_sql', array(), 'client-reporting', true),
            'read'
        );

        $this->assertTrue($decision->isDenied());
        $this->assertSame('deny-raw-sql-tenant', $decision->ruleId);
    }

    public function test_a_database_write_requires_approval(): void
    {
        $decision = $this->evaluator->evaluate(
            $this->profile(),
            $this->subject(array('editor')),
            new PolicyResource('db', 'orders', 'apply_write', array(), 'client-reporting', true),
            'write'
        );

        $this->assertTrue($decision->requiresApproval());
        $this->assertSame('approve-db-write', $decision->ruleId);
    }

    public function test_no_match_falls_back_to_default_deny(): void
    {
        $decision = $this->evaluator->evaluate(
            $this->profile(),
            $this->subject(array('administrator')),
            new PolicyResource('model', 'local-7b'),
            'invoke'
        );

        $this->assertTrue($decision->isDenied());
        $this->assertNull($decision->ruleId);
        $this->assertSame(PolicyDecision::DENY, $decision->effect);
    }

    public function test_the_decision_id_is_deterministic_and_tenant_sensitive(): void
    {
        $profile = $this->profile();
        $resource = new PolicyResource('tool', 'search_posts', null, array('read-only'));

        $first = $this->evaluator->evaluate($profile, $this->subject(array('viewer')), $resource, 'execute');
        $second = $this->evaluator->evaluate($profile, $this->subject(array('viewer')), $resource, 'execute');
        $other = $this->evaluator->evaluate(
            $profile,
            $this->subject(array('viewer'), array(), 'other'),
            $resource,
            'execute'
        );

        $this->assertSame($first->decisionId, $second->decisionId);
        $this->assertNotSame($first->decisionId, $other->decisionId);
    }

    public function test_a_lower_priority_rule_wins_a_tie(): void
    {
        $document = array(
            'version' => 1,
            'profile' => 'priority-test',
            'default' => 'deny',
            'rules'   => array(
                array(
                    'id'       => 'allow-first',
                    'priority' => 10,
                    'effect'   => 'allow',
                    'when'     => array('resource.type' => array('in' => array('tool'))),
                ),
                array(
                    'id'       => 'deny-second',
                    'priority' => 20,
                    'effect'   => 'deny',
                    'when'     => array('resource.type' => array('in' => array('tool'))),
                ),
            ),
        );

        $profile = PolicyProfileLoader::fromJson((string) \json_encode($document, JSON_THROW_ON_ERROR));
        $decision = $this->evaluator->evaluate(
            $profile,
            $this->subject(array('viewer')),
            new PolicyResource('tool', 'search_posts'),
            'execute'
        );

        $this->assertTrue($decision->isAllowed());
        $this->assertSame('allow-first', $decision->ruleId);
    }

    public function test_capability_flag_aliases_are_normalised(): void
    {
        $decision = $this->evaluator->evaluate(
            $this->profile(),
            $this->subject(array('viewer')),
            new PolicyResource('tool', 'update_record', null, array('state_changing', 'write')),
            'execute'
        );

        $this->assertTrue($decision->isDenied());
    }

    /**
     * @param list<string> $roles
     * @param list<string> $scopes
     */
    private function subject(array $roles, array $scopes = array(), ?string $tenant = 'acme'): PolicySubject
    {
        return new PolicySubject(true, $roles, $scopes, array(), $tenant);
    }

    private function profile(): PolicyProfile
    {
        $document = array(
            'version' => 1,
            'profile' => 'pilot-default',
            'default' => 'deny',
            'rules'   => array(
                array(
                    'id'       => 'deny-viewer-writes',
                    'priority' => 10,
                    'effect'   => 'deny',
                    'when'     => array(
                        'subject.roles'             => array('any' => array('viewer', 'subscriber')),
                        'resource.capability_flags' => array('any' => self::WRITE_FLAGS),
                    ),
                    'reason'   => 'Viewer cannot execute write or destructive tools.',
                ),
                array(
                    'id'       => 'allow-read-tools',
                    'priority' => 20,
                    'effect'   => 'allow',
                    'when'     => array(
                        'subject.authenticated'     => array('exists' => true),
                        'resource.type'             => array('in' => array('tool')),
                        'resource.capability_flags' => array('none' => self::WRITE_FLAGS),
                    ),
                ),
                array(
                    'id'          => 'allow-tenant-db-read',
                    'priority'    => 30,
                    'effect'      => 'allow',
                    'when'        => array(
                        'subject.authenticated'  => array('exists' => true),
                        'subject.scopes'         => array('contains' => 'db:read'),
                        'subject.tenant_id'      => array('exists' => true),
                        'resource.type'          => array('in' => array('db')),
                        'resource.tier'          => array('in' => array('read')),
                        'resource.connection_id' => array('in' => array('client-reporting')),
                    ),
                    'obligations' => array('tenant_filter' => 'subject.tenant_id'),
                ),
                array(
                    'id'       => 'deny-raw-sql-tenant',
                    'priority' => 40,
                    'effect'   => 'deny',
                    'when'     => array(
                        'resource.type'         => array('in' => array('db')),
                        'resource.tier'         => array('in' => array('raw_sql')),
                        'resource.tenant_scoped' => array('exists' => true),
                    ),
                    'reason'   => 'Raw SQL cannot be safely rewritten for a tenant scope.',
                ),
                array(
                    'id'       => 'approve-db-write',
                    'priority' => 50,
                    'effect'   => 'require_approval',
                    'when'     => array(
                        'subject.roles' => array('any' => array('administrator', 'editor')),
                        'resource.type' => array('in' => array('db')),
                        'resource.tier' => array('in' => array('apply_write')),
                    ),
                    'reason'   => 'Database writes require an approval ticket.',
                ),
            ),
        );

        return PolicyProfileLoader::fromJson((string) \json_encode($document, JSON_THROW_ON_ERROR));
    }
}
