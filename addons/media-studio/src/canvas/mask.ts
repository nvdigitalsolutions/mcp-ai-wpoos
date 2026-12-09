// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Binary mask helpers for hard-mask edits.
 *
 * White pixels are editable and black pixels preserved; the mask must match the base image's EXIF-oriented dimensions exactly.
 */

export interface Rect {
	x: number;
	y: number;
	width: number;
	height: number;
}

export interface Point {
	x: number;
	y: number;
}

export function clearMask( canvas: HTMLCanvasElement ): void {
	const context = canvas.getContext( '2d' );

	if ( ! context ) {
		return;
	}

	context.fillStyle = '#000000';
	context.fillRect( 0, 0, canvas.width, canvas.height );
}

export function createMaskCanvas( width: number, height: number ): HTMLCanvasElement {
	const canvas = document.createElement( 'canvas' );
	canvas.width = Math.max( 1, Math.round( width ) );
	canvas.height = Math.max( 1, Math.round( height ) );

	const context = canvas.getContext( '2d' );

	if ( context ) {
		context.fillStyle = '#000000';
		context.fillRect( 0, 0, canvas.width, canvas.height );
	}

	return canvas;
}

export function normaliseRect( startX: number, startY: number, endX: number, endY: number ): Rect {
	const x = Math.min( startX, endX );
	const y = Math.min( startY, endY );

	return {
		x: Math.round( x ),
		y: Math.round( y ),
		width: Math.max( 1, Math.round( Math.abs( endX - startX ) ) ),
		height: Math.max( 1, Math.round( Math.abs( endY - startY ) ) ),
	};
}

export function drawRectMask( canvas: HTMLCanvasElement, rect: Rect ): void {
	const context = canvas.getContext( '2d' );

	if ( ! context ) {
		return;
	}

	context.fillStyle = '#000000';
	context.fillRect( 0, 0, canvas.width, canvas.height );
	context.fillStyle = '#FFFFFF';
	context.fillRect( rect.x, rect.y, rect.width, rect.height );
}

export function invertMask( canvas: HTMLCanvasElement ): void {
	const context = canvas.getContext( '2d' );

	if ( ! context ) {
		return;
	}

	const image = context.getImageData( 0, 0, canvas.width, canvas.height );
	const data = image.data;

	for ( let index = 0; index < data.length; index += 4 ) {
		data[ index ] = 255 - data[ index ];
		data[ index + 1 ] = 255 - data[ index + 1 ];
		data[ index + 2 ] = 255 - data[ index + 2 ];
		data[ index + 3 ] = 255;
	}

	context.putImageData( image, 0, 0 );
}

export function exportMaskDataUrl( canvas: HTMLCanvasElement ): string {
	return canvas.toDataURL( 'image/png' );
}

/**
 * Paint a freehand brush stroke. White edits, black erases.
 */
export function drawBrushMask(
	canvas: HTMLCanvasElement,
	points: Point[],
	brushSize = 40,
	erase = false
): void {
	const context = canvas.getContext( '2d' );

	if ( ! context || points.length === 0 ) {
		return;
	}

	context.fillStyle = erase ? '#000000' : '#FFFFFF';
	context.strokeStyle = erase ? '#000000' : '#FFFFFF';
	context.lineWidth = Math.max( 1, brushSize );
	context.lineCap = 'round';
	context.lineJoin = 'round';
	context.beginPath();
	context.moveTo( points[ 0 ].x, points[ 0 ].y );

	for ( let index = 1; index < points.length; index += 1 ) {
		context.lineTo( points[ index ].x, points[ index ].y );
	}

	context.stroke();

	if ( points.length === 1 ) {
		context.beginPath();
		context.arc( points[ 0 ].x, points[ 0 ].y, Math.max( 1, brushSize ) / 2, 0, Math.PI * 2 );
		context.fill();
	}
}

/**
 * Fill a freehand lasso polygon. Fewer than three points is a no-op.
 */
export function drawLassoMask( canvas: HTMLCanvasElement, points: Point[] ): void {
	const context = canvas.getContext( '2d' );

	if ( ! context || points.length < 3 ) {
		return;
	}

	context.fillStyle = '#FFFFFF';
	context.beginPath();
	context.moveTo( points[ 0 ].x, points[ 0 ].y );

	for ( let index = 1; index < points.length; index += 1 ) {
		context.lineTo( points[ index ].x, points[ index ].y );
	}

	context.closePath();
	context.fill();
}

export function pointsToSvgPath( points: Point[], close = false ): string {
	if ( points.length === 0 ) {
		return '';
	}

	const commands = points.map( ( point, index ) => `${ index === 0 ? 'M' : 'L' }${ point.x } ${ point.y }` );

	return `${ commands.join( ' ' ) }${ close ? ' Z' : '' }`;
}

export function maskHasWhitePixel( canvas: HTMLCanvasElement ): boolean {
	const context = canvas.getContext( '2d' );

	if ( ! context ) {
		return false;
	}

	const image = context.getImageData( 0, 0, canvas.width, canvas.height );
	const data = image.data;

	for ( let index = 0; index < data.length; index += 4 ) {
		if ( data[ index ] > 127 ) {
			return true;
		}
	}

	return false;
}

export function imageSize( url: string ): Promise< { width: number; height: number } > {
	return new Promise( ( resolve, reject ) => {
		const image = new window.Image();
		image.crossOrigin = 'anonymous';
		image.onload = () => resolve( { width: image.naturalWidth, height: image.naturalHeight } );
		image.onerror = () => reject( new Error( 'Image could not be loaded.' ) );
		image.src = url;
	} );
}
