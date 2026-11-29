<?php

/**
 * The ingress verdict — what the gate ladder decided, and why.
 *
 * Every gate in the shared ladder returns one of these instead of a boolean, so
 * a rejection carries its reason and its HTTP status with it. That makes the
 * ladder testable as a pure function and lets the two adapters render the same
 * decision differently (a JSON envelope for the Forge Bridge, a `?error=1`
 * redirect for the Astro Bridge's no-JS floor) without re-deciding anything.
 *
 * Framework-agnostic by construction: no WordPress symbols, no I/O, no
 * filters. Configuration arrives as plain arrays and leaves as a value object.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

namespace Nvoos\FormsCore\Http;

/**
 * An immutable gate outcome.
 *
 * Use the named constructors — `allow()`, `discard()`, `reject()`,
 * `redirect()` — rather than the private constructor. `toArray()` is the
 * serialisation the conformance table asserts against.
 */
final class Verdict
{
	/**
	 * The request may proceed to the sink.
	 */
	public const ALLOW = 'allow';

	/**
	 * The request is a bot: answer success and do nothing.
	 *
	 * Deliberately indistinguishable from `ALLOW` to the client — the silence is
	 * the control, because a distinguishable discard is an enumeration oracle.
	 */
	public const DISCARD = 'discard';

	/**
	 * The request is refused with a reason and an HTTP status.
	 */
	public const REJECT = 'reject';

	/**
	 * The response is a redirect (the no-JS floor), not a body.
	 */
	public const REDIRECT = 'redirect';

	/**
	 * One of the class constants.
	 *
	 * @var string
	 */
	private $kind;

	/**
	 * Machine-readable reason, empty for allow/discard/redirect.
	 *
	 * Product-neutral by design: the adapters map it to their own error code
	 * (`nvoos_forge_*` / `nvoos_bridge_*`) so the contract does not leak either
	 * product's naming.
	 *
	 * @var string
	 */
	private $reason;

	/**
	 * HTTP status to answer with, 0 when the verdict carries none.
	 *
	 * @var int
	 */
	private $status;

	/**
	 * Redirect target, empty unless the kind is REDIRECT.
	 *
	 * @var string
	 */
	private $target;

	/**
	 * Constructor — use the named constructors.
	 *
	 * @param string $kind   One of the class constants.
	 * @param string $reason Machine-readable reason.
	 * @param int    $status HTTP status.
	 * @param string $target Redirect target.
	 */
	private function __construct(string $kind, string $reason, int $status, string $target)
    {
		$this->kind   = $kind;
		$this->reason = $reason;
		$this->status = $status;
		$this->target = $target;
	}

	/**
	 * The request may proceed.
	 *
	 * @return self
	 */
	public static function allow(): self
    {
		return new self(self::ALLOW, '', 0, '');
	}

	/**
	 * The request is a bot: silent success.
	 *
	 * @return self
	 */
	public static function discard(): self
    {
		return new self(self::DISCARD, '', 0, '');
	}

	/**
	 * The request is refused.
	 *
	 * @param string $reason Machine-readable, product-neutral reason.
	 * @param int    $status HTTP status to answer with.
	 * @return self
	 */
	public static function reject(string $reason, int $status): self
    {
		return new self(self::REJECT, $reason, $status, '');
	}

	/**
	 * The response is a redirect.
	 *
	 * @param string $target Absolute, already validated against host policy.
	 * @return self
	 */
	public static function redirect(string $target): self
    {
		return new self(self::REDIRECT, '', 302, $target);
	}

	/**
	 * One of the class constants.
	 *
	 * @return string
	 */
	public function kind(): string
    {
		return $this->kind;
	}

	/**
	 * Machine-readable reason ('' unless the kind is REJECT).
	 *
	 * @return string
	 */
	public function reason(): string
    {
		return $this->reason;
	}

	/**
	 * HTTP status (0 when the verdict carries none).
	 *
	 * @return int
	 */
	public function status(): int
    {
		return $this->status;
	}

	/**
	 * Redirect target ('' unless the kind is REDIRECT).
	 *
	 * @return string
	 */
	public function target(): string
    {
		return $this->target;
	}

	/**
	 * Whether the request may still reach the sink.
	 *
	 * True for ALLOW only — DISCARD is a success to the client but must never
	 * reach the sink.
	 *
	 * @return bool
	 */
	public function isAllowed(): bool
    {
		return self::ALLOW === $this->kind;
	}

	/**
	 * The serialisation the conformance table asserts against.
	 *
	 * Keys are always present so a comparison never depends on which verdict
	 * kind produced them.
	 *
	 * @return array{verdict: string, reason: string, status: int, target: string}
	 */
	public function toArray(): array
    {
		return array(
			'verdict' => $this->kind,
			'reason'  => $this->reason,
			'status'  => $this->status,
			'target'  => $this->target,
		);
	}
}
