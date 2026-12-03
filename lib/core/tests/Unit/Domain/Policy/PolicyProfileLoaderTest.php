<?php

/**
 * Tests for the policy profile loader.
 *
 * Validation is the security boundary: a typo in an effect, an operator, or a
 * condition path must fail loudly rather than become a silently absent rule.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Policy;

use Nvoos\Core\Domain\Error\ValidationException;
use Nvoos\Core\Domain\Service\Policy\PolicyProfileLoader;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyRule;
use PHPUnit\Framework\TestCase;

final class PolicyProfileLoaderTest extends TestCase
{
    public function test_a_valid_profile_loads(): void
    {
        $profile = PolicyProfileLoader::fromJson($this->json($this->document()));

        $this->assertSame(1, $profile->version);
        $this->assertSame('pilot', $profile->profile);
        $this->assertSame('deny', $profile->defaultEffect);
        $this->assertCount(2, $profile->rules);
        $this->assertSame('deny-viewer-writes', $profile->rules[0]->id);
        $this->assertSame(PolicyRule::EFFECT_DENY, $profile->rules[0]->effect);
    }

    public function test_an_unknown_effect_is_rejected(): void
    {
        $document = $this->document();
        $document['rules'][0]['effect'] = 'block';

        try {
            PolicyProfileLoader::fromJson($this->json($document));
            $this->fail('An unknown effect must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rules.0.effect', $exception->errors);
        }
    }

    public function test_a_duplicate_rule_id_is_rejected(): void
    {
        $document = $this->document();
        $document['rules'][1]['id'] = $document['rules'][0]['id'];

        try {
            PolicyProfileLoader::fromJson($this->json($document));
            $this->fail('A duplicate id must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rules.1.id', $exception->errors);
        }
    }

    public function test_an_unknown_operator_is_rejected(): void
    {
        $document = $this->document();
        $document['rules'][0]['when'] = array('subject.roles' => array('containsAny' => array('viewer')));

        try {
            PolicyProfileLoader::fromJson($this->json($document));
            $this->fail('An unknown operator must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rules.0.when.subject.roles', $exception->errors);
        }
    }

    public function test_a_condition_path_outside_the_vocabulary_is_rejected(): void
    {
        $document = $this->document();
        $document['rules'][0]['when'] = array('token.roles' => array('any' => array('viewer')));

        try {
            PolicyProfileLoader::fromJson($this->json($document));
            $this->fail('An unknown condition root must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rules.0.when.token.roles', $exception->errors);
        }
    }

    public function test_a_default_of_require_approval_is_rejected(): void
    {
        $document = $this->document();
        $document['default'] = 'require_approval';

        $this->expectException(ValidationException::class);

        PolicyProfileLoader::fromJson($this->json($document));
    }

    public function test_an_unknown_top_level_key_is_rejected(): void
    {
        $document = $this->document();
        $document['rulesVersion'] = 2;

        try {
            PolicyProfileLoader::fromJson($this->json($document));
            $this->fail('An unknown top-level key must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('$', $exception->errors);
        }
    }

    public function test_an_unreadable_file_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        PolicyProfileLoader::fromFile(__DIR__ . '/does-not-exist.json');
    }

    /**
     * @return array<string, mixed>
     */
    private function document(): array
    {
        return array(
            'version' => 1,
            'profile' => 'pilot',
            'default' => 'deny',
            'rules'   => array(
                array(
                    'id'       => 'deny-viewer-writes',
                    'priority' => 10,
                    'effect'   => 'deny',
                    'when'     => array(
                        'subject.roles'             => array('any' => array('viewer')),
                        'resource.capability_flags' => array('any' => array('write')),
                    ),
                    'reason'   => 'Viewer cannot write.',
                ),
                array(
                    'id'       => 'allow-read-tools',
                    'priority' => 20,
                    'effect'   => 'allow',
                    'when'     => array(
                        'subject.authenticated'     => array('exists' => true),
                        'resource.type'             => array('in' => array('tool')),
                        'resource.capability_flags' => array('none' => array('write', 'state-changing')),
                    ),
                ),
            ),
        );
    }

    /**
     * @param array<string, mixed> $document
     */
    private function json(array $document): string
    {
        return (string) \json_encode($document, JSON_THROW_ON_ERROR);
    }
}
