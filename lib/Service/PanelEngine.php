<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service;

use OCP\IL10N;

/**
 * Universal panel engine: executes a panel DEFINITION (model + domain + display)
 * against Odoo and returns normalised dashboard data (stats, groups, items).
 *
 * Two flavours of definitions:
 *  - simple defs from the user builder (always passed through sanitize() first);
 *  - rich preset defs from PresetService (server-side, trusted): multiple stats
 *    with extra domains, groups, placeholders, labelMaps and tone rules.
 *
 * Placeholders in domain values: {uid}, {partner_id}, {today}, {now},
 * {week_start}, {month_start} — resolved per session (including inside lists).
 */
class PanelEngine {
	private const ALLOWED_OPS = ['=', '!=', '>', '<', '>=', '<=', 'like', 'ilike', '=like', '=ilike', 'in', 'not in', 'child_of'];
	private const MAX_LIMIT = 20;

	/** @var array<string,int> partner id per connection (memoised within the request) */
	private array $partnerIds = [];

	public function __construct(
		private IL10N $l,
	) {
	}

	/**
	 * Makes a (builder) definition supplied by the frontend safe/consistent.
	 * Preset defs come from PHP and deliberately do NOT pass through here.
	 */
	public function sanitize(array $def): array {
		$fields = is_array($def['fields'] ?? null) ? $def['fields'] : [];
		$clean = [
			'title' => $this->str($def['title'] ?? '', $this->l->t('New panel')),
			'icon' => $this->str($def['icon'] ?? '', 'chart'),
			'model' => $this->str($def['model'] ?? '', ''),
			'domain' => $this->sanitizeDomain($def['domain'] ?? []),
			'fields' => [
				'title' => $this->str(is_string($fields['title'] ?? null) ? $fields['title'] : '', 'display_name'),
				'subtitle' => $this->str(is_string($fields['subtitle'] ?? null) ? $fields['subtitle'] : '', ''),
				'value' => $this->str($fields['value'] ?? '', ''),
				'valueFormat' => in_array($fields['valueFormat'] ?? '', ['currency', 'number', 'hours'], true) ? $fields['valueFormat'] : 'number',
				'date' => $this->str($fields['date'] ?? '', ''),
			],
			'order' => $this->str($def['order'] ?? '', ''),
			'limit' => max(1, min(self::MAX_LIMIT, (int)($def['limit'] ?? 6))),
		];
		if (!empty($def['aggregate']) && is_array($def['aggregate']) && !empty($def['aggregate']['field'])) {
			$op = ($def['aggregate']['op'] ?? 'sum') === 'avg' ? 'avg' : 'sum';
			$clean['aggregate'] = [
				'field' => $this->str($def['aggregate']['field'], ''),
				'op' => $op,
				'label' => $this->str($def['aggregate']['label'] ?? '', $op === 'avg' ? $this->l->t('Average') : $this->l->t('Total')),
				'format' => in_array($def['aggregate']['format'] ?? '', ['currency', 'number'], true) ? $def['aggregate']['format'] : 'number',
			];
		}
		return $clean;
	}

