<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service\Exception;

/**
 * The Odoo server is unreachable or returned an invalid response.
 */
class OdooConnectionException extends OdooException {
}
