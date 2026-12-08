<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DashboardAnnouncements\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds dashboard_announcements_ann.show_everywhere: whether the banner appears on every
 * page of Nextcloud (Files, Talk, the settings, ...) instead of only on the Dashboard.
 * Existing announcements keep showing on the Dashboard only.
 */
class Version2000Date20261208090000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('dashboard_announcements_ann')) {
			return null;
		}
		$table = $schema->getTable('dashboard_announcements_ann');
		if ($table->hasColumn('show_everywhere')) {
			return null;
		}
		// Booleans must be nullable: Oracle cannot store false in a NOT NULL boolean.
		$table->addColumn('show_everywhere', Types::BOOLEAN, [
			'notnull' => false,
			'default' => false,
		]);
		return $schema;
	}
}