	public function fetch(OdooSession $s, array $def): array {
		$model = (string)$def['model'];
		$domain = $this->resolve($def['domain'] ?? [], $s);
		$f = is_array($def['fields'] ?? null) ? $def['fields'] : [];
		$labelMap = is_array($def['labelMap'] ?? null) ? $def['labelMap'] : [];

		// Headline stats.
		$stats = [];
		foreach ($this->statSpecs($def) as $spec) {
			$d = array_merge($domain, $this->resolve($spec['extraDomain'] ?? [], $s));
			$agg = $spec['agg'] ?? null;
			if (is_array($agg) && !empty($agg['field'])) {
				$op = ($agg['op'] ?? 'sum') === 'avg' ? 'avg' : 'sum';
				$res = $s->readGroup($model, $d, [$agg['field'] . ':' . $op], []);
				$value = (!empty($res) && isset($res[0][$agg['field']])) ? (float)$res[0][$agg['field']] : 0.0;
			} else {
				$value = $s->searchCount($model, $d);
			}
			$stat = [
				'label' => (string)($spec['label'] ?? ''),
				'value' => $value,
				'format' => (string)($spec['format'] ?? 'count'),
			];
			if (!empty($spec['tone'])) {
				$stat['tone'] = (string)$spec['tone'];
			}
			$stats[] = $stat;
		}

		// Groups (e.g. per pipeline stage or project).
		$groups = [];
		$g = $def['groups'] ?? null;
		if (is_array($g) && !empty($g['groupBy'])) {
			$gd = array_merge($domain, $this->resolve($g['extraDomain'] ?? [], $s));
			$gagg = $g['agg'] ?? null;
			if (is_array($gagg) && !empty($gagg['field'])) {
				$rows = $s->readGroup($model, $gd, [$gagg['field'] . ':sum'], [$g['groupBy']], ['limit' => 8]);
				foreach ($rows as $row) {
					$groups[] = [
						'label' => $this->groupLabel($row[$g['groupBy']] ?? null),
						'value' => (float)($row[$gagg['field']] ?? 0),
						'format' => (string)($g['format'] ?? 'number'),
					];
				}
			} else {
				$rows = $s->readGroup($model, $gd, [$g['groupBy']], [$g['groupBy']], ['limit' => 8]);
				foreach ($rows as $row) {
					$groups[] = [
						'label' => $this->groupLabel($row[$g['groupBy']] ?? null),
						'value' => (int)($row['__count'] ?? 0),
						'format' => 'count',
					];
				}
			}
		}

		// Items.
		$titleSpecs = $this->specList($f['title'] ?? '');
		if (empty($titleSpecs)) {
			$titleSpecs = [['field' => 'display_name']];
		}
		$subtitleSpecs = $this->specList($f['subtitle'] ?? '');

		$requested = [];
		foreach (array_merge($titleSpecs, $subtitleSpecs) as $spec) {
			$requested[] = $spec['field'];
		}
		foreach (['titleFallback', 'value', 'date', 'allday', 'linkModel', 'linkId'] as $k) {
			if (!empty($f[$k]) && is_string($f[$k])) {
				$requested[] = $f[$k];
			}
		}
		if (!empty($def['toneBy']['field'])) {
			$requested[] = (string)$def['toneBy']['field'];
		}
		$requested = array_values(array_unique(array_filter($requested)));

		$opts = ['limit' => max(1, min(self::MAX_LIMIT, (int)($def['limit'] ?? 6)))];
		if (!empty($def['order'])) {
			$opts['order'] = (string)$def['order'];
		}
		$rows = $s->searchRead($model, $domain, $requested, $opts);

		$items = [];
		$today = gmdate('Y-m-d');
		foreach ($rows as $row) {
			$title = $this->renderSpecs($row, $titleSpecs, $labelMap, (string)($f['titleJoin'] ?? ' — '));
			if ($title === '' && !empty($f['titleFallback'])) {
				$title = $this->display($row[$f['titleFallback']] ?? null);
			}
			if ($title === '') {
				$title = $this->l->t('(untitled)');
			}
			$item = [
				'title' => $title,
				'subtitle' => $this->renderSpecs($row, $subtitleSpecs, $labelMap, ' · '),
			];

			if (!empty($f['value'])) {
				$rawV = $row[$f['value']] ?? null;
				if ($rawV !== null && $rawV !== false && $rawV !== '') {
					$item['value'] = (float)$rawV;
					$item['valueFormat'] = (string)($f['valueFormat'] ?? 'number');
				}
			}
			if (!empty($f['date'])) {
				$d = $row[$f['date']] ?? null;
				if (is_string($d) && $d !== '') {
					$item['date'] = $d;
				}
			}
			if (!empty($f['allday'])) {
				$item['allday'] = (bool)($row[$f['allday']] ?? false);
			}

			$tone = 'default';
			$tb = $def['toneBy'] ?? null;
			if (is_array($tb) && !empty($tb['field'])) {
				$rawT = $row[$tb['field']] ?? null;
				if (is_scalar($rawT) && isset($tb['map'][(string)$rawT])) {
					$tone = (string)$tb['map'][(string)$rawT];
				}
			}
			if ($tone === 'default' && !empty($def['dateTone']) && !empty($item['date'])) {
				$d = substr((string)$item['date'], 0, 10);
				$tone = $d < $today ? 'danger' : ($d === $today ? 'warning' : 'default');
			}
			if ($tone !== 'default') {
				$item['tone'] = $tone;
			}

			if (!empty($f['linkModel']) && !empty($f['linkId'])) {
				$lm = $row[$f['linkModel']] ?? null;
				$li = $row[$f['linkId']] ?? null;
				$liId = is_array($li) ? (int)($li[0] ?? 0) : (int)$li;
				$item['link'] = (is_string($lm) && $lm !== '' && $liId > 0) ? $this->recordLink($s, $lm, $liId) : null;
			} elseif (($f['recordLink'] ?? true) === false) {
				$item['link'] = null;
			} else {
				$item['link'] = $this->recordLink($s, $model, (int)($row['id'] ?? 0));
			}

			$items[] = $item;
		}

		$payload = [
			'stats' => $stats,
			'items' => $items,
			'empty' => (string)($def['empty'] ?? $this->l->t('No records found.')),
		];
		if (!empty($groups)) {
			$payload['groups'] = $groups;
		}
		if (($def['modelLink'] ?? true) !== false) {
			$payload['link'] = $this->modelLink($s, $model, (string)($def['linkView'] ?? 'list'));
		}
		return $payload;
	}

	// ----------------------------------------------------------- internal

