# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

app_name = "nvoos_bridge"
app_title = "NV oOS Bridge"
app_publisher = "NV Digital Solutions"
app_description = "Proprietary Frappe-native client and admin surface for NV oOS"
app_email = "noreply@nvdigitalsolutions.com"
app_license = "LicenseRef-Proprietary"
app_version = "0.1.0"

# Roles are created before the DocTypes are synced, then ensured again after
# install so an interrupted install is recoverable.
before_install = "nvoos_bridge.install.before_install"
after_install = "nvoos_bridge.install.after_install"

# The Settings form gets the two operational actions. Health and Audit are
# read-only in the UI; their writes are server-owned.
doctype_js = {
	"Nvoos Bridge Settings": "public/js/nvoos_bridge_settings.js",
}

scheduler_events = {
	"hourly": [
		"nvoos_bridge.nvoos.tasks.refresh_features",
	],
	"cron": {
		"*/15 * * * *": [
			"nvoos_bridge.nvoos.tasks.check_health",
		],
	},
}
