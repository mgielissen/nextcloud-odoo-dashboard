<!--
  - SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="odoo-dashboard">
		<div class="odoo-dashboard__header">
			<h2 class="odoo-dashboard__title">{{ t('odoo_dashboard', 'Odoo dashboard') }}</h2>
			<NcButton v-if="editing" type="secondary" @click="openAdd">
				<template #icon><span aria-hidden="true">＋</span></template>
				{{ t('odoo_dashboard', 'Add panel') }}
			</NcButton>
			<NcButton v-if="!notConfigured && !fatalError" :type="editing ? 'primary' : 'secondary'" @click="toggleEdit">
				<template #icon>
					<NcLoadingIcon v-if="saving" :size="20" />
					<span v-else aria-hidden="true">{{ editing ? '✓' : '✎' }}</span>
				</template>
				{{ editing ? t('odoo_dashboard', 'Done') : t('odoo_dashboard', 'Customize') }}
			</NcButton>
			<NcButton :disabled="anyLoading" @click="refreshAll">
				<template #icon>
					<NcLoadingIcon v-if="anyLoading" :size="20" />
					<span v-else aria-hidden="true">⟳</span>
				</template>
				{{ t('odoo_dashboard', 'Refresh') }}
			</NcButton>
		</div>

		<NcEmptyContent v-if="notConfigured"
			:name="t('odoo_dashboard', 'Not connected to Odoo yet')"
			:description="t('odoo_dashboard', 'Enter your Odoo server, database, login and API key in Personal settings to fill your dashboard.')">
			<template #icon><span class="empty-emoji" aria-hidden="true">🔌</span></template>
			<template #action>
				<a :href="personalSettingsUrl">
					<NcButton type="primary">{{ t('odoo_dashboard', 'Go to settings') }}</NcButton>
				</a>
			</template>
		</NcEmptyContent>

		<NcEmptyContent v-else-if="fatalError"
			:name="t('odoo_dashboard', 'Cannot load the dashboard')"
			:description="fatalError">
			<template #icon><span class="empty-emoji" aria-hidden="true">⚠️</span></template>
		</NcEmptyContent>

		<div v-else-if="loading" class="odoo-dashboard__loading">
			<NcLoadingIcon :size="44" />
		</div>

		<template v-else>
			<p v-if="editing" class="odoo-dashboard__hint">
				{{ t('odoo_dashboard', 'Drag panels to reorder, use the eye to show/hide, or add your own panel.') }}
			</p>

			<Draggable v-if="editing"
				v-model="layout"
				item-key="id"
				tag="div"
				class="odoo-dashboard__grid"
				handle=".drag-handle"
				:animation="150"
				@end="persist">
				<template #item="{ element }">
					<PanelCard :meta="element"
						:data="panelData[element.id]"
						:editing="true"
						@toggle-visible="toggleVisible(element)"
						@edit="openBuilder(element)"
						@remove="removePanel(element)"
						@refresh="loadPanel(element.id, true)" />
				</template>
			</Draggable>

			<div v-else class="odoo-dashboard__grid">
				<PanelCard v-for="el in visiblePanels"
					:key="el.id"
					:meta="el"
					:data="panelData[el.id]"
					@refresh="loadPanel(el.id, true)" />
			</div>
		</template>

		<AddPanelDialog v-if="addOpen"
			:presets="presets"
			:loading="presetsLoading"
			:added-keys="addedPresetKeys"
			@add="onAddPreset"
			@build-custom="onBuildCustom"
			@close="addOpen = false" />

		<PanelBuilder v-if="builderOpen"
			:item="builderItem"
			@save="onBuilderSave"
			@close="closeBuilder" />
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { showError } from '@nextcloud/dialogs'
import { NcButton, NcEmptyContent, NcLoadingIcon } from '@nextcloud/vue'
import Draggable from 'vuedraggable'
import AddPanelDialog from './components/AddPanelDialog.vue'
import PanelCard from './components/PanelCard.vue'
import PanelBuilder from './components/PanelBuilder.vue'

