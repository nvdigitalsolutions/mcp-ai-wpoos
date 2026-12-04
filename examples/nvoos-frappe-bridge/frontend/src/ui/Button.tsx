// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Minimal button primitive for the bridge UI.
 *
 * Kept local so the bridge does not depend on kit internals. It forwards the
 * standard button props and adds a busy state for in-flight turns.
 */

/*
 * The only module that imports the UI kit. A kit upgrade or replacement
 * touches this file, not the chat logic.
 */
export { Button } from '@rtcamp/frappe-ui-react';
