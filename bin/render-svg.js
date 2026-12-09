#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Render an SVG to a PNG at an exact pixel size with transparency.
 *
 * Used by the print-master pipeline because ImageMagick's built-in SVG
 * renderer (MVG) is commonly disabled by security policy, and librsvg is not
 * always installed. @resvg/resvg-js is a self-contained Rust renderer.
 *
 * Usage:
 *   node render-svg.js <input.svg> <output.png> <width> <height>
 *
 * Outputs one JSON line on stdout.
 */

const fs = require( 'fs' );
const path = require( 'path' );

let Resvg;

try {
	Resvg = require( '@resvg/resvg-js' ).Resvg;
} catch ( error ) {
	console.log( JSON.stringify( { success: false, error: 'Cannot load @resvg/resvg-js: ' + error.message } ) );
	process.exit( 5 );
}

const args = process.argv.slice( 2 );

if ( args.length < 4 ) {
	console.log( JSON.stringify( { success: false, error: 'usage: render-svg.js <svg> <png> <width> <height>' } ) );
	process.exit( 1 );
}

const [ input, output, widthArg, heightArg ] = args;
const width = parseInt( widthArg, 10 );
const height = parseInt( heightArg, 10 );

if ( ! fs.existsSync( input ) ) {
	console.log( JSON.stringify( { success: false, error: 'input not found: ' + input } ) );
	process.exit( 2 );
}

try {
	const svg = fs.readFileSync( input );

	const resvg = new Resvg( svg, {
		fitTo: { mode: 'width', value: width },
		background: 'rgba(0,0,0,0)',
	} );

	const rendered = resvg.render();
	const png = rendered.asPng();

	fs.writeFileSync( output, png );

	let actualWidth = rendered.width;
	let actualHeight = rendered.height;

	console.log(
		JSON.stringify( {
			success: true,
			width: actualWidth,
			height: actualHeight,
			target_width: width,
			target_height: height,
			bytes: png.length,
			exact: actualWidth === width && actualHeight === height,
		} )
	);
} catch ( error ) {
	console.log( JSON.stringify( { success: false, error: error.message } ) );
	process.exit( 3 );
}
