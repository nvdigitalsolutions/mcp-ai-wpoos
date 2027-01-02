<?php

/**
 * An immutable, content-addressed dataset version.
 *
 * A dataset is not "the current items" — it is a named manifest of item hashes
 * plus a schema hash. Adding, editing, or archiving an item therefore produces a
 * new version, and a run that names this version can always be re-derived. The
 * content hash is recomputed on construction, so a manifest that claims one hash
 * while listing another set of items cannot be instantiated.
 *
 * The tag is mutable by convention (`prod` may move); the hash is not. A run
 * records both, and {@see \Nvoos\Core\Domain\ValueObject\Eval\EvalRunRecord::pins()}
 * requires both to match.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

// phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames.evalFound -- False positive: PHP 8.0+ allows reserved keywords as namespace segments.
namespace Nvoos\Core\Domain\ValueObject\Eval;

use Nvoos\Core\Domain\Error\ValidationException;
use Nvoos\Core\Support\CanonicalJson;

final readonly class DatasetVersion
{
    public const SCHEMA = 'nvoos.eval.dataset-version.v1';

    private const HASH_PATTERN = '/^sha256:[a-f0-9]{64}$/';
    private const TAG_PATTERN  = '/^[a-z0-9][a-z0-9._-]{0,63}$/';

    /**
     * @param string       $tag         Version tag (e.g. `prod`, `2026-12-03.1`).
     * @param string       $schemaHash  Hash of the dataset item schema.
     * @param list<string> $itemHashes  Sorted, unique item content hashes.
     * @param string       $contentHash Hash over schema hash and item hashes.
     * @param string|null  $parentHash  Content hash of the previous version.
     * @param string       $createdAt   ISO 8601 timestamp.
     *
     * @throws \InvalidArgumentException When an invariant is broken.
     */
    public function __construct(
        public string $tag,
        public string $schemaHash,
        public array $itemHashes,
        public string $contentHash,
        public ?string $parentHash,
        public string $createdAt,
    ) {
        if (1 !== \preg_match(self::TAG_PATTERN, $tag)) {
            throw new \InvalidArgumentException(
                \sprintf(
                    'Dataset version tag "%s" must be 1–64 lowercase characters (a-z, 0-9, dot, underscore, dash).',
                    $tag
                )
            );
        }

        if (1 !== \preg_match(self::HASH_PATTERN, $schemaHash)) {
            throw new \InvalidArgumentException(
                'A dataset schema hash must be "sha256:" followed by 64 hex characters.'
            );
        }

        if (array() === $itemHashes) {
            throw new \InvalidArgumentException('A dataset version needs at least one item.');
        }

        $previous = null;

        foreach ($itemHashes as $hash) {
            if (! \is_string($hash) || 1 !== \preg_match(self::HASH_PATTERN, $hash)) {
                throw new \InvalidArgumentException('Every item hash must be "sha256:" followed by 64 hex characters.');
            }

            if (null !== $previous && \strcmp($previous, $hash) >= 0) {
                throw new \InvalidArgumentException('Item hashes must be sorted ascending and unique.');
            }

            $previous = $hash;
        }

        if (! \hash_equals(self::contentHashFor($schemaHash, $itemHashes), $contentHash)) {
            throw new \InvalidArgumentException('The dataset content hash does not match its schema hash and items.');
        }

        if (null !== $parentHash && 1 !== \preg_match(self::HASH_PATTERN, $parentHash)) {
            throw new \InvalidArgumentException('A parent hash must be "sha256:" followed by 64 hex characters.');
        }

        if ('' === \trim($createdAt)) {
            throw new \InvalidArgumentException('A dataset version needs a creation timestamp.');
        }
    }

    /**
     * Compute the content hash for a schema and item set.
     *
     * @param list<string> $itemHashes Sorted item hashes.
     */
    public static function contentHashFor(string $schemaHash, array $itemHashes): string
    {
        return 'sha256:' . \hash(
            'sha256',
            CanonicalJson::encode(
                array(
                    'schema'      => self::SCHEMA,
                    'schema_hash' => $schemaHash,
                    'item_hashes' => \array_values($itemHashes),
                )
            )
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'schema'       => self::SCHEMA,
            'tag'          => $this->tag,
            'schema_hash'  => $this->schemaHash,
            'item_hashes'  => $this->itemHashes,
            'content_hash' => $this->contentHash,
            'parent'       => $this->parentHash,
            'created_at'   => $this->createdAt,
        );
    }

    /**
     * @param array<mixed> $data Raw manifest.
     *
     * @throws ValidationException When the manifest does not match the contract.
     */
    public static function fromArray(array $data): self
    {
        if (self::SCHEMA !== ($data['schema'] ?? null)) {
            throw new ValidationException(
                'Dataset version failed validation.',
                array('schema' => array('Schema must be ' . self::SCHEMA . '.'))
            );
        }

        $itemHashes = $data['item_hashes'] ?? null;

        if (! \is_array($itemHashes)) {
            $itemHashes = array();
        }

        try {
            return new self(
                \is_string($data['tag'] ?? null) ? $data['tag'] : '',
                \is_string($data['schema_hash'] ?? null) ? $data['schema_hash'] : '',
                \array_values(\array_filter($itemHashes, 'is_string')),
                \is_string($data['content_hash'] ?? null) ? $data['content_hash'] : '',
                \is_string($data['parent'] ?? null) ? $data['parent'] : null,
                \is_string($data['created_at'] ?? null) ? $data['created_at'] : ''
            );
        } catch (\InvalidArgumentException $exception) {
            throw new ValidationException(
                'Dataset version failed validation.',
                array('$' => array($exception->getMessage()))
            );
        }
    }
}
