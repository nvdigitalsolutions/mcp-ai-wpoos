// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Route/nav parity and endpoint-gate tests.
 *
 * The nav catalogue is the single source of truth for the sidebar, the
 * dashboard quick actions and the route guards. Nothing used to assert that
 * every catalogued path actually had a `<Route>`, which is how `/org-teams`
 * shipped as a dead link. The first block reads the shell's own source (via
 * Vite's `?raw`) and enforces the invariant.
 */

import shellSource from '../console/ConsoleShell.tsx?raw';
import { render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import {
  CONSOLE_NAV_ITEMS,
  EndpointMapProvider,
  RequireGate,
} from '../console/nav-features';
import type { EndpointMap } from '../console/nav-features';

const declaredRoutes = new Set(
  Array.from(shellSource.matchAll(/path="([^"]+)"/g), (match) => match[1]),
);

describe('console route parity', () => {
  it('declares a route for every nav path', () => {
    const missing = CONSOLE_NAV_ITEMS.map((item) => item.path).filter(
      (path) => !declaredRoutes.has(path),
    );
    expect(missing).toEqual([]);
  });

  it('lists every nav path once', () => {
    const paths = CONSOLE_NAV_ITEMS.map((item) => item.path);
    expect(new Set(paths).size).toBe(paths.length);
  });

  it('routes /org-teams (regression: nav item had no route)', () => {
    expect(declaredRoutes.has('/org-teams')).toBe(true);
  });

  it('keeps a catch-all for unknown hashes', () => {
    expect(declaredRoutes.has('*')).toBe(true);
  });

  it('routes every spa-v2 surface the console mounts', () => {
    for (const path of ['/chat', '/tools', '/assistants', '/settings', '/toolkits/:slug']) {
      expect(declaredRoutes.has(path), path).toBe(true);
    }
  });
});

describe('RequireGate endpoint axis', () => {
  function renderAt(path: string, endpoints: EndpointMap) {
    return render(
      <MemoryRouter initialEntries={[path]}>
        <EndpointMapProvider value={endpoints}>
          <Routes>
            <Route path="/" element={<div>dashboard-home</div>} />
            <Route
              path="/toolkits"
              element={
                <RequireGate gate={{ endpoint: 'toolkits' }}>
                  <div>toolkits-page</div>
                </RequireGate>
              }
            />
          </Routes>
        </EndpointMapProvider>
      </MemoryRouter>,
    );
  }

  it('redirects when the runtime blanks the endpoint', () => {
    renderAt('/toolkits', { toolkits: '' });
    expect(screen.getByText('dashboard-home')).toBeInTheDocument();
    expect(screen.queryByText('toolkits-page')).toBeNull();
  });

  it('renders when the endpoint is served', () => {
    renderAt('/toolkits', { toolkits: '/wp-json/mcp-ai/v1/toolkits' });
    expect(screen.getByText('toolkits-page')).toBeInTheDocument();
  });

  it('lets an explicit prop override the provider', () => {
    render(
      <MemoryRouter initialEntries={['/toolkits']}>
        <EndpointMapProvider value={{ toolkits: '' }}>
          <Routes>
            <Route path="/" element={<div>dashboard-home</div>} />
            <Route
              path="/toolkits"
              element={
                <RequireGate gate={{ endpoint: 'toolkits' }} endpoints={{ toolkits: '/x' }}>
                  <div>toolkits-page</div>
                </RequireGate>
              }
            />
          </Routes>
        </EndpointMapProvider>
      </MemoryRouter>,
    );
    expect(screen.getByText('toolkits-page')).toBeInTheDocument();
  });
});
