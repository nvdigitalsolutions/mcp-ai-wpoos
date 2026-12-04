// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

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
