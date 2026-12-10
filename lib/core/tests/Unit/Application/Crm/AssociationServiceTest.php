<?php

/**
 * AssociationService contract.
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
use Nvoos\Core\Application\Crm\AssociationService;
use Nvoos\Core\Domain\Crm\AssociationType;
use Nvoos\Core\Tests\Support\InMemoryAssociationRegistry;
use PHPUnit\Framework\TestCase;

final class AssociationServiceTest extends TestCase
{
    public function test_linking_is_idempotent(): void
    {
        $registry = new InMemoryAssociationRegistry();
        $service  = new AssociationService($registry);

        $first  = $service->link('contact', 1, 'deal', 2, 'associated_with');
        $second = $service->link('contact', 1, 'deal', 2, 'associated_with');

        $this->assertSame($first['id'], $second['id']);
        $this->assertCount(1, $registry->rows);
    }

    public function test_a_record_cannot_link_to_itself(): void
    {
        $service = new AssociationService(new InMemoryAssociationRegistry());

        $this->expectException(InvalidArgumentException::class);

        $service->link('contact', 1, 'contact', 1, 'associated_with');
    }

    public function test_an_unregistered_relation_is_refused(): void
    {
        $service = new AssociationService(new InMemoryAssociationRegistry());

        $this->expectException(InvalidArgumentException::class);

        $service->link('contact', 1, 'company', 2, 'invented');
    }

    public function test_one_to_many_refuses_a_second_source_edge(): void
    {
        $service = new AssociationService(new InMemoryAssociationRegistry());

        $service->link('contact', 1, 'company', 10, 'works_for');

        $this->expectException(InvalidArgumentException::class);

        $service->link('contact', 1, 'company', 11, 'works_for');
    }

    public function test_many_to_one_refuses_a_second_target_edge(): void
    {
        $service = new AssociationService(new InMemoryAssociationRegistry());

        $service->link('company', 10, 'contact', 1, 'employs');
        $service->link('company', 11, 'contact', 2, 'employs');

        $this->expectException(InvalidArgumentException::class);

        $service->link('company', 12, 'contact', 1, 'employs');
    }

    public function test_one_to_one_refuses_both_sides(): void
    {
        $registry = new InMemoryAssociationRegistry(array(
            new AssociationType('deal', 'ticket', 'primary_ticket', AssociationType::ONE_TO_ONE),
        ));
        $service = new AssociationService($registry);

        $service->link('deal', 1, 'ticket', 5, 'primary_ticket');

        try {
            $service->link('deal', 2, 'ticket', 5, 'primary_ticket');
            $this->fail('A second incoming one-to-one edge should be refused.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('target', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);

        $service->link('deal', 1, 'ticket', 6, 'primary_ticket');
    }

    public function test_metadata_is_bounded(): void
    {
        $service = new AssociationService(new InMemoryAssociationRegistry());

        $meta = array();

        for ($i = 0; $i <= AssociationType::MAX_META_KEYS; $i++) {
            $meta['key_' . $i] = 'value';
        }

        $this->expectException(InvalidArgumentException::class);

        $service->link('contact', 1, 'deal', 2, 'associated_with', $meta);
    }

    public function test_nested_metadata_is_refused(): void
    {
        $service = new AssociationService(new InMemoryAssociationRegistry());

        $this->expectException(InvalidArgumentException::class);

        $service->link('contact', 1, 'deal', 2, 'associated_with', array('nested' => array('no')));
    }

    public function test_unlink_reports_whether_a_row_was_removed(): void
    {
        $service = new AssociationService(new InMemoryAssociationRegistry());

        $service->link('contact', 1, 'deal', 2, 'associated_with');

        $this->assertTrue($service->unlink('contact', 1, 'deal', 2, 'associated_with'));
        $this->assertFalse($service->unlink('contact', 1, 'deal', 2, 'associated_with'));
    }

    public function test_incoming_and_outgoing_edges_are_listed_separately(): void
    {
        $service = new AssociationService(new InMemoryAssociationRegistry());

        $service->link('contact', 1, 'deal', 2, 'associated_with');
        $service->link('contact', 3, 'deal', 2, 'associated_with');

        $this->assertCount(1, $service->edges('contact', 1));
        $this->assertCount(2, $service->incoming('deal', 2));
    }
}
