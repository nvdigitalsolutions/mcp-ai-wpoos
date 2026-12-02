<?php

/**
 * Random forest tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Ml\Algorithm;

use Nvoos\Core\Infrastructure\Ml\Algorithm\RandomForest;
use PHPUnit\Framework\TestCase;

final class RandomForestTest extends TestCase
{
    /** @return array{0:list<array<string,float>>,1:list<int>} */
    private function dataset(): array
    {
        $samples = array();
        $labels  = array();
        for ($i = 0; $i < 40; ++$i) {
            $samples[] = array('x' => (float) $i, 'y' => (float) ($i % 3));
            $labels[]  = $i < 20 ? 0 : 1;
        }

        return array($samples, $labels);
    }

    public function test_classifies_and_reports_oob(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new RandomForest(array('n_estimators' => 12, 'max_depth' => 4, 'seed' => 42));
        $model->fit($samples, $labels);

        $this->assertGreaterThanOrEqual(0.9, $model->score($samples, $labels));
        $this->assertNotNull($model->oob_score());
    }

    public function test_same_seed_is_deterministic(): void
    {
        list($samples, $labels) = $this->dataset();
        $left  = new RandomForest(array('n_estimators' => 8, 'max_depth' => 3, 'seed' => 9));
        $right = new RandomForest(array('n_estimators' => 8, 'max_depth' => 3, 'seed' => 9));
        $left->fit($samples, $labels);
        $right->fit($samples, $labels);

        $this->assertSame($left->predict($samples), $right->predict($samples));
    }

    public function test_export_import_round_trip(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new RandomForest(array('n_estimators' => 6, 'max_depth' => 3, 'seed' => 42));
        $model->fit($samples, $labels);

        $restored = RandomForest::import($model->export());
        $this->assertSame($model->predict($samples), $restored->predict($samples));
    }
}
