<!--
  - SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcModal size="normal" @close="$emit('close')">
		<div class="gallery">
			<h2 class="gallery__h2">{{ t('odoo_dashboard', 'Add panel') }}</h2>
			<p class="gallery__hint">
				{{ t('odoo_dashboard', 'Choose what to show on your dashboard. Only sections you can access in Odoo are available.') }}
			</p>

			<div v-if="loading" class="gallery__loading">
				<NcLoadingIcon :size="32" />
			</div>

			<ul v-else class="gallery__list">
				<li v-for="p in presets" :key="p.key" class="preset" :class="{ 'preset--off': !p.available }">
					<span class="preset__icon" aria-hidden="true">{{ emoji(p.icon) }}</span>
					<span class="preset__main">
						<span class="preset__title">{{ p.title }}</span>
						<span class="preset__desc">{{ p.description }}</span>
						<span v-if="!p.available" class="preset__reason">⚠️ {{ reasonText(p.reason) }}</span>
					</span>
					<span class="preset__action">
						<span v-if="addedKeys.includes(p.key)" class="preset__added">✓ {{ t('odoo_dashboard', 'Already added') }}</span>
						<NcButton v-else :disabled="!p.available" type="secondary" @click="$emit('add', p)">
							{{ t('odoo_dashboard', 'Add') }}
						</NcButton>
					</span>
				</li>
			</ul>

			<div class="gallery__footer">
				<NcButton type="tertiary" @click="$emit('build-custom')">
					<template #icon><span aria-hidden="true">🛠️</span></template>
					{{ t('odoo_dashboard', 'Build your own panel… (advanced)') }}
				</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import { NcButton, NcLoadingIcon, NcModal } from '@nextcloud/vue'

const EMOJI = {
	chart: '📊', cart: '🛒', target: '🎯', invoice: '🧾', check: '✅',
	calendar: '📅', project: '📁', clock: '⏱️', lifebuoy: '🛟', chat: '💬',
	box: '📦', people: '👥', star: '⭐', flag: '🚩', euro: '💶', bulb: '💡', tag: '🏷️', truck: '🚚',
}

export default {
	name: 'AddPanelDialog',
	components: { NcButton, NcLoadingIcon, NcModal },
	props: {
		presets: { type: Array, default: () => [] },
		loading: { type: Boolean, default: false },
		addedKeys: { type: Array, default: () => [] },
	},
	emits: ['add', 'build-custom', 'close'],
	methods: {
		emoji(key) {
			return EMOJI[key] || '📊'
		},
		reasonText(reason) {
			if (reason === 'module_missing') {
				return this.t('odoo_dashboard', 'Module not installed in Odoo')
			}
			return this.t('odoo_dashboard', 'No access in Odoo')
		},
	},
}
</script>

<style scoped>
.gallery { padding: 20px 24px 24px; max-height: 80vh; overflow-y: auto; }
.gallery__h2 { margin: 0 0 4px; }
.gallery__hint { color: var(--color-text-maxcontrast); font-size: 13px; margin: 0 0 14px; }
.gallery__loading { display: flex; justify-content: center; padding: 32px; }
.gallery__list { list-style: none; margin: 0; padding: 0; }
.preset {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 10px 8px;
	border-top: 1px solid var(--color-border);
}
.preset:first-child { border-top: none; }
.preset--off .preset__title,
.preset--off .preset__desc,
.preset--off .preset__icon { opacity: 0.55; }
.preset__icon { font-size: 24px; flex: none; }
.preset__main { display: flex; flex-direction: column; min-width: 0; flex: 1; }
.preset__title { font-weight: 600; font-size: 14px; }
.preset__desc { font-size: 12px; color: var(--color-text-maxcontrast); }
.preset__reason { font-size: 12px; color: var(--color-warning, #c8870f); margin-top: 2px; }
.preset__action { flex: none; }
.preset__added { font-size: 12px; color: var(--color-text-maxcontrast); white-space: nowrap; }
.gallery__footer { margin-top: 14px; border-top: 1px solid var(--color-border); padding-top: 12px; }
</style>
