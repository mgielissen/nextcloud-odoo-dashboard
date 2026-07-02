<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service;

use OCA\OdooDashboard\AppInfo\Application;
use OCA\OdooDashboard\Service\Exception\OdooAccessException;
use OCA\OdooDashboard\Service\Exception\OdooException;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Orchestrates the dashboard: the per-user layout (presets + custom panels),
 * availability (module + access) and panel data with caching.
 *
 * Without a saved layout the minimal default applies (Activities +
 * Discussions); users add all other presets themselves via the gallery.
 */
class DashboardService {
	private ICache $cache;

	public function __construct(
		private ConnectionService $connectionService,
		private PresetService $presetService,
		private AvailabilityService $availabilityService,
		private LayoutService $layoutService,
		private PanelEngine $engine,
		private IL10N $l,
		ICacheFactory $cacheFactory,
		private LoggerInterface $logger,
	) {
		$this->cache = $cacheFactory->createDistributed(Application::APP_ID . '_data');
	}

	/** All presets + availability for the "Add panel" gallery. */
	public function getPresets(?string $userId): array {
		$session = $this->connectionService->getSession($userId);
		$presets = $this->presetService->all();
		$availability = $this->availabilityService->forPresets($session, $presets);
		$out = [];
		foreach ($presets as $key => $preset) {
			$out[] = [
				'key' => $key,
				'title' => $preset['title'],
				'icon' => $preset['icon'],
				'description' => $preset['description'],
				'available' => $availability[$key]['available'] ?? false,
				'reason' => $availability[$key]['reason'] ?? 'ok',
			];
		}
		return $out;
	}

	/**
	 * Resolved layout for this user, including availability per preset.
	 * 'builtin' is accepted as a legacy alias of 'preset' (old storage).
	 */
	public function getLayout(?string $userId): array {
		$session = $this->connectionService->getSession($userId);
		$presets = $this->presetService->all();
		$availability = $this->availabilityService->forPresets($session, $presets);

		$saved = $this->layoutService->getItems($userId);
		if ($saved === null) {
			$saved = array_map(
				static fn (string $key) => ['type' => 'preset', 'key' => $key, 'visible' => true],
				$this->presetService->defaultKeys(),
			);
		}

		$result = [];
		$seenPresets = [];
		foreach ($saved as $item) {
			if (!is_array($item)) {
				continue;
			}
			$type = $item['type'] ?? '';
			$visible = ($item['visible'] ?? true) !== false;
			if ($type === 'preset' || $type === 'builtin') {
				$key = (string)($item['key'] ?? '');
				if (!isset($presets[$key]) || isset($seenPresets[$key])) {
					continue;
				}
				$seenPresets[$key] = true;
				$result[] = [
					'id' => $key,
					'type' => 'preset',
					'key' => $key,
					'title' => $presets[$key]['title'],
					'icon' => $presets[$key]['icon'],
					'visible' => $visible,
					'available' => $availability[$key]['available'] ?? false,
					'reason' => $availability[$key]['reason'] ?? 'ok',
				];
			} elseif ($type === 'custom') {
				$def = $this->engine->sanitize($item);
				if ($def['model'] === '') {
					continue;
				}
				$result[] = [
					'id' => (string)($item['id'] ?? uniqid('custom-')),
					'type' => 'custom',
					'title' => $def['title'],
					'icon' => $def['icon'],
					'visible' => $visible,
					'available' => true,
					'def' => $def,
				];
			}
		}
		return $result;
	}

