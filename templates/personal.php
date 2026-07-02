<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

use OCA\OdooDashboard\AppInfo\Application;

\OCP\Util::addScript(Application::APP_ID, Application::APP_ID . '-personalSettings');
?>
<div id="odoo_dashboard_personal_settings"></div>
