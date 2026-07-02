<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Controller;

use OCA\OdooDashboard\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCA\OdooDashboard\Service\ConnectionService;
use OCP\IRequest;

class PageController extends Controller {

	public function __construct(
		IRequest $request,
		private IInitialState $initialState,
		private ConnectionService $connectionService,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		// Provide initial state so the UI immediately knows whether a connection exists.
		$cfg = $this->connectionService->getPersonalConfig($this->userId);
		$this->initialState->provideInitialState('config', [
			'configured' => $this->connectionService->isConfigured($this->userId),
			'odooUrl' => $cfg['url'],
		]);

		$response = new TemplateResponse(Application::APP_ID, 'index');

		// Deep links open Odoo in a new tab; allow that in the CSP.
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedFrameAncestorDomain("'self'");
		$response->setContentSecurityPolicy($csp);

		return $response;
	}
}
