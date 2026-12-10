<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Preferred_Providers\Tests\Unit\AuditLog;

use OCA\Preferred_Providers\AuditLog\Operation;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Test\TestCase;

class OperationTest extends TestCase {
	public static function operationProvider(): array {
		return array_map(static fn (Operation $operation): array => [$operation], Operation::cases());
	}

	/**
	 * @dataProvider operationProvider
	 */
	public function testOperationIdIsValid(Operation $operation): void {
		$this->assertMatchesRegularExpression('/^preferred_providers\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $operation->value);
	}

	public function testEventCarriesMessageParametersAndOperation(): void {
		$event = Operation::AppPasswordCreated->event('App password for client %s was created for user %s', [
			'clientName' => 'Nextcloud iOS',
			'userId' => 'alice',
		]);

		$this->assertSame('App password for client %s was created for user %s', $event->getLogMessage());
		$this->assertSame(['clientName' => 'Nextcloud iOS', 'userId' => 'alice'], $event->getParameters());
		$this->assertFalse($event->getObfuscateParameters());
		$this->assertOperation(Operation::AppPasswordCreated, $event);
	}

	public function testNullParameterBecomesEmptyString(): void {
		$event = Operation::AccountConfirmed->event('Email address of account %s was confirmed', [
			'userId' => null,
		]);

		$this->assertSame(['userId' => ''], $event->getParameters());
	}

	private function assertOperation(Operation $operation, CriticalActionPerformedEvent $event): void {
		if (method_exists($event, 'getOperation')) {
			$this->assertSame($operation->value, $event->getOperation());
		}
	}
}
