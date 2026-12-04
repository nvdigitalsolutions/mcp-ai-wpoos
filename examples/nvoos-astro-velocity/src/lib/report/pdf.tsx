// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Report PDF renderer — @react-pdf/renderer over the flat report
// model, with no headless browser or Chromium dependency in the Node SSR
// runtime.
//
// Fonts: the built-in Helvetica is Latin-1. A multilingual site sets
// NVOOS_PDF_FONT_PATH to a TTF (for example a Noto Sans face covering the
// script it publishes); it is registered once and used for the whole document.
// Hyphenation is disabled so a script without Latin rules is never split
// mid-word.
//
// Accessibility: react-pdf emits an untagged PDF. The HTML page remains the
// accessible version; the PDF is the share/print artifact. Tagged PDF
// (PDF/UA) would require a different renderer and is out of scope.
// ---------------------------------------------------------------------------

import {
	Document,
	Font,
	Page,
	StyleSheet,
	Text,
	View,
	renderToBuffer,
} from '@react-pdf/renderer';
import type { ReactElement } from 'react';
import type { ReportBlock, ReportModel } from './model';

const styles = StyleSheet.create({
	page: {
		paddingTop: 44,
		paddingBottom: 54,
		paddingHorizontal: 44,
		fontSize: 10,
		lineHeight: 1.4,
		color: '#111827',
	},
	title: { fontSize: 20, marginBottom: 2 },
	meta: { fontSize: 8, color: '#6b7280', marginBottom: 16 },
	h2: { fontSize: 14, marginTop: 14, marginBottom: 6 },
	h3: { fontSize: 11, marginTop: 10, marginBottom: 4 },
	paragraph: { marginBottom: 6 },
	note: { fontSize: 9, color: '#4b5563', marginBottom: 4 },
	list: { marginBottom: 6 },
	listItem: { flexDirection: 'row', marginBottom: 3 },
	bullet: { width: 16 },
	table: { marginVertical: 8 },
	caption: { fontSize: 9, color: '#4b5563', marginBottom: 3 },
	row: { flexDirection: 'row', borderBottomWidth: 1, borderColor: '#e5e7eb' },
	headRow: { backgroundColor: '#f3f4f6', borderTopWidth: 1, borderColor: '#d1d5db' },
	cell: { flexGrow: 1, flexBasis: 0, paddingVertical: 3, paddingHorizontal: 4, fontSize: 8.5 },
	footer: {
		position: 'absolute',
		bottom: 22,
		left: 44,
		right: 44,
		fontSize: 7.5,
		color: '#9ca3af',
		flexDirection: 'row',
		justifyContent: 'space-between',
	},
});

/** Register the optional Unicode face once per process. */
let registeredFamily: string | null = null;

interface FontChoice {
	family: string;
	/** The built-in faces have a bold weight; a single imported TTF does not. */
	bold: boolean;
}

function resolveFontFamily(): FontChoice {
	const fontPath = process.env.NVOOS_PDF_FONT_PATH?.trim();
	if (!fontPath) {
		return { family: 'Helvetica', bold: true };
	}
	if (!registeredFamily) {
		Font.register({ family: 'NVOOSReport', src: fontPath });
		// Do not hyphenate a script this renderer knows nothing about.
		Font.registerHyphenationCallback((word) => [ word ]);
		registeredFamily = 'NVOOSReport';
	}
	return { family: registeredFamily, bold: false };
}

const boldIf = (fonts: FontChoice) => (fonts.bold ? { fontWeight: 'bold' as const } : {});

function renderBlock(
	block: ReportBlock,
	index: number,
	fonts: FontChoice
): ReactElement {
	switch (block.kind) {
	case 'heading':
		return (
			<Text key={index} style={[ block.level === 2 ? styles.h2 : styles.h3, boldIf(fonts) ]}>
				{block.text}
			</Text>
		);
	case 'paragraph':
		return (
			<Text key={index} style={styles.paragraph}>
				{block.text}
			</Text>
		);
	case 'note':
		return (
			<Text key={index} style={styles.note}>
				{block.text}
			</Text>
		);
	case 'list':
		return (
			<View key={index} style={styles.list}>
				{block.items.map((item, itemIndex) => (
					<View key={itemIndex} style={styles.listItem}>
						<Text style={styles.bullet}>{block.ordered ? `${itemIndex + 1}.` : '•'}</Text>
						<Text>{item}</Text>
					</View>
				))}
			</View>
		);
	case 'table':
		return (
			<View key={index} style={styles.table}>
				{block.caption && <Text style={styles.caption}>{block.caption}</Text>}
				<View style={[ styles.row, styles.headRow ]}>
					{block.head.map((cell, cellIndex) => (
						<Text key={cellIndex} style={[ styles.cell, boldIf(fonts) ]}>
							{cell}
						</Text>
					))}
				</View>
				{block.rows.map((row, rowIndex) => (
					<View key={rowIndex} style={styles.row}>
						{row.map((cell, cellIndex) => (
							<Text key={cellIndex} style={styles.cell}>
								{cell}
							</Text>
						))}
					</View>
				))}
			</View>
		);
	default:
		return <Text key={index} />;
	}
}

function ReportDocument({ model }: { model: ReportModel }): ReactElement {
	const fonts = resolveFontFamily();
	return (
		<Document
			title={model.title}
			author="NV oOS"
			creator="NV oOS Astro Velocity"
			producer="NV oOS"
			language={model.language ?? 'en'}
		>
			<Page size="A4" style={[ styles.page, { fontFamily: fonts.family } ]}>
				<Text style={[ styles.title, boldIf(fonts) ]}>{model.title}</Text>
				<Text style={styles.meta}>Generated {model.generatedAt.slice(0, 10)}</Text>
				{model.blocks.map((block, index) => renderBlock(block, index, fonts))}
				<View style={styles.footer} fixed>
					<Text style={{ fontFamily: fonts.family }}>{model.title}</Text>
					<Text
						style={{ fontFamily: fonts.family }}
						render={({ pageNumber, totalPages }) => `${pageNumber} / ${totalPages}`}
					/>
				</View>
			</Page>
		</Document>
	);
}

/** Render a report model to PDF bytes. */
export async function renderReportPdf(model: ReportModel): Promise<Buffer> {
	return renderToBuffer(<ReportDocument model={model} />);
}
