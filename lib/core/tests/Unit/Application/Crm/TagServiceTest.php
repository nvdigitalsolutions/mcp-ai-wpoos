<?php

/**
 * TagService contract.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Crm;

use InvalidArgumentException;
use Nvoos\Core\Application\Crm\TagService;
use Nvoos\Core\Domain\Crm\Tag;
use Nvoos\Core\Tests\Support\InMemoryTagRegistry;
use PHPUnit\Framework\TestCase;

final class TagServiceTest extends TestCase
{
    public function test_slugify_normalises_and_caps(): void
    {
        $this->assertSame('vip-customer', Tag::slugify(' VIP Customer! '));
        $this->assertSame(64, strlen(Tag::slugify(str_repeat('a', 80))));
    }

    public function test_create_refuses_a_duplicate_slug(): void
    {
        $service = new TagService(new InMemoryTagRegistry());
        $service->create('VIP');

        $this->expectException(InvalidArgumentException::class);

        $service->create('vip');
    }

    public function test_bulk_add_is_capped_and_deduplicates(): void
    {
        $service = new TagService(new InMemoryTagRegistry());
        $service->create('VIP');

        $this->assertSame(array('applied' => 2, 'skipped' => 0), $service->add('vip', array( 1, 2, 2, 0 )));

        $this->expectException(InvalidArgumentException::class);

        $service->add('vip', range(1, TagService::MAX_BULK + 1));
    }

    public function test_merge_moves_links_and_removes_the_source(): void
    {
        $registry = new InMemoryTagRegistry();
        $service  = new TagService($registry);
        $service->create('VIP');
        $service->create('Priority');
        $service->add('vip', array( 1, 2 ));
        $service->add('priority', array( 2, 3 ));

        $this->assertSame(1, $service->merge('vip', 'priority'));
        $this->assertNull($registry->getTag('vip'));
        $this->assertEqualsCanonicalizing(array( 1, 2, 3 ), $registry->taggedContactIds('priority'));
    }

    public function test_a_label_rename_keeps_the_slug(): void
    {
        $service = new TagService(new InMemoryTagRegistry());
        $service->create('VIP');

        $renamed = $service->rename('vip', 'Very Important');

        $this->assertSame('vip', $renamed->slug);
        $this->assertSame('Very Important', $renamed->label);
    }

    public function test_a_slug_migration_moves_the_links(): void
    {
        $registry = new InMemoryTagRegistry();
        $service  = new TagService($registry);
        $service->create('VIP');
        $service->add('vip', array( 7, 8 ));

        $renamed = $service->rename('vip', 'Priority', true);

        $this->assertSame('priority', $renamed->slug);
        $this->assertNull($registry->getTag('vip'));
        $this->assertSame(array( 7, 8 ), $registry->taggedContactIds('priority'));
    }
}
