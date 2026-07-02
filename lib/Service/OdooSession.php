<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service;

/**
 * An authenticated Odoo session (connection + uid). Convenience wrapper so
 * panels do not have to pass the connection and uid around.
 */
class OdooSession {
	public function __construct(
		private OdooClient $client,
		public readonly Connection $connection,
		public readonly int $uid,
	) {
	}

	public function searchRead(string $model, array $domain, array $fields = [], array $opts = []): array {
		return $this->client->searchRead($this->connection, $this->uid, $model, $domain, $fields, $opts);
	}

	public function searchCount(string $model, array $domain): int {
		return $this->client->searchCount($this->connection, $this->uid, $model, $domain);
	}

	public function readGroup(string $model, array $domain, array $fields, array $groupby, array $opts = []): array {
		return $this->client->readGroup($this->connection, $this->uid, $model, $domain, $fields, $groupby, $opts);
	}

	public function execute(string $model, string $method, array $args = [], array $kwargs = []): mixed {
		return $this->client->executeKw($this->connection, $this->uid, $model, $method, $args, $kwargs);
	}
}
