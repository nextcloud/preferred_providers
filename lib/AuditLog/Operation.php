<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Preferred_Providers\AuditLog;

use OCP\Log\Audit\CriticalActionPerformedEvent;

/**
 * Operations reported to the admin audit log.
 */
enum Operation: string {
	case ProviderTokenReset = 'preferred_providers.provider_token.reset';
	case DefaultGroupsUpdated = 'preferred_providers.default_groups.updated';
	case AccountConfirmed = 'preferred_providers.account.confirmed';
	case AppPasswordCreated = 'preferred_providers.app_password.created';

	/**
	 * Builds the audit event; the operation is attached on servers whose event supports it (Nextcloud 36+).
	 * Null parameters are logged as empty strings, as admin_audit drops entries with null parameters.
	 *
	 * @param array<string, string|int|null> $parameters named scalar parameters
	 */
	public function event(string $message, array $parameters = []): CriticalActionPerformedEvent {
		$parameters = array_map(static fn (string|int|null $value): string|int => $value ?? '', $parameters);
		$arguments = [$message, $parameters, false];
		if (method_exists(CriticalActionPerformedEvent::class, 'getOperation')) {
			$arguments[] = $this->value;
		}
		return new CriticalActionPerformedEvent(...$arguments);
	}
}
