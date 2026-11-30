<?php

/**
 * search_gmail noise suppression on the Gmail `q` parameter.
 *
 * The Gmail list endpoint returns an unfiltered page unless the caller builds
 * the query carefully, so these assertions pin the contract that keeps a
 * promotional-heavy inbox from consuming the result budget:
 *
 * - the default profile appends the three noise-tab category exclusions;
 * - `off` sends the caller's query through untouched;
 * - a positive `category:` operator is explicit intent and suppresses the
 *   matching exclusion;
 * - `strict` adds Updates, bulk-sender and unsubscribe clauses, and only adds
 *   the spam/trash clauses when the caller widened the search with
 *   `in:anywhere` (Gmail already omits both by default).
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Tool\SearchGmailTool;
use PHPUnit\Framework\TestCase;

final class SearchGmailToolTest extends TestCase
{
    public function test_default_noise_filter_appends_the_noise_tab_categories(): void
    {
        $http = new SearchGmailRecordingHttpClient('{"messages":[],"resultSizeEstimate":0}');

        $result = $this->tool($http)->execute(array('query' => 'newer_than:7d older_than:1d'));

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertSame('standard', $result['data']['noise_filter']);
        $this->assertSame(
            array('-category:promotions', '-category:social', '-category:forums'),
            $result['data']['noise_suppressed']
        );
        $this->assertStringContainsString('-category%3Apromotions', $http->calls[0][1]);
        $this->assertStringContainsString('-category%3Asocial', $http->calls[0][1]);
        $this->assertStringContainsString('-category%3Aforums', $http->calls[0][1]);
        $this->assertStringNotContainsString('-category%3Aupdates', $http->calls[0][1]);
    }

    public function test_off_sends_the_query_unchanged(): void
    {
        $http = new SearchGmailRecordingHttpClient('{"messages":[]}');

        $result = $this->tool($http)->execute(
            array(
                'query'        => 'category:promotions sale',
                'noise_filter' => 'off',
            )
        );

        $this->assertIsArray($result);
        $this->assertSame('off', $result['data']['noise_filter']);
        $this->assertSame(array(), $result['data']['noise_suppressed']);
        $this->assertStringContainsString('category%3Apromotions+sale', $http->calls[0][1]);
        $this->assertStringNotContainsString('-category%3A', $http->calls[0][1]);
    }

    	public function test_a_positive_category_operator_counts_as_explicit_intent(): void
    	{
    		$http = new SearchGmailRecordingHttpClient('{"messages":[]}');

    		$result = $this->tool($http)->execute(array('query' => 'category:promotions newer_than:7d'));

    		$this->assertIsArray($result);
    		$this->assertSame(
    			array('-category:social', '-category:forums'),
    			$result['data']['noise_suppressed']
    		);
    		$this->assertStringNotContainsString('-category%3Apromotions', $http->calls[0][1]);
    	}

    	public function test_structured_date_bounds_translate_to_gmail_operators(): void
    	{
    		$http = new SearchGmailRecordingHttpClient('{"messages":[]}');

    		$result = $this->tool($http)->execute(
    			array(
    				'query'     => 'subject:invoice',
    				'date_from' => '2026-11-23',
    				'date_to'   => '2026-11-29',
    			)
    		);

    		$this->assertIsArray($result);
    		$this->assertStringContainsString('after%3A2026%2F11%2F23', $http->calls[0][1]);
    		$this->assertStringContainsString('before%3A2026%2F11%2F30', $http->calls[0][1]);
    	}

    	public function test_invalid_date_bounds_are_rejected_before_any_request(): void
    	{
    		$http = new SearchGmailRecordingHttpClient('{"messages":[]}');

    		$result = $this->tool($http)->execute(
    			array(
    				'query'     => 'invoice',
    				'date_from' => '29-11-2026',
    			)
    		);

    		$this->assertIsArray($result);
    		$this->assertFalse($result['success']);
    		$this->assertSame('validation_failed', $result['error']['code']);
    		$this->assertSame(array(), $http->calls);
    	}

    	public function test_domain_denylist_and_attachment_filter_are_appended(): void
    	{
    		$http = new SearchGmailRecordingHttpClient('{"messages":[]}');

    		$result = $this->tool($http)->execute(
    			array(
    				'query'           => 'newer_than:7d',
    				'exclude_domains' => array('news.example.com', 'https://promo.example.org/path', 'not a domain'),
    				'has_attachment'  => true,
    			)
    		);

    		$this->assertIsArray($result);
    		$this->assertStringContainsString('-from%3Anews.example.com', $http->calls[0][1]);
    		$this->assertStringContainsString('-from%3Apromo.example.org', $http->calls[0][1]);
    		$this->assertStringContainsString('has%3Aattachment', $http->calls[0][1]);
    		$this->assertStringNotContainsString('not+a+domain', $http->calls[0][1]);
    	}

    public function test_strict_adds_the_extra_clauses(): void
    {
        $http = new SearchGmailRecordingHttpClient('{"messages":[]}');

        $result = $this->tool($http)->execute(
            array(
                'query'        => 'in:anywhere invoice',
                'noise_filter' => 'strict',
            )
        );

        $this->assertIsArray($result);
        $this->assertContains('-category:updates', $result['data']['noise_suppressed']);
        $this->assertContains('-unsubscribe', $result['data']['noise_suppressed']);
        $this->assertContains('-in:spam', $result['data']['noise_suppressed']);
        $this->assertContains('-in:trash', $result['data']['noise_suppressed']);
        $this->assertStringContainsString('-in%3Aspam', $http->calls[0][1]);
        $this->assertStringContainsString('-in%3Atrash', $http->calls[0][1]);
    }

    public function test_strict_skips_spam_and_trash_without_in_anywhere(): void
    {
        $http = new SearchGmailRecordingHttpClient('{"messages":[]}');

        $result = $this->tool($http)->execute(
            array(
                'query'        => 'invoice',
                'noise_filter' => 'strict',
            )
        );

        $this->assertIsArray($result);
        $this->assertNotContains('-in:spam', $result['data']['noise_suppressed']);
        $this->assertNotContains('-in:trash', $result['data']['noise_suppressed']);
        $this->assertContains('-category:updates', $result['data']['noise_suppressed']);
        $this->assertStringNotContainsString('-in%3Aspam', $http->calls[0][1]);
    }

    public function test_an_existing_clause_is_not_duplicated(): void
    {
        $http = new SearchGmailRecordingHttpClient('{"messages":[]}');

        $result = $this->tool($http)->execute(array('query' => 'subject:invoice -category:promotions'));

        $this->assertIsArray($result);
        $this->assertNotContains('-category:promotions', $result['data']['noise_suppressed']);
        $this->assertSame(1, \substr_count($http->calls[0][1], '-category%3Apromotions'));
    }

    private function tool(HttpClientInterface $http): SearchGmailTool
    {
        $errors = $this->createMock(ErrorFactoryInterface::class);
        $errors->method('create')->willReturnCallback(
            static fn (string $code, string $message): array => array(
                'success' => false,
                'error'   => array('code' => $code, 'message' => $message),
            )
        );
        		$errors->method('validationFailed')->willReturnCallback(
        			static fn (string $message, array $fields = array()): array => array(
        				'success' => false,
        				'error'   => array('code' => 'validation_failed', 'message' => $message, 'data' => $fields),
        			)
        		);

        $settings = $this->createMock(SettingsStoreInterface::class);
        $settings->method('get')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => 'gmail_token' === $key ? 'test-token' : $default
        );

        return new SearchGmailTool($errors, $settings, $http);
    }
}

/**
 * Records every outbound request so the test can assert on the built URL.
 */
final class SearchGmailRecordingHttpClient implements HttpClientInterface
{
    /** @var list<array{0: string, 1: string}> */
    public array $calls = array();

    public function __construct(private readonly string $body)
    {
    }

    public function send(string $method, string $url, array $headers = array(), ?string $body = null): HttpResponse
    {
        $this->calls[] = array($method, $url);

        return new HttpResponse(200, $this->body);
    }
}
