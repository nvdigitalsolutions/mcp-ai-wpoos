<?php

/**
 * Tests for canonical v1 JSON encoding.
 *
 * The cases that matter are the ones two producers could disagree about: key
 * order, nested objects, array order, and values the subset refuses (floats,
 * objects, invalid UTF-8). A signature is only as stable as the bytes.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Support;

use Nvoos\Core\Support\CanonicalJson;
use PHPUnit\Framework\TestCase;

final class CanonicalJsonTest extends TestCase
{
    public function test_keys_are_sorted_and_whitespace_is_omitted(): void
    {
        $this->assertSame(
            '{"a":2,"b":1}',
            CanonicalJson::encode(array('b' => 1, 'a' => 2))
        );
    }

    public function test_nested_objects_are_sorted_recursively(): void
    {
        $this->assertSame(
            '{"a":3,"b":{"c":2,"d":1}}',
            CanonicalJson::encode(array('b' => array('d' => 1, 'c' => 2), 'a' => 3))
        );
    }

    public function test_array_order_is_preserved(): void
    {
        $this->assertSame('["z","a","m"]', CanonicalJson::encode(array('z', 'a', 'm')));
    }

    public function test_unicode_and_slashes_are_not_escaped(): void
    {
        $this->assertSame(
            '{"euro":"€","path":"/a/b"}',
            CanonicalJson::encode(array('path' => '/a/b', 'euro' => '€'))
        );
    }

    public function test_scalars_are_encoded_without_coercion(): void
    {
        $this->assertSame(
            '{"a":true,"b":null,"c":-3}',
            CanonicalJson::encode(array('c' => -3, 'a' => true, 'b' => null))
        );
        $this->assertSame('5', CanonicalJson::encode(5));
        $this->assertSame('"x"', CanonicalJson::encode('x'));
    }

    public function test_floats_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CanonicalJson::encode(array('ratio' => 0.5));
    }

    public function test_objects_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CanonicalJson::encode(array('when' => new \stdClass()));
    }

    public function test_invalid_utf8_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CanonicalJson::encode(array('bad' => "\xB1\x31"));
    }
}
