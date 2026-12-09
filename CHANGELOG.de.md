<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Änderungsprotokoll

Alle wichtigen Änderungen an der App „Dashboard-Ankündigungen“. Das Format folgt
[Keep a Changelog](https://keepachangelog.com/de/1.1.0/), die Versionsnummern folgen
[Semantic Versioning](https://semver.org/lang/de/), und die Versionsüberschriften sind so
geschrieben, wie der Nextcloud App Store sie einliest (`## 1.1.0 – 2026-12-01`). Die
englische Fassung steht in [CHANGELOG.md](CHANGELOG.md).

## 2.1.0 – 2026-12-09

### Hinzugefügt
- Die AIO-Edition: Jede Version gibt es zusätzlich als
  `dashboard_announcements-aio-<version>.tar.gz`, dieselbe App unter dem Namen
  „Dashboard-Ankündigungen AIO“ (englisch „Dashboard Announcements AIO“) in der
  App-Verwaltung und in den Administrationseinstellungen. Sie hat dieselbe App-ID und
  behält dieselben Ankündigungen, ein Server verwendet also die eine oder die andere
  Edition; `make appstore EDITION=AIO` erstellt sie.

### Geändert
- Der Abschnitt in den Administrationseinstellungen und die Überschrift seiner Seite
  übernehmen den Namen der App jetzt aus `appinfo/info.xml`, in der Sprache der
  Administration, wie die App-Verwaltung. Die reguläre Edition sieht aus wie bisher.

## 2.0.0 – 2026-12-08

### Geändert
- Umbenannt von „Announcement Banner“ (deutsch „Ankündigungsbanner“, App-ID
  `announcement_banner`) in „Dashboard-Ankündigungen“ (englisch „Dashboard
  Announcements“, App-ID `dashboard_announcements`), um die App von einer gleichnamigen
  App im App Store zu unterscheiden. Die `occ`-Befehle heißen jetzt
  `dashboard_announcements:create`, `:list` und `:delete`.
- Gruppen, denen die Einstellungsseite unter „Administrationsrechte“ übertragen war,
  müssen sie erneut erhalten; sie heißt dort jetzt „Dashboard-Ankündigungen“.

### Hinzugefügt
- Ankündigungen können auf jeder Seite erscheinen, nicht nur im Dashboard: in den
  Einstellungen „Auf jeder Seite anzeigen“ einschalten oder
  `occ dashboard_announcements:create --everywhere` verwenden. Das Banner steht dann
  zwischen der Kopfzeile und der App, die dafür nach unten rückt. Bestehende
  Ankündigungen bleiben nur im Dashboard.
- Wird die App „Dashboard-Ankündigungen“ auf einem Server installiert, auf dem die App
  „Announcement Banner“ („Ankündigungsbanner“) noch installiert ist, werden alle
  Ankündigungen und die von jeder Person geschlossenen Banner übernommen. Danach sollte
  die alte App entfernt werden: Solange beide aktiviert sind, zeigt das Dashboard jedes
  Banner doppelt an.
- SECURITY.md mit Hinweisen, wie Sicherheitsprobleme gemeldet werden.
- Deutsches Änderungsprotokoll.

## 1.1.0 – 2026-12-01

### Hinzugefügt
- Deutsche Übersetzung in beiden Varianten von Nextcloud: Deutsch (Persönlich) mit „du“
  und Deutsch (Förmlich) mit „Sie“. Übersetzt sind das Banner im Dashboard, die
  Administrationseinstellungen und die Fehlermeldungen; welche Variante erscheint,
  richtet sich nach der Spracheinstellung des Kontos.
- Deutscher Name, deutsche Kurzbeschreibung und Beschreibung für den App Store.

## 1.0.0 – 2026-11-27

### Hinzugefügt
- Ankündigungen erscheinen als Banner im Dashboard, zwischen der Begrüßung und den
  Widgets.
- Administrationseinstellungen zum Verfassen, Bearbeiten und Löschen von Ankündigungen:
  Titel, optionale Nachricht, Typ (Information, Erfolg, Warnung, Fehler), optionaler
  „Mehr erfahren“-Link und eine Live-Vorschau.
- Optionales Start- und Enddatum für jede Ankündigung.
- Ein einmal geschlossenes Banner bleibt für die jeweilige Person geschlossen;
  Ankündigungen lassen sich so einstellen, dass sie nicht geschlossen werden können.
- Die Verwaltungsseite kann unter „Administrationsrechte“ einer Gruppe übertragen werden.
- `occ announcement_banner:create`, `:list` und `:delete` für Update-Skripte.
