<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DashboardAnnouncements\Listener;

use OCA\DashboardAnnouncements\AppInfo\Application;
use OCA\DashboardAnnouncements\Db\Announcement;
use OCA\DashboardAnnouncements\Service\AnnouncementService;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Puts the banner on the Dashboard, Nextcloud's home page, and the announcements marked
 * "show on every page" on every other page a logged-in user opens.
 *
 * BeforeTemplateRenderedEvent fires for every page an app renders with a
 * TemplateResponse. On the Dashboard's own page every active announcement is shown; on
 * any other page of the logged-in layout only those shown everywhere. The banners
 * travel as initial state, so the page needs no extra request to show them, and when
 * there is nothing to show not even the script is loaded.
 *
 * @template-implements IEventListener<Event>
 */
class DashboardBannerListener implements IEventListener {
	public const STATE_KEY = 'banners';
	/** Initial state: where banner.js puts the banner, one of the PLACEMENT_* values. */
	public const PLACEMENT_KEY = 'placement';
	/** Between the Dashboard's greeting and its widgets. */
	public const PLACEMENT_DASHBOARD = 'dashboard';
	/** Between the header and the app's content, on every other page. */
	public const PLACEMENT_PAGE = 'page';

	public function __construct(
		private AnnouncementService $service,
		private IInitialState $initialState,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof BeforeTemplateRenderedEvent || !$event->isLoggedIn()) {
			return;
		}
		$response = $event->getResponse();
		// Only the regular page layout with the header: not the login, error or
		// public share pages, and not pages an app renders blank or for embedding.
		if ($response->getRenderAs() !== TemplateResponse::RENDER_AS_USER) {
			return;
		}
		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}
		$onDashboard = $response->getApp() === 'dashboard' && $response->getTemplateName() === 'index';

		// This runs on every page: a failing query must cost the banner, not the page.
		try {
			$announcements = $this->service->findActiveForUser($user->getUID(), everywhereOnly: !$onDashboard);
		} catch (\Throwable $e) {
			$this->logger->error('Could not load the announcements to show', ['app' => Application::APP_ID, 'exception' => $e]);
			return;
		}
		$banners = array_map(
			static fn (Announcement $a): array => $a->toBanner(),
			$announcements,
		);
		if ($banners === []) {
			return;
		}

		$this->initialState->provideInitialState(self::STATE_KEY, $banners);
		$this->initialState->provideInitialState(self::PLACEMENT_KEY, $onDashboard ? self::PLACEMENT_DASHBOARD : self::PLACEMENT_PAGE);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-banner');
		Util::addStyle(Application::APP_ID, Application::APP_ID . '-banner');
	}
}
