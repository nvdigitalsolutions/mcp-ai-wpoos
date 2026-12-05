<?php

/**
 * The OpenAI `/models` view of an estate.
 *
 * Two families, one list: raw models the estate's router publishes, and the
 * assistants the host chose to expose. The ids are stable and encode the mode,
 * so a Flow model or any OpenAI client can select one without a second lookup.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\OpenAi;

use Nvoos\Core\Application\Provider\ProviderRouter;

final readonly class OpenAiModelCatalogue
{
    /**
     * @param list<array{id: int|string, name?: string, created?: int}> $assistants Exposed assistants.
     */
    public function __construct(
        private ProviderRouter $router,
        private array $assistants = array(),
    ) {
    }

    /**
     * Build the OpenAI list envelope.
     *
     * @param null|callable(array<string, mixed>): bool $filter Optional estate filter.
     *
     * @return array{object: string, data: list<array<string, mixed>>}
     */
    public function toArray(?callable $filter = null): array
    {
        $created = time();
        $data    = array();

        foreach ($this->router->listAllModels() as $provider => $models) {
            foreach ($models as $model) {
                if (! is_string($model) || '' === $model) {
                    continue;
                }

                $entry = array(
                    'id'       => 'nvoos/' . $provider . '/' . $model,
                    'object'   => 'model',
                    'created'  => $created,
                    'owned_by' => $provider,
                    'name'     => $provider . ' / ' . $model,
                );

                if (null === $filter || $filter($entry)) {
                    $data[] = $entry;
                }
            }
        }

        foreach ($this->assistants as $assistant) {
            $id = $assistant['id'] ?? null;

            if (! is_int($id) && ! ( is_string($id) && '' !== $id )) {
                continue;
            }

            $name    = isset($assistant['name']) && is_string($assistant['name']) && '' !== $assistant['name']
                ? $assistant['name']
                : 'Assistant ' . $id;
            $created_at = isset($assistant['created']) && is_int($assistant['created']) && $assistant['created'] > 0
                ? $assistant['created']
                : $created;

            $entry = array(
                'id'       => 'nvoos/assistant/' . $id,
                'object'   => 'model',
                'created'  => $created_at,
                'owned_by' => 'nvoos',
                'name'     => $name,
            );

            if (null === $filter || $filter($entry)) {
                $data[] = $entry;
            }
        }

        usort(
            $data,
            static function (array $left, array $right): int {
                return strcmp((string) $left['id'], (string) $right['id']);
            }
        );

        return array(
            'object' => 'list',
            'data'   => array_values($data),
        );
    }
}
