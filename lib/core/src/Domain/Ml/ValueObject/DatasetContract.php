<?php

/**
 * Declarative dataset contract.
 *
 * A contract states the population a model may be trained on — the required
 * fields, the label and its provenance, the entity and time keys, and a
 * minimum row count — then hashes itself together with the rows. A later
 * evidence record can therefore prove which population produced which
 * metrics.
 *
 * The contract validates; it does not throw. Callers decide whether a
 * violation is fatal (training does) or advisory (a drift report may not).
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

use InvalidArgumentException;
use Nvoos\Core\Domain\Ml\Service\CanonicalJson;

final class DatasetContract
{
    /**
     * Recognised label provenance.
     *
     * The set is closed on purpose: a typo in `label_source` would otherwise
     * silently weaken the contract, and a new capture path is a code change
     * (add a constant) rather than a configuration change.
     *
     * @var list<string>
     */
    public const LABEL_SOURCES = array('execution', 'human', 'import');

    private string $id;

    private int $version;

    /** @var array<string,mixed> */
    private array $population;

    private int $declared_rows;

    private ?string $label_source;

    private ?string $label_time_key;

    private ?string $entity_key;

    /** @var array<string,string> */
    private array $time_window;

    private ?string $content_hash;

    private string $created_at;

    private int|string|null $created_by;

    /**
     * @param array<string,mixed>  $population    Declarative population map.
     * @param array<string,string> $time_window   Observed window (`from`, `to`).
     */
    public function __construct(
        string $id,
        int $version,
        array $population,
        int $declared_rows = 0,
        ?string $label_source = null,
        ?string $label_time_key = null,
        ?string $entity_key = null,
        array $time_window = array(),
        ?string $content_hash = null,
        string $created_at = '',
        int|string|null $created_by = null
    ) {
        $id = trim($id);
        if ($id === '') {
            throw new InvalidArgumentException('DatasetContract id must not be empty.');
        }

        if ($version < 1) {
            throw new InvalidArgumentException('DatasetContract version must be >= 1.');
        }

        if ($population === array()) {
            throw new InvalidArgumentException('DatasetContract population must not be empty.');
        }

        if ($declared_rows < 0) {
            throw new InvalidArgumentException('DatasetContract declared rows must not be negative.');
        }

        if ($label_source !== null && ! in_array($label_source, self::LABEL_SOURCES, true)) {
            throw new InvalidArgumentException(
                'DatasetContract label source must be one of: ' . implode(', ', self::LABEL_SOURCES) . '.'
            );
        }

        $this->id            = $id;
        $this->version       = $version;
        $this->population    = $population;
        $this->declared_rows = $declared_rows;
        $this->label_source  = self::nullableString($label_source);
        $this->label_time_key = self::nullableString($label_time_key);
        $this->entity_key    = self::nullableString($entity_key);
        $this->time_window   = self::normaliseWindow($time_window);
        $this->content_hash  = self::nullableString($content_hash);
        $this->created_at    = $created_at !== '' ? $created_at : gmdate('c');
        $this->created_by    = $created_by;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function version(): int
    {
        return $this->version;
    }

    /** @return array<string,mixed> */
    public function population(): array
    {
        return $this->population;
    }

    public function declaredRows(): int
    {
        return $this->declared_rows;
    }

    public function labelSource(): ?string
    {
        return $this->label_source;
    }

    public function labelTimeKey(): ?string
    {
        return $this->label_time_key;
    }

    public function entityKey(): ?string
    {
        return $this->entity_key;
    }

    /** @return array<string,string> */
    public function timeWindow(): array
    {
        return $this->time_window;
    }

    public function contentHash(): ?string
    {
        return $this->content_hash;
    }

    public function createdAt(): string
    {
        return $this->created_at;
    }

    public function createdBy(): int|string|null
    {
        return $this->created_by;
    }

    public function target(): string
    {
        $target = $this->population['target'] ?? '';

        return is_string($target) ? trim($target) : '';
    }

    /** @return list<string> */
    public function requiredFields(): array
    {
        return self::stringList($this->population['required_fields'] ?? array());
    }

    /** @return list<string> */
    public function features(): array
    {
        return self::stringList($this->population['features'] ?? array());
    }

    public function minRows(): int
    {
        $min = $this->population['min_rows'] ?? 0;

        return is_numeric($min) ? max(0, (int) $min) : 0;
    }

    public function withContentHash(string $content_hash): self
    {
        return new self(
            $this->id,
            $this->version,
            $this->population,
            $this->declared_rows,
            $this->label_source,
            $this->label_time_key,
            $this->entity_key,
            $this->time_window,
            $content_hash,
            $this->created_at,
            $this->created_by
        );
    }

    /**
     * Hash the contract and the rows together.
     *
     * The stored `content_hash` is excluded from the input, so attaching the
     * hash with {@see self::withContentHash()} does not change the hash it
     * records. Re-hydrating a contract therefore reproduces the same value.
     *
     * @param list<array<string,mixed>> $rows Admitted rows.
     */
    public function hash(array $rows): string
    {
        $payload = $this->toArray();
        unset($payload['content_hash']);

        return CanonicalJson::hash(
            array(
                'contract' => $payload,
                'rows'     => array_values($rows),
            )
        );
    }

    /**
     * Validate a row population against the contract.
     *
     * Errors are `code:detail` strings so callers can assert on the code
     * without parsing prose. Per-field errors aggregate offending rows rather
     * than emitting one error per row, so a 10,000-row violation still
     * produces a readable report.
     *
     * @param list<array<string,mixed>> $rows Admitted rows.
     *
     * @return array{valid:bool, errors:list<string>, actual_rows:int}
     */
    public function validate(array $rows): array
    {
        $rows     = array_values($rows);
        $actual   = count($rows);
        $errors   = array();
        $required = $this->requiredFields();

        if ($this->declared_rows < 1) {
            $errors[] = 'declared_rows_missing';
        } elseif ($this->declared_rows !== $actual) {
            $errors[] = sprintf(
                'row_count_mismatch:declared=%d,actual=%d',
                $this->declared_rows,
                $actual
            );
        }

        $min_rows = $this->minRows();
        if ($min_rows > 0 && $actual < $min_rows) {
            $errors[] = sprintf('below_min_rows:min=%d,actual=%d', $min_rows, $actual);
        }

        foreach ($required as $field) {
            $missing_rows = array();
            $null_rows    = array();
            $missing      = 0;
            $nulls        = 0;

            foreach ($rows as $index => $row) {
                if (! is_array($row) || ! array_key_exists($field, $row)) {
                    ++$missing;
                    if (count($missing_rows) < 5) {
                        $missing_rows[] = (string) $index;
                    }
                    continue;
                }

                if ($row[$field] === null) {
                    ++$nulls;
                    if (count($null_rows) < 5) {
                        $null_rows[] = (string) $index;
                    }
                }
            }

            if ($missing > 0) {
                $errors[] = sprintf(
                    'missing_field:%s (rows %s; %d of %d)',
                    $field,
                    implode(',', $missing_rows),
                    $missing,
                    $actual
                );
            }

            if ($nulls > 0) {
                $errors[] = sprintf(
                    'null_field:%s (rows %s; %d of %d)',
                    $field,
                    implode(',', $null_rows),
                    $nulls,
                    $actual
                );
            }
        }

        $target = $this->target();
        if ($target !== '' && in_array($target, $this->features(), true)) {
            $errors[] = 'target_in_features:' . $target;
        }

        if ($target !== '') {
            if ($this->label_source === null) {
                $errors[] = 'label_source_missing';
            }

            if ($this->label_time_key === null) {
                $errors[] = 'label_time_key_missing';
            }
        }

        if ($this->content_hash !== null && $this->content_hash !== $this->hash($rows)) {
            $errors[] = 'content_hash_mismatch';
        }

        return array(
            'valid'       => $errors === array(),
            'errors'      => $errors,
            'actual_rows' => $actual,
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'id'              => $this->id,
            'version'         => $this->version,
            'population'      => $this->population,
            'declared_rows'   => $this->declared_rows,
            'label_source'    => $this->label_source,
            'label_time_key'  => $this->label_time_key,
            'entity_key'      => $this->entity_key,
            'time_window'     => $this->time_window,
            'content_hash'    => $this->content_hash,
            'created_at'      => $this->created_at,
            'created_by'      => $this->created_by,
        );
    }

    /**
     * @param array<string,mixed> $data Serialised contract.
     */
    public static function fromArray(array $data): self
    {
        $population = isset($data['population']) && is_array($data['population'])
            ? $data['population']
            : array();

        $time_window = array();
        if (isset($data['time_window']) && is_array($data['time_window'])) {
            foreach ($data['time_window'] as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $time_window[$key] = $value;
                }
            }
        }

        $created_by = null;
        if (isset($data['created_by']) && (is_int($data['created_by']) || is_string($data['created_by']))) {
            $created_by = $data['created_by'];
        }

        return new self(
            isset($data['id']) ? (string) $data['id'] : '',
            isset($data['version']) ? (int) $data['version'] : 1,
            $population,
            isset($data['declared_rows']) ? (int) $data['declared_rows'] : 0,
            self::resolveLabelSource($data, $population),
            self::resolveLabelTimeKey($data, $population),
            self::resolveEntityKey($data, $population),
            $time_window,
            isset($data['content_hash']) ? (string) $data['content_hash'] : null,
            isset($data['created_at']) ? (string) $data['created_at'] : '',
            $created_by
        );
    }

    /**
     * Resolve the label source from the record, then the population map.
     *
     * @param array<string,mixed> $data       Serialised contract.
     * @param array<string,mixed> $population Population map.
     */
    private static function resolveLabelSource(array $data, array $population): ?string
    {
        $value = $data['label_source'] ?? $population['label_source'] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Resolve the label time key from the record, then the population map.
     *
     * The population map carries a single `time_key` in the common case, so it
     * is the documented fallback when the label time is not stated separately.
     *
     * @param array<string,mixed> $data       Serialised contract.
     * @param array<string,mixed> $population Population map.
     */
    private static function resolveLabelTimeKey(array $data, array $population): ?string
    {
        $value = $data['label_time_key']
            ?? $population['label_time_key']
            ?? $population['time_key']
            ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @param array<string,mixed> $data       Serialised contract.
     * @param array<string,mixed> $population Population map.
     */
    private static function resolveEntityKey(array $data, array $population): ?string
    {
        $value = $data['entity_key'] ?? $population['entity_key'] ?? null;

        return is_string($value) ? $value : null;
    }

    private static function nullableString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param array<string,string> $window Candidate window.
     *
     * @return array<string,string>
     */
    private static function normaliseWindow(array $window): array
    {
        $normalised = array();
        foreach ($window as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $normalised[$key] = $value;
            }
        }

        return $normalised;
    }

    /**
     * @param mixed $value Candidate list.
     *
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return array();
        }

        $result = array();
        foreach ($value as $item) {
            if (is_string($item) && trim($item) !== '') {
                $result[] = trim($item);
            }
        }

        return array_values(array_unique($result));
    }
}
