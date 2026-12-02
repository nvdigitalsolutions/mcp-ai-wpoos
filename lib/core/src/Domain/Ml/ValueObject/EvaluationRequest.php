<?php

/**
 * Evaluation request for the shared ML service.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

use InvalidArgumentException;

final class EvaluationRequest
{
    /**
     * @param list<array<string,mixed>> $rows        Row maps.
     * @param list<string>              $featureKeys Explicit feature columns.
     */
    public function __construct(
        public readonly string $modelId,
        public readonly array $rows,
        public readonly string $target,
        public readonly array $featureKeys = array(),
        public readonly bool $calibration = false,
        public readonly ?MlBudget $budget = null
    ) {
        if (trim($this->modelId) === '') {
            throw new InvalidArgumentException('EvaluationRequest model id must not be empty.');
        }

        if ($this->rows === array()) {
            throw new InvalidArgumentException('EvaluationRequest requires at least one row.');
        }

        if (trim($this->target) === '') {
            throw new InvalidArgumentException('EvaluationRequest target must not be empty.');
        }
    }

    public function effectiveBudget(): MlBudget
    {
        return $this->budget ?? new MlBudget();
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'model_id'     => $this->modelId,
            'rows'         => $this->rows,
            'target'       => $this->target,
            'feature_keys' => $this->featureKeys,
            'calibration'  => $this->calibration,
            'budget'       => $this->budget?->toArray(),
        );
    }

    /** @param array<string,mixed> $data Serialised request. */
    public static function fromArray(array $data): self
    {
        $rows = array();
        if (isset($data['rows']) && is_array($data['rows'])) {
            foreach ($data['rows'] as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
        }

        $featureKeys = array();
        if (isset($data['feature_keys']) && is_array($data['feature_keys'])) {
            foreach ($data['feature_keys'] as $key) {
                $featureKeys[] = (string) $key;
            }
        }

        $budget = isset($data['budget']) && is_array($data['budget'])
            ? MlBudget::fromArray($data['budget'])
            : null;

        return new self(
            isset($data['model_id']) ? (string) $data['model_id'] : '',
            $rows,
            isset($data['target']) ? (string) $data['target'] : '',
            $featureKeys,
            ! empty($data['calibration']),
            $budget
        );
    }
}
