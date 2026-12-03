<?php

/**
 * Normalises verified claims into a policy subject.
 *
 * The split of responsibility is deliberate. The authenticator owns signature,
 * issuer and expiry validation; this service owns the claim map and the
 * audience check. It expects claims that have already been verified, and it
 * enforces the two things the policy plane cannot infer for itself:
 *
 *  1. the mapped subject claim exists, and
 *  2. the token names this resource as its audience.
 *
 * Rejecting an absent audience is not defensive padding. RFC 8707 makes the
 * authorisation server's handling of `resource` only a SHOULD, so a fully
 * compliant client can still be issued a token with no `aud` at all.
 * "Audience unknown" must never be read as "allow".
 *
 * The claim map is configuration, not code: a deployment with a different
 * namespace supplies a different map and nothing else changes. A wrong map
 * fails closed, because every lookup is by presence and none of them
 * substitutes a default for a missing claim.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Service\Policy;

use Nvoos\Core\Domain\Error\AuthenticationException;
use Nvoos\Core\Domain\ValueObject\Policy\PolicySubject;

final class ClaimNormalizer
{
    /**
     * Claim names for the reference deployment.
     *
     * Only `sub` and `scope` are standard; the rest are namespaced so they
     * cannot collide with a claim another application defines.
     *
     * @var array<string, string>
     */
    public const DEFAULT_MAP = array(
        'subject'   => 'sub',
        'audience'  => 'aud',
        'tenant'    => 'https://nvoos.example/tenant_id',
        'assistant' => 'https://nvoos.example/assistant_id',
        'roles'     => 'https://nvoos.example/roles',
        'scopes'    => 'scope',
    );

    /**
     * @var array<string, string>
     */
    private readonly array $claimMap;

    /**
     * @param array<string, string> $claimMap Purpose → claim name.
     * @param string                $resource Canonical resource identifier this deployment serves.
     *
     * @throws \InvalidArgumentException When the resource or the map is unusable.
     */
    public function __construct(
        array $claimMap = self::DEFAULT_MAP,
        private readonly string $resource = '',
    ) {
        if ('' === trim($resource)) {
            throw new \InvalidArgumentException('A resource identifier is required for audience validation.');
        }

        foreach (array('subject', 'audience', 'tenant', 'scopes') as $purpose) {
            if (! isset($claimMap[$purpose]) || '' === trim((string) $claimMap[$purpose])) {
                throw new \InvalidArgumentException(
                    sprintf('Claim map is missing the "%s" entry.', $purpose)
                );
            }
        }

        $map = array();
        foreach ($claimMap as $purpose => $name) {
            $map[(string) $purpose] = (string) $name;
        }

        $this->claimMap = $map;
    }

    /**
     * Build a subject from verified claims.
     *
     * @param array<string, mixed> $claims       Verified JWT claims.
     * @param list<string>         $capabilities Host capabilities to carry, if any.
     *
     * @throws AuthenticationException When the subject or audience is unusable.
     */
    public function normalize(array $claims, array $capabilities = array()): PolicySubject
    {
        if (null === $this->stringClaim($claims, 'subject')) {
            throw new AuthenticationException('The token has no subject claim.', 'claim_missing_subject');
        }

        $this->assertAudience($claims);

        return new PolicySubject(
            true,
            $this->stringList($claims, 'roles'),
            $this->stringList($claims, 'scopes'),
            array_values(array_filter($capabilities, 'is_string')),
            $this->stringClaim($claims, 'tenant'),
            $claims,
        );
    }

    /**
     * Reject a token that does not name this resource.
     *
     * The accepted forms mirror the gateway's audience check: the bare
     * resource, its trailing-slash form, and its `/mcp` endpoint form. Tokens
     * are minted against the resource metadata document, which carries the
     * endpoint variant, so a strict single-string comparison would reject
     * valid tokens.
     *
     * The set is symmetric in both directions: a deployment whose resource is
     * the bare host accepts the `/mcp` endpoint token, and a deployment whose
     * resource is the endpoint accepts the parent. Both name the same service.
     *
     * @param array<string, mixed> $claims Verified claims.
     *
     * @throws AuthenticationException When the audience is absent or foreign.
     */
    private function assertAudience(array $claims): void
    {
        $declared = $this->claim($claims, 'audience');
        $list     = is_array($declared) ? $declared : array($declared);
        $audience = array_values(
            array_filter($list, static fn ($value): bool => is_string($value) && '' !== trim($value))
        );

        if (array() === $audience) {
            throw new AuthenticationException('The token has no audience claim.', 'claim_audience_missing');
        }

        $base       = rtrim($this->resource, '/');
        $candidates = array($base, $base . '/', $base . '/mcp');

        if (str_ends_with($base, '/mcp')) {
            $parent       = substr($base, 0, -4);
            $candidates[] = $parent;
            $candidates[] = $parent . '/';
        }

        foreach ($audience as $value) {
            if (in_array($value, $candidates, true)) {
                return;
            }
        }

        throw new AuthenticationException(
            'The token audience does not name this resource.',
            'claim_audience_mismatch'
        );
    }

    /**
     * Read a mapped claim without substituting a default.
     *
     * @param array<string, mixed> $claims Verified claims.
     * @param string               $purpose Claim-map purpose.
     */
    private function claim(array $claims, string $purpose): mixed
    {
        $name = $this->claimMap[$purpose] ?? null;

        if (null === $name || ! array_key_exists($name, $claims)) {
            return null;
        }

        return $claims[$name];
    }

    /**
     * Read a mapped claim as a trimmed, non-empty string.
     *
     * @param array<string, mixed> $claims Verified claims.
     * @param string               $purpose Claim-map purpose.
     */
    private function stringClaim(array $claims, string $purpose): ?string
    {
        $value = $this->claim($claims, $purpose);

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return ('' === $value) ? null : $value;
    }

    /**
     * Read a mapped claim as a list of strings.
     *
     * Accepts a JSON array or a delimited string, because OAuth `scope` is a
     * space-delimited string while custom role claims are usually arrays.
     *
     * @param array<string, mixed> $claims Verified claims.
     * @param string               $purpose Claim-map purpose.
     *
     * @return list<string>
     */
    private function stringList(array $claims, string $purpose): array
    {
        $value = $this->claim($claims, $purpose);

        if (is_string($value)) {
            $parts = preg_split('/[\s,]+/', trim($value));
            $value = (false === $parts) ? array() : $parts;
        }

        if (! is_array($value)) {
            return array();
        }

        $list = array();
        foreach ($value as $item) {
            if (is_string($item) && '' !== trim($item)) {
                $list[] = trim($item);
            }
        }

        return $list;
    }
}
