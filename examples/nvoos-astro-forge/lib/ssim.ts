// SPDX-License-Identifier: MIT
/**
 * @fileoverview Dependency-free SSIM over two PNG crops (Proposal 230 §3.1).
 *
 * The parity loop's math gate: a band's source crop and built crop are compared
 * structurally (Structural Similarity, Wang et al. 2004) rather than by pixel
 * difference. SSIM is the industry-standard perceptual metric for visual
 * regression because a 2px font shift or a JPEG re-compression does not tank
 * the score the way a raw pixel count does.
 *
 * No third-party dependency: the PNG is decoded here (IHDR + IDAT + zlib
 * inflate through Node's built-in zlib), converted to 8-bit grayscale, and
 * compared over an 8x8 sliding window with the standard constants.
 */

import { inflateSync } from 'node:zlib';

export interface GrayImage {
	width: number;
	height: number;
	data: Uint8Array;
}

export interface SsimResult {
	score: number;
	windows: number;
	width: number;
	height: number;
}

const WINDOW = 8;
const C1 = ( 0.01 * 255 ) ** 2;
const C2 = ( 0.03 * 255 ) ** 2;

export const SSIM_PASS = 0.85;

interface PngInfo {
	width: number;
	height: number;
	bitDepth: number;
	colorType: number;
	interlace: number;
}

function parseIhdr( bytes: Uint8Array ): PngInfo | undefined {
	if ( bytes.length < 33 ) {
		return undefined;
	}
	const tag = String.fromCharCode( bytes[ 12 ], bytes[ 13 ], bytes[ 14 ], bytes[ 15 ] );
	if ( tag !== 'IHDR' ) {
		return undefined;
	}
	const view = new DataView( bytes.buffer, bytes.byteOffset, bytes.byteLength );
	return {
		width: view.getUint32( 16 ),
		height: view.getUint32( 20 ),
		bitDepth: bytes[ 24 ],
		colorType: bytes[ 25 ],
		interlace: bytes[ 28 ],
	};
}

function idatPayload( bytes: Uint8Array ): Uint8Array {
	const parts: Uint8Array[] = [];
	let offset = 8;
	const view = new DataView( bytes.buffer, bytes.byteOffset, bytes.byteLength );
	while ( offset + 8 <= bytes.length ) {
		const length = view.getUint32( offset );
		const tag = String.fromCharCode( bytes[ offset + 4 ], bytes[ offset + 5 ], bytes[ offset + 6 ], bytes[ offset + 7 ] );
		const dataStart = offset + 8;
		if ( dataStart + length > bytes.length ) {
			break;
		}
		if ( tag === 'IDAT' ) {
			parts.push( bytes.subarray( dataStart, dataStart + length ) );
		}
		offset = dataStart + length + 4;
		if ( tag === 'IEND' ) {
			break;
		}
	}
	const total = parts.reduce( ( sum, part ) => sum + part.length, 0 );
	const out = new Uint8Array( total );
	let cursor = 0;
	for ( const part of parts ) {
		out.set( part, cursor );
		cursor += part.length;
	}
	return out;
}

function channelsOf( colorType: number ): number | undefined {
	switch ( colorType ) {
		case 0:
			return 1;
		case 2:
			return 3;
		case 4:
			return 2;
		case 6:
			return 4;
		default:
			return undefined;
	}
}

function paeth( a: number, b: number, c: number ): number {
	const p = a + b - c;
	const pa = Math.abs( p - a );
	const pb = Math.abs( p - b );
	const pc = Math.abs( p - c );
	if ( pa <= pb && pa <= pc ) {
		return a;
	}
	return pb <= pc ? b : c;
}

