<?php

/**
 * Logistic regression tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Ml\Algorithm;

use Nvoos\Core\Infrastructure\Ml\Algorithm\LogisticRegression;
use PHPUnit\Framework\TestCase;

final class LogisticRegressionTest extends TestCase
{
    /** @return array{0:list<array<string,float>>,1:list<int>} */
    private function dataset(): array
    {
        $samples = array();
        $labels  = array();
        for ($i = 0; $i < 20; ++$i) {
            $samples[] = array('x' => (float) $i);
            $labels[]  = $i < 10 ? 0 : 1;
        }

        return array($samples, $labels);
    }

    public function test_classifies_separable_data(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new LogisticRegression(array('max_iter' => 100, 'l2' => 0.1));
        $model->fit($samples, $labels);

        $this->assertGreaterThanOrEqual(0.95, $model->score($samples, $labels));
    }

    public function test_probabilities_sum_to_one(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new LogisticRegression(array('max_iter' => 100, 'l2' => 0.1));
        $model->fit($samples, $labels);

        $probabilities = $model->predict_proba(array(array('x' => 5.0)));
        $this->assertEqualsWithDelta(1.0, array_sum($probabilities[0]), 1.0e-9);
    }

    public function test_export_import_round_trip(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new LogisticRegression(array('max_iter' => 100, 'l2' => 0.1));
        $model->fit($samples, $labels);

        $restored = LogisticRegression::import($model->export());
        $this->assertSame($model->predict($samples), $restored->predict($samples));
    }
}
