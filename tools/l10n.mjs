#!/usr/bin/env node
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Translation helper for the app's l10n/ files.
 *
 *   node tools/l10n.mjs extract   print every translatable source string as JSON
 *   node tools/l10n.mjs build     write l10n/<lang>.js from l10n/<lang>.json
 *   node tools/l10n.mjs check     fail if a language misses a string, keeps a string the
 *                                 code no longer uses, changes a placeholder, or its .js
 *                                 is out of date with its .json
 *
 * Nextcloud reads l10n/<lang>.json in PHP (IL10N) and loads l10n/<lang>.js into the page
 * with every script of the app (Util::addScript), where @nextcloud/l10n's t() and n()
 * find it. The .json files are the ones to edit; the .js files are generated.
 *
 * Source strings are found in:
 *   src/**\/*.{js,vue}   t(APP_ID, '...') and n(APP_ID, '...', '...', count)
 *   lib/**\/*.php, templates/**\/*.php   ->t('...')
 */

import { readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = join(fileURLToPath(import.meta.url), '..', '..')
const APP_ID = 'dashboard_announcements'
const PLURAL_FORMS = {
	de: 'nplurals=2; plural=(n != 1);',
	de_DE: 'nplurals=2; plural=(n != 1);',
}

function walk(dir, extensions) {
	const out = []
	for (const name of readdirSync(dir)) {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			out.push(...walk(path, extensions))
		} else if (extensions.some((ext) => name.endsWith(ext))) {
			out.push(path)
		}
	}
	return out
}

// A single- or double-quoted string literal, escapes included.
const LITERAL = String.raw`('(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")`
const APP = String.raw`(?:APP_ID|'${APP_ID}'|"${APP_ID}")`
const JS_T = new RegExp(String.raw`(?<![\w$.])t\(\s*${APP}\s*,\s*${LITERAL}`, 'g')
const JS_N = new RegExp(String.raw`(?<![\w$.])n\(\s*${APP}\s*,\s*${LITERAL}\s*,\s*${LITERAL}`, 'g')
const PHP_T = new RegExp(String.raw`->t\(\s*('(?:[^'\\]|\\.)*')`, 'g')

/** A JavaScript literal from our own source, evaluated with its escapes (\', \u201c, ...). */
function jsLiteral(literal) {
	return Function(`"use strict"; return (${literal})`)()
}

