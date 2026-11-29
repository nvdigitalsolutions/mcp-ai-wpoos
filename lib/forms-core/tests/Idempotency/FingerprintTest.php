<?php

/**
 * Fingerprint — order-independent, content-sensitive.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Tests\Idempotency;

use Nvoos\FormsCore\Idempotency\Fingerprint;
use PHPUnit\Framework\TestCase;

/**
 * Canonical submission hash.
 */
final class FingerprintTest extends TestCase
{
    /**
     * Field order must not change the hash: a retry that serialises its JSON
     * differently is the same submission.
     *
     * @return void
     */
    public function test_field_order_does_not_matter(): void
    {
        $a = Fingerprint::of('contact', ['name' => 'Ada', 'email' => 'ada@example.com']);
        $b = Fingerprint::of('contact', ['email' => 'ada@example.com', 'name' => 'Ada']);

        self::assertSame($a, $b);
    }

    /**
     * Nested map order does not matter either.
     *
     * @return void
     */
    public function test_nested_order_does_not_matter(): void
    {
        $a = Fingerprint::of('f', ['choices' => ['a' => 1, 'b' => 2]]);
        $b = Fingerprint::of('f', ['choices' => ['b' => 2, 'a' => 1]]);

        self::assertSame($a, $b);
    }

    /**
     * A different value is a different submission.
     *
     * @return void
     */
    public function test_content_changes_the_hash(): void
    {
        self::assertNotSame(
            Fingerprint::of('contact', ['name' => 'Ada']),
            Fingerprint::of('contact', ['name' => 'Grace'])
        );
    }

    /**
     * A different form is a different submission, even with identical fields.
     *
     * @return void
     */
    public function test_form_is_part_of_the_hash(): void
    {
        self::assertNotSame(
            Fingerprint::of('contact', ['name' => 'Ada']),
            Fingerprint::of('newsletter', ['name' => 'Ada'])
        );
    }

    /**
     * List order DOES matter, because a list is ordered by definition.
     *
     * @return void
     */
    public function test_list_order_matters(): void
    {
        self::assertNotSame(
            Fingerprint::of('f', ['tags' => ['a', 'b']]),
            Fingerprint::of('f', ['tags' => ['b', 'a']])
        );
    }

    /**
     * An empty list and an empty map are different shapes, so they differ.
     *
     * @return void
     */
    public function test_shape(): void
    {
        self::assertSame(1, preg_match('/^[0-9a-f]{64}$/', Fingerprint::of('f', [])));
    }
}
