<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DashboardAnnouncements\Tests\Unit\Command;

use OCA\DashboardAnnouncements\Command\Create;
use OCA\DashboardAnnouncements\Db\Announcement;
use OCA\DashboardAnnouncements\Exception\ValidationException;
use OCA\DashboardAnnouncements\Service\AnnouncementService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class CreateTest extends TestCase {
	public function testParseTime(): void {
		$this->assertNull(Create::parseTime(null));
		$this->assertNull(Create::parseTime(''));
		$this->assertSame(1795773600, Create::parseTime('2026-11-27 10:00 UTC'));
		$this->assertSame(1795773600, Create::parseTime('2026-11-27 11:00 Europe/Berlin'));
	}

	public function testParseTimeRejectsNonsense(): void {
		$this->expectException(ValidationException::class);
		Create::parseTime('not a date');
	}

	public function testOptionsReachTheService(): void {
		$service = $this->createMock(AnnouncementService::class);
		$created = new Announcement();
		$created->setId(12);
		$service->expects($this->once())
			->method('create')
			->with('Updated', 'Details', 'success', 'https://example.com', null, 1795773600, false, true)
			->willReturn($created);

		$tester = new CommandTester(new Create($service));
		$exit = $tester->execute([
			'title' => 'Updated',
			'--message' => 'Details',
			'--level' => 'success',
			'--link' => 'https://example.com',
			'--ends' => '2026-11-27 10:00 UTC',
			'--not-dismissible' => true,
			'--everywhere' => true,
		]);

		$this->assertSame(0, $exit);
		$this->assertStringContainsString('Created announcement 12', $tester->getDisplay());
	}

	public function testByDefaultTheBannerIsDismissibleAndOnlyOnTheDashboard(): void {
		$service = $this->createMock(AnnouncementService::class);
		$created = new Announcement();
		$created->setId(13);
		$service->expects($this->once())
			->method('create')
			->with('Hello', '', 'info', '', null, null, true, false)
			->willReturn($created);

		$this->assertSame(0, (new CommandTester(new Create($service)))->execute(['title' => 'Hello']));
	}
}
