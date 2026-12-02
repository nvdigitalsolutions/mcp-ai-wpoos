<?php
/**
 * Authorization policy for stored ML models.
 *
 * Abilities are named `oos.ml.view`, `oos.ml.promote`, and `oos.ml.delete` so a
 * host application can grant them through its own Gate definitions. A user
 * flagged `is_admin` is allowed every ability as a safe default for the
 * single-tenant package install.
 *
 * @package Nvoos\Laravel
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Policies;

use Nvoos\Laravel\Models\NvoosMlModel;

class MlModelPolicy {

	/**
	 * Can the user list models?
	 *
	 * @param mixed $user Acting user.
	 */
	public function viewAny( mixed $user ): bool {
		return $this->permits( $user, 'view' );
	}

	/**
	 * Can the user read one model?
	 *
	 * @param mixed        $user  Acting user.
	 * @param NvoosMlModel $model Model row.
	 */
	public function view( mixed $user, NvoosMlModel $model ): bool {
		return $this->permits( $user, 'view' );
	}

	/**
	 * Can the user promote an alias?
	 *
	 * @param mixed        $user  Acting user.
	 * @param NvoosMlModel $model Model row.
	 */
	public function promote( mixed $user, NvoosMlModel $model ): bool {
		return $this->permits( $user, 'promote' );
	}

	/**
	 * Can the user delete a model?
	 *
	 * @param mixed        $user  Acting user.
	 * @param NvoosMlModel $model Model row.
	 */
	public function delete( mixed $user, NvoosMlModel $model ): bool {
		return $this->permits( $user, 'delete' );
	}

	/**
	 * Resolve an ability through the host Gate or the admin fallback.
	 *
	 * @param mixed  $user    Acting user.
	 * @param string $ability Short ability name.
	 */
	private function permits( mixed $user, string $ability ): bool {
		if ( null === $user ) {
			return false;
		}

		if ( is_object( $user ) && method_exists( $user, 'can' ) && $user->can( 'oos.ml.' . $ability ) ) {
			return true;
		}

		return is_object( $user ) && ! empty( $user->is_admin );
	}
}
