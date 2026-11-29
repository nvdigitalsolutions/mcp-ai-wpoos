<?php

/**
 * IngressConfig — defaults, normalisation and fail-fast validation.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Tests\Config;

use InvalidArgumentException;
use Nvoos\FormsCore\Config\IngressConfig;
use PHPUnit\Framework\TestCase;

/**
 * Configuration validation.
 */
final class IngressConfigTest extends TestCase
{
    /**
     * The shared defaults are the contract both products start from.
     *
     * @return void
     */
    public function test_defaults(): void
    {
        $config = IngressConfig::fromArray([]);

        self::assertSame([], $config->origins());
        self::assertSame(['origin'], $config->originHeaders());
        self::assertSame(['referer'], $config->refererHeaders());
        self::assertSame(100, $config->maxFields());
        self::assertSame(10000, $config->maxFieldLength());
        self::assertSame(262144, $config->maxBodyBytes());
        self::assertContains('token', $config->reserved());
        self::assertContains('idempotency_key', $config->reserved());
    }

    /**
     * Configured origins are normalised and de-duplicated.
     *
     * @return void
     */
    public function test_origins_are_normalised(): void
    {
        $config = IngressConfig::fromArray(
            ['origins' => ['HTTPS://Store.Example.COM/', 'store.example.com', 'null', '', 'https://a.example']]
        );

        self::assertSame(
            ['https://store.example.com', 'https://a.example'],
            $config->origins()
        );
    }

    /**
     * A header-name list is lowercased and de-duplicated.
     *
     * @return void
     */
    public function test_header_lists_are_normalised(): void
    {
        $config = IngressConfig::fromArray(
            ['origin_headers' => ['Origin', ' X-Nvoos-Form-Origin ', 'origin', '']]
        );

        self::assertSame(['origin', 'x-nvoos-form-origin'], $config->originHeaders());
    }

    /**
     * Zero caps throw at construction.
     *
     * @return void
     */
    public function test_non_positive_cap_throws(): void
    {
        foreach (['max_fields', 'max_field_length', 'max_body_bytes'] as $key) {
            $thrown = false;
            try {
                IngressConfig::fromArray([$key => 0]);
            } catch (InvalidArgumentException $error) {
                $thrown = true;
            }

            self::assertTrue($thrown, $key . ' accepted a zero cap');
        }
    }

    /**
     * A negative cap throws too.
     *
     * @return void
     */
    public function test_negative_cap_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        IngressConfig::fromArray(['max_fields' => -1]);
    }
}
