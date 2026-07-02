<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service\Exception;

/**
 * Signing in to Odoo failed (wrong login, API key or database).
 */
class OdooAuthException extends OdooException {
}
