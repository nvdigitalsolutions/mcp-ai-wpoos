<?php

/**
 * Decision tree tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Ml\Algorithm;

use Nvoos\Core\Infrastructure\Ml\Algorithm\DecisionTree;
use PHPUnit\Framework\TestCase;

final class DecisionTreeTest extends TestCase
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

    public function test_learns_a_threshold_rule(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new DecisionTree(array('max_depth' => 3));
        $model->fit($samples, $labels);

        $this->assertEqualsWithDelta(1.0, $model->score($samples, $labels), 1.0e-9);
        $this->assertGreaterThan(0.0, $model->feature_importances()['x']);
    }

    public function test_probabilities_sum_to_one(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new DecisionTree(array('max_depth' => 3));
        $model->fit($samples, $labels);

        $probabilities = $model->predict_proba(array(array('x' => 5.0)));
        $this->assertEqualsWithDelta(1.0, array_sum($probabilities[0]), 1.0e-9);
    }

    public function test_export_import_round_trip(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new DecisionTree(array('max_depth' => 3));
        $model->fit($samples, $labels);

        $restored = DecisionTree::import($model->export());
        $this->assertSame($model->predict($samples), $restored->predict($samples));
    }
}
