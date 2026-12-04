// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Report DOCX renderer — the Word sibling of the PDF export
// (Proposal 186 W4).
//
// The input is the SAME flat ReportModel the PDF path builds, so a page's
// web, PDF and Word artifacts cannot drift. The model is first reduced to a
// serializable outline (`docxOutline`) so the mapping is unit-testable without
// parsing the ZIP container; `renderReportDocx` then maps the outline onto
// real WordprocessingML via `docx`.
//
// Accessibility: headings are real Heading styles and tables are real Word
// tables, so the DOCX carries a navigable structure (the PDF renderer emits an
// untagged PDF — the HTML page remains the accessible artifact).
// ---------------------------------------------------------------------------

import {
	Document,
	HeadingLevel,
	Packer,
	Paragraph,
	Table,
	TableCell,
	TableRow,
	TextRun,
	WidthType,
} from 'docx';

import type { ReportBlock, ReportModel } from './model';
import { DOCX_CONTENT_TYPE } from './mime';

export type DocxOutlineBlock =
	| { kind: 'heading'; level: 1 | 2 | 3; text: string }
	| { kind: 'paragraph'; text: string }
	| { kind: 'list'; ordered: boolean; items: string[] }
	| { kind: 'table'; caption?: string; head: string[]; rows: string[][] }
	| { kind: 'note'; text: string };

export interface DocxOutline {
	title: string;
	generatedAt: string;
	language?: string;
	blocks: DocxOutlineBlock[];
}

/** Reduce a ReportModel to the serializable outline the renderer consumes. */
export function docxOutline(model: ReportModel): DocxOutline {
	const blocks: DocxOutlineBlock[] = [
		{ kind: 'heading', level: 1, text: model.title },
		{ kind: 'paragraph', text: `Generated ${model.generatedAt}` },
	];

	for (const block of model.blocks) {
		blocks.push(outlineBlock(block));
	}

	return {
		title: model.title,
		generatedAt: model.generatedAt,
		...(model.language ? { language: model.language } : {}),
		blocks,
	};
}

function outlineBlock(block: ReportBlock): DocxOutlineBlock {
	switch (block.kind) {
		case 'heading':
			return { kind: 'heading', level: block.level, text: block.text };
		case 'paragraph':
			return { kind: 'paragraph', text: block.text };
		case 'list':
			return { kind: 'list', ordered: block.ordered, items: block.items };
		case 'table':
			return {
				kind: 'table',
				...(block.caption ? { caption: block.caption } : {}),
				head: block.head,
				rows: block.rows,
			};
		case 'note':
			return { kind: 'note', text: block.text };
	}
}

const body = (text: string): Paragraph => new Paragraph({ children: [new TextRun(text)] });

const heading = (text: string, level: 1 | 2 | 3): Paragraph =>
	new Paragraph({
		text,
		heading:
			level === 1
				? HeadingLevel.HEADING_1
				: level === 2
					? HeadingLevel.HEADING_2
					: HeadingLevel.HEADING_3,
	});

/** Render the report to a .docx byte buffer. */
export async function renderReportDocx(model: ReportModel): Promise<Uint8Array<ArrayBuffer>> {
	const outline = docxOutline(model);
	const children: Array<Paragraph | Table> = [];
	let titleSeen = false;

	for (const block of outline.blocks) {
		switch (block.kind) {
			case 'heading':
				// The outline's first heading is the document title: use the TITLE
				// style, then real heading levels for the rest.
				if (!titleSeen && block.level === 1) {
					children.push(new Paragraph({ text: block.text, heading: HeadingLevel.TITLE }));
					titleSeen = true;
				} else {
					children.push(heading(block.text, block.level));
				}
				break;
			case 'paragraph':
				children.push(body(block.text));
				break;
			case 'note':
				children.push(
					new Paragraph({
						children: [new TextRun({ text: block.text, italics: true })],
					})
				);
				break;
			case 'list':
				for (const [index, item] of block.items.entries()) {
					children.push(
						block.ordered
							? body(`${index + 1}. ${item}`)
							: new Paragraph({ text: item, bullet: { level: 0 } })
					);
				}
				break;
			case 'table':
				if (block.caption) {
					children.push(
						new Paragraph({
							children: [new TextRun({ text: block.caption, bold: true })],
						})
					);
				}
				children.push(
					new Table({
						width: { size: 100, type: WidthType.PERCENTAGE },
						rows: [
							new TableRow({
								tableHeader: true,
								children: block.head.map(
									(cell) =>
										new TableCell({
											children: [new Paragraph({ children: [new TextRun({ text: cell, bold: true })] })],
										})
								),
							}),
							...block.rows.map(
								(row) =>
									new TableRow({
										children: row.map(
											(cell) => new TableCell({ children: [body(cell)] })
										),
									})
							),
						],
					})
				);
				break;
		}
	}

	const doc = new Document({
		title: outline.title,
		description: `Report generated ${outline.generatedAt}`,
		sections: [{ properties: {}, children }],
	});

	const bytes = await Packer.toBuffer(doc);
	// Copy into a plain ArrayBuffer-backed view: the DOM `Response` body type
	// rejects the generic `ArrayBufferLike` view the Buffer produces.
	const copy = new Uint8Array(bytes.byteLength);
	copy.set(bytes);

	return copy;
}

/** The OOXML content type (ECMA-376) for the export route. */
export { DOCX_CONTENT_TYPE };
