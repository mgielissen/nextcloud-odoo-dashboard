<!--
  - SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="panel-card" :class="{ 'panel-card--hidden': editing && !meta.visible }">
		<div class="panel-card__header">
			<span v-if="editing" class="drag-handle" :title="t('odoo_dashboard', 'Drag to reorder')" aria-hidden="true">⠿</span>
			<span class="panel-card__icon" aria-hidden="true">{{ icon }}</span>
			<span class="panel-card__title">{{ meta.title }}</span>
			<span class="panel-card__spacer" />
			<template v-if="editing">
				<button class="panel-card__btn"
					:title="meta.visible ? t('odoo_dashboard', 'Hide') : t('odoo_dashboard', 'Show')"
					@click="$emit('toggle-visible')">{{ meta.visible ? '👁' : '🚫' }}</button>
				<button v-if="meta.type === 'custom'" class="panel-card__btn" :title="t('odoo_dashboard', 'Edit')" @click="$emit('edit')">✏️</button>
				<button class="panel-card__btn" :title="t('odoo_dashboard', 'Delete')" @click="$emit('remove')">🗑️</button>
			</template>
			<template v-else>
				<a v-if="data && data.link"
					:href="data.link"
					target="_blank"
					rel="noopener"
					class="panel-card__btn"
					:title="t('odoo_dashboard', 'Open in Odoo')">↗</a>
				<button class="panel-card__btn"
					:title="t('odoo_dashboard', 'Refresh')"
					@click="$emit('refresh')">⟳</button>
			</template>
		</div>

		<div v-if="!data || data.loading" class="panel-card__center">
			<NcLoadingIcon :size="28" />
		</div>

		<div v-else-if="data.noAccess || data.unavailable" class="panel-card__empty panel-card__blocked">
			<span aria-hidden="true">{{ blockedIcon }}</span> {{ blockedText }}
			<span v-if="editing" class="panel-card__blocked-hint">{{ t('odoo_dashboard', 'You can remove this panel with 🗑️.') }}</span>
		</div>

		<div v-else-if="data.error" class="panel-card__error">
			⚠️ {{ data.error }}
		</div>

		<template v-else>
			<div v-if="data.stats && data.stats.length" class="panel-card__stats">
				<div v-for="(s, i) in data.stats" :key="i" class="stat" :class="'tone-' + (s.tone || 'default')">
					<span class="stat__value">{{ formatValue(s.value, s.format) }}</span>
					<span class="stat__label">{{ s.label }}</span>
				</div>
			</div>

			<div v-if="data.groups && data.groups.length" class="panel-card__groups">
				<div v-for="(g, i) in data.groups" :key="i" class="group">
					<span class="group__label">{{ g.label }}</span>
					<span class="group__dots" />
					<span class="group__value">{{ formatValue(g.value, g.format) }}</span>
				</div>
			</div>

			<ul v-if="data.items && data.items.length" class="panel-card__items">
				<li v-for="(it, i) in data.items" :key="i" class="item" :class="'tone-' + (it.tone || 'default')">
					<component :is="it.link ? 'a' : 'div'"
						:href="it.link || null"
						:target="it.link ? '_blank' : null"
						rel="noopener"
						class="item__row">
						<span class="item__main">
							<span class="item__title">{{ it.title }}</span>
							<span v-if="it.subtitle" class="item__subtitle">{{ it.subtitle }}</span>
						</span>
						<span class="item__right">{{ itemRight(it) }}</span>
					</component>
				</li>
			</ul>

			<div v-else class="panel-card__empty">{{ data.empty || t('odoo_dashboard', 'Nothing to show') }}</div>
		</template>
	</div>
</template>

<script>
import { NcLoadingIcon } from '@nextcloud/vue'

const ICONS = {
	cart: '🛒', target: '🎯', invoice: '🧾', check: '✅',
	calendar: '📅', project: '📁', clock: '⏱️', lifebuoy: '🛟',
	chart: '📊', box: '📦', people: '👥', star: '⭐',
	flag: '🚩', euro: '💶', bulb: '💡', tag: '🏷️', chat: '💬', truck: '🚚',
}

