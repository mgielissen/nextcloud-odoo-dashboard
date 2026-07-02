<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service\Exception;

/**
 * The Odoo user has no (read) access to the requested model.
 * Deliberately separate from OdooAuthException (wrong login/key):
 * this is an expected state that the UI shows nicely per panel.
 */
class OdooAccessException extends OdooException {
}
