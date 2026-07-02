<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service;

/**
 * Immutable connection details for a single Odoo user.
 */
class Connection {
	public function __construct(
		public readonly string $baseUrl,
		public readonly string $db,
		public readonly string $login,
		public readonly string $apiKey,
	) {
	}

	/**
	 * Stable cache key (uid + data); changes whenever the credentials change.
	 */
	public function fingerprint(): string {
		return sha1(implode('|', [$this->baseUrl, $this->db, $this->login, $this->apiKey]));
	}
}
