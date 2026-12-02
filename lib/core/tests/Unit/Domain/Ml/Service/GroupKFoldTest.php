<?php

/**
 * Group K-fold tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Service\GroupKFold;
use PHPUnit\Framework\TestCase;

final class GroupKFoldTest extends TestCase
{
    public function test_train_test_keeps_groups_whole(): void
    {
        $rows = $this->rows();
        list($train, $test) = GroupKFold::trainTest($rows, 'g', 0.4, 42);

        $train_groups = array_values(array_unique(array_column($train, 'g')));
        $test_groups  = array_values(array_unique(array_column($test, 'g')));

        $this->assertNotEmpty($train_groups);
        $this->assertNotEmpty($test_groups);
        $this->assertSame(array(), array_values(array_intersect($train_groups, $test_groups)));
    }

    public function test_folds_keep_groups_whole(): void
    {
        $rows  = $this->rows();
        $folds = GroupKFold::folds($rows, 'g', 3, 42);

        $this->assertCount(3, $folds);

        foreach ($folds as $fold) {
            list($train, $test) = $fold;
            $train_groups = array_values(array_unique(array_column($train, 'g')));
            $test_groups  = array_values(array_unique(array_column($test, 'g')));

            $this->assertNotEmpty($train_groups);
            $this->assertNotEmpty($test_groups);
            $this->assertSame(array(), array_values(array_intersect($train_groups, $test_groups)));
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function rows(): array
    {
        return array(
            array('g' => 'a', 'x' => 1.0),
            array('g' => 'a', 'x' => 2.0),
            array('g' => 'b', 'x' => 3.0),
            array('g' => 'c', 'x' => 4.0),
            array('g' => 'd', 'x' => 5.0),
            array('g' => 'd', 'x' => 6.0),
        );
    }
}
