<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service;

use OCA\OdooDashboard\AppInfo\Application;
use OCP\IConfig;

/**
 * Stores each user's personal dashboard layout as JSON:
 *   { "items": [ {type:'builtin', key, visible}, {type:'custom', id, visible, ...def} ] }
 */
class LayoutService {
	public function __construct(
		private IConfig $config,
	) {
	}

	/** @return array|null the stored items, or null when nothing has been saved yet */
	public function getItems(?string $userId): ?array {
		if ($userId === null) {
			return null;
		}
		$json = $this->config->getUserValue($userId, Application::APP_ID, 'layout', '');
		if ($json === '') {
			return null;
		}
		$decoded = json_decode($json, true);
		if (!is_array($decoded) || !isset($decoded['items']) || !is_array($decoded['items'])) {
			return null;
		}
		return $decoded['items'];
	}

	public function saveItems(?string $userId, array $items): void {
		if ($userId === null) {
			return;
		}
		$this->config->setUserValue($userId, Application::APP_ID, 'layout', json_encode(['items' => $items]));
	}

	public function reset(?string $userId): void {
		if ($userId === null) {
			return;
		}
		$this->config->deleteUserValue($userId, Application::APP_ID, 'layout');
	}
}
