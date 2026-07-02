<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

return [
	'routes' => [
		// App page (Vue mount point).
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

		// JSON API for the frontend.
		['name' => 'api#status', 'url' => '/api/v1/status', 'verb' => 'GET'],
		['name' => 'api#presets', 'url' => '/api/v1/presets', 'verb' => 'GET'],
		['name' => 'api#layout', 'url' => '/api/v1/layout', 'verb' => 'GET'],
		['name' => 'api#saveLayout', 'url' => '/api/v1/layout', 'verb' => 'PUT'],
		['name' => 'api#panel', 'url' => '/api/v1/panel/{key}', 'verb' => 'GET'],
		['name' => 'api#models', 'url' => '/api/v1/models', 'verb' => 'GET'],
		['name' => 'api#modelFields', 'url' => '/api/v1/model-fields', 'verb' => 'GET'],
		['name' => 'api#testConnection', 'url' => '/api/v1/connection/test', 'verb' => 'POST'],

		// Save settings (fully personal, like Nextcloud Mail).
		['name' => 'api#savePersonal', 'url' => '/api/v1/config/personal', 'verb' => 'PUT'],
	],
];
