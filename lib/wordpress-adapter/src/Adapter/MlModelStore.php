<?php

/**
 * WordPress adapter: model store backed by a private custom post type.
 *
 * Stores the serialised model artifact in post_content and provenance in
 * post meta. Aliases live in a site option so promotion is a single atomic
 * update, and the champion cannot be deleted without an explicit force.
 *
 * @package Nvoos\WordPress
 * @since   3.0.0
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Nvoos\WordPress\Adapter;

use Nvoos\Core\Domain\Contract\ModelAliasResolverInterface;
use Nvoos\Core\Domain\Contract\ModelStoreInterface;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Infrastructure\Ml\Serializer\JsonModelSerializer;

class MlModelStore implements ModelStoreInterface, ModelAliasResolverInterface
{
	public const POST_TYPE = 'wp_mcp_ai_ml_model';

	private const META_ALGORITHM      = '_ml_algorithm';
	private const META_VERSION        = '_ml_version';
	private const META_PARAMS         = '_ml_params';
	private const META_METRICS        = '_ml_metrics';
	private const META_SEED           = '_ml_seed';
	private const META_SCHEMA_VERSION = '_ml_schema_version';
	private const META_ALIASES        = '_ml_aliases';
	private const OPTION_ALIASES      = 'wp_mcp_ai_ml_model_aliases';

	private JsonModelSerializer $serializer;

	public function __construct(?JsonModelSerializer $serializer = null)
    {
		$this->serializer = $serializer ?? new JsonModelSerializer();
	}

	/**
	 * Register the private model post type.
	 *
	 * Idempotent; safe to call from a tool execution because the post type is
	 * private and never exposed in the admin or REST API.
	 *
	 * @return void
	 */
	public static function registerPostType(): void
    {
		if (\post_type_exists(self::POST_TYPE)) {
			return;
		}

		\registerPostType(
			self::POST_TYPE,
			array(
				'label'              => 'ML Models',
				'public'             => false,
				'show_ui'            => false,
				'show_in_rest'       => false,
				'publicly_queryable' => false,
				'exclude_from_search' => true,
				'capability_type'    => 'post',
				'map_meta_cap'       => true,
				'supports'           => array( 'title', 'editor' ),
			)
		);
	}

	public function save(ModelArtifact $artifact): ModelArtifact
    {
		self::registerPostType();
		$version = max(1, $artifact->version());

		$post_id = \wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $artifact->algorithm() . ' v' . $version,
				'post_content' => \wp_slash($this->serializer->serialize($artifact)),
			),
			true
		);

		if (\is_wp_error($post_id) || 0 === (int) $post_id) {
			throw new \RuntimeException('Could not persist the ML model artifact.');
		}

		$post_id = (int) $post_id;

		\update_post_meta($post_id, self::META_ALGORITHM, $artifact->algorithm());
		\update_post_meta($post_id, self::META_VERSION, $version);
		\update_post_meta($post_id, self::META_PARAMS, $artifact->params());
		\update_post_meta($post_id, self::META_METRICS, $artifact->metrics());
		\update_post_meta($post_id, self::META_SEED, $artifact->seed());
		\update_post_meta($post_id, self::META_SCHEMA_VERSION, $artifact->schemaVersion());

		return $artifact->withId((string) $post_id);
	}

	public function load(string $id): ?ModelArtifact
    {
		$post = \get_post((int) $id);
		if (! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type) {
			return null;
		}

		$json = (string) $post->post_content;
		try {
			$artifact = $this->serializer->deserialize($json);
		} catch (\Throwable $exception) {
			try {
				$artifact = $this->serializer->deserialize(\wp_unslash($json));
			} catch (\Throwable $unslashed_exception) {
				return null;
			}
		}

		return $artifact->withId((string) $post->ID);
	}

	public function list(string $algorithm = '', int $limit = 50): array
    {
		self::registerPostType();
		$args = array(
			'post_type'        => self::POST_TYPE,
			'post_status'      => 'publish',
			'numberposts'      => max(1, min(200, $limit)),
			'orderby'          => 'date',
			'order'            => 'DESC',
			'suppress_filters' => false,
		);

		if ('' !== $algorithm) {
			$args['meta_key']   = self::META_ALGORITHM;
			$args['meta_value'] = $algorithm;
		}

		$posts    = \get_posts($args);
		$artifacts = array();

		foreach ($posts as $post) {
			if (! $post instanceof \WP_Post) {
				continue;
			}
			$artifact = $this->load((string) $post->ID);
			if ($artifact !== null) {
				$artifacts[] = $artifact;
			}
		}

		return $artifacts;
	}

	public function promote(string $id, string $alias): ModelArtifact
    {
		$artifact = $this->load($id);
		if ($artifact === null) {
			throw new \RuntimeException('Model artifact not found.');
		}

		$aliases = $this->aliases();
		$previous = $aliases[ $alias ] ?? null;

		$aliases[ $alias ] = (string) $artifact->id();
		\update_option(self::OPTION_ALIASES, $aliases, false);

		if ($previous !== null && $previous !== (string) $artifact->id()) {
			$this->removeAliasMeta($previous, $alias);
		}

		$current = \get_post_meta((int) $artifact->id(), self::META_ALIASES, true);
		$current = is_array($current) ? $current : array();
		if (! in_array($alias, $current, true)) {
			$current[] = $alias;
		}
		\update_post_meta((int) $artifact->id(), self::META_ALIASES, $current);

		return $artifact;
	}

	public function delete(string $id, bool $force = false): bool
    {
		self::registerPostType();
		if (! $force && $this->resolveAlias('champion') === (string) $id) {
			return false;
		}

		$deleted = \wp_delete_post((int) $id, true);
		if (! $deleted) {
			return false;
		}

		$aliases = $this->aliases();
		foreach ($aliases as $alias => $model_id) {
			if ((string) $model_id === (string) $id) {
				unset($aliases[ $alias ]);
			}
		}
		\update_option(self::OPTION_ALIASES, $aliases, false);

		return true;
	}

	public function resolveAlias(string $alias): ?string
    {
		$aliases = $this->aliases();

		return isset($aliases[ $alias ]) ? (string) $aliases[ $alias ] : null;
	}

	/** @return array<string,string> */
	public function aliases(): array
    {
		$aliases = \get_option(self::OPTION_ALIASES, array());
		if (! is_array($aliases)) {
			return array();
		}

		$result = array();
		foreach ($aliases as $alias => $model_id) {
			$result[ (string) $alias ] = (string) $model_id;
		}

		return $result;
	}

	private function removeAliasMeta(string $id, string $alias): void
    {
		$current = \get_post_meta((int) $id, self::META_ALIASES, true);
		if (! is_array($current)) {
			return;
		}

		$current = array_values(array_filter($current, static fn($value) => $value !== $alias));
		\update_post_meta((int) $id, self::META_ALIASES, $current);
	}
}
