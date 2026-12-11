<?php

/**
 * WorkspaceSnapshot schema, redaction and round-trip.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Crm;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Nvoos\Core\Domain\Crm\WorkspaceSnapshot;
use PHPUnit\Framework\TestCase;

final class WorkspaceSnapshotTest extends TestCase
{
    public function test_export_keeps_included_sections_and_drops_private_ones(): void
    {
        $snapshot = WorkspaceSnapshot::export(array(
            'settings'    => array('from_name' => 'Sales'),
            'sequences'   => array(array('name' => 'Intro')),
            'credentials' => array(array('login' => 'x')),
            'messages'    => array('body' => 'PII'),
        ), new DateTimeImmutable('2026-06-03 10:00:00', new DateTimeZone('UTC')));

        $bundle = $snapshot->toArray();

        $this->assertSame(array('settings', 'sequences'), array_keys($bundle['sections']));
        $this->assertArrayNotHasKey('credentials', $bundle['sections']);
        $this->assertArrayNotHasKey('messages', $bundle['sections']);
        $this->assertSame('2026-06-03T10:00:00Z', $bundle['exported_at']);
    }

    public function test_export_redacts_secrets_recursively(): void
    {
        $snapshot = WorkspaceSnapshot::export(array(
            'settings' => array(
                'from_name'      => 'Sales',
                'smtp'           => array('password' => 'hunter2', 'host' => 'smtp.example'),
                'PROVIDER_TOKEN' => 'canary-token',
            ),
        ));

        $settings = $snapshot->toArray()['sections']['settings'];

        $this->assertSame('Sales', $settings['from_name']);
        $this->assertSame(WorkspaceSnapshot::REDACTED, $settings['smtp']['password']);
        $this->assertSame('smtp.example', $settings['smtp']['host']);
        $this->assertSame(WorkspaceSnapshot::REDACTED, $settings['PROVIDER_TOKEN']);
    }

    public function test_a_raw_bundle_with_a_secret_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new WorkspaceSnapshot(array(
            'settings' => array('api_key' => 'leak'),
        ));
    }

    public function test_secret_path_reports_the_nested_location(): void
    {
        $this->assertSame(
            'settings.provider.client_secret',
            WorkspaceSnapshot::secretPath(array(
                'settings' => array('provider' => array('client_secret' => 'x')),
            ))
        );

        $this->assertNull(WorkspaceSnapshot::secretPath(array('settings' => array('from_name' => 'Sales'))));
    }

    public function test_a_bundle_round_trips(): void
    {
        $snapshot = WorkspaceSnapshot::export(array('tags' => array(array('slug' => 'vip'))));
        $copy     = WorkspaceSnapshot::fromArray($snapshot->toArray());

        $this->assertSame($snapshot->toArray(), $copy->toArray());
    }

    public function test_an_unknown_kind_or_schema_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        WorkspaceSnapshot::fromArray(array('kind' => 'other', 'schema_version' => 1, 'sections' => array()));
    }

    public function test_a_newer_schema_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        WorkspaceSnapshot::fromArray(array(
            'kind'           => WorkspaceSnapshot::KIND,
            'schema_version' => 2,
            'sections'       => array(),
        ));
    }
}
