<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DashboardAnnouncements\Tests\Integration\Migration;

use OCA\DashboardAnnouncements\Migration\ImportFromAnnouncementBanner;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The control flow around the import, with mocks. It lives in the integration suite
 * only because mocking IQueryBuilder needs Doctrine, which comes with the server, not
 * with nextcloud/ocp. The copying itself runs against real MariaDB, PostgreSQL and
 * SQLite in CI (.github/workflows/ci.yml, "Install this app; it imports from
 * Announcement Banner").
 */
class ImportFromAnnouncementBannerTest extends TestCase {
	private IDBConnection&MockObject $db;
	private IAppConfig&MockObject $appConfig;
	private ImportFromAnnouncementBanner $step;

	protected function setUp(): void {
		parent::setUp();
		if (!class_exists(\Doctrine\DBAL\ParameterType::class)) {
			$this->markTestSkipped('needs the Nextcloud server (Doctrine), see tests/bootstrap.php');
		}
		$this->db = $this->createMock(IDBConnection::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->step = new ImportFromAnnouncementBanner($this->db, $this->appConfig, $this->createMock(LoggerInterface::class));
	}

	public function testItRunsOnlyOnce(): void {
		// Nextcloud runs install steps on every enable; after the first run the flag stops it.
		$this->appConfig->method('getValueBool')->with('dashboard_announcements', 'legacy_import_done')->willReturn(true);
		$this->db->expects($this->never())->method('tableExists');
		$this->appConfig->expects($this->never())->method('setValueBool');

		$this->step->run($this->createMock(IOutput::class));
	}

	public function testWithoutTheOldAppItOnlyRecordsThatItRan(): void {
		$this->appConfig->method('getValueBool')->willReturn(false);
		$this->db->method('tableExists')->willReturnMap([
			['announcement_banner_ann', false],
			['dashboard_announcements_ann', true],
		]);
		$this->db->expects($this->never())->method('beginTransaction');
		$this->appConfig->expects($this->once())->method('setValueBool')->with('dashboard_announcements', 'legacy_import_done', true);

		$this->step->run($this->createMock(IOutput::class));
	}

	public function testItNeverImportsIntoTablesThatAlreadyHaveData(): void {
		$this->appConfig->method('getValueBool')->willReturn(false);
		$this->db->method('tableExists')->willReturn(true);
		$this->db->method('getQueryBuilder')->willReturn($this->queryBuilderReturning(['id' => 1]));
		$this->db->expects($this->never())->method('beginTransaction');
		$this->appConfig->expects($this->once())->method('setValueBool');

		$this->step->run($this->createMock(IOutput::class));
	}

	public function testAFailedImportIsRolledBackAndTriedAgainNextTime(): void {
		$this->appConfig->method('getValueBool')->willReturn(false);
		$this->db->method('tableExists')->willReturn(true);
		$empty = $this->queryBuilderReturning(false);
		$failing = $this->createMock(IQueryBuilder::class);
		$failing->method('select')->willThrowException(new \RuntimeException('database gone'));
		$this->db->method('getQueryBuilder')->willReturnOnConsecutiveCalls($empty, $failing);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');
		$this->appConfig->expects($this->never())->method('setValueBool');

		$this->expectException(\RuntimeException::class);
		$this->step->run($this->createMock(IOutput::class));
	}

	/**
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function booleans(): array {
		return [
			'true' => [true, true], 'false' => [false, false],
			'mysql 1' => ['1', true], 'mysql 0' => ['0', false],
			'int 1' => [1, true], 'int 0' => [0, false],
			'postgres t' => ['t', true], 'postgres f' => ['f', false],
		];
	}

	#[DataProvider('booleans')]
	public function testBooleansFromEveryDatabase(mixed $value, bool $expected): void {
		$this->assertSame($expected, ImportFromAnnouncementBanner::toBool($value));
	}

	/**
	 * A query builder whose query returns one row (or false: no rows).
	 */
	private function queryBuilderReturning(array|false $row): IQueryBuilder&MockObject {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn($row);
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('executeQuery')->willReturn($result);
		return $qb;
	}
}