	/** Headline-stat specs: explicit stats[] (presets) or derived from count+aggregate (builder). */
	private function statSpecs(array $def): array {
		if (!empty($def['stats']) && is_array($def['stats'])) {
			return $def['stats'];
		}
		$specs = [['label' => $this->l->t('Count'), 'format' => 'count']];
		$a = $def['aggregate'] ?? null;
		if (is_array($a) && !empty($a['field'])) {
			$specs[] = [
				'label' => (string)($a['label'] ?? $this->l->t('Total')),
				'agg' => ['field' => (string)$a['field'], 'op' => ($a['op'] ?? 'sum') === 'avg' ? 'avg' : 'sum'],
				'format' => (string)($a['format'] ?? 'number'),
				'tone' => 'success',
			];
		}
		return $specs;
	}

	/** Normalises a title/subtitle config into a list of field specs. */
	private function specList(mixed $spec): array {
		if (is_string($spec) && $spec !== '') {
			return [['field' => $spec]];
		}
		if (!is_array($spec)) {
			return [];
		}
		$out = [];
		foreach ($spec as $one) {
			if (is_array($one) && !empty($one['field']) && is_string($one['field'])) {
				$out[] = $one;
			}
		}
		return $out;
	}

	private function renderSpecs(array $row, array $specs, array $labelMap, string $join): string {
		$parts = [];
		foreach ($specs as $spec) {
			$field = $spec['field'];
			$raw = $row[$field] ?? null;
			if (!empty($spec['percent'])) {
				$txt = ($raw === null || $raw === false || $raw === '') ? '' : ((string)(int)round((float)$raw) . '%');
			} elseif (isset($labelMap[$field]) && is_scalar($raw) && isset($labelMap[$field][(string)$raw])) {
				$txt = (string)$labelMap[$field][(string)$raw];
			} else {
				$txt = $this->display($raw);
			}
			if ($txt === '') {
				continue;
			}
			$parts[] = (string)($spec['prefix'] ?? '') . $txt . (string)($spec['suffix'] ?? '');
		}
		return implode($join, $parts);
	}

	/** Public variant for other services (e.g. the availability probe). */
	public function resolveDomain(OdooSession $s, array $domain): array {
		return $this->resolve($domain, $s);
	}

	/** Resolve placeholders per session, recursively (including inside lists). */
	private function resolve(mixed $v, OdooSession $s): mixed {
		if (is_array($v)) {
			$out = [];
			foreach ($v as $k => $x) {
				$out[$k] = $this->resolve($x, $s);
			}
			return $out;
		}
		if (!is_string($v)) {
			return $v;
		}
		return match ($v) {
			'{uid}' => $s->uid,
			'{partner_id}' => $this->partnerId($s),
			'{today}' => gmdate('Y-m-d'),
			'{now}' => gmdate('Y-m-d H:i:s'),
			'{week_start}' => gmdate('Y-m-d', (int)strtotime('monday this week')),
			'{month_start}' => gmdate('Y-m-01'),
			default => $v,
		};
	}

	private function partnerId(OdooSession $s): int {
		$key = $s->connection->fingerprint() . ':' . $s->uid;
		if (!isset($this->partnerIds[$key])) {
			$users = $s->searchRead('res.users', [['id', '=', $s->uid]], ['partner_id'], ['limit' => 1]);
			$this->partnerIds[$key] = !empty($users) ? ($this->m2oId($users[0]['partner_id'] ?? null) ?? 0) : 0;
		}
		return $this->partnerIds[$key];
	}

	private function sanitizeDomain(mixed $domain): array {
		if (!is_array($domain)) {
			return [];
		}
		$out = [];
		foreach ($domain as $leaf) {
			if (is_string($leaf) && in_array($leaf, ['&', '|', '!'], true)) {
				$out[] = $leaf;
				continue;
			}
			if (is_array($leaf) && count($leaf) === 3) {
				$field = $leaf[0];
				$op = $leaf[1];
				if (is_string($field) && $field !== '' && is_string($op) && in_array($op, self::ALLOWED_OPS, true)) {
					$out[] = [$field, $op, $leaf[2]];
				}
			}
		}
		return $out;
	}

	private function display(mixed $value): string {
		if (is_array($value)) {
			return (string)($value[1] ?? '');
		}
		if ($value === false || $value === null) {
			return '';
		}
		if (is_bool($value)) {
			return $value ? $this->l->t('Yes') : $this->l->t('No');
		}
		return (string)$value;
	}

	private function groupLabel(mixed $value): string {
		if (is_array($value)) {
			$value = $value[1] ?? '';
		}
		if ($value === false || $value === '' || $value === null) {
			return '—';
		}
		return (string)$value;
	}

	private function m2oId(mixed $value): ?int {
		if (is_array($value) && isset($value[0])) {
			return (int)$value[0];
		}
		return null;
	}

	private function str(mixed $value, string $default): string {
		return is_string($value) && trim($value) !== '' ? trim($value) : $default;
	}

	private function recordLink(OdooSession $s, string $model, int $id): string {
		return rtrim($s->connection->baseUrl, '/') . '/web#id=' . $id . '&model=' . $model . '&view_type=form';
	}

	private function modelLink(OdooSession $s, string $model, string $viewType = 'list'): string {
		return rtrim($s->connection->baseUrl, '/') . '/web#model=' . $model . '&view_type=' . $viewType;
	}
}
