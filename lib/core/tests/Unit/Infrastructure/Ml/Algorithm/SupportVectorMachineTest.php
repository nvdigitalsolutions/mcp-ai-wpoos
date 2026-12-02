<?php

/**
 * Support vector machine tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Ml\Algorithm;

use Nvoos\Core\Infrastructure\Ml\Algorithm\SupportVectorMachine;
use PHPUnit\Framework\TestCase;

final class SupportVectorMachineTest extends TestCase
{
    /** @return array{0:list<array<string,float>>,1:list<int>} */
    private function dataset(): array
    {
        $samples = array();
        $labels  = array();
        for ($i = 1; $i <= 10; ++$i) {
            $samples[] = array('x' => (float) (-$i));
            $labels[]  = 0;
            $samples[] = array('x' => (float) $i);
            $labels[]  = 1;
        }

        return array($samples, $labels);
    }

    public function test_separates_linear_data(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new SupportVectorMachine(array('C' => 1.0, 'max_iter' => 200, 'seed' => 42));
        $model->fit($samples, $labels);

        $this->assertGreaterThanOrEqual(0.9, $model->score($samples, $labels));
        $this->assertGreaterThan(0, $model->support_vector_count());
    }

    public function test_export_import_round_trip(): void
    {
        list($samples, $labels) = $this->dataset();
        $model = new SupportVectorMachine(array('C' => 1.0, 'max_iter' => 200, 'seed' => 42));
        $model->fit($samples, $labels);

        $restored = SupportVectorMachine::import($model->export());
        $this->assertSame($model->predict($samples), $restored->predict($samples));
    }
}
