<?php

/**
 * In-memory model store for service tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Ml\Support;

use Nvoos\Core\Domain\Contract\ModelAliasResolverInterface;
use Nvoos\Core\Domain\Contract\ModelStoreInterface;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use RuntimeException;

final class InMemoryModelStore implements ModelStoreInterface, ModelAliasResolverInterface
{
    /** @var array<string,ModelArtifact> */
    private array $models = array();

    /** @var array<string,string> */
    private array $aliases = array();

    private int $next_id = 1;

    public function save(ModelArtifact $artifact): ModelArtifact
    {
        $id = $artifact->id();
        if (str_starts_with($id, 'pending-')) {
            $id       = 'model-' . $this->next_id++;
            $artifact = $artifact->withId($id);
        }

        $this->models[$id] = $artifact;

        return $artifact;
    }

    public function load(string $id): ?ModelArtifact
    {
        if (isset($this->aliases[$id])) {
            $id = $this->aliases[$id];
        }

        return $this->models[$id] ?? null;
    }

    /** @return list<ModelArtifact> */
    public function list(string $algorithm = '', int $limit = 50): array
    {
        $models = array();
        foreach ($this->models as $model) {
            if ($algorithm === '' || $model->algorithm() === $algorithm) {
                $models[] = $model;
            }
        }

        return array_slice($models, 0, $limit);
    }

    public function promote(string $id, string $alias): ModelArtifact
    {
        $model = $this->load($id);
        if ($model === null) {
            throw new RuntimeException('Model not found: ' . $id);
        }

        $this->aliases[$alias] = $model->id();

        return $model;
    }

    public function delete(string $id, bool $force = false): bool
    {
        unset($this->models[$id]);

        return true;
    }

    public function resolveAlias(string $alias): ?string
    {
        return $this->aliases[$alias] ?? null;
    }
}
