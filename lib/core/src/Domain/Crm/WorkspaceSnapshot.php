<?php

/**
 * A portable CRM workspace bundle.
 *
 * Schema 1 carries the configuration, not the data: no credentials, no PII, no
 * message bodies, no recipients, no consent records. The constructor refuses a
 * bundle that contains a secret-looking key anywhere in its tree, so a bundle
 * is safe to hand to another install by construction.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use DateTimeImmutable;
use InvalidArgumentException;

final class WorkspaceSnapshot
{
    public const SCHEMA_VERSION = 1;
    public const KIND           = 'nvoos-crm-workspace';

    /** Sections an export may carry. */
    public const INCLUDED_SECTIONS = array(
        'settings',
        'business_profile',
        'icp_profiles',
        'sequences',
        'workflows',
        'templates',
        'schedules',
        'presets',
        'segments',
        'tags',
        'campaigns',
        'toggles',
    );

    /** Sections that are never exported, even if a caller passes them. */
    public const EXCLUDED_SECTIONS = array(
        'credentials',
        'api_keys',
        'messages',
        'recipients',
        'suppression',
        'consent',
        'audit_logs',
    );

    /** Keys that mark a secret; case-insensitive, matched as a substring. */
    public const FORBIDDEN_KEY_PARTS = array(
        'api_key',
        'apikey',
        'password',
        'secret',
        'token',
        'credential',
        'private_key',
        'client_secret',
    );

    public const REDACTED = '[redacted]';

    /**
     * @param array<string, mixed> $sections Included sections.
     */
    public function __construct(
        public readonly array $sections,
        public readonly ?DateTimeImmutable $exportedAt = null,
    ) {
        foreach (array_keys($sections) as $name) {
            if (! in_array($name, self::INCLUDED_SECTIONS, true)) {
                throw new InvalidArgumentException(sprintf('Section "%s" is not exportable.', $name));
            }
        }

        $secret = self::secretPath($sections);

        if (null !== $secret) {
            throw new InvalidArgumentException(sprintf('The bundle contains a secret at "%s".', $secret));
        }
    }

    /**
     * Build an export: keep only the included sections and redact secrets.
     *
     * @param array<string, mixed> $sections Raw sections.
     */
    public static function export(array $sections, ?DateTimeImmutable $exportedAt = null): self
    {
        $kept = array();

        foreach (self::INCLUDED_SECTIONS as $name) {
            if (array_key_exists($name, $sections)) {
                $kept[ $name ] = self::redact($sections[ $name ]);
            }
        }

        return new self($kept, $exportedAt ?? new DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }

    /**
     * Validate a stored bundle.
     *
     * @param array<string, mixed> $bundle Stored bundle.
     */
    public static function fromArray(array $bundle): self
    {
        if (self::KIND !== ( $bundle['kind'] ?? '' )) {
            throw new InvalidArgumentException('The bundle kind is not a CRM workspace.');
        }

        if (self::SCHEMA_VERSION !== (int) ( $bundle['schema_version'] ?? 0 )) {
            throw new InvalidArgumentException('Unsupported workspace schema version.');
        }

        $sections = isset($bundle['sections']) && is_array($bundle['sections']) ? $bundle['sections'] : array();

        $exportedAt = null;

        if (isset($bundle['exported_at']) && is_string($bundle['exported_at']) && '' !== $bundle['exported_at']) {
            try {
                $exportedAt = new DateTimeImmutable($bundle['exported_at']);
            } catch (\Exception $exception) {
                $exportedAt = null;
            }
        }

        return new self($sections, $exportedAt);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'kind'           => self::KIND,
            'schema_version' => self::SCHEMA_VERSION,
            'exported_at'    => null !== $this->exportedAt
                ? $this->exportedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
                : null,
            'sections'       => $this->sections,
        );
    }

    /**
     * The path of the first secret-looking key, or null.
     *
     * @param array<mixed, mixed> $value Value to scan.
     */
    public static function secretPath(array $value, string $prefix = ''): ?string
    {
        foreach ($value as $key => $child) {
            // A redacted value is the marker we wrote; it is not a secret.
            if (self::REDACTED === $child) {
                continue;
            }

            $path = '' === $prefix ? (string) $key : $prefix . '.' . $key;
            $name = strtolower((string) $key);

            foreach (self::FORBIDDEN_KEY_PARTS as $part) {
                if (str_contains($name, $part)) {
                    return $path;
                }
            }

            if (is_array($child)) {
                $found = self::secretPath($child, $path);

                if (null !== $found) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * Recursively replace secret-looking keys with the redaction marker.
     *
     * @param mixed $value Value to redact.
     * @return mixed
     */
    public static function redact(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $clean = array();

        foreach ($value as $key => $child) {
            $name = strtolower((string) $key);
            $secret = false;

            foreach (self::FORBIDDEN_KEY_PARTS as $part) {
                if (str_contains($name, $part)) {
                    $secret = true;
                    break;
                }
            }

            $clean[ $key ] = $secret ? self::REDACTED : self::redact($child);
        }

        return $clean;
    }
}
