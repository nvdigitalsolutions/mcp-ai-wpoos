<?php

/**
 * Linear regression tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Ml\Algorithm;

use Nvoos\Core\Infrastructure\Ml\Algorithm\LinearRegression;
use PHPUnit\Framework\TestCase;

final class LinearRegressionTest extends TestCase
{
    /** @return array{0:list<array<string,float>>,1:list<float>} */
    private function dataset(): array
    {
        $samples = array();
        $labels  = array();
        for ($i = 1; $i <= 20; ++$i) {
            $samples[] = array('x' => (float) $i);
            $labels[]  = 2.0 * $i + 1.0;
        }

        return array($samples, $labels);
    }

    public function test_fit_predict_and_score(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new LinearRegression();
        $model->fit($samples, $labels);

        $this->assertEqualsWithDelta(43.0, $model->predict(array(array('x' => 21.0)))[0], 1.0e-6);
        $this->assertEqualsWithDelta(1.0, $model->score($samples, $labels), 1.0e-9);
        $this->assertEqualsWithDelta(2.0, $model->coefficients()['x'], 1.0e-6);
        $this->assertEqualsWithDelta(1.0, $model->intercept(), 1.0e-6);
    }

    public function test_ridge_shrinks_coefficients(): void
    {
        list($samples, $labels) = $this->dataset();
        $plain = new LinearRegression();
        $ridge = new LinearRegression(array('ridge_lambda' => 100.0));
        $plain->fit($samples, $labels);
        $ridge->fit($samples, $labels);

        $this->assertLessThan($plain->coefficients()['x'], $ridge->coefficients()['x']);
    }

    public function test_export_import_round_trip(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new LinearRegression();
        $model->fit($samples, $labels);

        $restored = LinearRegression::import($model->export());
        $this->assertEqualsWithDelta(43.0, $restored->predict(array(array('x' => 21.0)))[0], 1.0e-6);
    }
}
