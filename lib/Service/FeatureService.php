<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service;

use OCA\OdooDashboard\AppInfo\Application;
use OCP\ICache;
use OCP\ICacheFactory;

/**
 * Detects which Odoo modules are installed, so panels only
 * appear when the corresponding module is present.
 */
class FeatureService {
	private ICache $cache;

	public function __construct(ICacheFactory $cacheFactory) {
		$this->cache = $cacheFactory->createDistributed(Application::APP_ID . '_modules');
	}

	/** @return string[] technical names of the installed modules */
	public function getInstalledModules(OdooSession $session): array {
		$cacheKey = $session->connection->fingerprint();
		$cached = $this->cache->get($cacheKey);
		if (is_string($cached)) {
			$decoded = json_decode($cached, true);
			if (is_array($decoded)) {
				return $decoded;
			}
		}
		$rows = $session->searchRead('ir.module.module', [['state', '=', 'installed']], ['name'], ['limit' => 5000]);
		$modules = [];
		foreach ($rows as $row) {
			if (isset($row['name']) && is_string($row['name'])) {
				$modules[] = $row['name'];
			}
		}
		$this->cache->set($cacheKey, json_encode($modules), 600);
		return $modules;
	}

	public function hasModules(OdooSession $session, array $required): bool {
		if (empty($required)) {
			return true;
		}
		$installed = $this->getInstalledModules($session);
		foreach ($required as $module) {
			if (!in_array($module, $installed, true)) {
				return false;
			}
		}
		return true;
	}
}
