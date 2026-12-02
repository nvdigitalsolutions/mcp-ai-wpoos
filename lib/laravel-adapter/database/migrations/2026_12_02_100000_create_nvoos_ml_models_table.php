<?php
/**
 * Create the ML model artifact table.
 *
 * Proposal 176 E10. One row is one immutable artifact version. The serialised
 * payload is JSON (never PHP serialisation), checksummed on write and verified
 * on read. `tenant_id` scopes every query; 0 is the single-tenant default.
 *
 * @package Nvoos\Laravel
 * @since   3.2.0
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {

	public function up(): void {
		Schema::create( 'nvoos_ml_models', function ( Blueprint $table ) {
			$table->charset   = 'utf8mb4';
			$table->collation = 'utf8mb4_unicode_ci';

			$table->id();
			$table->unsignedBigInteger( 'tenant_id' )->default( 0 )->index();

			$table->string( 'algorithm', 64 )->index();
			$table->unsignedInteger( 'version' )->default( 1 );
			$table->unsignedInteger( 'parent_version' )->nullable();

			$table->json( 'params' )->nullable();
			$table->bigInteger( 'seed' )->nullable();
			$table->json( 'feature_spec' );
			$table->json( 'metrics' )->nullable();
			$table->json( 'model_card' )->nullable();
			$table->json( 'calibration' )->nullable();

			$table->longText( 'payload' );
			$table->unsignedBigInteger( 'payload_bytes' );
			$table->char( 'payload_checksum', 64 );
			$table->char( 'content_hash', 64 )->nullable();
			$table->char( 'training_data_hash', 64 )->nullable();
			$table->string( 'code_version', 32 )->nullable();
			$table->unsignedInteger( 'size_bytes' )->nullable();

			$table->unsignedBigInteger( 'created_by' )->nullable();
			$table->timestamps();

			$table->index( array( 'tenant_id', 'algorithm' ) );
			$table->index( array( 'tenant_id', 'created_at' ) );
		} );
	}

	public function down(): void {
		Schema::dropIfExists( 'nvoos_ml_models' );
	}
};
