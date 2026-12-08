<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DashboardAnnouncements\Tests\Unit\Listener;

use OCA\DashboardAnnouncements\Listener\DashboardBannerListener;
use OCA\DashboardAnnouncements\Service\AnnouncementService;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Which announcements the listener asks for on which page, and the cases where it must
 * stay out of the way. The case where it loads the banner is covered end to end by the
 * Playwright suite (it needs a running server for Util::addScript()).
 */
class DashboardBannerListenerTest extends TestCase {
	private AnnouncementService&MockObject $service;
	private IInitialState&MockObject $initialState;
	private LoggerInterface&MockObject $logger;
	private DashboardBannerListener $listener;

	protected function setUp(): void {
		parent::setUp();
		$this->service = $this->createMock(AnnouncementService::class);
		$this->initialState = $this->createMock(IInitialState::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->listener = new DashboardBannerListener($this->service, $this->initialState, $session, $this->logger);
	}

	private function event(bool $loggedIn, string $app, string $template = 'index', string $renderAs = TemplateResponse::RENDER_AS_USER): BeforeTemplateRenderedEvent {
		$response = $this->createMock(TemplateResponse::class);
		$response->method('getApp')->willReturn($app);
		$response->method('getTemplateName')->willReturn($template);
		$response->method('getRenderAs')->willReturn($renderAs);
		return new BeforeTemplateRenderedEvent($loggedIn, $response);
	}

	public function testPagesWithoutTheUserLayoutAreLeftAlone(): void {
		$this->service->expects($this->never())->method('findActiveForUser');
		$this->initialState->expects($this->never())->method('provideInitialState');

		$this->listener->handle($this->event(true, 'dashboard', 'index', TemplateResponse::RENDER_AS_BLANK));
		$this->listener->handle($this->event(true, 'files', 'index', TemplateResponse::RENDER_AS_GUEST));
		$this->listener->handle($this->event(true, 'core', 'error', TemplateResponse::RENDER_AS_ERROR));
		$this->listener->handle($this->event(false, 'dashboard'));
		$this->listener->handle($this->event(false, 'files'));
		$this->listener->handle(new Event());
	}

	public function testTheDashboardAsksForEveryActiveAnnouncement(): void {
		$this->service->expects($this->once())
			->method('findActiveForUser')
			->with('alice', false)
			->willReturn([]);

		$this->listener->handle($this->event(true, 'dashboard'));
	}

	public function testOtherPagesAskOnlyForAnnouncementsShownEverywhere(): void {
		$this->service->expects($this->exactly(3))
			->method('findActiveForUser')
			->with('alice', true)
			->willReturn([]);

		$this->listener->handle($this->event(true, 'files'));
		$this->listener->handle($this->event(true, 'settings', 'settings/frame'));
		// Another page of the Dashboard app is not the Dashboard.
		$this->listener->handle($this->event(true, 'dashboard', 'other'));
	}

	public function testNothingIsLoadedWhenThereIsNothingToShow(): void {
		$this->service->method('findActiveForUser')->willReturn([]);
		$this->initialState->expects($this->never())->method('provideInitialState');

		$this->listener->handle($this->event(true, 'dashboard'));
		$this->listener->handle($this->event(true, 'files'));
	}

	public function testAFailingQueryCostsTheBannerNotThePage(): void {
		$this->service->method('findActiveForUser')->willThrowException(new \RuntimeException('database gone'));
		$this->logger->expects($this->once())->method('error');
		$this->initialState->expects($this->never())->method('provideInitialState');

		$this->listener->handle($this->event(true, 'files'));
	}
}
