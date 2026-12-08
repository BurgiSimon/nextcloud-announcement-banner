#!/usr/bin/env node
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Prints the GitHub release notes for one version: its section of the changelog, without
 * the "## <version> – <date>" heading, up to the next "# " or "## " heading.
 *
 *   node tools/release-notes.mjs 2.0.0 [CHANGELOG.md]
 *
 * The changelog wraps its lines at about 90 characters, but GitHub shows every line break
 * in release notes, so a wrapped list item would break off mid-sentence there. The
 * section is therefore parsed as GitHub Flavored Markdown, and only its soft line breaks
 * (a line that continues the text of a paragraph, list item, quote or heading) are
 * replaced by a space. Everything else stays exactly as written: code, tables, HTML,
 * link definitions and hard line breaks. Link and footnote definitions the section uses
 * but that sit elsewhere in the file are added at its end, so they keep working.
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

// The parser skips a byte order mark, so its offsets count from after it.
const source = readFileSync(file, 'utf8').replace(/^﻿/, '')
const tree = fromMarkdown(source, {
	extensions: [gfm()],
	// Without the transform that turns URLs left in plain text into links after parsing:
	// it makes nodes without a position in the source, and links don't matter here.
	mdastExtensions: gfmFromMarkdown().map(({ transforms, ...extension }) => extension),
})
const slice = (node) => source.slice(node.position.start.offset, node.position.end.offset)

/** Calls visit(node, parents) for the node and every node below it that has a position. */
const walk = (node, visit, parents = []) => {
	if (node.position) {
		visit(node, parents)
	}
	for (const child of node.children ?? []) {
		walk(child, visit, [...parents, node])
	}
}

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

// Soft line breaks are the line endings inside text nodes. Each one becomes one space,
// together with the spaces before it and the next line's indentation and the markers of
// the quotes it is in ("> "). Not after a GitHub alert marker: "[!NOTE]" alone on the
// first line of a quote at the top level ("> [!NOTE]") has to stay on a line of its own.
const isAlert = (node, [quote, paragraph]) => quote?.type === 'blockquote' && quote.children[0] === paragraph
	&& paragraph.type === 'paragraph' && paragraph.children[0] === node
	&& /^\[!(?:NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]$/i.test(node.value.split('\n')[0].trim())
const joins = []
walk(tree, (node, parents) => {
	if (node.type !== 'text') {
		return
	}
	const quotes = parents.filter((parent) => parent.type === 'blockquote').length
	const alert = parents.length === 3 && isAlert(node, parents.slice(1))
	const breaks = [...slice(node).matchAll(/\r?\n/g)]
	// The text of each continued line as the parser read it, to tell a ">" that starts
	// the text from a quote marker. Only usable if every break is a line ending.
	const lines = node.value.split('\n')
	for (const [i, match] of breaks.entries()) {
		let from = node.position.start.offset + match.index
		const lineStart = from + match[0].length
		if (alert && i === 0) {
			continue
		}
		while (/[ \t]/.test(source[from - 1])) {
			from--
		}
		let to = lineStart
		const skipBlanks = () => {
			while (/[ \t]/.test(source[to])) {
				to++
			}
		}
		skipBlanks()
		for (let quote = 0; quote < quotes && source[to] === '>'; quote++) {
			to++
			skipBlanks()
		}
		const text = lines.length === breaks.length + 1 ? lines[i + 1] : ''
		const lead = text.match(/^[> \t]*/)[0].trimEnd()
		// The line's own text starts with ">" (a lazy line in a quote), unless it was
		// written as "&gt;" or "\>": keep that ">".
		if (lead !== '' && !source.startsWith(lead, to) && !/^(?:&gt;|&#0*62;|&#x0*3e;|\\>)/i.test(source.slice(to, to + 12))) {
			let at = to - lead.length
			while (at >= lineStart && !source.startsWith(lead, at)) {
				at--
			}
			if (at >= lineStart) {
				to = at
			}
		}
		joins.push([from, to])
	}
})

/** The source from..to with its soft line breaks joined. */
const joined = (from, to) => {
	let text = source.slice(from, to)
	for (const [a, b] of joins.filter(([a, b]) => a >= from && b <= to).sort((x, y) => y[0] - x[0])) {
		text = text.slice(0, a - from) + ' ' + text.slice(b - from)
	}
	return text
}

// Link definitions ([#31]: https://…) and footnotes ([^1]: …) the section uses but
// that are written outside it.
const used = new Set()
walk(tree, (node) => {
	if (['linkReference', 'imageReference', 'footnoteReference'].includes(node.type) && inSection(node)) {
		used.add(`${node.type === 'footnoteReference' ? '^' : ''}${node.identifier}`)
	}
})
const definitions = []
const footnotes = []
walk(tree, (node) => {
	const key = `${node.type === 'footnoteDefinition' ? '^' : ''}${node.identifier}`
	if (!['definition', 'footnoteDefinition'].includes(node.type) || !used.has(key) || inSection(node)) {
		return
	}
	used.delete(key)
	const text = joined(node.position.start.offset, node.position.end.offset)
	;(node.type === 'definition' ? definitions : footnotes).push(text)
})

// No blank lines at the start or the end.
const notes = joined(start, end).replace(/^([ \t]*\r?\n)+/, '').replace(/(\r?\n[ \t]*)+$/, '')
if (notes === '') {
	console.error(`The ${version} section of ${file} is empty.`)
	process.exit(1)
}
console.log([notes, definitions.join('\n'), footnotes.join('\n\n')].filter((part) => part !== '').join('\n\n'))
