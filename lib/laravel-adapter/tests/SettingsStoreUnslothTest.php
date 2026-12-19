<?php
/**
 * Unsloth wiring for the Laravel settings store.
 *
 * The local endpoint is mapped through `unsloth_endpoint_url` and the API key
 * is required — `unsloth` must not join the no-key bypass used by `ollama`
 * and `lm_studio`.
 *
 * @package Nvoos\Laravel\Tests
 * @since   3.9.0
 * @license Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Nvoos\Laravel\Adapter\SettingsStore;

final class SettingsStoreUnslothTest extends TestCase {

	/**
	 * Build a store whose reads come from the supplied array.
	 *
	 * @param array<string, mixed> $values Stored values.
	 * @return SettingsStore
	 */
	private function storeWith( array $values ): SettingsStore {
		return new class( $values ) extends SettingsStore {
			/**
			 * @param array<string, mixed> $values Stored values.
			 */
			public function __construct( private array $values ) {
				parent::__construct();
			}

			/**
			 * @param string $key     Setting key.
			 * @param mixed  $default Fallback.
			 * @return mixed
			 */
			public function get( string $key, mixed $default = null ): mixed {
				return $this->values[ $key ] ?? $default;
			}
		};
	}

	public function test_unsloth_endpoint_url_maps_to_unsloth(): void {
		$store = $this->storeWith( array( 'unsloth_endpoint_url' => 'http://127.0.0.1:8888/v1/' ) );

		$this->assertSame( 'http://127.0.0.1:8888/v1', $store->getApiBaseUrl( 'unsloth' ) );
	}

	public function test_unsloth_api_key_resolves_from_setting(): void {
		$store = $this->storeWith( array( 'unsloth_api_key' => 'sk-unsloth-test-key' ) );

		$this->assertSame( 'sk-unsloth-test-key', $store->getApiKey( 'unsloth' ) );
	}

	public function test_missing_unsloth_key_is_null_not_bypassed(): void {
		$store = $this->storeWith( array() );

		$this->assertNull( $store->getApiKey( 'unsloth' ) );
		$this->assertSame( '', $store->getApiKey( 'ollama' ) );
		$this->assertSame( '', $store->getApiKey( 'lm_studio' ) );
	}
}
