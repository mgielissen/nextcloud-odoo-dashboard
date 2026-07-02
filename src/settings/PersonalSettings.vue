<!--
  - SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="odoo-settings section">
		<h2>Odoo Dashboard</h2>
		<p class="settings-hint">
			{{ t('odoo_dashboard', 'Connect your own Odoo environment. Each user can use their own Odoo server — or none at all.') }}
		</p>

		<div class="field">
			<NcTextField v-model:value="url" :label="t('odoo_dashboard', 'Odoo server URL (e.g. https://odoo.company.com)')" />
		</div>
		<div class="field">
			<NcTextField v-model:value="db" :label="t('odoo_dashboard', 'Database name')" />
			<p class="hint">
				{{ t('odoo_dashboard', 'Not sure about the database name? Ask your Odoo administrator; it is often the company name.') }}
			</p>
		</div>
		<div class="field">
			<NcTextField v-model:value="login" :label="t('odoo_dashboard', 'Odoo login (email address)')" />
		</div>
		<div class="field">
			<NcPasswordField v-model:value="apiKey" :label="keyLabel" />
			<p class="hint">
				{{ t('odoo_dashboard', 'Create a key in Odoo via Preferences → Account Security → New API Key. (In the demo environment your password works too.)') }}
			</p>
		</div>

		<div class="actions">
			<NcButton :disabled="testing" @click="test">
				<template #icon>
					<NcLoadingIcon v-if="testing" :size="20" />
				</template>
				{{ t('odoo_dashboard', 'Test connection') }}
			</NcButton>
			<NcButton type="primary" :disabled="saving" @click="save">
				<template #icon>
					<NcLoadingIcon v-if="saving" :size="20" />
				</template>
				{{ t('odoo_dashboard', 'Save') }}
			</NcButton>
		</div>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { loadState } from '@nextcloud/initial-state'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { NcButton, NcLoadingIcon, NcPasswordField, NcTextField } from '@nextcloud/vue'

export default {
	name: 'PersonalSettings',
	components: { NcButton, NcLoadingIcon, NcPasswordField, NcTextField },
	data() {
		const config = loadState('odoo_dashboard', 'personal-config')
		return {
			url: config.url || '',
			db: config.db || '',
			login: config.login || '',
			hasKey: !!config.hasKey,
			apiKey: '',
			testing: false,
			saving: false,
		}
	},
	computed: {
		keyLabel() {
			return this.hasKey
				? this.t('odoo_dashboard', 'API key (leave empty = unchanged)')
				: this.t('odoo_dashboard', 'API key')
		},
	},
	methods: {
		payload() {
			const body = { url: this.url, db: this.db, login: this.login }
			if (this.apiKey !== '') {
				body.apiKey = this.apiKey
			}
			return body
		},
		localizeError(e) {
			const type = e?.response?.data?.type
			const map = {
				OdooNotConfiguredException: this.t('odoo_dashboard', 'Enter the Odoo server URL, database, login and API key.'),
				OdooAuthException: this.t('odoo_dashboard', 'Could not sign in to Odoo. Check your database, login and API key.'),
				OdooConnectionException: this.t('odoo_dashboard', 'Cannot reach the Odoo server.'),
			}
			return map[type] || e?.response?.data?.error || e?.message
		},
		async test() {
			this.testing = true
			try {
				const res = await axios.post(generateUrl('/apps/odoo_dashboard/api/v1/connection/test'), this.payload())
				if (res.data.ok) {
					showSuccess(this.t('odoo_dashboard', 'Connected (Odoo user #{uid}).', { uid: res.data.uid }))
				} else {
					showError(res.data.error || this.t('odoo_dashboard', 'Connection failed.'))
				}
			} catch (e) {
				showError(this.localizeError(e))
			} finally {
				this.testing = false
			}
		},
		async save() {
			this.saving = true
			try {
				await axios.put(generateUrl('/apps/odoo_dashboard/api/v1/config/personal'), this.payload())
				if (this.apiKey !== '') {
					this.hasKey = true
				}
				this.apiKey = ''
				showSuccess(this.t('odoo_dashboard', 'Saved.'))
			} catch (e) {
				showError(this.localizeError(e))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.odoo-settings { max-width: 620px; }
.settings-hint { color: var(--color-text-maxcontrast); margin-bottom: 12px; }
.field { margin-bottom: 16px; max-width: 420px; }
.hint { font-size: 12px; color: var(--color-text-maxcontrast); margin-top: 4px; }
.actions { display: flex; gap: 10px; margin-top: 8px; }
</style>
