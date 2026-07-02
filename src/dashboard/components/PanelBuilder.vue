<!--
  - SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcModal size="large" @close="$emit('close')">
		<div class="builder">
			<h2 class="builder__h2">{{ item ? t('odoo_dashboard', 'Edit panel') : t('odoo_dashboard', 'New panel') }}</h2>

			<div class="builder__row">
				<div class="builder__grow">
					<NcTextField v-model:value="title" :label="t('odoo_dashboard', 'Title')" />
				</div>
				<div class="builder__icons">
					<span class="builder__label">{{ t('odoo_dashboard', 'Icon') }}</span>
					<div class="builder__iconrow">
						<button v-for="key in iconKeys"
							:key="key"
							type="button"
							class="builder__icon"
							:class="{ 'builder__icon--active': icon === key }"
							@click="icon = key">{{ emoji(key) }}</button>
					</div>
				</div>
			</div>

			<label class="builder__label">{{ t('odoo_dashboard', 'Odoo model') }}</label>
			<NcSelect v-model="modelOption"
				:options="modelOptions"
				:loading="modelsLoading"
				label="label"
				:placeholder="t('odoo_dashboard', 'Search a model, e.g. Sales Order…')"
				@search="onSearch"
				@option:selected="onModelPicked" />

			<template v-if="modelOption">
				<h3 class="builder__h3">{{ t('odoo_dashboard', 'Filter') }} <span class="builder__muted">{{ t('odoo_dashboard', '(empty = all records)') }}</span></h3>
				<div v-for="(row, i) in filters" :key="i" class="builder__filter">
					<div class="builder__grow">
						<NcSelect v-model="row.fieldOpt" :options="fields" :loading="fieldsLoading" label="label" :placeholder="t('odoo_dashboard', 'field')" />
					</div>
					<select v-model="row.op" class="builder__op">
						<option v-for="o in OPS" :key="o.v" :value="o.v">{{ o.t }}</option>
					</select>
					<input v-model="row.value" class="builder__value" :placeholder="t('odoo_dashboard', 'value')">
					<button type="button" class="builder__x" :title="t('odoo_dashboard', 'Remove row')" @click="filters.splice(i, 1)">✕</button>
				</div>
				<NcButton type="tertiary" @click="filters.push({ fieldOpt: null, op: '=', value: '' })">
					<template #icon><span aria-hidden="true">＋</span></template>
					{{ t('odoo_dashboard', 'Filter row') }}
				</NcButton>
				<p class="builder__hint">{{ t('odoo_dashboard', 'Tip: use "me" on a user field for "mine". For "in list", separate values with commas.') }}</p>

				<h3 class="builder__h3">{{ t('odoo_dashboard', 'Display') }}</h3>
				<div class="builder__grid2">
					<label class="builder__field">
						<span class="builder__label">{{ t('odoo_dashboard', 'Title field') }}</span>
						<NcSelect v-model="titleFieldOpt" :options="fields" label="label" :placeholder="'display_name'" />
					</label>
					<label class="builder__field">
						<span class="builder__label">{{ t('odoo_dashboard', 'Subtitle field') }}</span>
						<NcSelect v-model="subtitleFieldOpt" :options="fields" label="label" :placeholder="t('odoo_dashboard', 'optional')" />
					</label>
					<label class="builder__field">
						<span class="builder__label">{{ t('odoo_dashboard', 'Value field (number)') }}</span>
						<NcSelect v-model="valueFieldOpt" :options="numericFields" label="label" :placeholder="t('odoo_dashboard', 'optional')" />
					</label>
					<label class="builder__field">
						<span class="builder__label">{{ t('odoo_dashboard', 'Date field') }}</span>
						<NcSelect v-model="dateFieldOpt" :options="dateFields" label="label" :placeholder="t('odoo_dashboard', 'optional')" />
					</label>
				</div>

				<div class="builder__grid3">
					<label class="builder__field">
						<span class="builder__label">{{ t('odoo_dashboard', 'Sort by') }}</span>
						<NcSelect v-model="sortFieldOpt" :options="fields" label="label" :placeholder="t('odoo_dashboard', 'default') " />
					</label>
					<label class="builder__field">
						<span class="builder__label">{{ t('odoo_dashboard', 'Direction') }}</span>
						<select v-model="sortDir" class="builder__op builder__op--full">
							<option value="desc">{{ t('odoo_dashboard', 'Descending') }}</option>
							<option value="asc">{{ t('odoo_dashboard', 'Ascending') }}</option>
						</select>
					</label>
					<label class="builder__field">
						<span class="builder__label">{{ t('odoo_dashboard', 'Count (max 20)') }}</span>
						<input v-model="limit" type="number" min="1" max="20" class="builder__value builder__value--full">
					</label>
				</div>

				<label class="builder__check">
					<input v-model="aggEnabled" type="checkbox">
					{{ t('odoo_dashboard', 'Show a total/average at the top') }}
				</label>
				<div v-if="aggEnabled" class="builder__grid2">
					<label class="builder__field">
						<span class="builder__label">{{ t('odoo_dashboard', 'Field') }}</span>
						<NcSelect v-model="aggFieldOpt" :options="numericFields" label="label" :placeholder="t('odoo_dashboard', 'number field')" />
					</label>
					<label class="builder__field">
						<span class="builder__label">{{ t('odoo_dashboard', 'Operation') }}</span>
						<select v-model="aggOp" class="builder__op builder__op--full">
							<option value="sum">{{ t('odoo_dashboard', 'Sum') }}</option>
							<option value="avg">{{ t('odoo_dashboard', 'Average') }}</option>
						</select>
					</label>
				</div>
			</template>

			<div class="builder__actions">
				<NcButton @click="$emit('close')">{{ t('odoo_dashboard', 'Cancel') }}</NcButton>
				<NcButton type="primary" :disabled="!canSave" @click="save">{{ t('odoo_dashboard', 'Save') }}</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcModal, NcSelect, NcTextField } from '@nextcloud/vue'

