<?php

/**
 * The `manage_crm_dnd` tool surface.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool\Crm;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Crm\DndState;
use Nvoos\Core\Tests\Support\InMemoryDndStore;
use Nvoos\Core\Tool\Crm\ManageCrmDndTool;
use PHPUnit\Framework\TestCase;

final class ManageCrmDndToolTest extends TestCase
{
    private ErrorFactoryInterface $errors;
    private InMemoryDndStore $store;

    protected function setUp(): void
    {
        $this->errors = $this->createMock(ErrorFactoryInterface::class);
        $this->store  = new InMemoryDndStore();

        $this->errors->method('validationFailed')->willReturnCallback(
            static fn (string $message, array $fields = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'validation_failed', 'message' => $message, 'data' => $fields),
            )
        );
    }

    private function tool(): ManageCrmDndTool
    {
        return new ManageCrmDndTool($this->errors, $this->store);
    }

    public function test_it_keeps_the_dnd_surface(): void
    {
        $tool   = $this->tool();
        $schema = $tool->getParametersSchema();

        $this->assertSame('manage_crm_dnd', $tool->getSlug());
        $this->assertSame('edit_posts', $tool->getRequiredCapability());
        $this->assertSame(array('get', 'set', 'clear'), $schema['properties']['action']['enum']);
        $this->assertSame(DndState::REASON_CODES, $schema['properties']['reason_code']['enum']);
        $this->assertSame(array('contact_id'), $schema['required']);
    }

    public function test_a_contact_id_is_required(): void
    {
        $result = $this->tool()->execute(array(), array('user_id' => 7));

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('contact_id', $result['error']['data']);
    }

    public function test_get_reports_clear_without_a_record(): void
    {
        $result = $this->tool()->execute(array('contact_id' => 42, 'action' => 'get'), array('user_id' => 7));

        $this->assertTrue($result['success']);
        $this->assertSame(DndState::STATUS_CLEAR, $result['data']['dnd']['status']);
        $this->assertFalse($result['data']['dnd']['is_unknown']);
        $this->assertFalse($result['data']['dnd']['is_blocked']);
        $this->assertNull($result['data']['dnd']['updated_at']);
        $this->assertFalse($result['data']['record_exists']);
    }

    public function test_get_reports_a_stored_clear_record_as_existing(): void
    {
        $this->store->save(42, DndState::clear(7));

        $result = $this->tool()->execute(array('contact_id' => 42, 'action' => 'get'), array('user_id' => 7));

        $this->assertTrue($result['success']);
        $this->assertSame(DndState::STATUS_CLEAR, $result['data']['dnd']['status']);
        $this->assertTrue($result['data']['record_exists']);
        $this->assertNotNull($result['data']['dnd']['updated_at']);
    }

    public function test_get_reports_an_unreadable_record_as_unknown(): void
    {
        $this->store->save(42, DndState::unknown('unreadable'));

        $result = $this->tool()->execute(array('contact_id' => 42, 'action' => 'get'), array('user_id' => 7));

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dnd']['is_unknown']);
        $this->assertTrue($result['data']['record_exists']);
    }

    public function test_set_blocks_and_keeps_the_reason(): void
    {
        $result = $this->tool()->execute(
            array(
                'contact_id'  => 42,
                'action'      => 'set',
                'reason_code' => 'customer_request',
                'direction'   => 'outbound',
            ),
            array('user_id' => 7)
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['changed']);
        $this->assertTrue($result['data']['dnd']['is_blocked']);
        $this->assertSame('customer_request', $result['data']['dnd']['reason_code']);
        $this->assertSame(7, $result['data']['dnd']['set_by']);
        $this->assertCount(1, $this->store->writes);
    }

    public function test_a_channel_block_needs_a_channel(): void
    {
        $result = $this->tool()->execute(
            array(
                'contact_id'  => 42,
                'action'      => 'set',
                'scope'       => 'channel',
                'reason_code' => 'manual',
            ),
            array('user_id' => 7)
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $this->store->writes);
    }

    public function test_a_reason_outside_the_pack_is_refused(): void
    {
        $result = $this->tool()->execute(
            array('contact_id' => 42, 'action' => 'set', 'reason_code' => 'because'),
            array('user_id' => 7)
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('reason_code', $result['error']['data']);
    }

    public function test_clear_writes_a_clear_record_and_reports_the_previous_state(): void
    {
        $this->store->save(42, DndState::blocked(DndState::SCOPE_GLOBAL, DndState::DIRECTION_BOTH, array(), 'complaint'));

        $result = $this->tool()->execute(
            array('contact_id' => 42, 'action' => 'clear'),
            array('user_id' => 7)
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dnd']['status'] === DndState::STATUS_CLEAR);
        $this->assertTrue($result['data']['previous']['is_blocked']);
        $this->assertCount(2, $this->store->writes);
    }

    public function test_a_dry_run_does_not_write(): void
    {
        $result = $this->tool()->execute(
            array(
                'contact_id'  => 42,
                'action'      => 'set',
                'reason_code' => 'manual',
                'dry_run'     => true,
            ),
            array('user_id' => 7)
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dry_run']);
        $this->assertFalse($result['data']['writes']);
        $this->assertSame(array(), $this->store->writes);
    }

    public function test_an_inbound_block_reports_that_outbound_is_allowed(): void
    {
        $result = $this->tool()->execute(
            array(
                'contact_id'  => 42,
                'action'      => 'set',
                'direction'   => 'inbound',
                'reason_code' => 'customer_request',
            ),
            array('user_id' => 7)
        );

        $this->assertTrue($result['success']);
        $state = DndState::fromArray($result['data']['dnd']);

        $this->assertFalse($state->blocksOutbound('email'));
        $this->assertTrue($state->blocksInbound());
    }
}
