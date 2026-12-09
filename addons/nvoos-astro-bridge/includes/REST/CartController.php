<?php
/**
 * Cart sync controller — the storefront's server-side Woo cart proxy
 * (Proposal 108 Phase 2).
 *
 * POST /nvoos-commerce/v1/cart/sync reconciles the storefront's local cart
 * into the WooCommerce session cart via the Store API, so the hosted
 * checkout receives EVERY line — variants included — without the legacy
 * `?add-to-cart=` URL form. Guest carts ride the Store API cart token,
 * keyed by a client-generated `X-Nvoos-Cart-Session` header (unguessable
 * UUID; the same trust level as the Store API's own token).
 *
 * The route is public (customer surface) — it mutates only the cart bound
 * to the presented session token, never the store.
 *
 * @package NvoosAstroBridge\REST
 */

namespace NvoosAstroBridge\REST;

use NvoosAstroBridge\Schema;
use NvoosAstroBridge\Woo\StoreApiClient;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Handles POST /nvoos-commerce/v1/cart/sync.
 */
class CartController extends BaseController {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'funiq/v1';

	/**
	 * REST base path.
	 *
	 * @var string
	 */
	protected $rest_base = 'cart/sync';

	/**
	 * The Store API client.
	 *
	 * @var StoreApiClient
	 */
	private $client;

