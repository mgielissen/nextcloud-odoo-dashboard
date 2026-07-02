<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\AppInfo;

use OCA\OdooDashboard\Dashboard\ActivitiesWidget;
use OCA\OdooDashboard\Dashboard\AgendaWidget;
use OCA\OdooDashboard\Dashboard\InvoicesWidget;
use OCA\OdooDashboard\Dashboard\PipelineWidget;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

class Application extends App implements IBootstrap {
	public const APP_ID = 'odoo_dashboard';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		// Widgets for the Nextcloud home dashboard.
		$context->registerDashboardWidget(ActivitiesWidget::class);
		$context->registerDashboardWidget(PipelineWidget::class);
		$context->registerDashboardWidget(InvoicesWidget::class);
		$context->registerDashboardWidget(AgendaWidget::class);
	}

	public function boot(IBootContext $context): void {
	}
}