export default {
	name: 'App',
	components: { NcButton, NcEmptyContent, NcLoadingIcon, Draggable, AddPanelDialog, PanelCard, PanelBuilder },
	data() {
		return {
			loading: true,
			notConfigured: false,
			fatalError: '',
			editing: false,
			saving: false,
			layout: [],
			panelData: {},
			addOpen: false,
			presets: [],
			presetsLoading: false,
			builderOpen: false,
			builderItem: null,
			personalSettingsUrl: generateUrl('/settings/user/odoo_dashboard'),
		}
	},
	computed: {
		visiblePanels() {
			return this.layout.filter(i => i.visible)
		},
		addedPresetKeys() {
			return this.layout.filter(i => i.type === 'preset').map(i => i.key)
		},
		anyLoading() {
			return this.loading || this.saving || this.layout.some(i => this.panelData[i.id]?.loading)
		},
	},
	mounted() {
		this.loadLayout()
	},
	methods: {
		apiUrl(path) {
			return generateUrl('/apps/odoo_dashboard' + path)
		},
		localizeError(e) {
			const type = e?.response?.data?.type
			const map = {
				OdooNotConfiguredException: this.t('odoo_dashboard', 'Not connected to Odoo yet. Enter your details in Personal settings.'),
				OdooAuthException: this.t('odoo_dashboard', 'Could not sign in to Odoo. Check your database, login and API key.'),
				OdooConnectionException: this.t('odoo_dashboard', 'Cannot reach the Odoo server.'),
			}
			return map[type] || e?.response?.data?.error || e?.message
		},
		async loadLayout() {
			this.loading = true
			this.notConfigured = false
			this.fatalError = ''
			try {
				const res = await axios.get(this.apiUrl('/api/v1/layout'))
				this.layout = res.data
				this.loading = false
				this.visiblePanels.forEach(i => this.loadPanel(i.id))
			} catch (e) {
				this.loading = false
				if (e.response?.status === 412) {
					this.notConfigured = true
				} else {
					this.fatalError = this.localizeError(e)
				}
			}
		},
		async loadPanel(id, refresh = false) {
			const item = this.layout.find(i => i.id === id)
			if (item && item.available === false) {
				// Do not fetch: module missing or no access — show that right away.
				this.panelData = { ...this.panelData, [id]: { noAccess: true, reason: item.reason } }
				return
			}
			this.panelData = { ...this.panelData, [id]: { loading: true } }
			try {
				const res = await axios.get(this.apiUrl('/api/v1/panel/' + encodeURIComponent(id)) + (refresh ? '?refresh=1' : ''))
				this.panelData = { ...this.panelData, [id]: res.data }
			} catch (e) {
				this.panelData = { ...this.panelData, [id]: { error: e.response?.data?.error || e.message } }
			}
		},
		refreshAll() {
			const items = this.editing ? this.layout : this.visiblePanels
			items.forEach(i => this.loadPanel(i.id, true))
		},
		toggleEdit() {
			this.editing = !this.editing
			if (this.editing) {
				this.layout.forEach(i => { if (!this.panelData[i.id]) this.loadPanel(i.id) })
			}
		},
		toggleVisible(el) {
			el.visible = !el.visible
			if (el.visible && !this.panelData[el.id]) {
				this.loadPanel(el.id)
			}
			this.persist()
		},
		removePanel(el) {
			this.layout = this.layout.filter(i => i.id !== el.id)
			this.persist()
		},
		openAdd() {
			this.addOpen = true
			this.presetsLoading = true
			axios.get(this.apiUrl('/api/v1/presets'))
				.then(res => { this.presets = res.data })
				.catch(e => { showError(this.localizeError(e)) })
				.finally(() => { this.presetsLoading = false })
		},
		onAddPreset(p) {
			if (this.addedPresetKeys.includes(p.key)) {
				return
			}
			this.layout.push({
				id: p.key, type: 'preset', key: p.key,
				title: p.title, icon: p.icon, visible: true,
				available: p.available, reason: p.reason,
			})
			this.addOpen = false
			this.persist().then(() => this.loadPanel(p.key, true))
		},
		onBuildCustom() {
			this.addOpen = false
			this.openBuilder(null)
		},
		openBuilder(item) {
			this.builderItem = item
			this.builderOpen = true
		},
		closeBuilder() {
			this.builderOpen = false
			this.builderItem = null
		},
		async onBuilderSave(def) {
			let id
			if (this.builderItem) {
				id = this.builderItem.id
				this.builderItem.def = def
				this.builderItem.title = def.title
				this.builderItem.icon = def.icon
			} else {
				id = 'custom-' + Date.now()
				this.layout.push({ id, type: 'custom', title: def.title, icon: def.icon, visible: true, def })
			}
			this.closeBuilder()
			await this.persist()
			this.loadPanel(id, true)
		},
		serializeItem(i) {
			if (i.type === 'custom') {
				return { type: 'custom', id: i.id, visible: i.visible, ...(i.def || {}) }
			}
			return { type: 'preset', key: i.key, visible: i.visible }
		},
		async persist() {
			this.saving = true
			try {
				const res = await axios.put(this.apiUrl('/api/v1/layout'), { items: this.layout.map(this.serializeItem) })
				this.layout = res.data
				this.visiblePanels.forEach(i => { if (!this.panelData[i.id]) this.loadPanel(i.id) })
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
.odoo-dashboard {
	padding: 16px 24px 48px;
	max-width: 1400px;
	margin: 0 auto;
	width: 100%;
	box-sizing: border-box;
}
.odoo-dashboard__header {
	display: flex;
	align-items: center;
	gap: 8px;
	margin-bottom: 16px;
	flex-wrap: wrap;
}
.odoo-dashboard__title {
	flex: 1;
	margin: 0;
	font-size: 22px;
	min-width: 160px;
	/* Readable on top of the dashboard background image (like the NC home dashboard). */
	color: var(--color-background-plain-text, var(--color-main-text));
}
.odoo-dashboard__hint {
	color: var(--color-background-plain-text, var(--color-text-maxcontrast));
	opacity: 0.85;
	margin: 0 0 12px;
	font-size: 13px;
}
.odoo-dashboard__loading {
	display: flex;
	justify-content: center;
	padding: 64px;
}
.odoo-dashboard__grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
	gap: 16px;
}
.empty-emoji {
	font-size: 48px;
}
</style>

<style>
/* Unscoped: the Vue mount must fill the entire Nextcloud content area,
   otherwise it stays a narrow left column (inside the flex #content). */
#odoo_dashboard_app {
	flex: 1 1 0;
	min-width: 0;
	width: 100%;
	height: 100%;
	overflow-y: auto;
}
</style>
