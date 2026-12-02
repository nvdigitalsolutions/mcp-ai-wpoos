<?php

/**
 * Naive Bayes tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Ml\Algorithm;

use Nvoos\Core\Infrastructure\Ml\Algorithm\NaiveBayes;
use PHPUnit\Framework\TestCase;

final class NaiveBayesTest extends TestCase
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
        $model = new NaiveBayes();
        $model->fit($samples, $labels);

        $this->assertGreaterThanOrEqual(0.9, $model->score($samples, $labels));
    }

    public function test_probabilities_are_valid(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new NaiveBayes();
        $model->fit($samples, $labels);

        $probabilities = $model->predict_proba(array(array('x' => 5.0)));
        $this->assertEqualsWithDelta(1.0, array_sum($probabilities[0]), 1.0e-9);
        foreach ($probabilities[0] as $probability) {
            $this->assertGreaterThanOrEqual(0.0, $probability);
            $this->assertLessThanOrEqual(1.0, $probability);
        }
    }

    public function test_zero_variance_does_not_produce_nan(): void
    {
        $model = new NaiveBayes();
        $model->fit(array(array('x' => 1.0), array('x' => 1.0)), array(0, 1));

        $probabilities = $model->predict_proba(array(array('x' => 1.0)));
        $this->assertFalse(is_nan($probabilities[0]['0']));
        $this->assertFalse(is_nan($probabilities[0]['1']));
    }

    public function test_export_import_round_trip(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new NaiveBayes();
        $model->fit($samples, $labels);

        $restored = NaiveBayes::import($model->export());
        $this->assertSame($model->predict($samples), $restored->predict($samples));
    }
}
