<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Changelog

All notable changes to Dashboard Announcements. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), the app uses
[Semantic Versioning](https://semver.org/), and the version headings are written the way
the Nextcloud app store reads them (`## 1.1.0 – 2026-12-01`). A German version is in
[CHANGELOG.de.md](CHANGELOG.de.md).

## 2.1.0 – Unreleased

### Added
- The AIO edition: every release also comes as
  `dashboard_announcements-aio-<version>.tar.gz`, the same app named "Dashboard
  Announcements AIO" ("Dashboard-Ankündigungen AIO" in German) in the Apps list and in
  Administration settings. It has the same app id and keeps the same announcements, so a
  server runs either edition; `make appstore EDITION=AIO` builds it.

### Changed
- The section in Administration settings and the heading of its page now take the app's
  name from `appinfo/info.xml`, in the admin's language, like the Apps list does. The
  regular edition looks the same as before.

## 2.0.0 – 2026-12-08

### Changed
- Renamed from "Announcement Banner" (app id `announcement_banner`) to "Dashboard
  Announcements" (app id `dashboard_announcements`), to tell it apart from another app
  in the app store with the same name. The `occ` commands are now
  `dashboard_announcements:create`, `:list` and `:delete`.
- Groups that were given the settings page under Administration privileges have to be
  given it again, now listed as Dashboard Announcements.

### Added
- Announcements can be shown on every page, not only on the Dashboard: switch on "Show
  on every page" in the settings, or use `occ dashboard_announcements:create --everywhere`.
  The banner then sits between the header and the app, which moves down to make room.
  Existing announcements stay on the Dashboard only.
- Installing Dashboard Announcements on a server that still has Announcement Banner
  imports all its announcements and every user's dismissed banners. Remove the old app
  afterwards: while both are enabled, the Dashboard shows each banner twice.
- SECURITY.md describing how to report security issues.
- German changelog.

## 1.1.0 – 2026-12-01

### Added
- German translation in both of Nextcloud's variants: Deutsch (Persönlich) with "du"
  and Deutsch (Förmlich) with "Sie". It covers the Dashboard banner, the admin settings
  and the error messages, and follows each account's language setting.
- German name, summary and description for the app store.

## 1.0.0 – 2026-11-27

### Added
- Announcements shown as a banner on the Dashboard, between the greeting and the
  widgets.
- Admin settings to write, edit and delete announcements: title, optional message,
  type (information, success, warning, error), optional "Learn more" link, live preview.
- Optional start and end date for each announcement.
- Users can close a banner once and it stays closed for them; announcements can be
  made non-dismissible.
- The management page can be delegated to a group under Administration privileges.
- `occ announcement_banner:create`, `:list` and `:delete` for update scripts.
