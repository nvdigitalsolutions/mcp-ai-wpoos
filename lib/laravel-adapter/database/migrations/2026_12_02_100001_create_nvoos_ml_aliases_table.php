<?php
/**
 * Create the ML model alias table.
 *
 * One row per (tenant, alias). Promotion is an upsert, so moving `champion`
 * from one artifact to another is a single statement. No foreign key is used
 * so the table stays portable across SQLite, MariaDB, and PostgreSQL and the
 * model row can be force-deleted without a cascade.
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
		Schema::create( 'nvoos_ml_aliases', function ( Blueprint $table ) {
			$table->charset   = 'utf8mb4';
			$table->collation = 'utf8mb4_unicode_ci';

			$table->id();
			$table->unsignedBigInteger( 'tenant_id' )->default( 0 );
			$table->string( 'alias', 64 );
			$table->unsignedBigInteger( 'model_id' )->index();
			$table->timestamps();

			$table->unique( array( 'tenant_id', 'alias' ) );
		} );
	}

	public function down(): void {
		Schema::dropIfExists( 'nvoos_ml_aliases' );
	}
};
