<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Controller;

use OCA\OdooDashboard\AppInfo\Application;
use OCA\OdooDashboard\Service\Connection;
use OCA\OdooDashboard\Service\ConnectionService;
use OCA\OdooDashboard\Service\DashboardService;
use OCA\OdooDashboard\Service\Exception\OdooAccessException;
use OCA\OdooDashboard\Service\Exception\OdooAuthException;
use OCA\OdooDashboard\Service\Exception\OdooConnectionException;
use OCA\OdooDashboard\Service\Exception\OdooException;
use OCA\OdooDashboard\Service\Exception\OdooNotConfiguredException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

class ApiController extends Controller {
	public function __construct(
		IRequest $request,
		private DashboardService $dashboardService,
		private ConnectionService $connectionService,
		private LoggerInterface $logger,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function status(): DataResponse {
		$cfg = $this->connectionService->getPersonalConfig($this->userId);
		return new DataResponse([
			'configured' => $this->connectionService->isConfigured($this->userId),
			'url' => $cfg['url'],
			'database' => $cfg['db'],
			'login' => $cfg['login'],
			'hasKey' => $cfg['hasKey'],
		]);
	}

	#[NoAdminRequired]
	public function presets(): DataResponse {
		try {
			return new DataResponse($this->dashboardService->getPresets($this->userId));
		} catch (OdooException $e) {
			return $this->error($e);
		}
	}

	#[NoAdminRequired]
	public function layout(): DataResponse {
		try {
			return new DataResponse($this->dashboardService->getLayout($this->userId));
		} catch (OdooException $e) {
			return $this->error($e);
		}
	}

	#[NoAdminRequired]
	public function saveLayout(): DataResponse {
		$items = $this->request->getParam('items');
		if (!is_array($items)) {
			return new DataResponse(['ok' => false, 'error' => 'Invalid layout.'], Http::STATUS_BAD_REQUEST);
		}
		try {
			return new DataResponse($this->dashboardService->saveLayout($this->userId, $items));
		} catch (OdooException $e) {
			return $this->error($e);
		}
	}

	#[NoAdminRequired]
	public function models(): DataResponse {
		$query = (string)$this->request->getParam('q', '');
		try {
			return new DataResponse($this->dashboardService->searchModels($this->userId, $query));
		} catch (OdooException $e) {
			return $this->error($e);
		}
	}

	#[NoAdminRequired]
	public function modelFields(): DataResponse {
		$model = (string)$this->request->getParam('model', '');
		if ($model === '') {
			return new DataResponse([]);
		}
		try {
			return new DataResponse($this->dashboardService->modelFields($this->userId, $model));
		} catch (OdooException $e) {
			return $this->error($e);
		}
	}

	#[NoAdminRequired]
	public function panel(string $key): DataResponse {
		$refresh = in_array($this->request->getParam('refresh'), ['1', 'true', true], true);
		try {
			return new DataResponse($this->dashboardService->getPanel($this->userId, $key, $refresh));
		} catch (OdooException $e) {
			return $this->error($e);
		}
	}

	#[NoAdminRequired]
	public function testConnection(): DataResponse {
		try {
			// Values typed in (but not yet saved) win; otherwise the stored config.
			$cfg = $this->connectionService->getPersonalConfig($this->userId);
			$url = rtrim(trim((string)$this->request->getParam('url', '')), '/') ?: $cfg['url'];
			$db = trim((string)$this->request->getParam('db', '')) ?: $cfg['db'];
			$login = trim((string)$this->request->getParam('login', '')) ?: $cfg['login'];
			$apiKey = (string)$this->request->getParam('apiKey', '');
			if ($apiKey === '') {
				$apiKey = $this->connectionService->getStoredApiKey($this->userId);
			}
			if ($url === '' || $db === '' || $login === '' || $apiKey === '') {
				throw new OdooNotConfiguredException('Enter the Odoo server URL, database, login and API key.');
			}
			$uid = $this->connectionService->testConnection(new Connection($url, $db, $login, $apiKey));
			return new DataResponse(['ok' => true, 'uid' => $uid]);
		} catch (OdooException $e) {
			return $this->error($e);
		}
	}

	#[NoAdminRequired]
	public function savePersonal(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['ok' => false, 'error' => 'Not logged in.'], Http::STATUS_UNAUTHORIZED);
		}
		$url = (string)$this->request->getParam('url', '');
		$db = (string)$this->request->getParam('db', '');
		$login = (string)$this->request->getParam('login', '');
		$apiKeyParam = $this->request->getParam('apiKey', null);
		// null => keep the existing key
		$apiKey = $apiKeyParam === null ? null : (string)$apiKeyParam;
		$this->connectionService->setPersonalConfig($this->userId, $url, $db, $login, $apiKey);
		return new DataResponse(['ok' => true]);
	}

	private function error(OdooException $e): DataResponse {
		$status = match (true) {
			$e instanceof OdooNotConfiguredException => Http::STATUS_PRECONDITION_FAILED,
			$e instanceof OdooAccessException => Http::STATUS_FORBIDDEN,
			$e instanceof OdooAuthException => Http::STATUS_UNAUTHORIZED,
			$e instanceof OdooConnectionException => Http::STATUS_BAD_GATEWAY,
			default => Http::STATUS_INTERNAL_SERVER_ERROR,
		};
		return new DataResponse([
			'ok' => false,
			'error' => $e->getMessage(),
			'type' => (new \ReflectionClass($e))->getShortName(),
		], $status);
	}
}
