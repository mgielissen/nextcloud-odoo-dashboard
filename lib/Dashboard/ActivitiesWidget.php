<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Dashboard;

class ActivitiesWidget extends AbstractOdooWidget {
	protected function presetKey(): string {
		return 'activities';
	}

	public function getId(): string {
		return 'odoo_dashboard_activities';
	}

	public function getTitle(): string {
		return $this->l->t('Odoo — My activities');
	}

	public function getOrder(): int {
		return 10;
	}
}
