<?php
/**
 * ACP principal factory tests.
 *
 * @package Nvoos\Laravel\Tests
 * @since   1.2.36
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Nvoos\Laravel\Support\AcpPrincipalFactory;
use PHPUnit\Framework\TestCase;

final class AcpPrincipalFactoryTest extends TestCase {

	public function test_session_user_is_keyed_by_user_and_tenant(): void {
		$principal = ( new AcpPrincipalFactory() )->resolve( 12, 'estate-a' );

		$this->assertSame( 'laravel:user:12', $principal->id );
		$this->assertSame( 'estate-a', $principal->tenantId );
		$this->assertSame( 12, $principal->userId );
		$this->assertSame( 0, $principal->assistantId );
		$this->assertSame( 'session', $principal->tokenType );
		$this->assertTrue( $principal->isAuthenticated() );
	}

	public function test_personal_access_token_gets_its_own_principal(): void {
		$principal = ( new AcpPrincipalFactory() )->resolve(
			12,
			'default',
			44,
			'oos-assistant-9',
			array( 'estate:default' ),
		);

		$this->assertSame( 'laravel:token:44', $principal->id );
		$this->assertSame( 9, $principal->assistantId );
		$this->assertSame( 'sanctum', $principal->tokenType );
	}

	public function test_assistant_ability_binds_when_token_name_does_not(): void {
		$principal = ( new AcpPrincipalFactory() )->resolve(
			3,
			'default',
			7,
			'plain-token',
			array( 'estate:default', 'assistant:21' ),
		);

		$this->assertSame( 21, $principal->assistantId );
	}

	public function test_token_name_wins_over_ability(): void {
		$principal = ( new AcpPrincipalFactory() )->resolve(
			3,
			'default',
			7,
			'oos-assistant-5',
			array( 'assistant:21' ),
		);

		$this->assertSame( 5, $principal->assistantId );
	}

	public function test_default_assistant_metadata_only_when_positive(): void {
		$factory = new AcpPrincipalFactory();

		$withDefault = $factory->resolve( 1, 'default', null, null, null, 33 );
		$without     = $factory->resolve( 1, 'default', null, null, null, 0 );

		$this->assertSame( 33, $withDefault->metadata['default_assistant_id'] );
		$this->assertArrayNotHasKey( 'default_assistant_id', $without->metadata );
	}

	public function test_from_request_parts_handles_user_and_token_objects(): void {
		$factory = new AcpPrincipalFactory();
		$user    = new class {
			public int $id = 8;
		};
		$token   = new class {
			public int $id = 99;
			public string $name = 'oos-assistant-4';
			public array $abilities = array( 'estate:default' );
		};

		$principal = $factory->fromRequestParts( $user, 'default', $token, 2, array( 'role:administrator' ) );

		$this->assertSame( 'laravel:token:99', $principal->id );
		$this->assertSame( 4, $principal->assistantId );
		$this->assertSame( 2, $principal->metadata['default_assistant_id'] );
		$this->assertSame( array( 'role:administrator' ), $principal->capabilities );

		// A session token (TransientToken-shaped: no id) resolves to the user principal.
		$session = $factory->fromRequestParts( $user, 'default', new class {} );

		$this->assertSame( 'laravel:user:8', $session->id );
		$this->assertSame( 0, $session->assistantId );
	}
}
