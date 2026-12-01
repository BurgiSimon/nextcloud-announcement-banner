<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DashboardAnnouncements\Migration;

use OCA\DashboardAnnouncements\AppInfo\Application;
use OCA\DashboardAnnouncements\Db\AnnouncementMapper;
use OCA\DashboardAnnouncements\Db\DismissalMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * One-time import from "Announcement Banner" (app id announcement_banner), the name
 * this app had before version 2.0.0.
 *
 * Registered in appinfo/info.xml as an install repair step. (A migration step cannot do
 * this: on a first install Nextcloud applies migrations schema-only and skips their
 * pre/postSchemaChange.) Nextcloud runs install steps every time the app is enabled, so
 * a flag in the app config makes this run once: after an import, and also when there
 * was nothing to import. A failed import is rolled back and not flagged, so the next
 * enable tries again.
 *
 * When this app is installed on a server that still has the old app's tables, the
 * announcements and every user's dismissals are copied over, so nothing has to be
 * re-entered. It only runs into empty tables, never changes or deletes the old data,
 * and does nothing on servers that never had the old app. Afterwards the old app can
 * be removed. Groups delegated the old settings page under Administration privileges
 * are not carried over (that is Nextcloud's own data, keyed by the settings class
 * name); the README asks admins to grant them again.
 *
 * Announcements get new ids (inserting the old ids would leave PostgreSQL's id
 * sequence behind), and dismissals are mapped onto them.
 */
class ImportFromAnnouncementBanner implements IRepairStep {
	public const OLD_ANNOUNCEMENTS = 'announcement_banner_ann';
	public const OLD_DISMISSALS = 'announcement_banner_dis';
	/** App config flag: the import has run (or there was nothing to import). */
	public const DONE_KEY = 'legacy_import_done';

	public function __construct(
		private IDBConnection $db,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}

	public function getName(): string {
		return 'Import announcements from Announcement Banner (announcement_banner)';
	}

	public function run(IOutput $output): void {
		if ($this->appConfig->getValueBool(Application::APP_ID, self::DONE_KEY)) {
			return;
		}
		if ($this->db->tableExists(self::OLD_ANNOUNCEMENTS)
			&& $this->db->tableExists(AnnouncementMapper::TABLE)
			&& !$this->hasRows(AnnouncementMapper::TABLE)) {
			$this->import($output);
		}
		$this->appConfig->setValueBool(Application::APP_ID, self::DONE_KEY, true);
	}

	private function import(IOutput $output): void {
		$withDismissals = $this->db->tableExists(self::OLD_DISMISSALS) && $this->db->tableExists(DismissalMapper::TABLE);

		$this->db->beginTransaction();
		try {
			$idMap = $this->importAnnouncements();
			$dismissals = $withDismissals ? $this->importDismissals($idMap) : 0;
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		if ($idMap !== []) {
			// occ upgrade and maintenance:repair show the output; app:enable and the Apps
			// page do not, so the result also goes to the Nextcloud log.
			$message = sprintf(
				'Imported %d announcement(s) and %d dismissal(s) from Announcement Banner (announcement_banner). You can now remove that app.',
				count($idMap),
				$dismissals,
			);
			$output->info($message);
			$this->logger->info($message, ['app' => Application::APP_ID]);
		}
	}

	private function hasRows(string $table): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($table)->setMaxResults(1);
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return $row !== false;
	}

