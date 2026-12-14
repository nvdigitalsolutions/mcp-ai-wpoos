<?php

/**
 * Golden fixtures for ACP v1 wire shapes.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Application\Acp\AcpProtocolV1;
use PHPUnit\Framework\TestCase;

final class AcpProtocolV1Test extends TestCase
{
    public function test_initialize_result_capabilities_are_truthful(): void
    {
        $result = ( new AcpProtocolV1() )->initializeResult();

        $this->assertSame(1, $result['protocolVersion']);
        $this->assertTrue($result['agentCapabilities']['loadSession']);
        $this->assertSame(array('embeddedContext' => true), $result['agentCapabilities']['promptCapabilities']);
        $this->assertArrayNotHasKey('image', $result['agentCapabilities']['promptCapabilities']);
        $this->assertArrayNotHasKey('audio', $result['agentCapabilities']['promptCapabilities']);
        $this->assertArrayNotHasKey('mcpCapabilities', $result['agentCapabilities']);

        foreach (array('list', 'delete', 'resume', 'close') as $key) {
            $this->assertInstanceOf(\stdClass::class, $result['agentCapabilities']['sessionCapabilities'][ $key ]);
        }

        $this->assertInstanceOf(\stdClass::class, $result['agentCapabilities']['auth']['logout']);
        $this->assertSame(1, $result['_meta']['nvoos']['bridgeVersion']);
        $this->assertSame('nv-oos', $result['agentInfo']['name']);
    }

    public function test_auth_methods_always_include_agent_connect(): void
    {
        $methods = ( new AcpProtocolV1() )->authMethods(false);

        $this->assertCount(1, $methods);
        $this->assertSame('nvoos-connect', $methods[0]['id']);
        $this->assertSame('agent', $methods[0]['type']);
        $this->assertIsString($methods[0]['name']);
    }

    public function test_terminal_auth_method_is_advertised_only_when_supported(): void
    {
        $without = ( new AcpProtocolV1() )->authMethods(false);
        $with    = ( new AcpProtocolV1() )->authMethods(true);

        $this->assertCount(1, $without);
        $this->assertCount(2, $with);
        $this->assertSame('nvoos-setup', $with[1]['id']);
        $this->assertSame('terminal', $with[1]['type']);
        $this->assertSame(array('--setup'), $with[1]['args']);
    }

    public function test_initialize_result_gates_terminal_auth_on_client_capability(): void
    {
        $protocol = new AcpProtocolV1();

        $plain  = $protocol->initializeResult();
        $term   = $protocol->initializeResult(array('auth' => array('terminal' => true)));
        $noterm = $protocol->initializeResult(array('auth' => array('terminal' => false)));

        $this->assertCount(1, $plain['authMethods']);
        $this->assertCount(2, $term['authMethods']);
        $this->assertCount(1, $noterm['authMethods']);
    }

    public function test_session_info_shape(): void
    {
        $protocol = new AcpProtocolV1();

        $info = $protocol->sessionInfo(array(
            'session_id' => 'sess_abc',
            'cwd'        => '/work',
            'updated_at' => 1767225600,
            'title'      => 'Fix tests',
        ));

        $this->assertSame('sess_abc', $info['sessionId']);
        $this->assertSame('/work', $info['cwd']);
        $this->assertSame('2026-01-01T00:00:00Z', $info['updatedAt']);
        $this->assertSame('Fix tests', $info['title']);

        $default = $protocol->sessionInfo(array('session_id' => 'sess_def', 'updated_at' => 0));
        $this->assertSame('/', $default['cwd']);
        $this->assertArrayNotHasKey('title', $default);
    }

    public function test_error_envelope_includes_data_only_when_present(): void
    {
        $with = AcpProtocolV1::errorEnvelope('1', -32002, 'Resource not found', array('sessionId' => 's'));
        $this->assertSame('2.0', $with['jsonrpc']);
        $this->assertSame('1', $with['id']);
        $this->assertSame(-32002, $with['error']['code']);
        $this->assertSame(array('sessionId' => 's'), $with['error']['data']);

        $without = AcpProtocolV1::errorEnvelope(null, -32600, 'Invalid Request');
        $this->assertArrayNotHasKey('data', $without['error']);
        $this->assertNull($without['id']);
    }

    public function test_success_envelope_serialises_empty_array_as_object(): void
    {
        $empty = AcpProtocolV1::successEnvelope(7, array());
        $this->assertInstanceOf(\stdClass::class, $empty['result']);
        $this->assertSame(7, $empty['id']);

        $filled = AcpProtocolV1::successEnvelope('x', array('sessionId' => 'sess_1'));
        $this->assertSame(array('sessionId' => 'sess_1'), $filled['result']);
    }
}
