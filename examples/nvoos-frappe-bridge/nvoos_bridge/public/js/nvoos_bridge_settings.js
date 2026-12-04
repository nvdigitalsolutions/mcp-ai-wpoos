// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Desk form actions for Nvoos Bridge Settings.
 *
 * Adds the manager-only "Test connection" and "Clear cache" buttons and
 * renders their result. The form never receives the stored credential.
 */

frappe.ui.form.on("Nvoos Bridge Settings", {
	refresh(frm) {
		frm.add_custom_button(__("Test connection"), function () {
			frappe.call({
				method: "nvoos_bridge.api.test_connection",
				freeze: true,
				freeze_message: __("Contacting the NV oOS target..."),
				callback: function (response) {
					const payload = response.message || {};
					if (!payload.success) {
						const error = payload.error || {};
						frappe.msgprint({
							title: __("Connection failed"),
							indicator: "red",
							message: frappe.utils.escape_html(
								(error.code || "error") + ": " + (error.message || __("Unknown error"))
							),
						});
						return;
					}

					const data = payload.data || {};
					const lines = [
						__("Status") + ": " + (data.status || "unknown"),
						__("Latency") + ": " + (data.latency_ms || 0) + " ms",
						__("Assistants") + ": " + (data.assistants_count || 0),
					];
					frappe.msgprint({
						title: __("Connection OK"),
						indicator: "green",
						message: frappe.utils.escape_html(lines.join("\n")),
					});
				},
			});
		});

		frm.add_custom_button(__("Clear cache"), function () {
			frappe.call({
				method: "nvoos_bridge.api.clear_cache",
				freeze: true,
				callback: function (response) {
					const payload = response.message || {};
					frappe.show_alert({
						message: payload.success ? __("Cache cleared") : __("Cache clear failed"),
						indicator: payload.success ? "green" : "red",
					});
				},
			});
		});
	},
});
