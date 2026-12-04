// SPDX-License-Identifier: MIT
// @fileoverview Report export MIME types — kept dependency-free so a layout can
// import the constant without pulling the renderer (and its library) into the
// page module graph.

/** OOXML / WordprocessingML (ECMA-376). */
export const DOCX_CONTENT_TYPE =
	'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

/** PDF (ISO 32000). */
export const PDF_CONTENT_TYPE = 'application/pdf';
