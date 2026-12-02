<?php

/**
 * WordPress adapter: per-request artifact cache.
 *
 * Wraps a model store so repeated loads inside one request (list → predict →
 * evaluate) deserialize each artifact once. The cache is request-scoped: it is
 * never persisted and is discarded when the PHP process ends, so external
 * writes are picked up on the next request.
 *
 * @package Nvoos\WordPress
 * @since   3.1.0
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Nvoos\WordPress\Adapter;

use Nvoos\Core\Domain\Contract\ModelAliasResolverInterface;
use Nvoos\Core\Domain\Contract\ModelStoreInterface;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;

class MlArtifactCache implements ModelStoreInterface, ModelAliasResolverInterface
{
	/** @var array<string,ModelArtifact> */
	private array $models = array();

	/** @var array<string,string|null> */
	private array $aliases = array();

	private ModelStoreInterface $inner;

	public function __construct(ModelStoreInterface $inner)
	{
		$this->inner = $inner;
	}

	public function save(ModelArtifact $artifact): ModelArtifact
	{
		$saved = $this->inner->save($artifact);

		$this->models[ $saved->id() ] = $saved;
		$this->aliases                = array();

		return $saved;
	}

	public function load(string $id): ?ModelArtifact
	{
		if (array_key_exists($id, $this->models)) {
			return $this->models[ $id ];
		}

		$artifact = $this->inner->load($id);
		if ($artifact instanceof ModelArtifact) {
			$this->models[ $artifact->id() ] = $artifact;
			if ($artifact->id() !== $id) {
				$this->models[ $id ] = $artifact;
			}
		}

		return $artifact;
	}

	/**
	 * @return list<ModelArtifact>
	 */
	public function list(string $algorithm = '', int $limit = 50): array
	{
		$artifacts = $this->inner->list($algorithm, $limit);
		foreach ($artifacts as $artifact) {
			if ($artifact instanceof ModelArtifact) {
				$this->models[ $artifact->id() ] = $artifact;
			}
		}

		return $artifacts;
	}

	public function promote(string $id, string $alias): ModelArtifact
	{
		$artifact = $this->inner->promote($id, $alias);

		$this->models[ $artifact->id() ] = $artifact;
		$this->aliases                   = array();

		return $artifact;
	}

	public function delete(string $id, bool $force = false): bool
	{
		$deleted = $this->inner->delete($id, $force);
		if ($deleted) {
			unset($this->models[ $id ]);
			$this->aliases = array();
		}

		return $deleted;
	}

	public function resolveAlias(string $alias): ?string
	{
		if (array_key_exists($alias, $this->aliases)) {
			return $this->aliases[ $alias ];
		}

		$resolved = $this->inner instanceof ModelAliasResolverInterface
			? $this->inner->resolveAlias($alias)
			: null;

		$this->aliases[ $alias ] = $resolved;

		return $resolved;
	}

	/**
	 * Drop the request-scoped cache.
	 */
	public function flush(): void
	{
		$this->models  = array();
		$this->aliases = array();
	}
}
