<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DashboardAnnouncements\Tests\Unit\Settings;

use OCA\DashboardAnnouncements\Settings\AdminSection;
use OCP\App\IAppManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The section is named after the app as appinfo/info.xml names it, in the user's
 * language: that is what makes an edition's name (tools/edition.mjs) show up in
 * Administration settings.
 */
class AdminSectionTest extends TestCase {
	private IAppManager&MockObject $appManager;
	private AdminSection $section;

	protected function setUp(): void {
		parent::setUp();
		$this->appManager = $this->createMock(IAppManager::class);
		$l = $this->createMock(IL10N::class);
		$l->method('getLanguageCode')->willReturn('de_DE');
		$this->section = new AdminSection($this->appManager, $l, $this->createMock(IURLGenerator::class));
	}

	public function testTheNameIsTheAppsNameInTheUsersLanguage(): void {
		$this->appManager->expects($this->once())
			->method('getAppInfo')
			->with('dashboard_announcements', false, 'de_DE')
			->willReturn(['name' => 'Dashboard-Ankündigungen AIO', 'summary' => '', 'description' => '']);

		$this->assertSame('Dashboard-Ankündigungen AIO', $this->section->getName());
	}

	public function testWithoutAppInfoTheNameIsTheAppId(): void {
		$this->appManager->method('getAppInfo')->willReturn(null);

		$this->assertSame('dashboard_announcements', $this->section->getName());
	}
}
