// SPDX-License-Identifier: MIT
/**
 * @fileoverview Ambient module declarations for untyped npm dependencies.
 *
 * Only cytoscape-fcose lacks bundled types; declaring it here keeps `tsc
 * --strict` clean without pulling an @types package from an unmaintained source.
 */

declare module 'cytoscape-fcose' {
	import type cytoscape from 'cytoscape';

	const fcose: cytoscape.Ext;
	export default fcose;
}
