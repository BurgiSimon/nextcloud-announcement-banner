<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Dashboard Announcements

[![CI](https://github.com/BurgiSimon/nextcloud-announcement-banner/actions/workflows/ci.yml/badge.svg)](https://github.com/BurgiSimon/nextcloud-announcement-banner/actions/workflows/ci.yml)

A Nextcloud app (Nextcloud **34 and 35**) that shows admin announcements as a banner on
the Dashboard, Nextcloud's home page: tell users about updates, maintenance windows and
other news where they will actually see it.

![The banner on the Dashboard](screenshots/dashboard.png)

- **Write announcements** under *Administration settings > Dashboard Announcements*: a title,
  an optional message, a type (information, success, warning, error) and an optional
  "Learn more" link. A live preview shows exactly what users will see.
- **Schedule them**: show a banner from a start date, hide it after an end date.
- **Users close a banner once** and it stays closed for them. Announcements that must stay
  visible (an upcoming maintenance window) can be made non-dismissible.
- **On every page when it matters**: switch on *Show on every page* and the banner also
  appears above Files, the settings and every other app. The app moves down to make room,
  so the banner covers nothing.
- **Delegate it**: give a group (a communications team, say) the management page under
  *Administration settings > Administration privileges* without making them admins.
- **Automate it** from update scripts with `occ dashboard_announcements:create`.
- **In English and German**, informal (*Deutsch (Persönlich)*) and formal
  (*Deutsch (Förmlich)*), following each account's language setting.

![The admin settings](screenshots/admin.png)

## Install

From a release tarball (`dashboard_announcements-<version>.tar.gz`):

```bash
tar -xzf dashboard_announcements-<version>.tar.gz -C /var/www/nextcloud/custom_apps
sudo -u www-data php occ app:enable dashboard_announcements
```

From a git checkout the frontend has to be built first (the built `js/` and `css/` are not
in git):

```bash
git clone https://github.com/BurgiSimon/nextcloud-announcement-banner.git custom_apps/dashboard_announcements
cd custom_apps/dashboard_announcements
npm ci && npm run build
sudo -u www-data php ../../occ app:enable dashboard_announcements
```

The directory must be named `dashboard_announcements`, the app id.

## Coming from Announcement Banner

Before version 2.0.0 this app was called Announcement Banner (app id `announcement_banner`,
German name "Ankündigungsbanner"). It was renamed to tell it apart from another app store
app with the same name. Install Dashboard Announcements while the old app is still
installed: on installation it imports every announcement and every user's dismissed
banners, once.

```bash
sudo -u www-data php occ app:enable dashboard_announcements
```

Check that both lists match (the Nextcloud log also records how many were imported),
then remove the old app; while both are enabled, the Dashboard shows each banner twice:

```bash
sudo -u www-data php occ announcement_banner:list
sudo -u www-data php occ dashboard_announcements:list
sudo -u www-data php occ app:remove announcement_banner
```

If you had given a group the settings page under *Administration settings >
Administration privileges*, give it again: it is listed as Dashboard Announcements now.

## Use it from the command line

```bash
# publish; dates are UTC unless they name a zone, relative dates work too
occ dashboard_announcements:create "Nextcloud was updated" --level=success \
    --message="New features are live." --link="https://nextcloud.com/changelog/" --ends="+7 days"
occ dashboard_announcements:create "Maintenance on Saturday" --level=warning \
    --starts="2026-12-05 08:00 Europe/Zurich" --ends="2026-12-06 23:00 Europe/Zurich" --not-dismissible \
    --everywhere    # on every page, not only on the Dashboard

occ dashboard_announcements:list              # or --output=json
occ dashboard_announcements:delete <id>
```

## How it works

| Piece | Where |
|---|---|
| Banner on the Dashboard | `lib/Listener/DashboardBannerListener.php` listens to `BeforeTemplateRenderedEvent` and passes the user's active announcements as initial state. When there is nothing to show, no script is loaded. `src/banner.js` inserts the banner between the greeting and the widgets. |
| Banner on every page | On every other page with the regular header the same listener passes only the announcements shown on every page. `src/banner.js` puts them between the header and the app's content box; `src/banner.css` redefines `--header-height` and `--body-height` inside that box, which moves it down and shortens it by the banner's height, whichever of `#content` and `#content-vue` it is. |
| Data | `dashboard_announcements_ann` (announcements) and `dashboard_announcements_dis` (who dismissed what, unique per user and announcement), created by `lib/Migration/`. A deleted account's dismissals are removed (`UserDeletedListener`). |
| Rules | `lib/Service/AnnouncementService.php`: validation (links must be `http(s)://` or a path on this server, so never `javascript:`), schedule, dismissal. |
| API | `GET/POST /api/announcements`, `PUT/DELETE /api/announcements/{id}`: admins and delegated groups only. `GET /api/banner`, `POST /api/banner/{id}/dismiss`: every logged-in user. |
| Admin UI | `src/AdminSettings.vue` (Vue 3, `@nextcloud/vue`); the preview uses the same DOM code as the Dashboard (`src/bannerDom.js`). |

All user-provided text is rendered with `textContent`, never as HTML.

## Development

```bash
npm ci
npm run build             # or: npm run watch
composer install          # PHPUnit, Psalm, php-cs-fixer, nextcloud/ocp (stable34)
```

Tests and checks:

```bash
# unit tests, run anywhere
composer test:unit
# unit + integration (real database): run inside a Nextcloud install, or point at one
NEXTCLOUD_ROOT=/var/www/nextcloud vendor/bin/phpunit -c tests/phpunit.xml
# static analysis (needs PHP >= 8.3.16 or 8.4.3) and code style
composer psalm
composer cs:check
# browser tests against a running instance with the app enabled; needs an admin and a
# regular user account
NEXTCLOUD_ADMIN=admin NEXTCLOUD_ADMIN_PASSWORD=... NEXTCLOUD_USER=alice NEXTCLOUD_PASSWORD=... \
    PLAYWRIGHT_BASE_URL=https://cloud.example.com npx playwright test
```

`npx playwright install chromium` once, or set `PLAYWRIGHT_CHROMIUM_PATH` to a Chromium
you already have.

## Translations

`l10n/<lang>.json` holds the translations (`de` informal "du", `de_DE` formal "Sie");
`l10n/<lang>.js` is generated from it for the browser. After changing or adding a
translatable string in `src/` or `lib/`:

```bash
npm run l10n:check        # lists missing, unused or broken translations
# edit l10n/de.json and l10n/de_DE.json
npm run l10n:build        # regenerates l10n/*.js
```

`node tools/l10n.mjs extract` prints every source string. A new language is a new
`l10n/<lang>.json` with the same shape, followed by `npm run l10n:build`. CI fails while
any language misses a string.

## Continuous integration

Every pull request, every push to `main` and every release tag runs [`.github/workflows/ci.yml`](.github/workflows/ci.yml):
the frontend build, the translation check, the `info.xml` schema check, PHP unit tests,
Psalm and code style, and then, against real Nextcloud 34 (PHP 8.2) and 35 (PHP 8.4)
installations, the database tests and the Playwright browser suite. Dependabot
([`.github/dependabot.yml`](.github/dependabot.yml)) opens weekly update pull requests for
npm, Composer and the GitHub Actions used, which go through the same checks.

## Release

1. Set the new version in `appinfo/info.xml` (`<version>`), and in `package.json` and
   `package-lock.json` with
   `npm version 2.0.0 --no-git-tag-version --allow-same-version`. Give the version's
   heading in both `CHANGELOG.md` and `CHANGELOG.de.md` its date
   (`## 2.0.0 – 2026-12-10`). The version bump is what makes existing installations run
   new migrations on upgrade, so bump it for every release.
2. Commit that on `main` and push `main`, then tag the commit and push the tag:

   ```bash
   git push origin main
   git tag v2.0.0
   git push origin v2.0.0
   ```

3. [`.github/workflows/release.yml`](.github/workflows/release.yml) takes over. It checks
   that the tag, `info.xml`, `package.json` and `package-lock.json` name the same
   version, that the tagged commit is on `main`, and that both changelogs have a dated
   section for it. Then it runs the whole CI on the tagged commit, builds the tarball
   with `make appstore`, checks what is in it, and creates the GitHub release: titled
   "Dashboard Announcements 2.0.0", with the version's `CHANGELOG.md` section as its
   notes (wrapped lines joined, by
   [`tools/release-notes.mjs`](tools/release-notes.mjs)) and
   `dashboard_announcements-2.0.0.tar.gz` attached.

Only release tags like `v2.0.0` are published. Pre-releases (`v2.1.0-beta.1`) are not:
the app store takes their changelog from an `## [Unreleased]` section, which the dated
sections required here don't provide.

If a run fails, nothing is published: fix the cause and re-run it from the Actions tab.
If the tagged commit itself was wrong, delete the tag on GitHub and locally, fix, and
tag again:

```bash
git push --delete origin v2.0.0
git tag -d v2.0.0
```

The run also stops before publishing if the tag was moved or deleted while it ran; the
run for the tag as it is now publishes it.

If a release for the tag already exists (a draft you wrote, say), the workflow only
attaches the tarball to it and leaves the rest as it is: a draft stays a draft until you
publish it. A tarball already attached to the release is never replaced, because every
build differs byte for byte and the attached one may be the one signed for the app
store. To have a re-run attach a new build, delete the tarball from the release first.
Two exceptions:
- if there is more than one release for the tag (drafts included), the run stops
  without publishing: delete the extra ones and re-run it;
- a draft left behind by a run of this workflow that was stopped halfway (the release
  is created as a draft until the tarball is uploaded) gets the re-run's tarball and is
  published.

Publishing to the Nextcloud app store is not automated, because it needs the app's
signing key. Sign the tarball attached to the GitHub release, not one built locally
(its bytes differ), and register that release in the app store with the tarball's
download link and the signature:

```bash
curl -fLO https://github.com/BurgiSimon/nextcloud-announcement-banner/releases/download/v2.0.0/dashboard_announcements-2.0.0.tar.gz
openssl dgst -sha512 -sign ~/.nextcloud/certificates/dashboard_announcements.key dashboard_announcements-2.0.0.tar.gz | openssl base64
```

To build the tarball yourself, for a test installation:

```bash
make appstore     # schema-checks appinfo/info.xml, builds, writes build/artifacts/dashboard_announcements-<version>.tar.gz
make package      # the same tarball without the schema check
```

## License

AGPL-3.0-or-later, see [LICENSES/AGPL-3.0-or-later.txt](LICENSES/AGPL-3.0-or-later.txt).
