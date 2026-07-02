<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service;

use OCA\OdooDashboard\AppInfo\Application;
use OCA\OdooDashboard\Service\Exception\OdooException;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;

/**
 * Determines per user whether a preset is usable: is the Odoo module
 * installed and does the panel's query actually work for this account?
 *
 * The access probe deliberately runs the preset's actual base query
 * (search_count on the resolved domain). That catches not only model ACLs,
 * but also feature groups (e.g. the Leads feature in CRM) and field restrictions.
 * Results are cached per connection.
 */
class AvailabilityService {
	private ICache $cache;

	public function __construct(
		private FeatureService $featureService,
		private PanelEngine $engine,
		ICacheFactory $cacheFactory,
		private LoggerInterface $logger,
	) {
		$this->cache = $cacheFactory->createDistributed(Application::APP_ID . '_access');
	}

	/**
	 * @param array<string,array> $presets key => preset (with 'modules' and 'def')
	 * @return array<string,array{available:bool,reason:string}>
	 */
	public function forPresets(OdooSession $s, array $presets): array {
		$installed = $this->featureService->getInstalledModules($s);
		$out = [];
		foreach ($presets as $key => $preset) {
			$missing = array_diff($preset['modules'] ?? [], $installed);
			if (!empty($missing)) {
				$out[$key] = ['available' => false, 'reason' => 'module_missing'];
				continue;
			}
			$out[$key] = $this->canUse($s, $key, $preset['def'] ?? [])
				? ['available' => true, 'reason' => 'ok']
				: ['available' => false, 'reason' => 'no_access'];
		}
		return $out;
	}

	private function canUse(OdooSession $s, string $presetKey, array $def): bool {
		$model = (string)($def['model'] ?? '');
		if ($model === '') {
			return false;
		}
		$cacheKey = $s->connection->fingerprint();
		$map = [];
		$cached = $this->cache->get($cacheKey);
		if (is_string($cached)) {
			$decoded = json_decode($cached, true);
			if (is_array($decoded)) {
				$map = $decoded;
			}
		}
		if (array_key_exists($presetKey, $map)) {
			return (bool)$map[$presetKey];
		}
		try {
			$domain = $this->engine->resolveDomain($s, is_array($def['domain'] ?? null) ? $def['domain'] : []);
			$s->searchCount($model, $domain);
			$map[$presetKey] = true;
		} catch (OdooException $e) {
			// AccessError, missing feature or another problem: the panel is not
			// usable for this user. Never a hard error on the dashboard.
			$this->logger->debug('Preset ' . $presetKey . ' not available: ' . $e->getMessage());
			$map[$presetKey] = false;
		}
		$this->cache->set($cacheKey, json_encode($map), 600);
		return $map[$presetKey];
	}
}
