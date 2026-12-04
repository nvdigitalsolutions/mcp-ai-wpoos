// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * NotFoundPage — unknown hash route.
 *
 * Replaces the silent redirect to the dashboard: a mistyped or retired deep
 * link should say so and offer a way back, not look like a navigation that
 * quietly failed.
 */

import { Link } from 'react-router-dom';
import type { JSX } from 'react';

export function NotFoundPage(): JSX.Element {
  return (
    <div className="nvoos-console-notfound" role="region" aria-labelledby="nvoos-console-notfound-title">
      <h1 id="nvoos-console-notfound-title" className="nvoos-console-notfound__title">
        Page not found
      </h1>
      <p className="nvoos-console-notfound__body">
        This page does not exist, or the addon that supplied it is not installed on this
        site.
      </p>
      <Link className="nvoos-console-notfound__link" to="/">
        Go to the dashboard
      </Link>
    </div>
  );
}