	/**
	 * @return array<int, int> old announcement id => new announcement id
	 */
	private function importAnnouncements(): array {
		$select = $this->db->getQueryBuilder();
		$select->select('*')->from(self::OLD_ANNOUNCEMENTS)->orderBy('id', 'ASC');
		$result = $select->executeQuery();

		$insert = $this->db->getQueryBuilder();
		$insert->insert(AnnouncementMapper::TABLE)->values([
			'title' => $insert->createParameter('title'),
			'message' => $insert->createParameter('message'),
			'level' => $insert->createParameter('level'),
			'link_url' => $insert->createParameter('link_url'),
			'starts_at' => $insert->createParameter('starts_at'),
			'ends_at' => $insert->createParameter('ends_at'),
			'dismissible' => $insert->createParameter('dismissible'),
			'created_by' => $insert->createParameter('created_by'),
			'created_at' => $insert->createParameter('created_at'),
			'updated_at' => $insert->createParameter('updated_at'),
		]);

		$idMap = [];
		while ($row = $result->fetch()) {
			$insert->setParameter('title', (string)$row['title'], IQueryBuilder::PARAM_STR);
			$this->setNullable($insert, 'message', $row['message'], IQueryBuilder::PARAM_STR);
			$insert->setParameter('level', (string)$row['level'], IQueryBuilder::PARAM_STR);
			$this->setNullable($insert, 'link_url', $row['link_url'], IQueryBuilder::PARAM_STR);
			$this->setNullable($insert, 'starts_at', $row['starts_at'] === null ? null : (int)$row['starts_at'], IQueryBuilder::PARAM_INT);
			$this->setNullable($insert, 'ends_at', $row['ends_at'] === null ? null : (int)$row['ends_at'], IQueryBuilder::PARAM_INT);
			$this->setNullable($insert, 'dismissible', $row['dismissible'] === null ? null : self::toBool($row['dismissible']), IQueryBuilder::PARAM_BOOL);
			$this->setNullable($insert, 'created_by', $row['created_by'], IQueryBuilder::PARAM_STR);
			$insert->setParameter('created_at', (int)$row['created_at'], IQueryBuilder::PARAM_INT);
			$insert->setParameter('updated_at', (int)$row['updated_at'], IQueryBuilder::PARAM_INT);
			$insert->executeStatement();
			$idMap[(int)$row['id']] = $insert->getLastInsertId();
		}
		$result->closeCursor();
		return $idMap;
	}

	/**
	 * @param array<int, int> $idMap old announcement id => new announcement id
	 * @return int number of dismissals copied
	 */
	private function importDismissals(array $idMap): int {
		if ($idMap === []) {
			return 0;
		}
		$select = $this->db->getQueryBuilder();
		$select->select('announcement_id', 'user_id', 'dismissed_at')->from(self::OLD_DISMISSALS);
		$result = $select->executeQuery();

		$insert = $this->db->getQueryBuilder();
		$insert->insert(DismissalMapper::TABLE)->values([
			'announcement_id' => $insert->createParameter('announcement_id'),
			'user_id' => $insert->createParameter('user_id'),
			'dismissed_at' => $insert->createParameter('dismissed_at'),
		]);

		$count = 0;
		while ($row = $result->fetch()) {
			$newId = $idMap[(int)$row['announcement_id']] ?? null;
			if ($newId === null) {
				// A dismissal of an announcement that no longer exists: nothing to carry over.
				continue;
			}
			$insert->setParameter('announcement_id', $newId, IQueryBuilder::PARAM_INT);
			$insert->setParameter('user_id', (string)$row['user_id'], IQueryBuilder::PARAM_STR);
			$insert->setParameter('dismissed_at', (int)$row['dismissed_at'], IQueryBuilder::PARAM_INT);
			$insert->executeStatement();
			$count++;
		}
		$result->closeCursor();
		return $count;
	}

	/**
	 * @param int|string $type an IQueryBuilder::PARAM_* constant: most are integers,
	 *                         PARAM_BOOL is the string 'boolean'
	 */
	private function setNullable(IQueryBuilder $qb, string $name, mixed $value, int|string $type): void {
		if ($value === null) {
			$qb->setParameter($name, null, IQueryBuilder::PARAM_NULL);
		} else {
			$qb->setParameter($name, $value, $type);
		}
	}

	/**
	 * Booleans come back as true/false, 1/0 or '1'/'0' depending on the database
	 * driver (PostgreSQL may also return 't'/'f').
	 */
	public static function toBool(mixed $value): bool {
		return in_array($value, [true, 1, '1', 't', 'true'], true);
	}
}
