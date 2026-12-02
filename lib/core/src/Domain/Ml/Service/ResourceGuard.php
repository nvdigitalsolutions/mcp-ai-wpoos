<?php

/**
 * Pre-allocation resource checks for ML work.
 *
 * Refusing an oversized request is cheaper than an OOM that kills the worker.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Exception\ResourceLimitException;
use Nvoos\Core\Domain\Ml\ValueObject\MlBudget;

final class ResourceGuard
{
    /**
     * @param list<array<string,mixed>> $rows   Training rows.
     * @param array<string,mixed>       $params Hyperparameters.
     */
    public function assertTraining(array $rows, int $featureCount, array $params, MlBudget $budget): void
    {
        $this->assertRows(count($rows), $budget);
        $this->assertFeatures($featureCount, $budget);

        $trees = $params['n_estimators'] ?? $params['trees'] ?? null;
        if ($trees !== null && (int) $trees > $budget->maxTrees) {
            throw new ResourceLimitException(
                'trees',
                $budget->maxTrees,
                (int) $trees,
                'Reduce the forest size or increase the budget.'
            );
        }

        if (isset($params['max_depth']) && (int) $params['max_depth'] > $budget->maxDepth) {
            throw new ResourceLimitException(
                'max_depth',
                $budget->maxDepth,
                (int) $params['max_depth'],
                'Reduce the tree depth or increase the budget.'
            );
        }

        if (isset($params['timeout']) && (int) $params['timeout'] > $budget->maxSeconds) {
            throw new ResourceLimitException(
                'seconds',
                $budget->maxSeconds,
                (int) $params['timeout'],
                'Reduce the requested timeout or increase the budget.'
            );
        }
    }

    public function assertPrediction(int $rowCount, int $featureCount, MlBudget $budget): void
    {
        $this->assertRows($rowCount, $budget);
        $this->assertFeatures($featureCount, $budget);
    }

    public function assertPayload(int $bytes, MlBudget $budget): void
    {
        if ($bytes > $budget->maxPayloadBytes) {
            throw new ResourceLimitException(
                'payload_bytes',
                $budget->maxPayloadBytes,
                $bytes,
                'Reduce the model size or use a linear model.'
            );
        }
    }

    private function assertRows(int $rowCount, MlBudget $budget): void
    {
        if ($rowCount > $budget->maxRows) {
            throw new ResourceLimitException(
                'rows',
                $budget->maxRows,
                $rowCount,
                'Chunk the training data or increase the budget.'
            );
        }
    }

    private function assertFeatures(int $featureCount, MlBudget $budget): void
    {
        if ($featureCount > $budget->maxFeatures) {
            throw new ResourceLimitException(
                'features',
                $budget->maxFeatures,
                $featureCount,
                'Drop unused features or increase the budget.'
            );
        }
    }
}
