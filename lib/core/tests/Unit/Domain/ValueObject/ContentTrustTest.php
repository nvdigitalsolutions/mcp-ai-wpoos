<?php

/**
 * ContentTrust invariants.
 *
 * Three behaviours carry the weight: only user content is trusted by default,
 * a claimed `system` label is not trusted without a runtime stamp, and hydration
 * never turns a missing stamp into trust.
 *
 * @package Nvoos\Core\Tests
 * @since   3.6.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use InvalidArgumentException;
use Nvoos\Core\Domain\ValueObject\ContentTrust;
use PHPUnit\Framework\TestCase;

final class ContentTrustTest extends TestCase
{
    public function test_user_content_is_trusted(): void
    {
        $trust = ContentTrust::user('chat');

        $this->assertTrue($trust->isUser());
        $this->assertFalse($trust->isTainted());
        $this->assertSame(ContentTrust::SOURCE_USER, $trust->source);
    }

    public function test_non_user_sources_are_tainted_by_default(): void
    {
        foreach (array(ContentTrust::SOURCE_TOOL, ContentTrust::SOURCE_PEER, ContentTrust::SOURCE_RETRIEVAL) as $source) {
            $trust = new ContentTrust($source);

            $this->assertTrue($trust->isTainted(), sprintf('Expected "%s" to be tainted.', $source));
        }
    }

    public function test_a_runtime_system_note_is_trusted_and_stamped(): void
    {
        $trust = ContentTrust::system('runtime');

        $this->assertFalse($trust->isTainted());
        $this->assertTrue($trust->isVerified());
        $this->assertSame('runtime', $trust->policy);
    }

    public function test_a_system_claim_without_the_runtime_is_tainted(): void
    {
        $trust = ContentTrust::system('tool-claimed', '', false);

        $this->assertTrue($trust->isTainted());
        $this->assertFalse($trust->isVerified());
        $this->assertSame('claimed', $trust->policy);
    }

    public function test_hydration_does_not_trust_a_system_claim_without_a_stamp(): void
    {
        $trust = ContentTrust::fromArray(
            array(
                'source'  => ContentTrust::SOURCE_SYSTEM,
                'tainted' => false,
                'policy'  => 'runtime',
            )
        );

        $this->assertTrue($trust->isTainted());
    }

    public function test_hydration_keeps_a_stamped_system_label_trusted(): void
    {
        $trust = ContentTrust::fromArray(
            array(
                'source'      => ContentTrust::SOURCE_SYSTEM,
                'tainted'     => false,
                'verified_at' => 1700000000,
            )
        );

        $this->assertFalse($trust->isTainted());
        $this->assertSame(1700000000, $trust->verified_at);
    }

    public function test_an_explicit_taint_on_user_content_is_honoured(): void
    {
        $trust = ContentTrust::fromArray(
            array(
                'source'  => ContentTrust::SOURCE_USER,
                'tainted' => true,
            )
        );

        $this->assertTrue($trust->isTainted());
    }

    public function test_an_unknown_source_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ContentTrust('browser');
    }

    public function test_the_label_round_trips(): void
    {
        $trust = ContentTrust::retrieval('paper-store', 'research', true, null, 'untrusted-by-default');
        $again = ContentTrust::fromArray($trust->toArray());

        $this->assertSame($trust->toArray(), $again->toArray());
    }
}