	/**
	 * Wire the client.
	 */
	public function __construct() {
		$this->client = new StoreApiClient();
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'sync_cart' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'lines' => array(
							'required'          => true,
							'type'              => 'array',
							'validate_callback' => array( $this, 'validate_lines' ),
						),
					),
				),
			)
		);
	}

	/**
	 * POST /cart/sync — reconcile the local cart into Woo's session cart.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function sync_cart( $request ) {
		$session = $this->read_session( $request );
		if ( is_wp_error( $session ) ) {
			return $session;
		}

		if ( ! $this->client->is_available() ) {
			return new WP_Error(
				'astro_cart_woo_missing',
				'The server-side cart requires WooCommerce with the Store API.',
				array( 'status' => 501 )
			);
		}

		$source = get_option( Schema::OPTION_PRODUCT_SOURCE, 'native' );
		if ( 'native' === $source ) {
			return new WP_Error(
				'astro_cart_native_mode',
				'The storefront cart proxy is disabled in native product mode — use the checkout URL handoff.',
				array( 'status' => 400 )
			);
		}

		$body = $request->get_json_params();
		if ( ! is_array( $body ) || ! isset( $body['lines'] ) || ! is_array( $body['lines'] ) ) {
			return new WP_Error(
				'astro_cart_invalid_body',
				'A JSON body with a lines array is required.',
				array( 'status' => 400 )
			);
		}

		$token = $this->client->get_cart_token( $session );
		if ( '' === $token ) {
			$bootstrapped = $this->client->bootstrap_cart();
			if ( is_wp_error( $bootstrapped ) ) {
				return $bootstrapped;
			}
			$token = $bootstrapped['token'];
			$this->client->set_cart_token( $session, $token );
		}

		$notices = array();
		$nonce   = $this->client->mint_nonce();

		/*
		 * The local cart is authoritative, so this endpoint must RECONCILE, not
		 * append. Add-only syncing duplicates every line on each call (Woo
		 * increments the quantity of a matching line) and can never propagate a
		 * removal, which shows up as a checkout that only ever grows.
		 */
		$current = $this->client->get_cart( $token );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$existing = array();
		foreach ( (array) ( $current['items'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['key'] ) ) {
				continue;
			}
			$signature              = $this->line_signature(
				(int) ( $item['id'] ?? 0 ),
				(array) ( $item['variation'] ?? array() )
			);
			$existing[ $signature ] = array(
				'key' => sanitize_text_field( (string) $item['key'] ),
				'qty' => (int) ( $item['quantity'] ?? 0 ),
			);
		}

		$desired = array();
		foreach ( $body['lines'] as $line ) {
			$variation = array();
			if ( ! empty( $line['variantId'] ) ) {
				$variation = $this->variation_from_id( (int) $line['variantId'] );
			}
			if ( empty( $variation ) ) {
				$variation = $this->variation_from_attributes( $line['attributes'] ?? array() );
			}

			$product_id = (int) $line['productId'];
			$qty        = max( 1, (int) $line['qty'] );
			$signature  = $this->line_signature( $product_id, $variation );

			// Two local lines can collapse onto one server line.
			if ( isset( $desired[ $signature ] ) ) {
				$desired[ $signature ]['qty'] += $qty;
				continue;
			}
			$desired[ $signature ] = array(
				'productId' => $product_id,
				'qty'       => $qty,
				'variation' => $variation,
			);
		}

		// 1. Drop server lines the local cart no longer has.
		foreach ( $existing as $signature => $entry ) {
			if ( isset( $desired[ $signature ] ) ) {
				continue;
			}
			$removed = $this->client->remove_item( $token, $entry['key'], $nonce );
			if ( is_wp_error( $removed ) ) {
				continue;
			}
			$notices = array_merge( $notices, $removed['notices'] );
		}

		foreach ( $desired as $signature => $entry ) {
			// 2. Align an existing line's quantity instead of adding a second one.
			if ( isset( $existing[ $signature ] ) ) {
				if ( (int) $existing[ $signature ]['qty'] === (int) $entry['qty'] ) {
					continue;
				}
				$updated = $this->client->update_item(
					$token,
					$existing[ $signature ]['key'],
					(int) $entry['qty'],
					$nonce
				);
				if ( is_wp_error( $updated ) ) {
					continue;
				}
				$notices = array_merge( $notices, $updated['notices'] );
				continue;
			}

			// 3. Add what is genuinely missing.
			$added = $this->client->add_item(
				$token,
				(int) $entry['productId'],
				(int) $entry['qty'],
				$entry['variation'],
				$nonce
			);
			if ( is_wp_error( $added ) ) {
				return $added;
			}
			$notices = array_merge( $notices, $added['notices'] );
		}

		$coupon = isset( $body['coupon'] ) ? sanitize_text_field( (string) $body['coupon'] ) : '';
		if ( '' !== $coupon ) {
			$applied = $this->client->apply_coupon( $token, $coupon, $nonce );
			if ( is_wp_error( $applied ) ) {
				return $applied;
			}
			$notices = array_merge( $notices, $applied['notices'] );
		}

		$cart = $this->client->get_cart( $token );
		if ( is_wp_error( $cart ) ) {
			return $cart;
		}

		$items = $this->normalize_items( $cart['items'] ?? array() );

		return rest_ensure_response(
			array(
				'session' => $session,
				'items'   => $items,
				'totals'  => $this->normalize_totals( $cart['totals'] ?? array(), $items ),
				'notices' => $notices,
			)
		);
	}

	/**
	 * Validate the lines argument shape.
	 *
	 * @param mixed $lines Raw lines value.
	 * @return bool
	 */
	public function validate_lines( $lines ): bool {
		if ( ! is_array( $lines ) || count( $lines ) > 100 ) {
			return false;
		}
		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) ) {
				return false;
			}
			if ( ! isset( $line['productId'] ) || ! is_int( $line['productId'] ) || $line['productId'] < 1 ) {
				return false;
			}
			if ( ! isset( $line['qty'] ) || ! is_int( $line['qty'] ) || $line['qty'] < 1 || $line['qty'] > 99 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Read and validate the client cart-session header.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string|WP_Error
	 */
	private function read_session( $request ) {
		$session = $request->get_header( 'x-nvoos-cart-session' );
		if ( ! is_string( $session ) || '' === $session ) {
			return new WP_Error(
				'astro_cart_invalid_session',
				'The X-Nvoos-Cart-Session header is required.',
				array( 'status' => 400 )
			);
		}
		$session = sanitize_text_field( $session );
		if ( 1 !== preg_match( '/^[A-Za-z0-9-]{8,64}$/', $session ) ) {
			return new WP_Error(
				'astro_cart_invalid_session',
				'The cart session id is malformed.',
				array( 'status' => 400 )
			);
		}
		return $session;
	}

	/**
	 * Map the app's ordered attributes onto the Store API variation shape.
	 *
	 * @param array<int, mixed> $attributes App-side attributes (name/value).
	 * @return array<int, array{attribute: string, value: string}>
	 */
	private function variation_from_attributes( array $attributes ): array {
		$variation = array();
		foreach ( $attributes as $attribute ) {
			if ( ! is_array( $attribute ) ) {
				continue;
			}
			$name  = sanitize_text_field( (string) ( $attribute['name'] ?? '' ) );
			$value = sanitize_text_field( (string) ( $attribute['value'] ?? '' ) );
			if ( '' === $name || '' === $value ) {
				continue;
			}
			$variation[] = array(
				'attribute' => $name,
				'value'     => $value,
			);
		}
		return $variation;
	}

	/**
	 * Resolve a Store API variation array from a Woo variation id.
	 *
	 * `wc_get_product_variation()` returns the canonical slug map
	 * (`pa_color => ash`), which is exactly what the Store API's add-item
	 * contract expects. This is more reliable than reconstructing attribute
	 * slugs from display labels on the storefront.
	 *
	 * @param int $variant_id Woo variation id.
	 * @return array<int, array{attribute: string, value: string}>
	 */
	private function variation_from_id( int $variant_id ): array {
		if ( $variant_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$variation = wc_get_product( $variant_id );
		if ( ! $variation || ! is_a( $variation, 'WC_Product_Variation' ) ) {
			return array();
		}
		$out = array();
		foreach ( $variation->get_attributes() as $attribute => $value ) {
			if ( ! is_string( $attribute ) || '' === $attribute || ! is_string( $value ) || '' === $value ) {
				continue;
			}
			$out[] = array(
				'attribute' => $attribute,
				'value'     => $value,
			);
		}
		return $out;
	}

	/**
	 * Build a stable signature for a cart line.
	 *
	 * Server items and local lines carry the same variation pairs in
	 * different orders, so both sides are reduced to a sorted
	 * `productId|attribute=value&…` string before they are compared.
	 *
	 * @param int   $product_id Product id.
	 * @param array $variation  Store API variation pairs.
	 * @return string
	 */
	private function line_signature( int $product_id, array $variation ): string {
		$pairs = array();
		foreach ( $variation as $pair ) {
			if ( ! is_array( $pair ) ) {
				continue;
			}
			if ( isset( $pair['attribute'] ) ) {
				$attribute = (string) $pair['attribute'];
			} elseif ( isset( $pair['name'] ) ) {
				$attribute = (string) $pair['name'];
			} else {
				$attribute = '';
			}
			$value = isset( $pair['value'] ) ? (string) $pair['value'] : '';
			if ( '' === $attribute ) {
				continue;
			}
			$pairs[] = $attribute . '=' . $value;
		}
		sort( $pairs );
		return $product_id . '|' . implode( '&', $pairs );
	}

	/**
	 * Normalize Store API items to the app cart-item shape.
	 *
	 * @param array<int, mixed> $items Store API items.
	 * @return array<int, array<string, mixed>>
	 */
	private function normalize_items( array $items ): array {
		$normalized = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$prices       = isset( $item['prices'] ) && is_array( $item['prices'] ) ? $item['prices'] : array();
			$minor_unit   = isset( $prices['currency_minor_unit'] ) ? (int) $prices['currency_minor_unit'] : 2;
			$normalized[] = array(
				'key'       => isset( $item['key'] ) ? sanitize_text_field( (string) $item['key'] ) : '',
				'productId' => (int) ( $item['id'] ?? 0 ),
				'name'      => sanitize_text_field( (string) ( $item['name'] ?? '' ) ),
				'qty'       => (int) ( $item['quantity'] ?? 0 ),
				// The Store API prices are minor units; the app contract is major.
				'price'     => (float) ( $prices['price'] ?? 0 ) / ( 10 ** $minor_unit ),
			);
		}
		return $normalized;
	}

	/**
	 * Normalize Store API totals (strings in Woo's minor-unit form — passed
	 * through for display hints, never trusted for payment).
	 *
	 * @param array<string, mixed>             $totals Store API totals.
	 * @param array<int, array<string, mixed>> $items  Normalized items.
	 * @return array{totalItems: int, totalPrice: string}
	 */
	private function normalize_totals( array $totals, array $items = array() ): array {
		$count = 0;
		foreach ( $items as $item ) {
			$count += (int) ( $item['qty'] ?? 0 );
		}
		return array(
			'totalItems' => $count,
			'totalPrice' => (string) ( $totals['total_price'] ?? '' ),
		);
	}
}
