// SPDX-License-Identifier: LicenseRef-Proprietary
import { Component, type ErrorInfo, type ReactNode } from 'react';

/**
 * Route error boundary — a page that throws must not take the console with it.
 *
 * The console mounts spa-v2 page components outside spa-v2's own provider tree
 * and feeds them data from a different backend, so a page that assumes a
 * payload shape can throw during render. Without a boundary React unmounts the
 * whole tree: the operator loses the sidebar, the chat dock and every route,
 * and the only recovery is a manual reload (Proposal 188 P1 — a route must
 * degrade on its own).
 *
 * The boundary is containment, not absolution: it renders a `data-page-crash`
 * marker that the navigation sweep treats as a hard failure, so a caught throw
 * is still a red gate until the page is fixed.
 *
 * Reset: the shell mounts this with `key={location.pathname}`, so navigating
 * away from a broken route remounts the boundary and clears the error.
 */
export interface RouteErrorBoundaryProps {
  children: ReactNode;
}

interface RouteErrorBoundaryState {
  error: Error | null;
}

export class RouteErrorBoundary extends Component<
  RouteErrorBoundaryProps,
  RouteErrorBoundaryState
> {
  state: RouteErrorBoundaryState = { error: null };

  static getDerivedStateFromError(error: Error): RouteErrorBoundaryState {
    return { error };
  }

  componentDidCatch(error: Error, info: ErrorInfo): void {
    // Keep the component stack in the console for the bug report; the UI
    // shows only the message so an operator is not handed a stack trace.
    console.error('[NV oOS Console] route render failed', error, info.componentStack);
  }

  private reset = (): void => {
    this.setState({ error: null });
  };

  render(): ReactNode {
    const { error } = this.state;
    if (!error) {
      return this.props.children;
    }

    return (
      <div className="nvoos-console-crash" data-page-crash="" role="alert">
        <h2 className="nvoos-console-crash__title">This page could not be displayed</h2>
        <p className="nvoos-console-crash__message">
          The rest of the console still works. The error was reported to the browser console.
        </p>
        <p className="nvoos-console-crash__detail">{error.message}</p>
        <button type="button" className="nvoos-console-crash__retry" onClick={this.reset}>
          Try again
        </button>
      </div>
    );
  }
}