/** A single-quoted PHP literal: only \' and \\ are escapes. */
function phpLiteral(literal) {
	return literal.slice(1, -1).replace(/\\(['\\])/g, '$1')
}

/** The key @nextcloud/l10n and IL10N use for a plural: _singular_::_plural_ */
const pluralKey = (singular, plural) => `_${singular}_::_${plural}_`

/**
 * @return {Map<string, {plural: boolean, files: Set<string>}>} key => where it is used
 */
export function extract() {
	const found = new Map()
	const add = (key, plural, file) => {
		const entry = found.get(key) ?? { plural, files: new Set() }
		entry.files.add(relative(ROOT, file))
		found.set(key, entry)
	}
	for (const file of walk(join(ROOT, 'src'), ['.js', '.vue'])) {
		const code = readFileSync(file, 'utf8')
		for (const m of code.matchAll(JS_T)) {
			add(jsLiteral(m[1]), false, file)
		}
		for (const m of code.matchAll(JS_N)) {
			add(pluralKey(jsLiteral(m[1]), jsLiteral(m[2])), true, file)
		}
	}
	for (const dir of ['lib', 'templates']) {
		for (const file of walk(join(ROOT, dir), ['.php'])) {
			for (const m of readFileSync(file, 'utf8').matchAll(PHP_T)) {
				add(phpLiteral(m[1]), false, file)
			}
		}
	}
	return found
}

const placeholders = (text) => [...text.matchAll(/\{[a-zA-Z]+\}|%[nds]/g)].map((m) => m[0]).sort().join(' ')

function languages() {
	return readdirSync(join(ROOT, 'l10n'))
		.filter((name) => name.endsWith('.json'))
		.map((name) => name.slice(0, -'.json'.length))
		.sort()
}

function readJson(lang) {
	return JSON.parse(readFileSync(join(ROOT, 'l10n', `${lang}.json`), 'utf8'))
}

/** The .js Nextcloud loads into the page, generated from the .json. */
function renderJs(lang, data) {
	const body = JSON.stringify(data.translations, null, 4).replace(/\n/g, '\n')
	return `OC.L10N.register(\n    ${JSON.stringify(APP_ID)},\n    ${body},\n${JSON.stringify(data.pluralForm)});\n`
}

function build() {
	for (const lang of languages()) {
		const data = readJson(lang)
		writeFileSync(join(ROOT, 'l10n', `${lang}.js`), renderJs(lang, data))
		console.log(`l10n/${lang}.js written (${Object.keys(data.translations).length} strings)`)
	}
}

function check() {
	const source = extract()
	const problems = []
	const langs = languages()
	if (langs.length === 0) {
		problems.push('no l10n/*.json files')
	}
	for (const lang of langs) {
		const data = readJson(lang)
		const translations = data.translations ?? {}
		if (PLURAL_FORMS[lang] && data.pluralForm !== PLURAL_FORMS[lang]) {
			problems.push(`${lang}: pluralForm should be "${PLURAL_FORMS[lang]}"`)
		}
		for (const [key, { plural, files }] of source) {
			const value = translations[key]
			const where = [...files].join(', ')
			if (value === undefined) {
				problems.push(`${lang}: missing ${JSON.stringify(key)} (${where})`)
				continue
			}
			if (plural) {
				const [singular, pluralText] = key.slice(1, -1).split('_::_')
				if (!Array.isArray(value) || value.length !== 2 || value.some((v) => typeof v !== 'string' || v.trim() === '')) {
					problems.push(`${lang}: ${JSON.stringify(key)} needs [singular, plural]`)
				} else if (placeholders(value[0]) !== placeholders(singular) || placeholders(value[1]) !== placeholders(pluralText)) {
					problems.push(`${lang}: placeholders differ in ${JSON.stringify(key)}`)
				}
			} else if (typeof value !== 'string' || value.trim() === '') {
				problems.push(`${lang}: empty translation for ${JSON.stringify(key)}`)
			} else if (placeholders(value) !== placeholders(key)) {
				problems.push(`${lang}: placeholders differ in ${JSON.stringify(key)}: "${placeholders(key)}" vs "${placeholders(value)}"`)
			}
		}
		for (const key of Object.keys(translations)) {
			if (!source.has(key)) {
				problems.push(`${lang}: ${JSON.stringify(key)} is no longer used in the code`)
			}
		}
		let js = ''
		try {
			js = readFileSync(join(ROOT, 'l10n', `${lang}.js`), 'utf8')
		} catch {
			// reported below
		}
		if (js !== renderJs(lang, data)) {
			problems.push(`${lang}: l10n/${lang}.js is out of date, run: node tools/l10n.mjs build`)
		}
	}
	if (problems.length > 0) {
		console.error(problems.join('\n'))
		console.error(`\n${problems.length} problem(s) in ${langs.join(', ')}`)
		process.exit(1)
	}
	console.log(`l10n OK: ${source.size} strings, translated in ${langs.join(', ')}`)
}

const command = process.argv[2]
if (command === 'extract') {
	const out = {}
	for (const [key, { plural, files }] of extract()) {
		out[key] = { plural, files: [...files] }
	}
	console.log(JSON.stringify(out, null, 2))
} else if (command === 'build') {
	build()
} else if (command === 'check') {
	check()
} else {
	console.error('usage: node tools/l10n.mjs extract|build|check')
	process.exit(2)
}