	/** Saves the layout (order, visibility, presets and custom panels). */
	public function saveLayout(?string $userId, array $items): array {
		$clean = [];
		$seenPresets = [];
		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}
			$type = $item['type'] ?? '';
			$visible = ($item['visible'] ?? true) !== false;
			if ($type === 'preset' || $type === 'builtin') {
				$key = (string)($item['key'] ?? '');
				if (!$this->presetService->has($key) || isset($seenPresets[$key])) {
					continue;
				}
				$seenPresets[$key] = true;
				$clean[] = ['type' => 'preset', 'key' => $key, 'visible' => $visible];
			} elseif ($type === 'custom') {
				$def = $this->engine->sanitize($item);
				if ($def['model'] === '') {
					continue;
				}
				$id = isset($item['id']) && is_string($item['id']) && $item['id'] !== '' ? $item['id'] : uniqid('custom-');
				$clean[] = array_merge(['type' => 'custom', 'id' => $id, 'visible' => $visible], $def);
			}
		}
		$this->layoutService->saveItems($userId, $clean);
		return $this->getLayout($userId);
	}

	public function getPanel(?string $userId, string $id, bool $refresh = false): array {
		$session = $this->connectionService->getSession($userId);

		$preset = $this->presetService->get($id);
		if ($preset !== null) {
			// Check upfront: without the module the model does not even exist in Odoo.
			$availability = $this->availabilityService->forPresets($session, [$id => $preset]);
			if (!($availability[$id]['available'] ?? false)) {
				return [
					'id' => $id, 'type' => 'preset', 'title' => $preset['title'], 'icon' => $preset['icon'],
					'noAccess' => true, 'reason' => $availability[$id]['reason'] ?? 'no_access',
				];
			}
			return $this->fetchDef($session, $id, 'preset', $preset['title'], $preset['icon'], $preset['def'], $refresh);
		}

		$saved = $this->layoutService->getItems($userId) ?? [];
		foreach ($saved as $item) {
			if (is_array($item) && ($item['type'] ?? '') === 'custom' && (string)($item['id'] ?? '') === $id) {
				$def = $this->engine->sanitize($item);
				return $this->fetchDef($session, $id, 'custom', $def['title'], $def['icon'], $def, $refresh);
			}
		}
		throw new OdooException('Unknown panel: ' . $id);
	}

	/** Search Odoo models for the panel builder. */
	public function searchModels(?string $userId, string $query): array {
		$session = $this->connectionService->getSession($userId);
		$domain = $query !== '' ? ['|', ['model', 'ilike', $query], ['name', 'ilike', $query]] : [];
		$rows = $session->searchRead('ir.model', $domain, ['model', 'name'], ['limit' => 30, 'order' => 'model']);
		return array_map(static fn ($r) => ['model' => $r['model'] ?? '', 'name' => $r['name'] ?? ''], $rows);
	}

	/** Fields of a model for the panel builder. */
	public function modelFields(?string $userId, string $model): array {
		$session = $this->connectionService->getSession($userId);
		$res = $session->execute($model, 'fields_get', [], ['attributes' => ['string', 'type']]);
		if (!is_array($res)) {
			return [];
		}
		$useful = ['char', 'text', 'html', 'many2one', 'integer', 'float', 'monetary', 'date', 'datetime', 'selection', 'boolean', 'many2many', 'one2many'];
		$out = [];
		foreach ($res as $name => $meta) {
			$type = $meta['type'] ?? '';
			if (!in_array($type, $useful, true)) {
				continue;
			}
			$out[] = ['name' => $name, 'label' => (string)($meta['string'] ?? $name), 'type' => $type];
		}
		usort($out, static fn ($a, $b) => strcmp($a['label'], $b['label']));
		return $out;
	}

	private function fetchDef(OdooSession $session, string $id, string $type, string $title, string $icon, array $def, bool $refresh): array {
		$cacheKey = $type . ':' . $id . ':' . substr(sha1(json_encode($def)), 0, 10) . ':' . $this->l->getLanguageCode() . ':' . $session->connection->fingerprint();
		if (!$refresh && ($cached = $this->readCache($cacheKey)) !== null) {
			return $cached;
		}
		$meta = ['id' => $id, 'type' => $type, 'title' => $title, 'icon' => $icon];
		try {
			$payload = array_merge($meta, $this->engine->fetch($session, $def));
		} catch (OdooAccessException $e) {
			// Expected state (access revoked or a custom model without access).
			$this->logger->info('No Odoo access for panel ' . $id . ': ' . $e->getMessage());
			return array_merge($meta, ['noAccess' => true, 'reason' => 'no_access']);
		}
		$this->cache->set($cacheKey, json_encode($payload), 300);
		return $payload;
	}

	private function readCache(string $key): ?array {
		$cached = $this->cache->get($key);
		if (is_string($cached)) {
			$decoded = json_decode($cached, true);
			if (is_array($decoded)) {
				return $decoded;
			}
		}
		return null;
	}
}
