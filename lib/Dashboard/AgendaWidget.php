<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Dashboard;

class AgendaWidget extends AbstractOdooWidget {
	protected function presetKey(): string {
		return 'calendar';
	}

	public function getId(): string {
		return 'odoo_dashboard_agenda';
	}

	public function getTitle(): string {
		return $this->l->t('Odoo — Calendar');
	}

	public function getOrder(): int {
		return 13;
	}
}
