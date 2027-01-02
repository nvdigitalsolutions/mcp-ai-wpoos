<?php

/**
 * The pin a single eval run records.
 *
 * Decision D3: a run that cannot name its dataset version is not a comparable
 * run. This record carries the dataset tag and hash, the prompt version, the
 * provider and model, the decoding parameters, the judge mode, and the trace id
 * that ties the run to the audit chain.
 *
 * Decoding is a flat map of scalars and deliberately rejects floats: the same
 * canonical v1 constraint that governs the audit envelope governs a run record,
 * and a float that survives a platform change would make two runs incomparable.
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

final readonly class EvalRunRecord
{
    public const SCHEMA = 'nvoos.eval.run-record.v1';

    public const JUDGE_DETERMINISTIC = 'deterministic';
    public const JUDGE_LOCAL_LLM     = 'local_llm';
    public const JUDGE_NONE          = 'none';

    /** @var list<string> */
    private const JUDGES = array(self::JUDGE_DETERMINISTIC, self::JUDGE_LOCAL_LLM, self::JUDGE_NONE);

    private const HASH_PATTERN = '/^sha256:[a-f0-9]{64}$/';
    private const ID_PATTERN   = '/^[a-z0-9][a-z0-9._-]{2,63}$/';
    private const TAG_PATTERN  = '/^[a-z0-9][a-z0-9._-]{0,63}$/';

    /**
     * @param array<string, string|int|bool|null> $decoding Decoding parameters; floats rejected.
     *
     * @throws \InvalidArgumentException When a field is outside its domain.
     */
    public function __construct(
        public string $runId,
        public string $datasetTag,
        public string $datasetHash,
        public string $promptVersion,
        public string $provider,
        public string $model,
        public array $decoding,
        public string $judge,
        public int $repetitions,
        public string $startedAt,
        public ?string $traceId = null,
    ) {
        if (1 !== \preg_match(self::ID_PATTERN, $runId)) {
            throw new \InvalidArgumentException(
                \sprintf('Run id "%s" must be 3–64 lowercase characters (a-z, 0-9, dot, underscore, dash).', $runId)
            );
        }

        if (1 !== \preg_match(self::TAG_PATTERN, $datasetTag)) {
            throw new \InvalidArgumentException('A run needs a valid dataset tag.');
        }

        if (1 !== \preg_match(self::HASH_PATTERN, $datasetHash)) {
            throw new \InvalidArgumentException('A run needs a "sha256:" dataset hash.');
        }

        $requiredStrings = array(
            'prompt_version' => $promptVersion,
            'provider'       => $provider,
            'model'          => $model,
            'started_at'     => $startedAt,
        );

        foreach ($requiredStrings as $field => $value) {
            if ('' === \trim($value)) {
                throw new \InvalidArgumentException(\sprintf('Run field "%s" cannot be empty.', $field));
            }
        }

        if (! \in_array($judge, self::JUDGES, true)) {
            throw new \InvalidArgumentException(\sprintf('Unknown judge mode "%s".', $judge));
        }

        if ($repetitions < 1) {
            throw new \InvalidArgumentException('A run needs at least one repetition.');
        }

        foreach ($decoding as $key => $value) {
            if (! \is_string($key) || '' === \trim($key)) {
                throw new \InvalidArgumentException('Decoding keys must be non-empty strings.');
            }

            if (\is_float($value) || \is_array($value) || \is_object($value)) {
                throw new \InvalidArgumentException(
                    \sprintf('Decoding value "%s" must be a string, int, bool, or null.', $key)
                );
            }
        }

        if (null !== $traceId && '' === \trim($traceId)) {
            throw new \InvalidArgumentException('A trace id must be a non-empty string or null.');
        }
    }

    /**
     * Whether this run points at exactly the given dataset version.
     *
     * Both the tag and the hash must match: the tag names the moving label, the
     * hash names the immutable content.
     */
    public function pins(DatasetVersion $version): bool
    {
        return $this->datasetTag === $version->tag
            && \hash_equals($version->contentHash, $this->datasetHash);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'schema'         => self::SCHEMA,
            'run_id'         => $this->runId,
            'dataset'        => array(
                'tag'  => $this->datasetTag,
                'hash' => $this->datasetHash,
            ),
            'prompt_version' => $this->promptVersion,
            'provider'       => $this->provider,
            'model'          => $this->model,
            'decoding'       => $this->decoding,
            'judge'          => $this->judge,
            'repetitions'    => $this->repetitions,
            'started_at'     => $this->startedAt,
            'trace_id'       => $this->traceId,
        );
    }

    /**
     * @param array<mixed> $data Raw record.
     *
     * @throws ValidationException When the record does not match the contract.
     */
    public static function fromArray(array $data): self
    {
        if (self::SCHEMA !== ($data['schema'] ?? null)) {
            throw new ValidationException(
                'Eval run record failed validation.',
                array('schema' => array('Schema must be ' . self::SCHEMA . '.'))
            );
        }

        $dataset  = $data['dataset'] ?? null;
        $decoding = $data['decoding'] ?? null;

        if (! \is_array($dataset)) {
            $dataset = array();
        }

        if (! \is_array($decoding)) {
            $decoding = array();
        }

        /** @var array<string, string|int|bool|null> $decoding */
        $decoding = \array_filter(
            $decoding,
            static fn (mixed $value): bool => \is_string($value)
                || \is_int($value)
                || \is_bool($value)
                || null === $value
        );

        try {
            return new self(
                \is_string($data['run_id'] ?? null) ? $data['run_id'] : '',
                \is_string($dataset['tag'] ?? null) ? $dataset['tag'] : '',
                \is_string($dataset['hash'] ?? null) ? $dataset['hash'] : '',
                \is_string($data['prompt_version'] ?? null) ? $data['prompt_version'] : '',
                \is_string($data['provider'] ?? null) ? $data['provider'] : '',
                \is_string($data['model'] ?? null) ? $data['model'] : '',
                $decoding,
                \is_string($data['judge'] ?? null) ? $data['judge'] : '',
                \is_int($data['repetitions'] ?? null) ? $data['repetitions'] : 0,
                \is_string($data['started_at'] ?? null) ? $data['started_at'] : '',
                \is_string($data['trace_id'] ?? null) ? $data['trace_id'] : null
            );
        } catch (\InvalidArgumentException $exception) {
            throw new ValidationException(
                'Eval run record failed validation.',
                array('$' => array($exception->getMessage()))
            );
        }
    }
}