const EMOJI = {
	chart: '📊', cart: '🛒', target: '🎯', invoice: '🧾', check: '✅',
	calendar: '📅', project: '📁', clock: '⏱️', lifebuoy: '🛟', chat: '💬',
	box: '📦', people: '👥', star: '⭐', flag: '🚩', euro: '💶', bulb: '💡', tag: '🏷️', truck: '🚚',
}

export default {
	name: 'PanelBuilder',
	components: { NcButton, NcModal, NcSelect, NcTextField },
	props: {
		item: { type: Object, default: null },
	},
	emits: ['save', 'close'],
	data() {
		return {
			title: '',
			icon: 'chart',
			modelOption: null,
			modelOptions: [],
			modelsLoading: false,
			fields: [],
			fieldsLoading: false,
			filters: [],
			titleFieldOpt: null,
			subtitleFieldOpt: null,
			valueFieldOpt: null,
			dateFieldOpt: null,
			sortFieldOpt: null,
			sortDir: 'desc',
			limit: 6,
			aggEnabled: false,
			aggFieldOpt: null,
			aggOp: 'sum',
			searchTimer: null,
			iconKeys: Object.keys(EMOJI),
		}
	},
	computed: {
		OPS() {
			return [
				{ v: '=', t: '=' }, { v: '!=', t: '≠' }, { v: '>', t: '>' }, { v: '<', t: '<' },
				{ v: '>=', t: '≥' }, { v: '<=', t: '≤' },
				{ v: 'ilike', t: this.t('odoo_dashboard', 'contains') },
				{ v: 'in', t: this.t('odoo_dashboard', 'in list') },
				{ v: 'not in', t: this.t('odoo_dashboard', 'not in list') },
			]
		},
		numericFields() {
			return this.fields.filter(f => ['integer', 'float', 'monetary'].includes(f.type))
		},
		dateFields() {
			return this.fields.filter(f => ['date', 'datetime'].includes(f.type))
		},
		canSave() {
			return !!(this.modelOption && this.modelOption.model)
		},
	},
	mounted() {
		if (this.item && this.item.def) {
			const d = this.item.def
			this.title = d.title || ''
			this.icon = d.icon || 'chart'
			this.modelOption = { model: d.model, name: d.model, label: d.model }
			this.limit = d.limit || 6
			this.titleFieldOpt = this.placeholderOpt(d.fields?.title)
			this.subtitleFieldOpt = this.placeholderOpt(d.fields?.subtitle)
			this.valueFieldOpt = this.placeholderOpt(d.fields?.value)
			this.dateFieldOpt = this.placeholderOpt(d.fields?.date)
			if (d.order) {
				const parts = String(d.order).split(' ')
				this.sortFieldOpt = this.placeholderOpt(parts[0])
				this.sortDir = parts[1] === 'asc' ? 'asc' : 'desc'
			}
			if (d.aggregate && d.aggregate.field) {
				this.aggEnabled = true
				this.aggFieldOpt = this.placeholderOpt(d.aggregate.field)
				this.aggOp = d.aggregate.op === 'avg' ? 'avg' : 'sum'
			}
			this.filters = (d.domain || [])
				.filter(l => Array.isArray(l) && l.length === 3)
				.map(l => ({ fieldOpt: this.placeholderOpt(l[0]), op: l[1], value: Array.isArray(l[2]) ? l[2].join(', ') : String(l[2]) }))
			this.loadFields(d.model)
		} else {
			this.searchModels('')
		}
	},
	methods: {
		emoji(key) {
			return EMOJI[key] || '📊'
		},
		placeholderOpt(name) {
			return name ? { name, label: name, type: '' } : null
		},
		onSearch(query) {
			clearTimeout(this.searchTimer)
			this.searchTimer = setTimeout(() => this.searchModels(query || ''), 250)
		},
		searchModels(query) {
			this.modelsLoading = true
			axios.get(generateUrl('/apps/odoo_dashboard/api/v1/models'), { params: { q: query } })
				.then(res => { this.modelOptions = res.data.map(m => ({ ...m, label: m.name + ' — ' + m.model })) })
				.catch(() => {})
				.finally(() => { this.modelsLoading = false })
		},
		onModelPicked(opt) {
			this.titleFieldOpt = null
			this.subtitleFieldOpt = null
			this.valueFieldOpt = null
			this.dateFieldOpt = null
			this.sortFieldOpt = null
			this.aggFieldOpt = null
			this.filters = []
			if (opt && opt.model) {
				this.loadFields(opt.model)
			}
		},
		loadFields(model) {
			this.fieldsLoading = true
			axios.get(generateUrl('/apps/odoo_dashboard/api/v1/model-fields'), { params: { model } })
				.then(res => { this.fields = res.data; this.enrich() })
				.catch(() => {})
				.finally(() => { this.fieldsLoading = false })
		},
		enrich() {
			const byName = Object.fromEntries(this.fields.map(f => [f.name, f]))
			const fix = o => (o && byName[o.name]) ? byName[o.name] : o
			this.titleFieldOpt = fix(this.titleFieldOpt)
			this.subtitleFieldOpt = fix(this.subtitleFieldOpt)
			this.valueFieldOpt = fix(this.valueFieldOpt)
			this.dateFieldOpt = fix(this.dateFieldOpt)
			this.sortFieldOpt = fix(this.sortFieldOpt)
			this.aggFieldOpt = fix(this.aggFieldOpt)
			this.filters = this.filters.map(r => ({ ...r, fieldOpt: fix(r.fieldOpt) }))
		},
		coerce(value, type) {
			const v = String(value).trim()
			if (type === 'integer') return parseInt(v, 10) || 0
			if (type === 'float' || type === 'monetary') return parseFloat(v) || 0
			if (type === 'boolean') return v === 'true' || v === '1'
			if (v === 'true') return true
			if (v === 'false') return false
			return v
		},
		parseValue(row) {
			const type = row.fieldOpt?.type || ''
			if (row.op === 'in' || row.op === 'not in') {
				return String(row.value).split(',').map(s => this.coerce(s, type))
			}
			return this.coerce(row.value, type)
		},
		buildDef() {
			const domain = this.filters
				.filter(r => r.fieldOpt && r.fieldOpt.name && r.op)
				.map(r => [r.fieldOpt.name, r.op, this.parseValue(r)])
			return {
				title: (this.title || '').trim() || (this.modelOption.name || this.t('odoo_dashboard', 'New panel')),
				icon: this.icon,
				model: this.modelOption.model,
				domain,
				fields: {
					title: this.titleFieldOpt?.name || 'display_name',
					subtitle: this.subtitleFieldOpt?.name || '',
					value: this.valueFieldOpt?.name || '',
					valueFormat: this.valueFieldOpt?.type === 'monetary' ? 'currency' : 'number',
					date: this.dateFieldOpt?.name || '',
				},
				order: this.sortFieldOpt?.name ? (this.sortFieldOpt.name + ' ' + this.sortDir) : '',
				limit: Math.max(1, Math.min(20, parseInt(this.limit, 10) || 6)),
				aggregate: (this.aggEnabled && this.aggFieldOpt?.name)
					? {
						field: this.aggFieldOpt.name,
						op: this.aggOp,
						format: this.aggFieldOpt.type === 'monetary' ? 'currency' : 'number',
						label: (this.aggOp === 'avg' ? this.t('odoo_dashboard', 'Avg ') : this.t('odoo_dashboard', 'Total ')) + (this.aggFieldOpt.label || ''),
					}
					: null,
			}
		},
		save() {
			if (!this.canSave) {
				return
			}
			this.$emit('save', this.buildDef())
		},
	},
}
</script>

