<?php
/**
 * Eloquent ML model store: round trip, aliases, tenant isolation, integrity.
 *
 * @package Nvoos\Laravel\Tests
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Nvoos\Core\Domain\Ml\Exception\ModelSchemaException;
use Nvoos\Core\Domain\Ml\Service\CanonicalJson;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Laravel\Adapter\EloquentMlModelStore;
use Nvoos\Laravel\Adapter\MlTenantContext;
use Nvoos\Laravel\Models\NvoosMlModel;

final class MlModelStoreTest extends TestCase {

	use RefreshDatabase;

	public function test_save_and_load_round_trip(): void {
		$store = $this->app->make( EloquentMlModelStore::class );

		$saved = $store->save( $this->artifact() );
		$this->assertTrue( ctype_digit( $saved->id() ) );

		$loaded = $store->load( $saved->id() );
		$this->assertInstanceOf( ModelArtifact::class, $loaded );
		$this->assertSame( 'linear_regression', $loaded->algorithm() );
		$this->assertEquals( array( 'weights' => array( 2.0 ) ), $loaded->payload() );
		$this->assertSame( array( 'r2' => 0.9 ), $loaded->metrics() );
		$this->assertEquals( array( 'method' => 'sigmoid', 'a' => 1.0, 'b' => 0.0, 'sample_count' => 10 ), $loaded->calibration() );

		$this->assertCount( 1, $store->list() );
		$this->assertCount( 0, $store->list( 'decision_tree' ) );
	}

	public function test_promote_and_resolve_alias(): void {
		$store = $this->app->make( EloquentMlModelStore::class );
		$saved = $store->save( $this->artifact() );

		$store->promote( $saved->id(), 'champion' );

		$this->assertSame( $saved->id(), $store->resolveAlias( 'champion' ) );
		$this->assertSame( array( 'champion' => $saved->id() ), $store->aliases() );
	}

	public function test_champion_delete_requires_force(): void {
		$store = $this->app->make( EloquentMlModelStore::class );
		$saved = $store->save( $this->artifact() );
		$store->promote( $saved->id(), 'champion' );

		$this->assertFalse( $store->delete( $saved->id() ) );
		$this->assertTrue( $store->delete( $saved->id(), true ) );
		$this->assertNull( $store->load( $saved->id() ) );
		$this->assertNull( $store->resolveAlias( 'champion' ) );
	}

	public function test_tenant_isolation(): void {
		$first  = new EloquentMlModelStore( new MlTenantContext( 1 ) );
		$second = new EloquentMlModelStore( new MlTenantContext( 2 ) );

		$saved = $first->save( $this->artifact() );

		$this->assertInstanceOf( ModelArtifact::class, $first->load( $saved->id() ) );
		$this->assertNull( $second->load( $saved->id() ) );
		$this->assertCount( 0, $second->list() );

		$first->promote( $saved->id(), 'champion' );

		$this->assertNull( $second->resolveAlias( 'champion' ) );
	}

	public function test_checksum_mismatch_is_a_schema_error(): void {
		$store = $this->app->make( EloquentMlModelStore::class );
		$saved = $store->save( $this->artifact() );

		DB::table( 'nvoos_ml_models' )
			->where( 'id', (int) $saved->id() )
			->update( array( 'payload_checksum' => str_repeat( '0', 64 ) ) );

		$this->expectException( ModelSchemaException::class );

		$store->load( $saved->id() );
	}

	private function artifact(): ModelArtifact {
		return new ModelArtifact(
			'pending-test',
			'linear_regression',
			1,
			array( 'seed' => 1 ),
			1,
			new FeatureSpec( array( 'x' ) ),
			array( 'r2' => 0.9 ),
			array( 'weights' => array( 2.0 ) ),
			'2026-01-01',
			ModelArtifact::SCHEMA_VERSION,
			CanonicalJson::hash( array( 'weights' => array( 2.0 ) ) ),
			CanonicalJson::hash( array( array( 'x' => 1.0, 'y' => 5.0 ) ) ),
			'3.1.0',
			null,
			null,
			128,
			7,
			array( 'method' => 'sigmoid', 'a' => 1.0, 'b' => 0.0, 'sample_count' => 10 )
		);
	}
}
