// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later
import { createAppConfig } from '@nextcloud/vite-config'

// Each entry produces js/<appId>-<entry>.mjs (e.g. js/odoo_dashboard-dashboard.mjs),
// which the PHP templates load via \OCP\Util::addScript().
export default createAppConfig({
	dashboard: 'src/dashboard/main.js',
	personalSettings: 'src/settings/personal.js',
}, {
	// Bundle CSS and inject it via JS, so no separate addStyle() call is needed.
	inlineCSS: { relativeCSSInjection: true },
})
