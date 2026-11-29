<?php

/**
 * FieldNormalizer — structure, caps and the sanitiser seam.
 *
 * The point of this class is that the *structure* is testable without
 * WordPress; the adapter supplies the sanitiser, and these tests supply a
 * trivial one so the seam is exercised in both directions.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Tests\Payload;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Payload\FieldNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * Normalisation of submitted fields.
 */
final class FieldNormalizerTest extends TestCase
{
    /**
     * A config with a small cap, so truncation is easy to assert.
     *
     * @return IngressConfig
     */
    private static function config(): IngressConfig
    {
        return IngressConfig::fromArray(['max_field_length' => 10]);
    }

    /**
     * Reserved carriers never reach a sink.
     *
     * @return void
     */
    public function test_reserved_carriers_are_dropped(): void
    {
        $normalizer = new FieldNormalizer();

        $out = $normalizer->normalize(
            [
                'name' => 'Ada',
                'token' => 'turnstile-token',
                'honeypot' => '',
                'timestamp' => '1700000000000',
                'form' => 'contact',
            ],
            self::config()
        );

        self::assertSame(['name' => 'Ada'], $out);
    }

    /**
     * Empty and whitespace-only names are dropped.
     *
     * @return void
     */
    public function test_empty_names_are_dropped(): void
    {
        $normalizer = new FieldNormalizer();

        self::assertSame(
            ['name' => 'Ada'],
            $normalizer->normalize(['' => 'x', '   ' => 'y', 'name' => 'Ada'], self::config())
        );
    }

    /**
     * A long value is truncated, not rejected.
     *
     * A human writing a long message is normal; rejecting it would lose a real
     * submission to a cap that exists to bound storage, not to police prose.
     *
     * @return void
     */
    public function test_long_values_are_truncated(): void
    {
        $normalizer = new FieldNormalizer();

        $out = $normalizer->normalize(['message' => str_repeat('a', 50)], self::config());

        self::assertSame(str_repeat('a', 10), $out['message']);
        self::assertSame(10, strlen($out['message']));
    }

    /**
     * Nested arrays are normalised recursively.
     *
     * @return void
     */
    public function test_nested_arrays_are_recursed(): void
    {
        $normalizer = new FieldNormalizer();

        $out = $normalizer->normalize(
            ['choices' => ['a' => str_repeat('b', 20), 'c' => 'ok']],
            self::config()
        );

        self::assertSame(['a' => str_repeat('b', 10), 'c' => 'ok'], $out['choices']);
    }

    /**
     * The value sanitiser runs on every scalar leaf, after truncation.
     *
     * @return void
     */
    public function test_value_sanitiser_is_applied_to_leaves(): void
    {
        $normalizer = new FieldNormalizer(
            static function ($value) {
                return '[' . $value . ']';
            }
        );

        $out = $normalizer->normalize(['a' => 'x', 'b' => ['y']], self::config());

        self::assertSame('[x]', $out['a']);
        self::assertSame(['[y]'], $out['b']);
    }

    /**
     * The name sanitiser can drop a field by returning an empty string.
     *
     * @return void
     */
    public function test_name_sanitiser_can_drop_a_field(): void
    {
        $normalizer = new FieldNormalizer(
            null,
            static function ($name) {
                return 'drop' === $name ? '' : 'clean_' . $name;
            }
        );

        $out = $normalizer->normalize(['drop' => 'x', 'keep' => 'y'], self::config());

        self::assertSame(['clean_keep' => 'y'], $out);
    }

    /**
     * An object leaf becomes empty rather than fataling mid-submission.
     *
     * @return void
     */
    public function test_object_leaf_becomes_empty(): void
    {
        $normalizer = new FieldNormalizer();

        $out = $normalizer->normalize(['weird' => new \stdClass()], self::config());

        self::assertSame(['weird' => ''], $out);
    }

    /**
     * A null leaf becomes an empty string, matching `(string) null`.
     *
     * @return void
     */
    public function test_null_leaf_becomes_empty_string(): void
    {
        $normalizer = new FieldNormalizer();

        self::assertSame(['a' => ''], $normalizer->normalize(['a' => null], self::config()));
    }

    /**
     * Carriers are removable from an already-flat map.
     *
     * @return void
     */
    public function test_without_reserved_carriers(): void
    {
        self::assertSame(
            ['a' => 1],
            FieldNormalizer::withoutReservedCarriers(['a' => 1, 'token' => 't'], ['token'])
        );
    }

    /**
     * Bracket wire keys are flattened; plain keys are ignored.
     *
     * @return void
     */
    public function test_bracket_fields(): void
    {
        self::assertSame(
            ['email' => 'a@b.c'],
            FieldNormalizer::bracketFields(
                ['form_fields[email]' => 'a@b.c', 'plain' => 'ignored', 'form_fields[]' => 'ignored']
            )
        );
    }
}
