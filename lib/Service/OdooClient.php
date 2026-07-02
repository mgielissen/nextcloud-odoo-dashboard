<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service;

use OCA\OdooDashboard\Service\Exception\OdooAccessException;
use OCA\OdooDashboard\Service\Exception\OdooAuthException;
use OCA\OdooDashboard\Service\Exception\OdooConnectionException;
use OCA\OdooDashboard\Service\Exception\OdooException;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * Low-level JSON-RPC client for the external Odoo user API (/jsonrpc).
 *
 * Two services:
 *   - common.authenticate(db, login, apiKey, {})            -> uid
 *   - object.execute_kw(db, uid, apiKey, model, method, ...) -> result
 *
 * The API key acts as the password argument (Odoo 14+).
 */
class OdooClient {
	public function __construct(
		private IClientService $clientService,
		private LoggerInterface $logger,
	) {
	}

	public function authenticate(Connection $connection): int {
		$result = $this->call($connection->baseUrl, 'common', 'authenticate', [
			$connection->db,
			$connection->login,
			$connection->apiKey,
			new \stdClass(),
		]);
		if (!is_int($result) && !(is_string($result) && ctype_digit($result))) {
			// Odoo returns `false` when authentication fails.
			throw new OdooAuthException('Could not sign in to Odoo. Check your database, login and API key.');
		}
		$uid = (int)$result;
		if ($uid <= 0) {
			throw new OdooAuthException('Could not sign in to Odoo. Check your database, login and API key.');
		}
		return $uid;
	}

	public function executeKw(Connection $c, int $uid, string $model, string $method, array $args = [], array $kwargs = []): mixed {
		return $this->call($c->baseUrl, 'object', 'execute_kw', [
			$c->db,
			$uid,
			$c->apiKey,
			$model,
			$method,
			$args,
			empty($kwargs) ? new \stdClass() : $kwargs,
		]);
	}

	public function searchRead(Connection $c, int $uid, string $model, array $domain, array $fields = [], array $opts = []): array {
		$kwargs = ['fields' => $fields];
		foreach (['limit', 'offset', 'order'] as $k) {
			if (isset($opts[$k])) {
				$kwargs[$k] = $opts[$k];
			}
		}
		$res = $this->executeKw($c, $uid, $model, 'search_read', [$domain], $kwargs);
		return is_array($res) ? $res : [];
	}

	public function searchCount(Connection $c, int $uid, string $model, array $domain): int {
		$res = $this->executeKw($c, $uid, $model, 'search_count', [$domain]);
		return (int)$res;
	}

	/**
	 * read_group for aggregations. $fields contains e.g. ['amount_total:sum'],
	 * $groupby e.g. ['stage_id'] or [] for a single total row.
	 */
	public function readGroup(Connection $c, int $uid, string $model, array $domain, array $fields, array $groupby, array $opts = []): array {
		$kwargs = ['lazy' => $opts['lazy'] ?? false];
		foreach (['limit', 'orderby'] as $k) {
			if (isset($opts[$k])) {
				$kwargs[$k] = $opts[$k];
			}
		}
		$res = $this->executeKw($c, $uid, $model, 'read_group', [$domain, $fields, $groupby], $kwargs);
		return is_array($res) ? $res : [];
	}

	private function call(string $baseUrl, string $service, string $method, array $args): mixed {
		$url = rtrim($baseUrl, '/') . '/jsonrpc';
		$payload = [
			'jsonrpc' => '2.0',
			'method' => 'call',
			'params' => [
				'service' => $service,
				'method' => $method,
				'args' => $args,
			],
			'id' => 1,
		];

		$client = $this->clientService->newClient();
		try {
			$response = $client->post($url, [
				'body' => json_encode($payload, JSON_THROW_ON_ERROR),
				'headers' => ['Content-Type' => 'application/json'],
				'timeout' => 25,
				// Allow internal hosts (e.g. http://odoo:8069 on the docker network).
				'nextcloud' => ['allow_local_address' => true],
			]);
		} catch (\Throwable $e) {
			$this->logger->warning('Odoo request failed: ' . $e->getMessage(), ['exception' => $e]);
			throw new OdooConnectionException('Cannot reach the Odoo server (' . $service . '.' . $method . ').', 0, $e);
		}

		$data = json_decode((string)$response->getBody(), true);
		if (!is_array($data)) {
			throw new OdooConnectionException('Unexpected response from the Odoo server.');
		}
		if (isset($data['error'])) {
			$this->throwOdooError($data['error']);
		}
		return $data['result'] ?? null;
	}

	private function throwOdooError(array $error): never {
		$data = is_array($error['data'] ?? null) ? $error['data'] : [];
		$name = (string)($data['name'] ?? '');
		$message = (string)($data['message'] ?? $error['message'] ?? 'Unknown Odoo error');
		// AccessDenied = wrong login/key; AccessError = no access to a model.
		if (str_contains($name, 'AccessDenied') || stripos($message, 'access denied') !== false) {
			throw new OdooAuthException($message);
		}
		if (str_contains($name, 'AccessError') || stripos($message, 'access error') !== false) {
			throw new OdooAccessException($message);
		}
		throw new OdooException($message);
	}
}
