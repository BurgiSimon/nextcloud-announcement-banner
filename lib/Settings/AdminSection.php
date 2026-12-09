<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DashboardAnnouncements\Settings;

use OCA\DashboardAnnouncements\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

/**
 * The "Dashboard Announcements" entry in the left-hand list of Administration settings.
 * It holds one form, AdminSettings.
 */
class AdminSection implements IIconSection {
	public function __construct(
		private IAppManager $appManager,
		private IL10N $l,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function getID(): string {
		return Application::APP_ID;
	}

	/**
	 * The app's name from appinfo/info.xml in the user's language, the same the Apps list
	 * shows. An edition such as AIO (tools/edition.mjs) only changes the name there, and
	 * this section, its page's heading and its entry under Administration privileges
	 * follow.
	 */
	public function getName(): string {
		$info = $this->appManager->getAppInfo(Application::APP_ID, false, $this->l->getLanguageCode());
		return $info['name'] ?? Application::APP_ID;
	}

	public function getPriority(): int {
		return 75;
	}

	public function getIcon(): string {
		return $this->urlGenerator->imagePath(Application::APP_ID, 'app.svg');
	}
}
