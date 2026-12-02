<?php

/**
 * Prediction result returned by the shared ML service.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

final class PredictionResult
{
    /**
     * @param list<int|float|string>       $predictions   Predicted labels or values.
     * @param list<array<string,float>>    $probabilities Class probabilities, when available.
     * @param array<string,mixed>          $explanations  Optional explanation payload.
     * @param list<string>                 $warnings      Non-fatal warnings.
     */
    public function __construct(
        public readonly ModelArtifact $model,
        public readonly array $predictions,
        public readonly array $probabilities = array(),
        public readonly array $explanations = array(),
        public readonly array $warnings = array()
    ) {
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'model'         => array(
                'id'        => $this->model->id(),
                'algorithm' => $this->model->algorithm(),
                'version'   => $this->model->version(),
            ),
            'predictions'   => $this->predictions,
            'probabilities' => $this->probabilities,
            'explanations'  => $this->explanations,
            'warnings'      => $this->warnings,
        );
    }
}