export function decodePng( bytes: Uint8Array ): GrayImage | undefined {
	const info = parseIhdr( bytes );
	if ( ! info || info.bitDepth !== 8 || info.interlace !== 0 ) {
		return undefined;
	}
	const channels = channelsOf( info.colorType );
	if ( ! channels ) {
		return undefined;
	}
	const { width, height } = info;
	if ( width <= 0 || height <= 0 ) {
		return undefined;
	}
	let inflated: Uint8Array;
	try {
		inflated = new Uint8Array( inflateSync( idatPayload( bytes ) ) );
	} catch {
		return undefined;
	}
	const stride = width * channels;
	const expected = height * ( stride + 1 );
	if ( inflated.length < expected ) {
		return undefined;
	}
	const raw = new Uint8Array( height * stride );
	let pos = 0;
	for ( let y = 0; y < height; y += 1 ) {
		const filter = inflated[ pos ];
		const rowStart = pos + 1;
		pos = rowStart + stride;
		for ( let x = 0; x < stride; x += 1 ) {
			const value = inflated[ rowStart + x ];
			const left = x >= channels ? raw[ y * stride + x - channels ] : 0;
			const up = y > 0 ? raw[ ( y - 1 ) * stride + x ] : 0;
			const upLeft = y > 0 && x >= channels ? raw[ ( y - 1 ) * stride + x - channels ] : 0;
			let out: number;
			switch ( filter ) {
				case 1:
					out = value + left;
					break;
				case 2:
					out = value + up;
					break;
				case 3:
					out = value + Math.floor( ( left + up ) / 2 );
					break;
				case 4:
					out = value + paeth( left, up, upLeft );
					break;
				default:
					out = value;
			}
			raw[ y * stride + x ] = out & 0xff;
		}
	}
	const gray = new Uint8Array( width * height );
	for ( let y = 0; y < height; y += 1 ) {
		for ( let x = 0; x < width; x += 1 ) {
			const at = y * stride + x * channels;
			const lum = channels >= 3
				? 0.299 * raw[ at ] + 0.587 * raw[ at + 1 ] + 0.114 * raw[ at + 2 ]
				: raw[ at ];
			gray[ y * width + x ] = Math.round( lum );
		}
	}
	return { width, height, data: gray };
}

export function ssim( a: GrayImage, b: GrayImage ): SsimResult | undefined {
	const width = Math.min( a.width, b.width );
	const height = Math.min( a.height, b.height );
	if ( width < WINDOW || height < WINDOW ) {
		return undefined;
	}
	let total = 0;
	let windows = 0;
	for ( let y = 0; y + WINDOW <= height; y += WINDOW ) {
		for ( let x = 0; x + WINDOW <= width; x += WINDOW ) {
			let sumA = 0;
			let sumB = 0;
			let sumAA = 0;
			let sumBB = 0;
			let sumAB = 0;
			for ( let dy = 0; dy < WINDOW; dy += 1 ) {
				const rowA = ( y + dy ) * a.width + x;
				const rowB = ( y + dy ) * b.width + x;
				for ( let dx = 0; dx < WINDOW; dx += 1 ) {
					const va = a.data[ rowA + dx ];
					const vb = b.data[ rowB + dx ];
					sumA += va;
					sumB += vb;
					sumAA += va * va;
					sumBB += vb * vb;
					sumAB += va * vb;
				}
			}
			const n = WINDOW * WINDOW;
			const meanA = sumA / n;
			const meanB = sumB / n;
			const varA = sumAA / n - meanA * meanA;
			const varB = sumBB / n - meanB * meanB;
			const cov = sumAB / n - meanA * meanB;
			const numerator = ( 2 * meanA * meanB + C1 ) * ( 2 * cov + C2 );
			const denominator = ( meanA * meanA + meanB * meanB + C1 ) * ( varA + varB + C2 );
			total += denominator === 0 ? 1 : numerator / denominator;
			windows += 1;
		}
	}
	if ( windows === 0 ) {
		return undefined;
	}
	return { score: total / windows, windows, width, height };
}

export function ssimPng( a: Uint8Array, b: Uint8Array ): SsimResult | undefined {
	const left = decodePng( a );
	const right = decodePng( b );
	if ( ! left || ! right ) {
		return undefined;
	}
	return ssim( left, right );
}
