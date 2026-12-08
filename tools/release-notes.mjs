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
 * in release notes, so a wrapped list item would break off mid-sentence there. The
 * section is therefore parsed as GitHub Flavored Markdown, and only its soft line breaks
 * (a line that continues the text of a paragraph, list item, quote or heading) are
 * replaced by a space. Everything else stays exactly as written: code, tables, HTML,
 * link definitions and hard line breaks. Link definitions the section uses but that sit
 * elsewhere in the file are added at its end, so the links keep working.
 *
 * Used by .github/workflows/release.yml. Exits 1 if the section is missing or empty.
 */
import { readFileSync } from 'node:fs'
import { fromMarkdown } from 'mdast-util-from-markdown'
import { gfmFromMarkdown } from 'mdast-util-gfm'
import { gfm } from 'micromark-extension-gfm'

const [version, file = 'CHANGELOG.md'] = process.argv.slice(2)
if (!version) {
	console.error('Usage: node tools/release-notes.mjs <version> [CHANGELOG.md]')
	process.exit(2)
}

const source = readFileSync(file, 'utf8')
const tree = fromMarkdown(source, { extensions: [gfm()], mdastExtensions: [gfmFromMarkdown()] })
const slice = (node) => source.slice(node.position.start.offset, node.position.end.offset)

// The section: from the end of its heading to the next "# " or "## " heading (an
// underlined heading inside the section does not end it, as for the app store).
const headings = tree.children.filter((node) => node.type === 'heading' && node.depth <= 2
	&& slice(node).startsWith('#'))
const heading = headings.find((node) => node.depth === 2 && slice(node).split(/\s+/)[1] === version)
if (!heading) {
	console.error(`${file} has no "## ${version}" section.`)
	process.exit(1)
}
const start = heading.position.end.offset
const end = headings.find((node) => node.position.start.offset > start)?.position.start.offset ?? source.length
const inSection = (node) => node.position.start.offset >= start && node.position.end.offset <= end

/** Calls visit for the node and every node below it. */
const walk = (node, visit) => {
	visit(node)
	for (const child of node.children ?? []) {
		walk(child, visit)
	}
}

// Soft line breaks are the line endings inside text nodes. Each one, with the spaces
// before it and the next line's indentation and quote markers, becomes one space. Not
// after a GitHub alert marker ("> [!NOTE]"), which has to stay on a line of its own.
const alert = /^[ \t>]*\[!(?:NOTE|TIP|IMPORTANT|WARNING|CAUTION)\][ \t]*$/i
const joins = []
walk(tree, (node) => {
	if (node.type !== 'text' || !inSection(node)) {
		return
	}
	const text = slice(node)
	for (const match of text.matchAll(/\r?\n/g)) {
		let from = node.position.start.offset + match.index
		let to = from + match[0].length
		if (alert.test(source.slice(source.lastIndexOf('\n', from - 1) + 1, from))) {
			continue
		}
		while (from > start && /[ \t]/.test(source[from - 1])) {
			from--
		}
		while (to < end && /[ \t>]/.test(source[to])) {
			to++
		}
		joins.push([from, to])
	}
})
let notes = source.slice(start, end)
for (const [from, to] of joins.sort((a, b) => b[0] - a[0])) {
	notes = notes.slice(0, from - start) + ' ' + notes.slice(to - start)
}

// Link definitions ([#31]: https://…) used in the section but written outside it.
const used = new Set()
walk(tree, (node) => {
	if ((node.type === 'linkReference' || node.type === 'imageReference') && inSection(node)) {
		used.add(node.identifier)
	}
})
const definitions = []
walk(tree, (node) => {
	if (node.type === 'definition' && used.has(node.identifier) && !inSection(node)) {
		used.delete(node.identifier)
		definitions.push(slice(node))
	}
})

// No blank lines at the start or the end.
notes = notes.replace(/^([ \t]*\r?\n)+/, '').trimEnd()
if (notes === '') {
	console.error(`The ${version} section of ${file} is empty.`)
	process.exit(1)
}
console.log(definitions.length > 0 ? `${notes}\n\n${definitions.join('\n')}` : notes)
