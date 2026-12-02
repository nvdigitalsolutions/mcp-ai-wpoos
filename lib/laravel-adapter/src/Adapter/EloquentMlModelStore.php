<?php
/**
 * Laravel adapter: ModelStoreInterface over Eloquent.
 *
 * Proposal 176 E10. Stores one immutable artifact version per row and keeps
 * aliases in a separate table so promotion is an upsert rather than a rewrite
 * of the artifact. Every query is tenant-scoped through {@see MlTenantContext}.
 *
 * The payload is serialiser output stored as text and checksummed on write; it
 * is never hydrated as a PHP object. A checksum mismatch is a schema error, not
 * an empty model, so a corrupted row cannot silently become a prediction.
 *
 * @package Nvoos\Laravel
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use Nvoos\Core\Domain\Contract\ModelAliasResolverInterface;
use Nvoos\Core\Domain\Contract\ModelStoreInterface;
use Nvoos\Core\Domain\Ml\Exception\ModelSchemaException;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Infrastructure\Ml\Serializer\JsonModelSerializer;
use Nvoos\Laravel\Models\NvoosMlAlias;
use Nvoos\Laravel\Models\NvoosMlModel;

class EloquentMlModelStore implements ModelStoreInterface, ModelAliasResolverInterface {

	/**
	 * Largest payload accepted; mirrors the WordPress adapter ceiling.
	 */
	public const MAX_PAYLOAD_BYTES = 8388608;

	/**
	 * Stable error code for an oversized payload.
	 */
	public const ERROR_TOO_LARGE = 'ml_model_too_large';

	private JsonModelSerializer $serializer;

	private MlTenantContext $tenant;

	public function __construct( ?MlTenantContext $tenant = null, ?JsonModelSerializer $serializer = null ) {
		$this->tenant     = $tenant ?? new MlTenantContext();
		$this->serializer = $serializer ?? new JsonModelSerializer();
	}

	/**
	 * Persist a new artifact version.
	 *
	 * @param ModelArtifact $artifact Artifact to store.
	 * @return ModelArtifact Artifact with the storage id.
	 *
	 * @throws ModelSchemaException When the payload exceeds the ceiling.
	 */
	public function save( ModelArtifact $artifact ): ModelArtifact {
		$payload = $this->serializer->serialize( $artifact );
		$bytes   = strlen( $payload );

		if ( $bytes > self::MAX_PAYLOAD_BYTES ) {
			throw new ModelSchemaException( self::ERROR_TOO_LARGE . ': model payload exceeds the 8 MB ceiling.' );
		}

		$row = NvoosMlModel::query()->create(
			array(
				'tenant_id'          => $this->tenant->id(),
				'algorithm'          => $artifact->algorithm(),
				'version'            => max( 1, $artifact->version() ),
				'parent_version'     => null,
				'params'             => $artifact->params(),
				'seed'               => $artifact->seed(),
				'feature_spec'       => $artifact->featureSpec()->toArray(),
				'metrics'            => $artifact->metrics(),
				'model_card'         => $artifact->modelCard()?->toArray(),
				'calibration'        => $artifact->calibration(),
				'payload'            => $payload,
				'payload_bytes'      => $bytes,
				'payload_checksum'   => hash( 'sha256', $payload ),
				'content_hash'       => $artifact->contentHash(),
				'training_data_hash' => $artifact->trainingDataHash(),
				'code_version'       => $artifact->codeVersion(),
				'size_bytes'         => $artifact->sizeBytes(),
				'created_by'         => is_int( $artifact->createdBy() ) ? $artifact->createdBy() : null,
			)
		);

		return $artifact->withId( (string) $row->getKey() );
	}

	/**
	 * Load one artifact by storage id.
	 *
	 * @param string $id Artifact id.
	 * @return ModelArtifact|null
	 *
	 * @throws ModelSchemaException When the stored payload is corrupted.
	 */
	public function load( string $id ): ?ModelArtifact {
		if ( ! ctype_digit( $id ) ) {
			return null;
		}

		$row = NvoosMlModel::query()
			->where( 'tenant_id', $this->tenant->id() )
			->find( (int) $id );

		return $row instanceof NvoosMlModel ? $this->hydrate( $row ) : null;
	}

	/**
	 * List artifacts, newest first.
	 *
	 * @param string $algorithm Algorithm filter.
	 * @param int    $limit     Maximum rows.
	 * @return list<ModelArtifact>
	 */
	public function list( string $algorithm = '', int $limit = 50 ): array {
		$query = NvoosMlModel::query()->where( 'tenant_id', $this->tenant->id() );

		if ( '' !== $algorithm ) {
			$query->where( 'algorithm', $algorithm );
		}

		$artifacts = array();
		foreach ( $query->orderByDesc( 'id' )->limit( max( 1, min( 200, $limit ) ) )->get() as $row ) {
			if ( $row instanceof NvoosMlModel ) {
				$artifacts[] = $this->hydrate( $row );
			}
		}

		return $artifacts;
	}

	/**
	 * Point an alias at an artifact.
	 *
	 * @param string $id    Artifact id.
	 * @param string $alias Alias name.
	 * @return ModelArtifact
	 */
	public function promote( string $id, string $alias ): ModelArtifact {
		$artifact = $this->load( $id );
		if ( ! $artifact instanceof ModelArtifact ) {
			throw new ModelSchemaException( 'Model artifact not found for promotion.' );
		}

		NvoosMlAlias::query()->updateOrCreate(
			array(
				'tenant_id' => $this->tenant->id(),
				'alias'     => $alias,
			),
			array( 'model_id' => (int) $id )
		);

		return $artifact;
	}

	/**
	 * Delete an artifact, refusing the current champion unless forced.
	 *
	 * @param string $id    Artifact id.
	 * @param bool   $force Force deletion.
	 */
	public function delete( string $id, bool $force = false ): bool {
		$artifact = $this->load( $id );
		if ( ! $artifact instanceof ModelArtifact ) {
			return false;
		}

		if ( ! $force && $this->resolveAlias( 'champion' ) === (string) $id ) {
			return false;
		}

		NvoosMlAlias::query()
			->where( 'tenant_id', $this->tenant->id() )
			->where( 'model_id', (int) $id )
			->delete();

		NvoosMlModel::query()
			->where( 'tenant_id', $this->tenant->id() )
			->whereKey( (int) $id )
			->delete();

		return true;
	}

	/**
	 * Resolve an alias to an artifact id.
	 *
	 * @param string $alias Alias name.
	 */
	public function resolveAlias( string $alias ): ?string {
		$row = NvoosMlAlias::query()
			->where( 'tenant_id', $this->tenant->id() )
			->where( 'alias', $alias )
			->first();

		return $row instanceof NvoosMlAlias ? (string) $row->model_id : null;
	}

	/**
	 * All aliases for the current tenant.
	 *
	 * @return array<string,string>
	 */
	public function aliases(): array {
		$aliases = array();

		foreach (
			NvoosMlAlias::query()->where( 'tenant_id', $this->tenant->id() )->get() as $row
		) {
			if ( $row instanceof NvoosMlAlias ) {
				$aliases[ (string) $row->alias ] = (string) $row->model_id;
			}
		}

		return $aliases;
	}

	/**
	 * Rebuild an artifact from a stored row, verifying its checksum first.
	 *
	 * @param NvoosMlModel $row Stored row.
	 *
	 * @throws ModelSchemaException When the checksum does not match.
	 */
	private function hydrate( NvoosMlModel $row ): ModelArtifact {
		$payload = (string) $row->payload;

		if ( ! hash_equals( (string) $row->payload_checksum, hash( 'sha256', $payload ) ) ) {
			throw new ModelSchemaException( 'Stored ML payload failed its checksum.' );
		}

		return $this->serializer->deserialize( $payload )->withId( (string) $row->getKey() );
	}
}
