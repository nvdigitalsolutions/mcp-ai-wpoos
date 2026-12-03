<?php

/**
 * Cross-tenant negative tests through the request role (Proposal 177, D3-4).
 *
 * OWASP's Multi-Tenant Security guidance is explicit: test isolation through the
 * same role, connection path, and pooling mode the application uses, prove that
 * cross-tenant operations are denied, prove that same-tenant operations succeed,
 * and exercise connection reuse so a second request cannot observe the first
 * request's tenant context.
 *
 * Every test here runs as the reader or writer role the toolkit actually uses,
 * never as the fixture superuser.
 *
 * @package WP_MCP_AI\Tests\Database
 * @since   1.2.31
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Nvoos\Database\Domain\Service\Database\FilterOperator;
use Nvoos\Database\Domain\Service\Database\Metric;
use Nvoos\Database\Domain\Service\Database\RefusalCode;
use Nvoos\Database\Domain\ValueObject\Database\AggregateQuery;
use Nvoos\Database\Domain\ValueObject\Database\FilterClause;
use Nvoos\Database\Domain\ValueObject\Database\MetricClause;
use Nvoos\Database\Domain\ValueObject\Database\RawQuery;
use Nvoos\Database\Domain\ValueObject\Database\SelectQuery;
use Nvoos\Database\Domain\ValueObject\Database\PrincipalRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tenant isolation negatives.
 */
#[CoversClass( WP_MCP_AI_Db_Executor::class )]
final class TenantNegativeTest extends TestCase {

	use PostgresFixture;

	/**
	 * Skip without a DSN and load the fixture.
	 */
	protected function setUp(): void {
		parent::setUp();
		self::maybe_skip_postgres();
		self::bootstrap_fixtures();
	}

	/**
	 * A caller filter naming another tenant yields zero rows, not an error.
	 */
	public function test_cross_tenant_filter_returns_zero_rows(): void {
		$parts = self::make_executor( 'reader', 'tenant-a' );

		$result = $parts['executor']->select(
			'warehouse',
			'tenant',
			new SelectQuery(
				relation: 'reporting.orders',
				columns: array( 'order_id', 'tenant_id' ),
				filters: array( new FilterClause( 'tenant_id', FilterOperator::EQUALS, 'tenant-b' ) ),
				limit: 5
			)
		);

		$this->assertSame( 0, $result->rowCount );
	}

	/**
	 * The same filter without the caller-supplied tenant still returns only the
	 * scope's tenant.
	 */
	public function test_same_tenant_read_succeeds_and_never_returns_another_tenant(): void {
		$parts = self::make_executor( 'reader', 'tenant-a' );

		$result = $parts['executor']->select(
			'warehouse',
			'tenant',
			new SelectQuery(
				relation: 'reporting.orders',
				columns: array( 'order_id', 'tenant_id' ),
				limit: 20
			)
		);

		$this->assertSame( 20, $result->rowCount );

		foreach ( $result->rows as $row ) {
			$this->assertSame( 'tenant-a', $row['tenant_id'] );
		}
	}

	/**
	 * A cross-tenant aggregate returns zero, not the other tenant's count.
	 */
	public function test_cross_tenant_aggregate_returns_zero(): void {
		$parts = self::make_executor( 'reader', 'tenant-a' );

		$result = $parts['executor']->aggregate(
			'warehouse',
			'tenant',
			new AggregateQuery(
				relation: 'reporting.orders',
				metrics: array( new MetricClause( Metric::COUNT, 'n' ) ),
				filters: array( new FilterClause( 'tenant_id', FilterOperator::EQUALS, 'tenant-b' ) ),
				limit: 1
			)
		);

		$this->assertSame( 0, (int) $result->rows[0]['n'] );
	}

	/**
	 * Raw SQL under the request role cannot read another tenant, even with a
	 * caller-authored predicate.
	 */
	public function test_raw_sql_cannot_read_another_tenant(): void {
		$parts = self::make_executor( 'reader', 'tenant-a' );

		$result = $parts['executor']->query(
			'warehouse',
			'tenant',
			new RawQuery(
				"SELECT order_id FROM reporting.orders WHERE tenant_id = 'tenant-b' LIMIT 5"
			)
		);

		$this->assertSame( 0, $result->rowCount );
	}

	/**
	 * Sequential calls across tenants over the same executor objects do not leak
	 * tenant state between requests.
	 */
	public function test_connection_reuse_does_not_leak_the_tenant(): void {
		$tenant_a = self::make_executor( 'reader', 'tenant-a' );
		$tenant_b = self::make_executor( 'reader', 'tenant-b' );

		$read = static function ( array $parts ): array {
			$result = $parts['executor']->select(
				'warehouse',
				'tenant',
				new SelectQuery(
					relation: 'reporting.orders',
					columns: array( 'tenant_id' ),
					limit: 5
				)
			);

			return array_column( $result->rows, 'tenant_id' );
		};

		$this->assertSame( array_fill( 0, 5, 'tenant-a' ), $read( $tenant_a ) );
		$this->assertSame( array_fill( 0, 5, 'tenant-b' ), $read( $tenant_b ) );
		$this->assertSame( array_fill( 0, 5, 'tenant-a' ), $read( $tenant_a ) );
	}

	/**
	 * A proposed update cannot reassign the tenant column.
	 */
	public function test_write_cannot_change_the_tenant_column(): void {
		$parts = self::make_executor( 'writer', 'tenant-a' );

		$writer = new WP_MCP_AI_Db_Writer(
			$parts['connections'],
			$parts['scopes'],
			new WP_MCP_AI_Db_Catalogue( $parts['factory'], new WP_MCP_AI_Db_Array_Cache() ),
			$parts['factory'],
			$parts['audit'],
			new WP_MCP_AI_Db_Proposal_Store(),
			static fn (): ?string => 'tenant-a'
		);

		self::assert_refusal(
			static fn () => $writer->propose(
				new PrincipalRef( 'assistant', '42' ),
				'warehouse',
				'writer',
				array(
					'operation' => 'update',
					'relation'  => 'reporting.orders',
					'set'       => array( 'tenant_id' => 'tenant-b' ),
					'filters'   => array(
						array(
							'column' => 'order_id',
							'op'     => 'eq',
							'value'  => 1,
						),
					),
				),
				'Cross-tenant reassignment.'
			),
			RefusalCode::COLUMN_NOT_ALLOWED->value
		);
	}
}
