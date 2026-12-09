#!/usr/bin/env node
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Turns a copy of appinfo/info.xml into an edition's, such as the AIO edition: appends
 * the edition's name to the app's name in every language, and where the descriptions
 * mention the name (the way to the settings page).
 *
 *   node tools/edition.mjs build/stage-aio/dashboard_announcements/appinfo/info.xml AIO
 *
 * "Dashboard Announcements" becomes "Dashboard Announcements AIO", "Dashboard-
 * Ankündigungen" becomes "Dashboard-Ankündigungen AIO". That is all an edition changes:
 * the app id, the data, the occ commands and every other file stay the same. Nextcloud
 * shows the name from info.xml in the Apps list, and the app uses it for its section in
 * Administration settings and that page's heading (lib/Settings/AdminSection.php), so
 * the edition's name shows there too.
 *
 * `make package EDITION=AIO` and `make appstore EDITION=AIO` run this on the copy that
 * goes into the tarball; appinfo/info.xml in the repository stays as it is.
 */

import { readFileSync, writeFileSync } from 'node:fs'

const [file, edition] = process.argv.slice(2)
if (!file || edition === undefined) {
	console.error('usage: node tools/edition.mjs <path/to/appinfo/info.xml> <edition, e.g. AIO>')
	process.exit(2)
}
// Goes into XML and into the tarball's file name, so keep it to plain characters.
if (!/^[A-Za-z0-9][A-Za-z0-9._-]*$/.test(edition)) {
	console.error(`The edition must be letters, digits, ".", "_" or "-", starting with a letter or digit, not "${edition}".`)
	process.exit(2)
}

const NAME = /(<name(?:\s+lang="[^"]*")?>)([^<]+)(<\/name>)/g
const DESCRIPTION = /(<description(?:\s+lang="[^"]*")?>)([\s\S]*?)(<\/description>)/g
const escape = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

const xml = readFileSync(file, 'utf8')
const names = [...new Set([...xml.matchAll(NAME)].map((m) => m[2]))]
if (names.length === 0) {
	console.error(`${file} has no <name>.`)
	process.exit(1)
}
const already = names.filter((name) => name.endsWith(` ${edition}`))
if (already.length > 0) {
	console.error(`${file} is the ${edition} edition already: ${already.map((n) => `"${n}"`).join(', ')}.`)
	process.exit(1)
}

const renamed = (name) => `${name} ${edition}`
// One pass over all names, the longest first, so a name that contains another is
// renamed once, as a whole.
const mention = new RegExp(names.toSorted((a, b) => b.length - a.length).map(escape).join('|'), 'g')
let mentions = 0
const result = xml
	.replace(NAME, (match, open, name, close) => open + renamed(name) + close)
	.replace(DESCRIPTION, (match, open, text, close) => open + text.replace(mention, (name) => {
		mentions++
		return renamed(name)
	}) + close)

writeFileSync(file, result)
for (const name of names) {
	console.log(`"${name}" -> "${renamed(name)}"`)
}
console.log(`${file}: ${names.length} names and ${mentions} mentions in the descriptions renamed`)
