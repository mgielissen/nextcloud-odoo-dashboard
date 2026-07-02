<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Settings;

use OCA\OdooDashboard\AppInfo\Application;
use OCA\OdooDashboard\Service\ConnectionService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\Settings\ISettings;

class PersonalSettings implements ISettings {
	public function __construct(
		private IInitialState $initialState,
		private ConnectionService $connectionService,
		private ?string $userId,
	) {
	}

	public function getForm(): TemplateResponse {
		$cfg = $this->connectionService->getPersonalConfig($this->userId);
		$this->initialState->provideInitialState('personal-config', [
			'url' => $cfg['url'],
			'db' => $cfg['db'],
			'login' => $cfg['login'],
			'hasKey' => $cfg['hasKey'],
		]);
		return new TemplateResponse(Application::APP_ID, 'personal');
	}

	public function getSection(): string {
		return 'odoo_dashboard';
	}

	public function getPriority(): int {
		return 50;
	}
}
