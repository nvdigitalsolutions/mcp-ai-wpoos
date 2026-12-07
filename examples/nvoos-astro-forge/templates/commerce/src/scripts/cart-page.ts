// SPDX-License-Identifier: MIT
/**
 * @fileoverview Renders the local cart and reconciles it into the WooCommerce
 * session cart on checkout. The cart page shell is static; every line and
 * total is client-side until the bridge cart sync.
 */
import { readCart, removeLine, setLineQty, rotateCartSession, type CartLine } from '../lib/store/cart.ts';
import { syncServerCart } from '../lib/commerce/cart-api.ts';
import { formatPrice } from '../lib/commerce/money.ts';

const root = document.querySelector<HTMLElement>('[data-cart-root]');
if (root) {
	let lines = readCart();
	let syncing = false;

	const escape = (value: string): string =>
		value.replace(/[&<>"']/g, (character) => {
			switch (character) {
				case '&':
					return '&amp;';
				case '<':
					return '&lt;';
				case '>':
					return '&gt;';
				case '"':
					return '&quot;';
				default:
					return '&#39;';
			}
		});

	const lineMarkup = (line: CartLine): string => {
		const href = line.href && line.href.startsWith('/') ? line.href : '/products/';
		const variant = line.attributes.map((attribute) => attribute.value).filter(Boolean).join(' / ');
		return `
			<li class="cart-line" data-line-key="${escape(line.key)}">
				<a class="cart-line-media" href="${escape(href)}" aria-label="${escape(line.name)}">
					${line.image ? `<img src="${escape(line.image)}" alt="" width="88" height="99" loading="lazy">` : '<span class="cart-line-empty" aria-hidden="true"></span>'}
				</a>
				<div class="cart-line-info">
					<h2><a href="${escape(href)}">${escape(line.name)}</a></h2>
					${variant ? `<p class="cart-line-variant">${escape(variant)}</p>` : ''}
					<p class="cart-line-price">${formatPrice(line.price)}</p>
				</div>
				<label class="cart-line-qty">
					<span class="visually-hidden">Quantity for ${escape(line.name)}</span>
					<input type="number" min="1" max="99" value="${line.qty}" inputmode="numeric" data-cart-qty>
				</label>
				<button class="cart-line-remove" type="button" data-cart-remove>Remove</button>
			</li>`;
	};

	const render = (): void => {
		const total = lines.reduce((sum, line) => sum + line.price * line.qty, 0);
		if (lines.length === 0) {
			root.innerHTML = `
				<div class="cart-page-empty">
					<p>Your cart is empty.</p>
					<a class="btn btn--gold" href="/products/">Shop the collection</a>
				</div>`;
			return;
		}
		root.innerHTML = `
			<ul class="cart-lines">
				${lines.map(lineMarkup).join('')}
			</ul>
			<div class="cart-summary">
				<p class="cart-summary-total"><span>Total</span> <strong>${formatPrice(total)}</strong></p>
				<button class="btn btn--gold cart-checkout" type="button" data-cart-checkout>
					${syncing ? 'Preparing checkout…' : 'Continue to checkout'}
				</button>
				<p class="cart-error" data-cart-error hidden></p>
			</div>`;
	};

	const syncCart = async (): Promise<void> => {
		if (syncing || lines.length === 0) return;
		syncing = true;
		render();
		const error = root.querySelector<HTMLElement>('[data-cart-error]');
		try {
			const session = rotateCartSession();
			const result = await syncServerCart(session, lines);
			if (!result.ok) {
				throw new Error(result.error);
			}
			if (result.cart.items.length === 0) {
				throw new Error('The server cart came back empty — please try again.');
			}
			window.location.assign('/checkout/');
		} catch (errorValue) {
			syncing = false;
			render();
			const target = root.querySelector<HTMLElement>('[data-cart-error]');
			if (target) {
				target.hidden = false;
				target.textContent =
					errorValue instanceof Error ? errorValue.message : 'The cart could not be prepared.';
			}
			if (error) error.hidden = true;
		}
	};

	root.addEventListener('change', (event) => {
		const input = (event.target as HTMLElement | null)?.closest<HTMLInputElement>('[data-cart-qty]');
		if (!input) return;
		const item = input.closest<HTMLElement>('[data-line-key]');
		const key = item?.dataset.lineKey;
		if (!key) return;
		lines = setLineQty(key, Number(input.value));
		render();
	});

	root.addEventListener('click', (event) => {
		const target = event.target as HTMLElement | null;
		if (!target) return;
		if (target.closest('[data-cart-remove]')) {
			const item = target.closest<HTMLElement>('[data-line-key]');
			if (item?.dataset.lineKey) {
				lines = removeLine(item.dataset.lineKey);
				render();
			}
			return;
		}
		if (target.closest('[data-cart-checkout]')) {
			void syncCart();
		}
	});

	root.dataset.cartHydrated = 'true';
	render();
}
