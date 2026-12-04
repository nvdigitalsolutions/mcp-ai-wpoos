// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Opt-in Core Web Vitals beacon for the console shell.
 *
 * Reports LCP, CLS and an INP approximation once per page hide, using only
 * native PerformanceObserver APIs — no dependency, no cost when disabled.
 *
 * Opt-in requires BOTH:
 *   - build-time `VITE_CWV_BEACON=1`, and
 *   - runtime `window.__NVOOS_CWV_ENDPOINT__` (set by the deployment).
 *
 * The payload is `{name, value, path}` only — no user id, no query string,
 * no referrer. Never throws: telemetry must not break boot.
 */

type MetricName = 'LCP' | 'CLS' | 'INP';

interface Vital {
  name: MetricName;
  value: number;
  path: string;
}

interface BeaconWindow {
  __NVOOS_CWV_ENDPOINT__?: string;
}

const state = { lcp: 0, cls: 0, inp: 0 };

function observe(type: string, handler: (entry: Record<string, unknown>) => void): void {
  try {
    const observer = new PerformanceObserver((list) => {
      for (const entry of list.getEntries()) {
        handler(entry as unknown as Record<string, unknown>);
      }
    });
    const options: PerformanceObserverInit & { durationThreshold?: number } = {
      type,
      buffered: true,
    };
    if (type === 'event') {
      options.durationThreshold = 40;
    }
    observer.observe(options);
  } catch {
    // Older browsers: skip this metric.
  }
}

function send(endpoint: string, vitals: Vital[]): void {
  if (vitals.length === 0) {
    return;
  }
  try {
    const body = JSON.stringify({ vitals });
    if (typeof navigator.sendBeacon === 'function') {
      navigator.sendBeacon(endpoint, new Blob([body], { type: 'application/json' }));
      return;
    }
    void fetch(endpoint, {
      method: 'POST',
      body,
      headers: { 'Content-Type': 'application/json' },
      keepalive: true,
    }).catch(() => undefined);
  } catch {
    // Telemetry is best-effort.
  }
}

export function installWebVitals(): void {
  if (!import.meta.env.VITE_CWV_BEACON) {
    return;
  }
  const endpoint = (window as unknown as BeaconWindow).__NVOOS_CWV_ENDPOINT__;
  if (!endpoint || typeof PerformanceObserver === 'undefined') {
    return;
  }

  observe('largest-contentful-paint', (entry) => {
    const start = Number(entry.startTime ?? 0);
    if (start > state.lcp) {
      state.lcp = start;
    }
  });

  observe('layout-shift', (entry) => {
    if (!entry.hadRecentInput) {
      state.cls += Number(entry.value ?? 0);
    }
  });

  // Approximation: the longest event duration is a lower bound for INP.
  observe('event', (entry) => {
    const duration = Number(entry.duration ?? 0);
    if (duration > state.inp) {
      state.inp = duration;
    }
  });

  const flush = (): void => {
    const path = window.location.hash ? `#${window.location.hash.slice(1).split('?')[0]}` : '/';
    const vitals: Vital[] = [];
    if (state.lcp > 0) {
      vitals.push({ name: 'LCP', value: Math.round(state.lcp), path });
    }
    if (state.cls > 0) {
      vitals.push({ name: 'CLS', value: Math.round(state.cls * 1000) / 1000, path });
    }
    if (state.inp > 0) {
      vitals.push({ name: 'INP', value: Math.round(state.inp), path });
    }
    send(endpoint, vitals);
  };

  window.addEventListener(
    'visibilitychange',
    () => {
      if (document.visibilityState === 'hidden') {
        flush();
      }
    },
    { once: true },
  );
}
