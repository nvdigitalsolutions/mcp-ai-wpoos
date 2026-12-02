<?php

/**
 * Prediction request for the shared ML service.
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

final class PredictionRequest
{
    /**
     * @param list<array<string,mixed>> $rows Row maps.
     */
    public function __construct(
        public readonly string $modelId,
        public readonly array $rows,
        public readonly bool $explain = false,
        public readonly ?float $threshold = null,
        public readonly bool $async = false,
        public readonly ?MlBudget $budget = null
    ) {
        if (trim($this->modelId) === '') {
            throw new InvalidArgumentException('PredictionRequest model id must not be empty.');
        }

        if ($this->rows === array()) {
            throw new InvalidArgumentException('PredictionRequest requires at least one row.');
        }

        if ($this->threshold !== null && ($this->threshold < 0.0 || $this->threshold > 1.0)) {
            throw new InvalidArgumentException('PredictionRequest threshold must be between 0 and 1.');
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
            'model_id'  => $this->modelId,
            'rows'      => $this->rows,
            'explain'   => $this->explain,
            'threshold' => $this->threshold,
            'async'     => $this->async,
            'budget'    => $this->budget?->toArray(),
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

        $budget = isset($data['budget']) && is_array($data['budget'])
            ? MlBudget::fromArray($data['budget'])
            : null;

        return new self(
            isset($data['model_id']) ? (string) $data['model_id'] : '',
            $rows,
            ! empty($data['explain']),
            isset($data['threshold']) ? (float) $data['threshold'] : null,
            ! empty($data['async']),
            $budget
        );
    }
}
