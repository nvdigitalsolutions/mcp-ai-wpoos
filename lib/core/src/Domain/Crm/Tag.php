<?php

/**
 * A CRM tag.
 *
 * The slug is the identity and the label is display text. Normalisation is
 * deliberately narrow — lowercase, digits and hyphens, at most 64 characters —
 * so a rename that does not migrate the slug cannot silently fork the tag.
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

final class Tag
{
    public const MAX_SLUG  = 64;
    public const MAX_LABEL = 120;

    public function __construct(
        public readonly string $slug,
        public readonly string $label,
        public readonly ?DateTimeImmutable $createdAt = null,
    ) {
        if ('' === $slug || strlen($slug) > self::MAX_SLUG || 1 !== preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) {
            throw new InvalidArgumentException('A tag slug must be lowercase letters, digits and hyphens (max 64).');
        }

        if ('' === trim($label) || strlen($label) > self::MAX_LABEL) {
            throw new InvalidArgumentException('A tag label must be non-empty and at most 120 characters.');
        }
    }

    /**
     * @param array<string, mixed> $row Stored fields.
     */
    public static function fromArray(array $row): self
    {
        $created = null;

        if (isset($row['created_at']) && is_string($row['created_at']) && '' !== $row['created_at']) {
            try {
                $created = new DateTimeImmutable($row['created_at']);
            } catch (\Exception $exception) {
                $created = null;
            }
        }

        return new self(
            (string) ( $row['slug'] ?? '' ),
            (string) ( $row['label'] ?? '' ),
            $created
        );
    }

    public static function slugify(string $value): string
    {
        $slug = strtolower(trim($value));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');

        return substr($slug, 0, self::MAX_SLUG);
    }

    public function withLabel(string $label): self
    {
        return new self($this->slug, $label, $this->createdAt);
    }

    public function withSlug(string $slug): self
    {
        return new self($slug, $this->label, $this->createdAt);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'slug'       => $this->slug,
            'label'      => $this->label,
            'created_at' => null !== $this->createdAt
                ? $this->createdAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
                : null,
        );
    }
}
