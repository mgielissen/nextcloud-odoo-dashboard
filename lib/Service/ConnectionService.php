<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service;

use OCA\OdooDashboard\AppInfo\Application;
use OCA\OdooDashboard\Service\Exception\OdooNotConfiguredException;
use OCP\Config\IUserConfig;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\Security\ICredentialsManager;
use Psr\Log\LoggerInterface;

/**
 * Fully personal Odoo connection (like Nextcloud Mail): every user
 * configures their own server URL, database, login and API key. Users on
 * the same Nextcloud can therefore point to different Odoo servers — or none.
 *
 * - URL/database/login: per user (IUserConfig).
 * - API key: per user, stored encrypted (ICredentialsManager).
 * - Legacy: an odoo_url/odoo_db set centrally before v1.2 (app config) acts
 *   as a silent fallback as long as the user has not set their own URL yet,
 *   so existing connections keep working after the upgrade.
 */
class ConnectionService {
	private const CRED_API_KEY = Application::APP_ID . '/api_key';

	private ICache $cache;

	public function __construct(
		private IAppConfig $appConfig,
		private IUserConfig $userConfig,
		private ICredentialsManager $credentialManager,
		private OdooClient $client,
		ICacheFactory $cacheFactory,
		private LoggerInterface $logger,
	) {
		$this->cache = $cacheFactory->createDistributed(Application::APP_ID . '_uid');
	}

	/**
	 * Effective personal settings (incl. legacy fallback for url/db).
	 * @return array{url:string,db:string,login:string,hasKey:bool}
	 */
	public function getPersonalConfig(?string $userId): array {
		$url = '';
		$db = '';
		$login = '';
		$hasKey = false;
		if ($userId !== null) {
			$url = rtrim($this->userConfig->getValueString($userId, Application::APP_ID, 'odoo_url', ''), '/');
			$db = $this->userConfig->getValueString($userId, Application::APP_ID, 'odoo_db', '');
			$login = $this->userConfig->getValueString($userId, Application::APP_ID, 'odoo_login', '');
			$stored = $this->credentialManager->retrieve($userId, self::CRED_API_KEY);
			$hasKey = is_string($stored) && $stored !== '';
		}
		// Legacy fallback: centrally configured server from older versions.
		if ($url === '') {
			$url = rtrim($this->appConfig->getValueString(Application::APP_ID, 'odoo_url', ''), '/');
		}
		if ($db === '') {
			$db = $this->appConfig->getValueString(Application::APP_ID, 'odoo_db', '');
		}
		return ['url' => $url, 'db' => $db, 'login' => $login, 'hasKey' => $hasKey];
	}

	/**
	 * Save personal settings. API key: null = keep unchanged.
	 */
	public function setPersonalConfig(?string $userId, string $url, string $db, string $login, ?string $apiKey): void {
		if ($userId === null) {
			return;
		}
		$this->userConfig->setValueString($userId, Application::APP_ID, 'odoo_url', rtrim(trim($url), '/'));
		$this->userConfig->setValueString($userId, Application::APP_ID, 'odoo_db', trim($db));
		$this->userConfig->setValueString($userId, Application::APP_ID, 'odoo_login', trim($login));
		if ($apiKey !== null && $apiKey !== '') {
			$this->credentialManager->store($userId, self::CRED_API_KEY, $apiKey);
		}
		$this->cache->clear();
	}

	public function clearPersonalConfig(string $userId): void {
		foreach (['odoo_url', 'odoo_db', 'odoo_login'] as $key) {
			$this->userConfig->deleteUserConfig($userId, Application::APP_ID, $key);
		}
		$this->credentialManager->delete($userId, self::CRED_API_KEY);
		$this->cache->clear();
	}

	public function getConnectionForUser(?string $userId): ?Connection {
		if ($userId === null) {
			return null;
		}
		$cfg = $this->getPersonalConfig($userId);
		$stored = $this->credentialManager->retrieve($userId, self::CRED_API_KEY);
		$key = is_string($stored) ? $stored : '';
		if ($cfg['url'] === '' || $cfg['db'] === '' || $cfg['login'] === '' || $key === '') {
			return null;
		}
		return new Connection($cfg['url'], $cfg['db'], $cfg['login'], $key);
	}

	public function isConfigured(?string $userId): bool {
		return $this->getConnectionForUser($userId) !== null;
	}

	/**
	 * @throws OdooNotConfiguredException when the connection is incomplete
	 * @throws \OCA\OdooDashboard\Service\Exception\OdooException on authentication/connection errors
	 */
	public function getSession(?string $userId): OdooSession {
		$connection = $this->getConnectionForUser($userId);
		if ($connection === null) {
			throw new OdooNotConfiguredException('No Odoo connection configured yet. Enter your Odoo server, database, login and API key in Personal settings.');
		}
		$uid = $this->authenticateCached($connection);
		return new OdooSession($this->client, $connection, $uid);
	}

	/**
	 * Tests a connection with fresh authentication (caches the uid).
	 * @throws \OCA\OdooDashboard\Service\Exception\OdooException
	 */
	public function testConnection(Connection $connection): int {
		$uid = $this->client->authenticate($connection);
		$this->cache->set($connection->fingerprint(), $uid, 1800);
		return $uid;
	}

	/** Stored API key (so a connection test works without re-entering it). */
	public function getStoredApiKey(?string $userId): string {
		if ($userId === null) {
			return '';
		}
		$stored = $this->credentialManager->retrieve($userId, self::CRED_API_KEY);
		return is_string($stored) ? $stored : '';
	}

	private function authenticateCached(Connection $connection): int {
		$cacheKey = $connection->fingerprint();
		$cached = $this->cache->get($cacheKey);
		if (is_int($cached) && $cached > 0) {
			return $cached;
		}
		if (is_string($cached) && ctype_digit($cached) && (int)$cached > 0) {
			return (int)$cached;
		}
		$uid = $this->client->authenticate($connection);
		$this->cache->set($cacheKey, $uid, 1800);
		return $uid;
	}
}
