<?php

/**
 * Canonical JSON tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Service\CanonicalJson;
use PHPUnit\Framework\TestCase;

final class CanonicalJsonTest extends TestCase
{
    public function test_key_order_does_not_change_the_encoding(): void
    {
        $left = array(
            'a' => 1,
            'b' => array('c' => 2, 'd' => 3),
        );
        $right = array(
            'b' => array('d' => 3, 'c' => 2),
            'a' => 1,
        );

        $this->assertSame(CanonicalJson::encode($left), CanonicalJson::encode($right));
        $this->assertSame(CanonicalJson::hash($left), CanonicalJson::hash($right));
    }

    public function test_float_noise_is_rounded(): void
    {
        $this->assertSame(
            CanonicalJson::encode(array('x' => 1.0)),
            CanonicalJson::encode(array('x' => 1.0000000000001))
        );
    }

    public function test_list_order_is_preserved(): void
    {
        $this->assertNotSame(
            CanonicalJson::encode(array(1, 2)),
            CanonicalJson::encode(array(2, 1))
        );
    }
}
