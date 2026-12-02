<?php

/**
 * Chunked prediction with a progress callback.
 *
 * A partial batch is never reported as complete: on the first error the
 * successful prefix is returned together with the exception.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use Nvoos\Core\Domain\Contract\ClassifierInterface;
use Nvoos\Core\Domain\Contract\EstimatorInterface;
use Throwable;

final class BatchPredictor
{
    /**
     * @param list<array<string,float|int>>             $samples  Samples.
     * @param (callable(int,int):void)|null             $progress Progress callback.
     *
     * @return array{
     *     predictions:list<int|float|string>,
     *     probabilities:list<array<string,float>>,
     *     processed:int,
     *     error:Throwable|null
     * }
     */
    public function predict(
        EstimatorInterface $estimator,
        array $samples,
        int $chunkSize = 1000,
        ?callable $progress = null
    ): array {
        $predictions   = array();
        $probabilities = array();
        $processed     = 0;
        $total         = count($samples);

        foreach (array_chunk($samples, max(1, $chunkSize)) as $chunk) {
            try {
                $chunk_predictions = $estimator->predict($chunk);
                foreach ($chunk_predictions as $prediction) {
                    $predictions[] = $prediction;
                }

                if ($estimator instanceof ClassifierInterface) {
                    $chunk_probabilities = $estimator->predictProba($chunk);
                    foreach ($chunk_probabilities as $row) {
                        $probabilities[] = $row;
                    }
                }

                $processed += count($chunk);
                if ($progress !== null) {
                    $progress($processed, $total);
                }
            } catch (Throwable $exception) {
                return array(
                    'predictions'   => $predictions,
                    'probabilities' => $probabilities,
                    'processed'     => $processed,
                    'error'         => $exception,
                );
            }
        }

        return array(
            'predictions'   => $predictions,
            'probabilities' => $probabilities,
            'processed'     => $processed,
            'error'         => null,
        );
    }
}
