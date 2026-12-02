<?php

/**
 * Leakage detector tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Service\LeakageDetector;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use PHPUnit\Framework\TestCase;

final class LeakageDetectorTest extends TestCase
{
    public function test_clean_rows_produce_no_findings(): void
    {
        $spec   = new FeatureSpec(array('x', 'z'), array(), array(), null, null, 'y');
        $report = (new LeakageDetector())->inspect($spec, array(
            array('x' => 1.0, 'z' => 2.0, 'y' => 0),
            array('x' => 2.0, 'z' => 4.0, 'y' => 1),
            array('x' => 3.0, 'z' => 6.0, 'y' => 0),
        ));

        $this->assertTrue($report->isClean());
        $this->assertSame(array(), $report->errors);
        $this->assertSame(array(), $report->warnings);
    }

    public function test_constant_column_is_flagged(): void
    {
        $spec   = new FeatureSpec(array('x'));
        $report = (new LeakageDetector())->inspect($spec, array(
            array('x' => 1.0),
            array('x' => 1.0),
        ));

        $this->assertContains('constant_feature:x', $report->warnings);
    }

    public function test_duplicate_columns_are_flagged(): void
    {
        $spec   = new FeatureSpec(array('x', 'z'));
        $report = (new LeakageDetector())->inspect($spec, array(
            array('x' => 1.0, 'z' => 1.0),
            array('x' => 2.0, 'z' => 2.0),
            array('x' => 3.0, 'z' => 3.0),
        ));

        $this->assertContains('duplicate_feature:x=z', $report->warnings);
    }

    public function test_all_null_column_is_flagged(): void
    {
        $spec   = new FeatureSpec(array('x', 'z'));
        $report = (new LeakageDetector())->inspect($spec, array(
            array('x' => null, 'z' => 1.0),
            array('x' => null, 'z' => 2.0),
        ));

        $this->assertContains('feature_all_null:x', $report->warnings);
    }

    public function test_target_copied_into_a_feature_is_an_error(): void
    {
        $spec   = new FeatureSpec(array('x'), array(), array(), null, null, 'y');
        $report = (new LeakageDetector())->inspect($spec, array(
            array('x' => 0.0, 'y' => 0.0),
            array('x' => 1.0, 'y' => 1.0),
            array('x' => 0.0, 'y' => 0.0),
        ));

        $this->assertFalse($report->isClean());
        $this->assertContains('target_copied_by:x', $report->errors);
    }

    public function test_time_key_used_as_feature_is_a_warning(): void
    {
        $spec   = new FeatureSpec(array('x', 't'), array(), array(), 't');
        $report = (new LeakageDetector())->inspect($spec, array(
            array('x' => 1.0, 't' => 1.0),
            array('x' => 2.0, 't' => 2.0),
        ));

        $this->assertTrue($report->isClean());
        $this->assertContains('time_key_used_as_feature:t', $report->warnings);
    }
}
