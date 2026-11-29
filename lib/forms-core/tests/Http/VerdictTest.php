<?php

/**
 * Tests for Http\Verdict and for the conformance table itself.
 *
 * Two jobs:
 *
 *   1. Pin the verdict vocabulary — the four kinds, which of them may reach the
 *      sink, and the fact that the serialisation always carries every key.
 *   2. Guard the oracle. `tests/fixtures/verdicts.php` is what both bridges
 *      assert against (Proposal 171 §6.4); if a row is malformed, duplicated,
 *      or product-specific, or a gate cannot stop a request, the table stops
 *      being able to prove anything and the drift it exists to catch goes
 *      unnoticed.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Tests\Http;

use Nvoos\FormsCore\Http\Verdict;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Verdict value object + conformance-table integrity.
 */
final class VerdictTest extends TestCase
{
	/**
	 * The gates the ladder is specified to have, per the implementation plan.
	 *
	 * A new gate must be added here as well as to the fixtures, so this list
	 * cannot silently fall behind the ladder.
	 *
	 * @var string[]
	 */
	private const GATES = array(
		'origin',
		'fetch-metadata',
		'proxy-trust',
		'rate-limit',
		'honeypot',
		'timestamp',
		'captcha',
		'payload-caps',
		'idempotency',
		'redirect',
	);

	/**
	 * Gates that only DERIVE a value and never stop a request.
	 *
	 * `proxy-trust` decides which peer address the rest of the ladder should
	 * believe; both of its outcomes are `allow`, because an untrusted forwarded
	 * header is ignored rather than punished — punishing it would leak whether a
	 * proxy is configured. Every other gate is a stop condition and must be able
	 * to keep a request away from the sink.
	 *
	 * @var string[]
	 */
	private const DERIVATION_GATES = array( 'proxy-trust' );

