<?php

/**
 * Batch predictor tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Contract\ClassifierInterface;
use Nvoos\Core\Domain\Contract\EstimatorInterface;
use Nvoos\Core\Domain\Ml\Service\BatchPredictor;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BatchPredictorTest extends TestCase
{
    public function test_classifier_predictions_and_probabilities_are_chunked(): void
    {
        $estimator = new class implements ClassifierInterface {
            public function fit(array $samples, array $labels = array()): self
            {
                return $this;
            }

            /** @return list<int|float|string> */
            public function predict(array $samples): array
            {
                return array_values(array_fill(0, count($samples), 1));
            }

            /** @return list<array<string,float>> */
            public function predictProba(array $samples): array
            {
                $rows = array();
                foreach ($samples as $sample) {
                    $rows[] = array('0' => 0.2, '1' => 0.8);
                }

                return $rows;
            }

            public function score(array $samples, array $labels): float
            {
                return 1.0;
            }

            /** @return array<string,mixed> */
            public function getParams(): array
            {
                return array();
            }

            /** @param array<string,mixed> $params */
            public function setParams(array $params): self
            {
                return $this;
            }

            public function isFitted(): bool
            {
                return true;
            }
        };

        $result = (new BatchPredictor())->predict(
            $estimator,
            array(array('x' => 1.0), array('x' => 2.0), array('x' => 3.0)),
            2
        );

        $this->assertNull($result['error']);
        $this->assertSame(3, $result['processed']);
        $this->assertCount(3, $result['predictions']);
        $this->assertCount(3, $result['probabilities']);
        $this->assertSame(array('0' => 0.2, '1' => 0.8), $result['probabilities'][0]);
    }

    public function test_partial_prefix_is_returned_on_error(): void
    {
        $estimator = new class implements EstimatorInterface {
            public function fit(array $samples, array $labels = array()): self
            {
                return $this;
            }

            /** @return list<int|float|string> */
            public function predict(array $samples): array
            {
                if (($samples[0]['x'] ?? 0.0) > 1.0) {
                    throw new RuntimeException('Synthetic prediction failure.');
                }

                return array(1);
            }

            public function score(array $samples, array $labels): float
            {
                return 1.0;
            }

            /** @return array<string,mixed> */
            public function getParams(): array
            {
                return array();
            }

            /** @param array<string,mixed> $params */
            public function setParams(array $params): self
            {
                return $this;
            }

            public function isFitted(): bool
            {
                return true;
            }
        };

        $result = (new BatchPredictor())->predict(
            $estimator,
            array(array('x' => 1.0), array('x' => 2.0)),
            1
        );

        $this->assertNotNull($result['error']);
        $this->assertSame(1, $result['processed']);
        $this->assertSame(array(1), $result['predictions']);
    }
}
