<?php

/**
 * Tenant-column scope tests and cross-engine compilation parity.
 *
 * Proposal 177 D3-3 and D3-5. Two properties matter:
 *
 *   1. A scope that declares `tenant_column` compiles `<column> = <tenant>` into
 *      every structured read, and refuses when no tenant is resolved or the
 *      relation lacks the column.
 *   2. The same fixture compiles to the same statement on PostgreSQL, MySQL, and
 *      MariaDB — identical predicates, ordering, and bindings, differing only in
 *      identifier quoting. That is the contract a live two-engine parity run
 *      depends on.
 *
 * @package Nvoos\Database\Tests
 * @since   1.2.29
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Database\Tests\Unit\Domain\Service\Database;

use Nvoos\Database\Domain\Service\Database\RefusalCode;
use Nvoos\Database\Domain\Service\Database\StatementGrammar;
use Nvoos\Database\Domain\ValueObject\Database\ScopeDescriptor;
use Nvoos\Database\Domain\ValueObject\Database\SearchQuery;
use Nvoos\Database\Domain\ValueObject\Database\SelectQuery;
use PHPUnit\Framework\TestCase;

final class TenantScopeTest extends TestCase
{
    use RefusalAssertions;

    private StatementGrammar $grammar;

    protected function setUp(): void
    {
        $this->grammar = new StatementGrammar();
    }

    /**
     * A tenant-column scope with no row-filter rules.
     */
    private function tenantColumnScope(): ScopeDescriptor
    {
        return DatabaseFixtures::scope(
            array(
                'row_filter' => array(),
                'tenant_column' => 'tenant_id',
            )
        );
    }

    	public function test_tenant_column_compiles_a_predicate_on_every_engine(): void
    	{
    		foreach (array('pgsql', 'mysql', 'mariadb') as $engine) {
    			$statement = $this->grammar->select(
    				$this->tenantColumnScope(),
    				DatabaseFixtures::catalogue(),
    				SelectQuery::fromArray(array('relation' => 'reporting.orders')),
    				DatabaseFixtures::tenant(),
    				$engine,
    				DatabaseFixtures::limits()
    			);

    			self::assertStringContainsString('tenant_id', $statement->sql, $engine);
    			self::assertContains(DatabaseFixtures::tenant(), array_values($statement->bindings), $engine);
    		}
    	}

    	public function test_tenant_predicate_is_anded_with_caller_filters(): void
    	{
    		$statement = $this->grammar->select(
    			$this->tenantColumnScope(),
    			DatabaseFixtures::catalogue(),
    			SelectQuery::fromArray(
    				array(
    					'relation' => 'reporting.orders',
    					'filters' => array(
    						array('column' => 'status', 'op' => 'eq', 'value' => 'paid'),
    					),
    				)
    			),
    			DatabaseFixtures::tenant(),
    			'mysql',
    			DatabaseFixtures::limits()
    		);

    		$bindings = array_values($statement->bindings);

    		self::assertContains('paid', $bindings);
    		self::assertContains(DatabaseFixtures::tenant(), $bindings);
    		self::assertStringContainsString('tenant_id', $statement->sql);
    		self::assertStringContainsString('status', $statement->sql);
    		self::assertStringContainsString(' AND ', $statement->sql);
    	}

    public function test_an_explicit_rule_on_the_tenant_column_wins(): void
    {
        $scope = DatabaseFixtures::scope(array('tenant_column' => 'tenant_id'));

        $statement = $this->grammar->select(
            $scope,
            DatabaseFixtures::catalogue(),
            SelectQuery::fromArray(array('relation' => 'reporting.orders')),
            DatabaseFixtures::tenant(),
            'pgsql',
            DatabaseFixtures::limits()
        );

        		$matched = preg_match_all( '/tenant_id[`"]?\s*=/', $statement->sql );

        		self::assertSame( 1, $matched );
    }

    public function test_tenant_column_refuses_when_no_tenant_is_resolved(): void
    {
        $this->assertRefusal(
            RefusalCode::FILTER_UNMAPPABLE,
            fn (): mixed => $this->grammar->select(
                $this->tenantColumnScope(),
                DatabaseFixtures::catalogue(),
                SelectQuery::fromArray(array('relation' => 'reporting.orders')),
                null,
                'pgsql',
                DatabaseFixtures::limits()
            )
        );
    }

    public function test_tenant_column_missing_from_the_relation_is_a_refusal(): void
    {
        $scope = DatabaseFixtures::scope(
            array(
                'row_filter' => array(),
                'tenant_column' => 'account_id',
            )
        );

        $this->assertRefusal(
            RefusalCode::FILTER_UNMAPPABLE,
            fn (): mixed => $this->grammar->select(
                $scope,
                DatabaseFixtures::catalogue(),
                SelectQuery::fromArray(array('relation' => 'reporting.orders')),
                DatabaseFixtures::tenant(),
                'pgsql',
                DatabaseFixtures::limits()
            )
        );
    }

    public function test_tenant_column_applies_to_search(): void
    {
        $statement = $this->grammar->search(
            $this->tenantColumnScope(),
            DatabaseFixtures::catalogue(),
        		    SearchQuery::fromArray(
        				array(
        					'relation' => 'reporting.orders',
        					'term' => 'paid',
        				)
        			),
            DatabaseFixtures::tenant(),
            'mariadb',
            DatabaseFixtures::limits()
        );

        		self::assertStringContainsString('tenant_id', $statement->sql);
        		self::assertContains(DatabaseFixtures::tenant(), array_values($statement->bindings));
    }

    public function test_tenant_column_round_trips_through_the_descriptor(): void
    {
        $stored = DatabaseFixtures::scope(
            array(
                'row_filter' => array(),
                'tenant_column' => 'Tenant_ID',
            )
        )->toArray();

        self::assertSame('tenant_id', $stored['tenant_column']);

        $restored = ScopeDescriptor::fromArray($stored);

        self::assertSame('tenant_id', $restored->tenantColumn);
    }

    public function test_a_shared_scope_has_no_tenant_column(): void
    {
        self::assertNull(DatabaseFixtures::scope()->tenantColumn);
        self::assertArrayHasKey('tenant_column', DatabaseFixtures::scope()->toArray());
    }

    /**
     * The same fixture compiles identically on PostgreSQL, MySQL, and MariaDB
     * once identifier quoting is normalised.
     */
    public function test_cross_engine_compilation_parity(): void
    {
        $query = SelectQuery::fromArray(
            array(
                'relation' => 'reporting.orders',
                'columns' => array('order_id', 'total_minor', 'placed_at'),
                'filters' => array(
                    array('column' => 'status', 'op' => 'eq', 'value' => 'paid'),
                ),
                'order' => array(
                    array('column' => 'placed_at', 'direction' => 'desc'),
                ),
                'limit' => 25,
            )
        );

        $compiled = array();

        foreach (array('pgsql', 'mysql', 'mariadb') as $engine) {
            $compiled[$engine] = $this->grammar->select(
                $this->tenantColumnScope(),
                DatabaseFixtures::catalogue(),
                $query,
                DatabaseFixtures::tenant(),
                $engine,
                DatabaseFixtures::limits()
            );
        }

        $normalise = static fn (string $sql): string => (string) preg_replace('/[`"]/', '', $sql);

        $postgres = $normalise($compiled['pgsql']->sql);

        self::assertSame($postgres, $normalise($compiled['mysql']->sql));
        self::assertSame($postgres, $normalise($compiled['mariadb']->sql));

        self::assertSame(array_values($compiled['pgsql']->bindings), array_values($compiled['mysql']->bindings));
        self::assertSame(array_values($compiled['pgsql']->bindings), array_values($compiled['mariadb']->bindings));
    }
}