<style scoped>
.builder { padding: 20px 24px 24px; max-height: 80vh; overflow-y: auto; }
.builder__h2 { margin: 0 0 16px; }
.builder__h3 { margin: 20px 0 8px; font-size: 15px; }
.builder__muted, .builder__hint { color: var(--color-text-maxcontrast); font-weight: normal; font-size: 12px; }
.builder__hint { margin: 6px 0 0; }
.builder__row { display: flex; gap: 16px; align-items: flex-start; flex-wrap: wrap; }
.builder__grow { flex: 1; min-width: 220px; }
.builder__label { display: block; font-size: 12px; color: var(--color-text-maxcontrast); margin-bottom: 2px; }
.builder__iconrow { display: flex; flex-wrap: wrap; gap: 4px; }
.builder__icon {
	background: var(--color-main-background); border: 1px solid var(--color-border);
	border-radius: 8px; width: 34px; height: 34px; font-size: 18px; cursor: pointer;
}
.builder__icon--active { border-color: var(--color-primary-element); background: var(--color-primary-element-light); }
.builder__filter { display: flex; gap: 6px; align-items: center; margin-bottom: 6px; }
.builder__op, .builder__value {
	height: 44px; border: 2px solid var(--color-border-maxcontrast); border-radius: var(--border-radius-large, 8px);
	background: var(--color-main-background); color: var(--color-main-text); padding: 0 8px;
}
.builder__op { min-width: 96px; }
.builder__op--full, .builder__value--full { width: 100%; box-sizing: border-box; }
.builder__value { flex: 1; min-width: 100px; }
.builder__x {
	background: none; border: none; cursor: pointer; font-size: 15px; color: var(--color-text-maxcontrast);
	width: 32px; height: 32px; border-radius: 6px; flex: none;
}
.builder__x:hover { background: var(--color-background-hover); }
.builder__grid2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.builder__grid3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin-top: 12px; }
.builder__field { display: block; }
.builder__check { display: flex; align-items: center; gap: 8px; margin: 18px 0 8px; }
.builder__actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 24px; }
</style>
