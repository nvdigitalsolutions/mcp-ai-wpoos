<?php

/**
 * K-means tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Ml\Algorithm;

use Nvoos\Core\Infrastructure\Ml\Algorithm\KMeans;
use PHPUnit\Framework\TestCase;

final class KMeansTest extends TestCase
{
    /** @return array{0:list<array<string,float>>,1:int,2:int} */
    private function blobs(): array
    {
        $a = array();
        $b = array();
        for ($i = 0; $i < 10; ++$i) {
            $a[] = array('x' => $i * 0.01, 'y' => $i * 0.01);
            $b[] = array('x' => 10.0 + $i * 0.01, 'y' => 10.0 + $i * 0.01);
        }

        return array(array_merge($a, $b), count($a), count($b));
    }

    public function test_recovers_separated_clusters(): void
    {
        list($points, $left_count, $right_count) = $this->blobs();
        $model = new KMeans(array('k' => 2, 'seed' => 42));
        $model->fit($points);

        $assignments = $model->predict($points);
        $first       = $assignments[0];

        for ($i = 0; $i < $left_count; ++$i) {
            $this->assertSame($first, $assignments[$i]);
        }
        for ($i = $left_count; $i < $left_count + $right_count; ++$i) {
            $this->assertNotSame($first, $assignments[$i]);
        }

        $this->assertGreaterThan(0.0, $model->get_inertia());
        $this->assertCount(2, $model->get_centroids());
    }

    public function test_same_seed_is_deterministic(): void
    {
        list($points) = $this->blobs();
        $left  = new KMeans(array('k' => 2, 'seed' => 7));
        $right = new KMeans(array('k' => 2, 'seed' => 7));
        $left->fit($points);
        $right->fit($points);

        $this->assertSame($left->predict($points), $right->predict($points));
    }

    public function test_export_import_round_trip(): void
    {
        list($points) = $this->blobs();
        $model = new KMeans(array('k' => 2, 'seed' => 42));
        $model->fit($points);

        $restored = KMeans::import($model->export());
        $this->assertSame($model->predict($points), $restored->predict($points));
    }
}
