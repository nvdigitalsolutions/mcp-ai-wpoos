<?php

/**
 * Counting model store used by the ML adapter tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 */

/**
 * Counts store calls so the request-scoped cache can be asserted.
 */
class WP_MCP_AI_Test_Counting_Model_Store implements \Nvoos\Core\Domain\Contract\ModelStoreInterface, \Nvoos\Core\Domain\Contract\ModelAliasResolverInterface {

	/**
	 * Stored artifacts.
	 *
	 * @var array<string,\Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact>
	 */
	public $models = array();

	/**
	 * Alias map.
	 *
	 * @var array<string,string>
	 */
	public $aliases = array();

	/**
	 * Load call count.
	 *
	 * @var int
	 */
	public $loads = 0;

	/**
	 * List call count.
	 *
	 * @var int
	 */
	public $lists = 0;

	/**
	 * Save an artifact.
	 *
	 * @param \Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact $artifact Artifact.
	 * @return \Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact
	 */
	public function save( \Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact $artifact ): \Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact {
		$id                  = $artifact->id();
		$this->models[ $id ] = $artifact;

		return $artifact;
	}

	/**
	 * Load an artifact.
	 *
	 * @param string $id Model id.
	 * @return \Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact|null
	 */
	public function load( string $id ): ?\Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact {
		++$this->loads;

		return $this->models[ $id ] ?? null;
	}

	/**
	 * List artifacts.
	 *
	 * @param string $algorithm Algorithm filter.
	 * @param int    $limit     Limit.
	 * @return list<\Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact>
	 */
	public function list( string $algorithm = '', int $limit = 50 ): array {
		++$this->lists;

		return array_values( $this->models );
	}

	/**
	 * Promote an artifact.
	 *
	 * @param string $id    Model id.
	 * @param string $alias Alias.
	 * @return \Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact
	 */
	public function promote( string $id, string $alias ): \Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact {
		$this->aliases[ $alias ] = $id;

		return $this->models[ $id ];
	}

	/**
	 * Delete an artifact.
	 *
	 * @param string $id    Model id.
	 * @param bool   $force Force deletion.
	 * @return bool
	 */
	public function delete( string $id, bool $force = false ): bool {
		unset( $this->models[ $id ] );

		return true;
	}

	/**
	 * Resolve an alias.
	 *
	 * @param string $alias Alias.
	 * @return string|null
	 */
	public function resolveAlias( string $alias ): ?string {
		return $this->aliases[ $alias ] ?? null;
	}
}
