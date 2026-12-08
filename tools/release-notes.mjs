#!/usr/bin/env node
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Prints the GitHub release notes for one version: its section of the changelog, without
 * the "## <version> – <date>" heading, up to the next "## " heading.
 *
 *   node tools/release-notes.mjs 2.0.0 [CHANGELOG.md]
 *
 * The changelog wraps its lines at about 90 characters, but GitHub shows every line break
 * in release notes, so a wrapped list item would break off mid-sentence there. Lines that
 * continue a paragraph or a list item are therefore joined. Everything else is printed
 * as it is: headings, fenced and indented code, tables, block quotes, HTML, and lines
 * that end in a hard break (two spaces or a backslash).
 *
 * Used by .github/workflows/release.yml. Exits 1 if the section is missing or empty.
 */
import { readFileSync } from 'node:fs'

const [version, file = 'CHANGELOG.md'] = process.argv.slice(2)
if (!version) {
	console.error('Usage: node tools/release-notes.mjs <version> [CHANGELOG.md]')
	process.exit(2)
}

const lines = readFileSync(file, 'utf8').split(/\r?\n/)
const start = lines.findIndex((line) => /^## /.test(line) && line.split(/\s+/)[1] === version)
if (start === -1) {
	console.error(`${file} has no "## ${version}" section.`)
	process.exit(1)
}

/** Leading spaces, with a tab counting as four. */
const indentOf = (line) => line.match(/^[ \t]*/)[0].replace(/\t/g, '    ').length

const out = []
// The paragraph or list item being joined: its text so far, and for a list item the
// indentation of its marker (null for a plain paragraph).
let block = null
// The previous block was a list item, so an indented line after a blank line belongs
// to it rather than being code.
let inList = false
// The opening fence (``` or ~~~) while inside a fenced code block.
let fence = null

const flush = () => {
	if (block) {
		out.push(block.text)
	}
	block = null
}

for (const line of lines.slice(start + 1)) {
	if (fence) {
		out.push(line)
		if (line.trim().startsWith(fence)) {
			fence = null
		}
		continue
	}
	if (/^## /.test(line)) {
		break
	}
	const opening = line.match(/^ {0,3}(`{3,}|~{3,})/)
	if (opening) {
		flush()
		fence = opening[1]
		out.push(line)
		continue
	}
	if (line.trim() === '') {
		flush()
		// One blank line between blocks, none at the start.
		if (out.length > 0 && out[out.length - 1] !== '') {
			out.push('')
		}
		continue
	}
	// Headings, tables, block quotes and HTML stand on their own lines.
	if (/^ {0,3}(#{1,6}(\s|$)|\||>|<)/.test(line)) {
		flush()
		inList = false
		out.push(line)
		continue
	}
	const indent = indentOf(line)
	const item = line.match(/^[ \t]*(?:[-*+]|(\d{1,9})[.)])(?:[ \t]|$)/)
	// A numbered line only starts an item where Markdown would: at the start of a block,
	// as "1.", or level with (or left of) the item before it. Otherwise "34. and more"
	// wrapped onto its own line is just the rest of the sentence.
	const startsItem = item && (item[1] === undefined || !block || item[1] === '1'
		|| (block.itemIndent !== null && indent <= block.itemIndent))
	if (startsItem) {
		flush()
		block = { text: line, itemIndent: indent }
		inList = true
		continue
	}
	if (!block && indent >= 4 && !inList) {
		// Indented code.
		out.push(line)
		continue
	}
	if (block && /( {2}|\\)$/.test(block.text)) {
		// A hard line break: keep it.
		out.push(block.text)
		block = { text: line, itemIndent: block.itemIndent }
		continue
	}
	if (block) {
		block.text += ' ' + line.trim()
	} else {
		block = { text: line, itemIndent: null }
		inList = inList && indent > 0
	}
}
flush()

while (out.length > 0 && out[out.length - 1].trim() === '') {
	out.pop()
}
const notes = out.join('\n')
if (notes.trim() === '') {
	console.error(`The ${version} section of ${file} is empty.`)
	process.exit(1)
}
console.log(notes)
