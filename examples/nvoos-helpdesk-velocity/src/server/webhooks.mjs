// SPDX-License-Identifier: MIT
/**
 * @fileoverview Outbound webhook worker.
 *
 * Events are stored in the local outbox and delivered at-least-once with
 * exponential backoff (max five attempts). Every request is HMAC-SHA256
 * signed over `${timestamp}.${body}` so receivers can verify authenticity
 * and reject replays outside their tolerance window.
 */

import { createHmac } from 'node:crypto';
import { nowIso } from './util.mjs';

export function startWebhookWorker({ config, store, intervalMs = 15_000 }) {
  if (!config.webhook.url || !config.webhook.secret) {
    return { stop() {}, tick: async () => {} };
  }

  let stopped = false;
  let running = false;

  async function deliver(event) {
    const body = JSON.stringify({
      id: event.id,
      type: event.type,
      ticketId: event.ticketId,
      createdAt: event.createdAt,
      payload: event.payload,
    });
    const timestamp = Math.floor(Date.now() / 1000);
    const signature = createHmac('sha256', config.webhook.secret)
      .update(`${timestamp}.${body}`)
      .digest('hex');
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), config.webhook.timeoutMs);
    try {
      const response = await fetch(config.webhook.url, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'User-Agent': `nvoos-helpdesk/${config.version}`,
          'X-NVOOS-Event': event.type,
          'X-NVOOS-Timestamp': String(timestamp),
          'X-NVOOS-Signature': `sha256=${signature}`,
        },
        body,
        signal: controller.signal,
      });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      event.deliveredAt = nowIso();
      event.lastError = null;
      event.attempts = (event.attempts || 0) + 1;
    } catch (error) {
      event.attempts = (event.attempts || 0) + 1;
      event.lastError = String(error?.message || error).slice(0, 200);
      const backoffMs = Math.min(15 * 60_000, 30_000 * 2 ** event.attempts);
      event.nextAttemptAt = new Date(Date.now() + backoffMs).toISOString();
    } finally {
      clearTimeout(timer);
      store.mutate(() => {});
    }
  }

  async function tick() {
    if (running || stopped) return;
    running = true;
    try {
      const now = Date.now();
      const pending = store.state.events
        .filter(
          (event) =>
            !event.deliveredAt &&
            (event.attempts || 0) < 5 &&
            (!event.nextAttemptAt || Date.parse(event.nextAttemptAt) <= now),
        )
        .slice(0, 10);
      for (const event of pending) {
        if (stopped) break;
        await deliver(event);
      }
    } catch (error) {
      console.error(
        JSON.stringify({
          level: 'error',
          event: 'webhook.worker_failed',
          message: error instanceof Error ? error.message : String(error),
        }),
      );
    } finally {
      running = false;
    }
  }

  const timer = setInterval(tick, intervalMs);
  if (typeof timer.unref === 'function') timer.unref();
  void tick();

  return {
    tick,
    stop() {
      stopped = true;
      clearInterval(timer);
    },
  };
}
