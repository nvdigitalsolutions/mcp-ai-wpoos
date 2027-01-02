<?php

/**
 * Validates a raw eval item and builds an {@see EvalItem}.
 *
 * Validation collects field errors rather than failing on the first one, so a
 * dataset import can report everything wrong with an item in one pass. Unknown
 * top-level or provenance keys are rejected: silent field drift is how a
 * dataset stops matching its schema.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

// phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames.evalFound -- False positive: PHP 8.0+ allows reserved keywords as namespace segments.
namespace Nvoos\Core\Domain\Service\Eval;

use Nvoos\Core\Domain\Error\ValidationException;
use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;

final class EvalItemValidator
{
    /** @var list<string> */
    private const ITEM_KEYS = array(
        'id',
        'input',
        'expected_output',
        'split',
        'provenance',
        'metadata',
        'rubric_version',
    );

    /** @var list<string> */
    private const PROVENANCE_KEYS = array(
        'source',
        'source_id',
        'source_trace_id',
        'created_at',
        'pii_scrubbed',
    );

    /** @var list<string> */
    private const SOURCES = array('langsmith', 'otel', 'chat', 'annotation', 'failure_replay', 'synthetic');

    /** @var list<string> */
    private const SPLITS = array(EvalItem::SPLIT_TRAIN, EvalItem::SPLIT_DEV, EvalItem::SPLIT_HOLDOUT);

    /**
     * @param array<mixed> $data Raw decoded item.
     *
     * @throws ValidationException When the item does not match the contract.
     */
    public static function fromArray(array $data): EvalItem
    {
        $errors = array();

        foreach (\array_keys($data) as $key) {
            if (! \is_string($key) || ! \in_array($key, self::ITEM_KEYS, true)) {
                $errors['$'][] = \sprintf('Unknown item key "%s".', (string) $key);
            }
        }

        $id = $data['id'] ?? null;
        if (! \is_string($id) || 1 !== \preg_match('/^[a-z0-9][a-z0-9-]{2,63}$/', $id)) {
            $errors['id'][] = 'Id must be 3–64 lowercase characters (a-z, 0-9, dash).';
        }

        $input = $data['input'] ?? null;
        if (! \is_array($input) || array() === $input) {
            $errors['input'][] = 'Input must be a non-empty object.';
        }

        $expected = $data['expected_output'] ?? null;
        if (! \is_array($expected) || array() === $expected) {
            $errors['expected_output'][] = 'Expected output must be a non-empty object.';
        }

        $split = $data['split'] ?? null;
        if (! \is_string($split) || ! \in_array($split, self::SPLITS, true)) {
            $errors['split'][] = 'Split must be train, dev, or holdout.';
        }

        $provenance = $data['provenance'] ?? null;
        if (! \is_array($provenance)) {
            $errors['provenance'][] = 'Provenance must be an object.';
        } else {
            self::validateProvenance($provenance, $errors);
        }

        $metadata = $data['metadata'] ?? array();
        if (! \is_array($metadata)) {
            $errors['metadata'][] = 'Metadata must be an object.';
        }

        $rubric = $data['rubric_version'] ?? null;
        if (null !== $rubric && (! \is_string($rubric) || '' === \trim($rubric))) {
            $errors['rubric_version'][] = 'Rubric version must be a non-empty string.';
        }

        if (array() !== $errors) {
            throw new ValidationException('Eval item failed validation.', $errors);
        }

        if (
            ! \is_string($id)
            || ! \is_array($input)
            || ! \is_array($expected)
            || ! \is_string($split)
            || ! \is_array($provenance)
        ) {
            throw new ValidationException(
                'Eval item failed validation.',
                array('$' => array('Item could not be parsed after validation.'))
            );
        }

        return new EvalItem(
            $id,
            $input,
            $expected,
            $split,
            $provenance,
            \is_array($metadata) ? $metadata : array(),
            \is_string($rubric) ? $rubric : null
        );
    }

    /**
     * @param array<mixed>                $provenance Raw provenance object.
     * @param array<string, list<string>> $errors     Accumulated errors.
     */
    private static function validateProvenance(array $provenance, array &$errors): void
    {
        foreach (\array_keys($provenance) as $key) {
            if (! \is_string($key) || ! \in_array($key, self::PROVENANCE_KEYS, true)) {
                $errors['provenance'][] = \sprintf('Unknown provenance key "%s".', (string) $key);
            }
        }

        $source = $provenance['source'] ?? null;
        if (! \is_string($source) || ! \in_array($source, self::SOURCES, true)) {
            $errors['provenance.source'][] = 'Source must be one of: ' . \implode(', ', self::SOURCES) . '.';
        }

        $sourceId = $provenance['source_id'] ?? null;
        if (! \is_string($sourceId) || '' === \trim($sourceId)) {
            $errors['provenance.source_id'][] = 'Source id must be a non-empty string.';
        }

        $createdAt = $provenance['created_at'] ?? null;
        if (! \is_string($createdAt) || ! self::isDate($createdAt)) {
            $errors['provenance.created_at'][] = 'Created at must be an ISO 8601 date-time.';
        }

        if (! \array_key_exists('pii_scrubbed', $provenance) || ! \is_bool($provenance['pii_scrubbed'])) {
            $errors['provenance.pii_scrubbed'][] = 'PII scrubbed must be a boolean.';
        }
    }

    private static function isDate(string $value): bool
    {
        try {
            new \DateTimeImmutable($value);
        } catch (\Exception) {
            return false;
        }

        return true;
    }
}
