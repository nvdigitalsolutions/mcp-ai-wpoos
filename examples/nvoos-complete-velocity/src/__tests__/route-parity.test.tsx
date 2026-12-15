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
import crmShellSource from '../../../../addons/pro/assets/spa-v2/src/features/crm/pages/CrmShell.tsx?raw';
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
    for (const path of ['/chat', '/tools', '/assistants', '/settings', '/crm', '/toolkits/:slug']) {
      expect(declaredRoutes.has(path), path).toBe(true);
    }
  });

  it('mounts the CRM workspace with every spa-v2 child route', () => {
    // Mirrors addons/pro/assets/spa-v2/src/router.tsx. A surface that exists in
    // the WP admin SPA but not here is a console-only dead end.
    const crmRoutes = [
      '/crm',
      'contacts',
      'companies',
      'contacts/:id',
      'deals',
      'deals/:id',
      'inbox',
      'inbox/:id',
      'segments',
      'campaigns',
      'campaigns/:id',
      'insights',
      'workspace',
      'records',
    ];

    const missing = crmRoutes.filter((path) => !declaredRoutes.has(path));
    expect(missing).toEqual([]);
  });

  it('gives every CRM workspace tab a mounted route', () => {
    // The tab strip is the workspace's own navigation; a tab pointing at an
    // unmounted path renders the console catch-all (the /org-teams failure).
    const tabTargets = Array.from(
      crmShellSource.matchAll(/to:\s*'([^']+)'/g),
      (match) => match[1],
    );

    expect(tabTargets.length).toBeGreaterThanOrEqual(9);

    const relative = (target: string) =>
      target === '/crm' ? '/crm' : target.replace('/crm/', '');
    const missing = tabTargets.filter((target) => !declaredRoutes.has(relative(target)));

    expect(missing).toEqual([]);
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
