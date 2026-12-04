// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * Route error boundary tests — a throwing page must not take the console down.
 *
 * Proposal 188 P1: the console mounts spa-v2 pages outside spa-v2's provider
 * tree, so a page that assumes a payload shape can throw during render. React
 * unmounts the whole tree when that happens without a boundary — the operator
 * loses the sidebar, the dock and every route. These tests pin both halves of
 * the contract: containment (the rest of the tree survives) and honesty (the
 * `data-page-crash` marker the navigation sweep fails on).
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState, type JSX } from 'react';
import { RouteErrorBoundary } from '../RouteErrorBoundary';

function Boom(): JSX.Element {
  throw new Error('payload shape mismatch');
}

/** Sibling content outside the boundary — the part that must survive. */
function Shell(): JSX.Element {
  return <p>Console chrome</p>;
}

describe('RouteErrorBoundary', () => {
  let consoleError: ReturnType<typeof vi.spyOn>;

  beforeEach(() => {
    // React logs the caught error; keep the test output readable.
    consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
  });

  afterEach(() => {
    consoleError.mockRestore();
    cleanup();
  });

  it('renders the page when nothing throws', () => {
    render(
      <RouteErrorBoundary>
        <p>Page content</p>
      </RouteErrorBoundary>,
    );

    expect(screen.getByText('Page content')).toBeTruthy();
    expect(document.querySelector('[data-page-crash]')).toBeNull();
  });

  it('contains a render throw and marks the route as crashed', () => {
    render(
      <>
        <Shell />
        <RouteErrorBoundary>
          <Boom />
        </RouteErrorBoundary>
      </>,
    );

    const crash = document.querySelector('[data-page-crash]');
    expect(crash).not.toBeNull();
    expect(screen.getByRole('heading', { name: 'This page could not be displayed' })).toBeTruthy();
    expect(screen.getByText('payload shape mismatch')).toBeTruthy();

    // Containment: the sibling survives, so the console stays usable.
    expect(screen.getByText('Console chrome')).toBeTruthy();

    // The failure is logged with the component stack for the bug report.
    expect(consoleError).toHaveBeenCalled();
  });

  it('recovers when the boundary is remounted (route change)', async () => {
    function Harness(): JSX.Element {
      const [route, setRoute] = useState<'broken' | 'ok'>('broken');
      return (
        <>
          <button type="button" onClick={() => setRoute('ok')}>
            Navigate
          </button>
          {/* The shell keys the boundary on the pathname, which is what
              clears the error on navigation. */}
          <RouteErrorBoundary key={route}>
            {route === 'broken' ? <Boom /> : <p>Recovered page</p>}
          </RouteErrorBoundary>
        </>
      );
    }

    render(<Harness />);
    expect(document.querySelector('[data-page-crash]')).not.toBeNull();

    await userEvent.click(screen.getByRole('button', { name: 'Navigate' }));

    expect(document.querySelector('[data-page-crash]')).toBeNull();
    expect(screen.getByText('Recovered page')).toBeTruthy();
  });
});
