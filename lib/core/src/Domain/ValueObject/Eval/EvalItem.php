<?php

/**
 * One validated eval item.
 *
 * The envelope is deliberately generic: `input` and `expected_output` are
 * flow-specific objects validated by a composed schema, while `split` and
 * `provenance` are universal. Provenance is required because an item that
 * cannot name its source cannot be audited or re-derived.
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

use Nvoos\Core\Support\CanonicalJson;

final readonly class EvalItem
{
    public const SPLIT_TRAIN   = 'train';
    public const SPLIT_DEV     = 'dev';
    public const SPLIT_HOLDOUT = 'holdout';

    /**
     * @param array<string, mixed> $input          Flow-specific input object.
     * @param array<string, mixed> $expectedOutput Flow-specific expected output object.
     * @param string               $split          One of the SPLIT_* constants.
     * @param array<string, mixed> $provenance     Source, source id, timestamp, and scrub flag.
     * @param array<string, mixed> $metadata       Additional non-scored metadata.
     * @param string|null          $rubricVersion  Rubric version used to judge the item.
     *
     * @throws \InvalidArgumentException When an invariant is broken.
     */
    public function __construct(
        public string $id,
        public array $input,
        public array $expectedOutput,
        public string $split,
        public array $provenance,
        public array $metadata = array(),
        public ?string $rubricVersion = null,
    ) {
        if (1 !== \preg_match('/^[a-z0-9][a-z0-9-]{2,63}$/', $id)) {
            throw new \InvalidArgumentException(
                \sprintf('Eval item id "%s" must be 3–64 lowercase characters (a-z, 0-9, dash).', $id)
            );
        }

        if (array() === $input) {
            throw new \InvalidArgumentException('Eval item input cannot be empty.');
        }

        if (array() === $expectedOutput) {
            throw new \InvalidArgumentException('Eval item expected output cannot be empty.');
        }

        if (! \in_array($split, array(self::SPLIT_TRAIN, self::SPLIT_DEV, self::SPLIT_HOLDOUT), true)) {
            throw new \InvalidArgumentException(\sprintf('Unknown eval split "%s".', $split));
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'id'              => $this->id,
            'input'           => $this->input,
            'expected_output' => $this->expectedOutput,
            'split'           => $this->split,
            'provenance'      => $this->provenance,
            'metadata'        => $this->metadata,
            'rubric_version'  => $this->rubricVersion,
        );
    }

    /**
     * Content-addressed identity for dataset versioning.
     *
     * Covers input and expected output only — the same identity the dataset
     * compiler dedupes on. Metadata and split are deliberately excluded: moving
     * an item between splits or adding a tag must not create a new dataset
     * version, but changing what the model is asked or what counts as correct
     * must.
     *
     * Floats are normalised to a round-trippable string first, because
     * canonical v1 JSON rejects them and an eval input may legitimately carry
     * a temperature or a score.
     */
    public function contentHash(): string
    {
        return 'sha256:' . \hash(
            'sha256',
            CanonicalJson::encode(
                array(
                    'input'           => $this->normalise($this->input),
                    'expected_output' => $this->normalise($this->expectedOutput),
                )
            )
        );
    }

    /**
     * @param mixed $value Payload sub-tree.
     *
     * @return mixed
     */
    private function normalise(mixed $value): mixed
    {
        if (\is_float($value)) {
            return 'float:' . \sprintf('%.17g', $value);
        }

        if (\is_array($value)) {
            $out = array();

            foreach ($value as $key => $item) {
                $out[ $key ] = $this->normalise($item);
            }

            return $out;
        }

        return $value;
    }
}
