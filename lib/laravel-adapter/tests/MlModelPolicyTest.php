<?php
/**
 * ML model policy abilities.
 *
 * @package Nvoos\Laravel\Tests
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Nvoos\Laravel\Models\NvoosMlModel;
use Nvoos\Laravel\Policies\MlModelPolicy;

final class MlModelPolicyTest extends TestCase {

	public function test_admin_and_gate_grants_are_honoured(): void {
		$policy = new MlModelPolicy();
		$model  = new NvoosMlModel();

		$admin = new class() {
			public bool $is_admin = true;
		};

		$granted = new class() {
			public function can( string $ability ): bool {
				return 'oos.ml.promote' === $ability;
			}
		};

		$this->assertTrue( $policy->viewAny( $admin ) );
		$this->assertTrue( $policy->delete( $admin, $model ) );
		$this->assertTrue( $policy->promote( $granted, $model ) );
		$this->assertFalse( $policy->delete( $granted, $model ) );
		$this->assertFalse( $policy->viewAny( null ) );
	}
}
