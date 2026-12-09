<?php

/**
 * Tests for the claim normaliser.
 *
 * The audience check is the security boundary: a token with no `aud`, or one
 * issued for a different resource, must be rejected rather than admitted with
 * an unknown audience. The rest of the file pins the claim-map behaviour that
 * lets a partner deployment change names without touching code.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Policy;

use Nvoos\Core\Domain\Error\AuthenticationException;
use Nvoos\Core\Domain\Service\Policy\ClaimNormalizer;
use PHPUnit\Framework\TestCase;

final class ClaimNormalizerTest extends TestCase
{
    private const RESOURCE = 'https://client.example.com/wp-json/mcp-ai/v1/mcp';

    private function claims(array $overrides = array()): array
    {
        return array_merge(
            array(
                'sub'                             => 'auth0|abc123',
                'aud'                             => self::RESOURCE,
                'scope'                           => 'db:read db:write',
                'https://nvoos.example/tenant_id' => 'tenant-a',
                'https://nvoos.example/assistant_id' => '42',
                'https://nvoos.example/roles'     => array('editor', 'viewer'),
            ),
            $overrides
        );
    }

    private function normalizer(array $map = ClaimNormalizer::DEFAULT_MAP): ClaimNormalizer
    {
        return new ClaimNormalizer($map, self::RESOURCE);
    }

    public function test_a_complete_token_maps_to_a_subject(): void
    {
        $subject = $this->normalizer()->normalize($this->claims());

        $this->assertTrue($subject->authenticated);
        $this->assertSame(array('editor', 'viewer'), $subject->roles);
        $this->assertSame(array('db:read', 'db:write'), $subject->scopes);
        $this->assertSame('tenant-a', $subject->tenantId);
        $this->assertSame('auth0|abc123', $subject->attributes['sub']);
    }

    public function test_a_missing_audience_is_rejected(): void
    {
        $claims = $this->claims();
        unset($claims['aud']);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('no audience');

        try {
            $this->normalizer()->normalize($claims);
        } catch (AuthenticationException $error) {
            $this->assertSame('claim_audience_missing', $error->reason);
            $this->assertSame(401, $error->getCode());

            throw $error;
        }
    }

    public function test_an_empty_audience_is_rejected(): void
    {
        try {
            $this->normalizer()->normalize($this->claims(array('aud' => array())));
            $this->fail('An empty audience must be refused.');
        } catch (AuthenticationException $error) {
            $this->assertSame('claim_audience_missing', $error->reason);
        }
    }

    public function test_a_foreign_audience_is_rejected(): void
    {
        try {
            $this->normalizer()->normalize($this->claims(array('aud' => 'https://evil.example/mcp')));
            $this->fail('A foreign audience must be refused.');
        } catch (AuthenticationException $error) {
            $this->assertSame('claim_audience_mismatch', $error->reason);
        }
    }

    public function test_the_trailing_slash_endpoint_and_parent_forms_are_accepted(): void
    {
        $variants = array(
            self::RESOURCE,                                   // the resource itself
            self::RESOURCE . '/',                             // trailing slash
            'https://client.example.com/wp-json/mcp-ai/v1',    // parent of /mcp
        );

        foreach ($variants as $audience) {
            $subject = $this->normalizer()->normalize($this->claims(array('aud' => $audience)));
            $this->assertTrue($subject->authenticated, $audience);
        }
    }

    public function test_a_bare_host_is_not_a_variant_of_the_endpoint(): void
    {
        try {
            $this->normalizer()->normalize($this->claims(array('aud' => 'https://client.example.com')));
            $this->fail('A bare host must not satisfy an endpoint resource.');
        } catch (AuthenticationException $error) {
            $this->assertSame('claim_audience_mismatch', $error->reason);
        }
    }

    public function test_an_audience_array_is_accepted(): void
    {
        $subject = $this->normalizer()->normalize(
            $this->claims(array('aud' => array('https://other.example', self::RESOURCE)))
        );

        $this->assertTrue($subject->authenticated);
    }

    public function test_a_missing_subject_is_rejected(): void
    {
        $claims = $this->claims();
        unset($claims['sub']);

        try {
            $this->normalizer()->normalize($claims);
            $this->fail('A token with no subject must be refused.');
        } catch (AuthenticationException $error) {
            $this->assertSame('claim_missing_subject', $error->reason);
        }
    }

    public function test_a_blank_subject_is_rejected(): void
    {
        try {
            $this->normalizer()->normalize($this->claims(array('sub' => '   ')));
            $this->fail('A blank subject must be refused.');
        } catch (AuthenticationException $error) {
            $this->assertSame('claim_missing_subject', $error->reason);
        }
    }

    public function test_scopes_accept_a_list_as_well_as_a_string(): void
    {
        $subject = $this->normalizer()->normalize(
            $this->claims(array('scope' => array('db:read')))
        );

        $this->assertSame(array('db:read'), $subject->scopes);
    }

    public function test_a_blank_or_missing_tenant_becomes_null(): void
    {
        $missing = $this->claims();
        unset($missing['https://nvoos.example/tenant_id']);

        $this->assertNull($this->normalizer()->normalize($missing)->tenantId);
        $this->assertNull(
            $this->normalizer()->normalize($this->claims(array('https://nvoos.example/tenant_id' => ' ')))->tenantId
        );
    }

    public function test_a_custom_claim_map_overrides_the_defaults(): void
    {
        $map = array(
            'subject'   => 'oid',
            'audience'  => 'resource',
            'tenant'    => 'org',
            'assistant' => 'app',
            'roles'     => 'groups',
            'scopes'    => 'scp',
        );

        $subject = $this->normalizer($map)->normalize(
            array(
                'oid'      => 'user-7',
                'resource' => self::RESOURCE,
                'org'      => 'tenant-b',
                'groups'   => 'admin',
                'scp'      => 'db:read',
            )
        );

        $this->assertSame('tenant-b', $subject->tenantId);
        $this->assertSame(array('admin'), $subject->roles);
        $this->assertSame(array('db:read'), $subject->scopes);
    }

    public function test_capabilities_are_carried_through(): void
    {
        $subject = $this->normalizer()->normalize($this->claims(), array('manage_options', 42));

        $this->assertSame(array('manage_options'), $subject->capabilities);
    }

    public function test_an_empty_resource_is_rejected_at_construction(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ClaimNormalizer(ClaimNormalizer::DEFAULT_MAP, '  ');
    }

    public function test_an_incomplete_claim_map_is_rejected_at_construction(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('tenant');

        new ClaimNormalizer(array('subject' => 'sub', 'audience' => 'aud', 'scopes' => 'scope'), self::RESOURCE);
    }
}