export default {
	name: 'PanelCard',
	components: { NcLoadingIcon },
	props: {
		meta: { type: Object, required: true },
		data: { type: Object, default: null },
		editing: { type: Boolean, default: false },
	},
	emits: ['refresh', 'toggle-visible', 'edit', 'remove'],
	computed: {
		icon() {
			return ICONS[this.meta.icon] || '📊'
		},
		blockedIcon() {
			return (this.data?.reason === 'module_missing') ? '🧩' : '🔒'
		},
		blockedText() {
			if (this.data?.reason === 'module_missing') {
				return this.t('odoo_dashboard', 'The required Odoo module is not installed.')
			}
			return this.t('odoo_dashboard', 'Your Odoo account has no access to this section.')
		},
	},
	methods: {
		formatValue(v, format) {
			const num = Number(v) || 0
			if (format === 'currency') {
				return new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 }).format(num)
			}
			if (format === 'hours') {
				return (Math.round(num * 10) / 10).toLocaleString('nl-NL') + ' ' + this.t('odoo_dashboard', 'h')
			}
			return new Intl.NumberFormat('nl-NL').format(num)
		},
		itemRight(it) {
			if (it.amount !== undefined && it.amount !== null) {
				return this.formatValue(it.amount, 'currency')
			}
			if (it.value !== undefined && it.value !== null) {
				return this.formatValue(it.value, it.valueFormat || 'number')
			}
			if (it.hours !== undefined && it.hours !== null) {
				return this.formatValue(it.hours, 'hours')
			}
			if (it.date) {
				return this.formatDate(it.date, it.allday)
			}
			return ''
		},
		formatDate(s, allday) {
			if (!s) {
				return ''
			}
			const hasTime = s.length > 10 && !allday
			const d = new Date(hasTime ? s.replace(' ', 'T') + 'Z' : s.substring(0, 10) + 'T00:00:00')
			if (isNaN(d.getTime())) {
				return s
			}
			const date = d.toLocaleDateString('nl-NL', { day: '2-digit', month: 'short' })
			return hasTime
				? date + ' ' + d.toLocaleTimeString('nl-NL', { hour: '2-digit', minute: '2-digit' })
				: date
		},
	},
}
</script>

<style scoped>
.panel-card {
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	padding: 14px 16px;
	/* Uniform height like the Nextcloud home dashboard; long lists
	   scroll inside the card (see .panel-card__items). */
	height: 424px;
	box-sizing: border-box;
	display: flex;
	flex-direction: column;
	overflow: hidden;
}
.panel-card__header {
	display: flex;
	align-items: center;
	gap: 8px;
	margin-bottom: 10px;
}
.panel-card__icon { font-size: 20px; }
.panel-card__title { font-weight: 600; font-size: 15px; }
.panel-card__spacer { flex: 1; }
.panel-card__btn {
	background: none;
	border: none;
	cursor: pointer;
	font-size: 15px;
	line-height: 1;
	color: var(--color-text-maxcontrast);
	text-decoration: none;
	padding: 5px;
	border-radius: 6px;
}
.panel-card__btn:hover { background: var(--color-background-hover); }
.panel-card--hidden { opacity: 0.5; }
.drag-handle { cursor: grab; color: var(--color-text-maxcontrast); font-size: 16px; padding-right: 2px; }
.drag-handle:active { cursor: grabbing; }
.panel-card__center,
.panel-card__empty,
.panel-card__error {
	padding: 18px;
	text-align: center;
	color: var(--color-text-maxcontrast);
	/* Status views fill the remaining card height and centre vertically. */
	flex: 1;
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 4px;
}
.panel-card__error { color: var(--color-error, #c0392b); }
.panel-card__blocked-hint { font-size: 12px; }
.panel-card__stats {
	display: flex;
	flex-wrap: wrap;
	gap: 14px;
	margin-bottom: 10px;
}
.stat { display: flex; flex-direction: column; min-width: 68px; }
.stat__value { font-size: 20px; font-weight: 700; line-height: 1.1; }
.stat__label { font-size: 11px; color: var(--color-text-maxcontrast); }
.stat.tone-success .stat__value { color: var(--color-success, #2d7d46); }
.stat.tone-danger .stat__value { color: var(--color-error, #c0392b); }
.stat.tone-warning .stat__value { color: var(--color-warning, #c8870f); }
.panel-card__groups {
	margin-bottom: 8px;
	display: flex;
	flex-direction: column;
	gap: 3px;
}
.group {
	display: flex;
	align-items: baseline;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}
.group__label { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 60%; }
.group__dots { flex: 1; border-bottom: 1px dotted var(--color-border); margin: 0 6px; transform: translateY(-3px); }
.group__value { font-weight: 600; white-space: nowrap; }
.panel-card__items {
	list-style: none;
	padding: 0;
	margin: 0;
	/* The list fills the rest of the card and scrolls internally. */
	flex: 1;
	min-height: 0;
	overflow-y: auto;
	scrollbar-width: thin;
}
.item { border-top: 1px solid var(--color-border); }
.item:first-child { border-top: none; }
.item__row {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 7px 4px;
	text-decoration: none;
	color: var(--color-main-text);
}
a.item__row:hover { background: var(--color-background-hover); border-radius: 6px; }
.item__main { display: flex; flex-direction: column; min-width: 0; flex: 1; }
.item__title { font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.item__subtitle { font-size: 11px; color: var(--color-text-maxcontrast); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.item__right { font-size: 12px; font-weight: 600; white-space: nowrap; }
.item.tone-danger .item__right { color: var(--color-error, #c0392b); }
.item.tone-warning .item__right { color: var(--color-warning, #c8870f); }
</style>
