// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later
import { createApp } from 'vue'
import { translate as t, translatePlural as n } from '@nextcloud/l10n'
import PersonalSettings from './PersonalSettings.vue'

const app = createApp(PersonalSettings)
app.mixin({ methods: { t, n } })
app.mount('#odoo_dashboard_personal_settings')
