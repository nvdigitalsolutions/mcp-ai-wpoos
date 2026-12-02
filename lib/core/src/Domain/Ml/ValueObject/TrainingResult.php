<?php

/**
 * Training result returned by the shared ML service.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

final class TrainingResult
{
    /**
     * @param array<string,float|int|null> $metrics  Metric results.
     * @param list<string>                 $warnings Non-fatal warnings.
     */
    public function __construct(
        public readonly ModelArtifact $model,
        public readonly array $metrics,
        public readonly array $warnings = array(),
        public readonly ?EvaluationReport $evaluation = null
    ) {
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'model'      => $this->model->toArray(),
            'metrics'    => $this->metrics,
            'warnings'   => $this->warnings,
            'evaluation' => $this->evaluation?->toArray(),
        );
    }
}
