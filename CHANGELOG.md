<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Changelog

All notable changes to Announcement Banner. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the app uses
[Semantic Versioning](https://semver.org/).

## [1.1.0] - 2026-12-01

### Added
- German translation in both of Nextcloud's variants: Deutsch (Persönlich) with "du"
  and Deutsch (Förmlich) with "Sie". It covers the Dashboard banner, the admin settings
  and the error messages, and follows each account's language setting.
- German name, summary and description for the app store.

## [1.0.0] - 2026-11-27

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

[1.1.0]: https://github.com/BurgiSimon/nextcloud-announcement-banner/releases/tag/v1.1.0
[1.0.0]: https://github.com/BurgiSimon/nextcloud-announcement-banner/releases/tag/v1.0.0
