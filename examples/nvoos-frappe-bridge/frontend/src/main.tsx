// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Browser entry point for the NV oOS bridge page.
 *
 * Mounts the React app into `#nvoos-root` and loads the kit stylesheet. The
 * module carries no configuration: the app fetches `api.boot` after mount.
 */

import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import App from './App';
import './index.css';

const container = document.getElementById('nvoos-root');
if (!container) {
	throw new Error('Missing #nvoos-root');
}

createRoot(container).render(
	<StrictMode>
		<App />
	</StrictMode>
);
