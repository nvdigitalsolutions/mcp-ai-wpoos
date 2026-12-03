// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Deterministic service worker used only by the Kitesurf probe fixture.
 *
 * Registers install/activate handlers only; it exists to prove the engine's service-worker support state.
 */
self.addEventListener('install', function () {
	self.skipWaiting();
});

self.addEventListener('activate', function (event) {
	event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', function () {
	// Pass everything through; the probe only checks registration.
});
