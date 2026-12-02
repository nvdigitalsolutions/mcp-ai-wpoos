<?php

/**
 * FeatureSpec v2 tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\ValueObject;

use InvalidArgumentException;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use PHPUnit\Framework\TestCase;

final class FeatureSpecV2Test extends TestCase
{
    public function test_v2_fields_round_trip(): void
    {
        $spec = new FeatureSpec(
            array('x', 'z'),
            array('x' => 'numeric', 'z' => 'categorical'),
            array('source' => 'unit'),
            'created_at',
            'customer_id',
            'y',
            array('z'),
            array('z' => array('a', 'b')),
            array('z'),
            2
        );

        $this->assertSame('created_at', $spec->timeKey());
        $this->assertSame('customer_id', $spec->entityKey());
        $this->assertSame('y', $spec->targetKey());
        $this->assertSame(array('z'), $spec->protectedFeatures());
        $this->assertSame(array('z' => array('a', 'b')), $spec->categories());
        $this->assertSame(array('z'), $spec->nullableFeatures());
        $this->assertSame(2, $spec->version());

        $restored = FeatureSpec::fromArray($spec->toArray());
        $this->assertSame($spec->toArray(), $restored->toArray());
    }

    public function test_target_cannot_be_a_feature(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FeatureSpec(array('x', 'y'), array(), array(), null, null, 'y');
    }

    public function test_matches_exactly_rejects_extra_and_missing_keys(): void
    {
        $spec = new FeatureSpec(array('x', 'z'));

        $this->assertTrue($spec->matchesExactly(array('x' => 1.0, 'z' => 2.0)));
        $this->assertFalse($spec->matchesExactly(array('x' => 1.0, 'z' => 2.0, 'extra' => 3.0)));
        $this->assertFalse($spec->matchesExactly(array('x' => 1.0)));
    }

    public function test_matches_requires_only_non_nullable_features(): void
    {
        $spec = new FeatureSpec(
            array('x', 'z'),
            array(),
            array(),
            null,
            null,
            null,
            array(),
            array(),
            array('z')
        );

        $this->assertTrue($spec->matches(array('x' => 1.0)));
        $this->assertFalse($spec->matches(array('z' => 2.0)));
        $this->assertTrue($spec->matches(array('x' => 1.0, 'z' => 2.0, 'extra' => 3.0)));
    }
}