	/**
	 * Load the conformance table.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows(): array
    {
		$rows = require __DIR__ . '/../fixtures/verdicts.php';

		self::assertIsArray($rows);

		return $rows;
	}

	public function test_allow_is_the_only_kind_that_may_reach_the_sink(): void
    {
		self::assertTrue(Verdict::allow()->isAllowed());

		// A discard is a *success to the client* but must never reach the sink:
		// reaching it would store a bot submission. This is the single most
		// important line in the value object.
		self::assertFalse(Verdict::discard()->isAllowed());
		self::assertFalse(Verdict::reject('bad_origin', 403)->isAllowed());
		self::assertFalse(Verdict::redirect('https://example.com/thanks')->isAllowed());
	}

	public function test_named_constructors_set_only_their_own_fields(): void
    {
		$allow = Verdict::allow();
		self::assertSame(Verdict::ALLOW, $allow->kind());
		self::assertSame('', $allow->reason());
		self::assertSame(0, $allow->status());
		self::assertSame('', $allow->target());

		$discard = Verdict::discard();
		self::assertSame(Verdict::DISCARD, $discard->kind());
		self::assertSame('', $discard->reason());
		self::assertSame(0, $discard->status());

		$reject = Verdict::reject('rate_limited', 429);
		self::assertSame(Verdict::REJECT, $reject->kind());
		self::assertSame('rate_limited', $reject->reason());
		self::assertSame(429, $reject->status());
		self::assertSame('', $reject->target());

		$redirect = Verdict::redirect('https://store.example.com/thanks');
		self::assertSame(Verdict::REDIRECT, $redirect->kind());
		self::assertSame(302, $redirect->status());
		self::assertSame('https://store.example.com/thanks', $redirect->target());
	}

	public function test_to_array_always_has_every_key(): void
    {
		$keys = array( 'verdict', 'reason', 'status', 'target' );

		foreach (
			array(
				Verdict::allow(),
				Verdict::discard(),
				Verdict::reject('captcha_failed', 400),
				Verdict::redirect('https://store.example.com/thanks'),
			) as $verdict
		) {
			$array = $verdict->toArray();
			self::assertSame($keys, array_keys($array), 'Every serialisation must carry every key.');
		}
	}

	public function test_verdict_is_final(): void
    {
		// Immutability is the contract: a gate must not be able to mutate a
		// decision after the ladder has moved on.
		self::assertTrue(( new ReflectionClass(Verdict::class) )->isFinal());
	}

	public function test_conformance_table_covers_every_gate(): void
    {
		$seen = array();
		foreach (self::rows() as $row) {
			$seen[ $row['gate'] ] = true;
		}

		$missing = array_diff(self::GATES, array_keys($seen));
		self::assertSame(array(), $missing, 'Gates with no conformance row: ' . implode(', ', $missing));
	}

	public function test_every_stop_gate_can_keep_a_request_away_from_the_sink(): void
    {
		$stops = array();
		foreach (self::rows() as $row) {
			// Reject and discard are both terminal. Which one a gate uses is a
			// product decision (a distinguishable rejection is an enumeration
			// oracle, so the honeypot and the timestamp gate discard silently),
			// but either way the request must not reach the sink.
			if (in_array($row['expect']['verdict'], array( Verdict::REJECT, Verdict::DISCARD ), true)) {
				$stops[ $row['gate'] ] = true;
			}
		}

		$stop_gates = array_values(array_diff(self::GATES, self::DERIVATION_GATES));
		$without    = array_diff($stop_gates, array_keys($stops));

		self::assertSame(
			array(),
			$without,
			'Gates that can never stop a request: ' . implode(', ', $without)
		);
	}

	public function test_derivation_gates_do_not_reject(): void
    {
		// Pinned deliberately: if `proxy-trust` starts rejecting, someone must
		// decide that on purpose, because a rejection there tells an attacker
		// whether the site trusts a proxy — which is the thing F-1 got wrong.
		$rejections = array();
		foreach (self::rows() as $row) {
			if (Verdict::REJECT === $row['expect']['verdict']) {
				$rejections[ $row['gate'] ] = true;
			}
		}

		foreach (self::DERIVATION_GATES as $gate) {
			self::assertArrayNotHasKey($gate, $rejections, "Derivation gate '{$gate}' must not reject.");
		}
	}

	public function test_row_schema_is_well_formed(): void
    {
		$valid_kinds = array( Verdict::ALLOW, Verdict::DISCARD, Verdict::REJECT, Verdict::REDIRECT );
		$names       = array();

		foreach (self::rows() as $index => $row) {
			$where = sprintf('row #%d', $index);

			foreach (array( 'gate', 'name', 'config', 'request', 'expect' ) as $key) {
				self::assertArrayHasKey($key, $row, "{$where} is missing '{$key}'");
			}

			self::assertIsString($row['gate'], "{$where} gate must be a string");
			self::assertIsString($row['name'], "{$where} name must be a string");
			self::assertIsArray($row['config'], "{$where} config must be an array");
			self::assertIsArray($row['request'], "{$where} request must be an array");
			self::assertIsArray($row['expect'], "{$where} expect must be an array");

			self::assertArrayHasKey('verdict', $row['expect'], "{$where} expect is missing 'verdict'");
			self::assertContains(
				$row['expect']['verdict'],
				$valid_kinds,
				"{$where} has an unknown verdict kind"
			);

			// Rejections must carry a reason and a status; the adapters have
			// nothing to render otherwise.
			if (Verdict::REJECT === $row['expect']['verdict']) {
				self::assertArrayHasKey('reason', $row['expect'], "{$where} rejection has no reason");
				self::assertArrayHasKey('status', $row['expect'], "{$where} rejection has no status");
				self::assertIsInt($row['expect']['status'], "{$where} rejection status must be an int");
				self::assertGreaterThanOrEqual(
					400,
					$row['expect']['status'],
					"{$where} rejection status must be >= 400"
				);
				self::assertLessThan(600, $row['expect']['status'], "{$where} rejection status must be < 600");
			}

			self::assertArrayNotHasKey(
				$row['name'],
				$names,
				"Duplicate row name '{$row['name']}' — a rename never reuses an identifier."
			);
			$names[ $row['name'] ] = true;
		}
	}

	public function test_reasons_are_product_neutral(): void
    {
		// The contract must not leak either product's naming. An adapter maps a
		// neutral reason to its own error code; a reason that already says
		// "forge" or "astro" would force the other product to special-case it.
		foreach (self::rows() as $row) {
			$reason = $row['expect']['reason'] ?? '';
			if ('' === $reason) {
				continue;
			}

			self::assertMatchesRegularExpression(
				'/^[a-z][a-z0-9_]*$/',
				$reason,
				"Reason '{$reason}' must be snake_case"
			);
			self::assertStringNotContainsString('forge', $reason, "Reason '{$reason}' leaks a product name");
			self::assertStringNotContainsString('astro', $reason, "Reason '{$reason}' leaks a product name");
		}
	}
}
