<?php

/**
 * CaptchaGate — provider-neutral, driven from the fixture table.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Tests\Gate;

use Nvoos\FormsCore\Captcha\CaptchaVerifier;
use Nvoos\FormsCore\Captcha\TurnstileVerifier;
use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Gate\CaptchaGate;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use Nvoos\FormsCore\Port\CaptchaTransport;
use PHPUnit\Framework\TestCase;

/**
 * Optional human check.
 */
final class CaptchaGateTest extends TestCase
{
    /**
     * A transport that replays a canned provider response and counts calls.
     *
     * @param array<string,mixed>|null $provider Response to return.
     * @param int                      $calls    Call counter, by reference.
     * @return CaptchaTransport
     */
    private static function transport(?array $provider, int &$calls): CaptchaTransport
    {
        $calls = 0;

        return new class ($provider, $calls) implements CaptchaTransport {
            /**
             * Canned response.
             *
             * @var array<string,mixed>|null
             */
            private $provider;

            /**
             * Call counter.
             *
             * @var int
             */
            private $calls;

            /**
             * Constructor.
             *
             * @param array<string,mixed>|null $provider Canned response.
             * @param int                      $calls    Counter.
             */
            public function __construct(?array $provider, int &$calls)
            {
                $this->provider = $provider;
                $this->calls = &$calls;
            }

            /**
             * Record a call and return the canned response.
             *
             * @param string $secret         Secret.
             * @param string $token          Token.
             * @param string $remoteIp       Address.
             * @param string $idempotencyKey Retry key.
             * @return array<string,mixed>|null
             */
            public function verify(string $secret, string $token, string $remoteIp, string $idempotencyKey): ?array
            {
                ++$this->calls;

                return $this->provider;
            }
        };
    }

    /**
     * Build the Turnstile verifier for one fixture row.
     *
     * The action lives in the row's config because it is product-specific, and
     * it is passed to the verifier rather than to `IngressConfig`: adding
     * reCAPTCHA or hCaptcha must not grow the core config.
     *
     * @param array<string,mixed>      $row   Fixture row.
     * @param array<string,mixed>|null $provider Canned response.
     * @param int                      $calls Call counter, by reference.
     * @return CaptchaGate
     */
    private static function gate(array $row, ?array $provider, int &$calls): CaptchaGate
    {
        $verifier = new TurnstileVerifier(
            self::transport($provider, $calls),
            'test-secret',
            (string) ($row['config']['captcha_action'] ?? '')
        );

        return new CaptchaGate($verifier);
    }

    /**
     * The fixture rows produce their expected verdicts.
     *
     * @return void
     */
    public function test_every_fixture_row(): void
    {
        $all = require __DIR__ . '/../fixtures/verdicts.php';
        $rows = array_filter(
            (array) $all,
            static function ($row) {
                return 'captcha' === $row['gate'];
            }
        );

        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            $calls = 0;
            $gate = self::gate($row, $row['request']['provider'] ?? null, $calls);

            $request = RequestSnapshot::fromArray(
                [
                    'method' => 'POST',
                    'payload' => [
                        'token' => (string) $row['request']['token'],
                        'origin' => (string) $row['request']['origin'],
                        'resolved_ip' => '203.0.113.7',
                    ],
                ]
            );

            $verdict = $gate->evaluate($request, IngressConfig::fromArray($row['config']));
            $where = 'row "' . $row['name'] . '"';

            self::assertSame($row['expect']['verdict'], $verdict->kind(), $where);

            if (Verdict::REJECT === $row['expect']['verdict']) {
                self::assertSame($row['expect']['reason'], $verdict->reason(), $where);
                self::assertSame($row['expect']['status'], $verdict->status(), $where);
            }

            if ('captcha-oversized-token-is-rejected-before-the-call' === $row['name']) {
                self::assertSame(0, $calls, 'oversized token reached the transport');
            }
        }
    }

    /**
     * A disabled captcha never calls the provider.
     *
     * @return void
     */
    public function test_disabled_does_not_call_the_transport(): void
    {
        $calls = 0;
        $gate = self::gate(['config' => []], ['success' => true], $calls);

        $gate->evaluate(RequestSnapshot::fromArray(['payload' => []]), IngressConfig::fromArray([]));

        self::assertSame(0, $calls);
    }

    /**
     * A retryable provider failure is reported as retryable.
     *
     * @return void
     */
    public function test_retryable_failures_are_flagged(): void
    {
        $calls = 0;
        $gate = self::gate(
            ['config' => ['captcha' => 'turnstile', 'captcha_action' => 'act']],
            ['success' => false, 'error-codes' => ['timeout-or-duplicate']],
            $calls
        );

        $gate->evaluate(
            RequestSnapshot::fromArray(['payload' => ['token' => 't', 'origin' => 'https://a.example']]),
            IngressConfig::fromArray(['captcha' => 'turnstile'])
        );

        self::assertTrue($gate->isRetryable());
    }

    /**
     * The gate is provider-neutral: a different verifier plugs in unchanged.
     *
     * This is the extension point. Adding reCAPTCHA or hCaptcha later means one
     * class implementing `CaptchaVerifier` and one adapter line — no change to
     * the gate, the ladder or `IngressConfig`.
     *
     * @return void
     */
    public function test_another_provider_plugs_in(): void
    {
        $verifier = new class implements CaptchaVerifier {
            /**
             * Accept every token.
             *
             * @param string $token    Token.
             * @param string $origin   Origin.
             * @param string $remoteIp Address.
             * @return array<string,mixed>|null
             */
            public function verify(string $token, string $origin, string $remoteIp): ?array
            {
                return ['ok' => true];
            }

            /**
             * Accept the response.
             *
             * @param array<string,mixed> $provider Response.
             * @param string              $origin   Origin.
             * @return bool
             */
            public function accepts(array $provider, string $origin): bool
            {
                return ! empty($provider['ok']);
            }

            /**
             * Never retryable.
             *
             * @param array<string,mixed> $provider Response.
             * @return bool
             */
            public function isRetryable(array $provider): bool
            {
                return false;
            }
        };

        $gate = new CaptchaGate($verifier);
        $config = IngressConfig::fromArray(['captcha' => 'hcaptcha']);

        self::assertTrue(
            $gate->evaluate(
                RequestSnapshot::fromArray(['payload' => ['token' => 't', 'origin' => 'https://a.example']]),
                $config
            )->isAllowed()
        );
    }

    /**
     * A success response missing `action` cannot be pinned, so it fails closed.
     *
     * @return void
     */
    public function test_missing_action_fails_closed(): void
    {
        $calls = 0;
        $verifier = new TurnstileVerifier(
            self::transport(['success' => true, 'hostname' => 'a.example'], $calls),
            'secret',
            'act'
        );

        self::assertFalse($verifier->accepts(['success' => true, 'hostname' => 'a.example'], 'https://a.example'));
    }

    /**
     * The idempotency key is stable for a token and unique across tokens.
     *
     * @return void
     */
    public function test_idempotency_key_is_deterministic(): void
    {
        $a = TurnstileVerifier::idempotencyKey('token-a');
        $b = TurnstileVerifier::idempotencyKey('token-b');

        self::assertSame($a, TurnstileVerifier::idempotencyKey('token-a'));
        self::assertNotSame($a, $b);
        self::assertSame(1, preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $a));
    }
}
