// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Konva stage for the canvas document.
 *
 * Renders layers in z-order with zoom, pan, mask painting and selection hit-testing.
 */

import { useEffect, useState } from 'react';
import { Stage, Layer, Image as KonvaImage, Text, Rect, Group, Line } from 'react-konva';
import type Konva from 'konva';
import type { CanvasDocument, CanvasLayer } from './document';
import type { Point, Rect as MaskRect } from './mask';

const STAGE_WIDTH = 900;
const STAGE_HEIGHT = 600;

export type MaskTool = 'rect' | 'brush' | 'lasso';

interface CanvasStageProps {
	document: CanvasDocument;
	selectedId: string | null;
	maskMode: boolean;
	maskTool: MaskTool;
	maskRect: MaskRect | null;
	maskPoints: Point[];
	brushSize: number;
	compareUrl: string;
	zoom: number;
	pan: Point;
	onZoomChange: ( zoom: number ) => void;
	onPanChange: ( pan: Point ) => void;
	onSelect: ( id: string ) => void;
	onMove: ( id: string, x: number, y: number ) => void;
	onMaskStart: ( x: number, y: number ) => void;
	onMaskMove: ( x: number, y: number ) => void;
	onMaskEnd: () => void;
}

function useImage( url?: string ): HTMLImageElement | null {
	const [ image, setImage ] = useState< HTMLImageElement | null >( null );

	useEffect( () => {
		if ( ! url ) {
			setImage( null );
			return;
		}

		const next = new window.Image();
		next.crossOrigin = 'anonymous';
		next.onload = () => setImage( next );
		next.onerror = () => setImage( null );
		next.src = url;

		return () => {
			next.onload = null;
			next.onerror = null;
		};
	}, [ url ] );

	return image;
}

interface RasterNodeProps {
	layer: CanvasLayer;
	scale: number;
	selected: boolean;
	listening: boolean;
	onSelect: () => void;
	onMove: ( x: number, y: number ) => void;
}

function RasterNode( { layer, scale, selected, listening, onSelect, onMove }: RasterNodeProps ) {
	const image = useImage( layer.source?.url );

	if ( ! image ) {
		return null;
	}

	const x = layer.transform.x * scale;
	const y = layer.transform.y * scale;
	const width = image.naturalWidth * layer.transform.scale * scale;
	const height = image.naturalHeight * layer.transform.scale * scale;

	return (
		<Group listening={ listening } onClick={ onSelect } onTap={ onSelect }>
			<KonvaImage
				image={ image }
				x={ x }
				y={ y }
				width={ width }
				height={ height }
				rotation={ layer.transform.rotation }
				opacity={ layer.opacity }
				draggable={ selected && ! layer.locked }
				onDragEnd={ ( event: Konva.KonvaEventObject< DragEvent > ) => {
					onMove( event.target.x() / scale, event.target.y() / scale );
				} }
			/>
			{ selected && (
				<Rect
					x={ x }
					y={ y }
					width={ width }
					height={ height }
					stroke="#C86D49"
					strokeWidth={ 2 }
					listening={ false }
				/>
			) }
		</Group>
	);
}

interface TextNodeProps {
	layer: CanvasLayer;
	scale: number;
	selected: boolean;
	listening: boolean;
	onSelect: () => void;
	onMove: ( x: number, y: number ) => void;
}

function TextNode( { layer, scale, selected, listening, onSelect, onMove }: TextNodeProps ) {
	const text = layer.text;

	if ( ! text ) {
		return null;
	}

	return (
		<Text
			text={ text.content }
			x={ layer.transform.x * scale }
			y={ layer.transform.y * scale }
			fontSize={ text.size * layer.transform.scale * scale }
			fill={ text.color }
			fontFamily={ text.font }
			align={ text.align }
			rotation={ layer.transform.rotation }
			opacity={ layer.opacity }
			listening={ listening }
			draggable={ selected && ! layer.locked }
			onClick={ onSelect }
			onTap={ onSelect }
			onDragEnd={ ( event: Konva.KonvaEventObject< DragEvent > ) => {
				onMove( event.target.x() / scale, event.target.y() / scale );
			} }
		/>
	);
}

function isTypingTarget( target: EventTarget | null ): boolean {
	const element = target as HTMLElement | null;

	return Boolean(
		element &&
			( element.tagName === 'INPUT' ||
				element.tagName === 'TEXTAREA' ||
				element.tagName === 'SELECT' ||
				element.isContentEditable )
	);
}

export function CanvasStage( {
	document,
	selectedId,
	maskMode,
	maskTool,
	maskRect,
	maskPoints,
	brushSize,
	compareUrl,
	zoom,
	pan,
	onZoomChange,
	onPanChange,
	onSelect,
	onMove,
	onMaskStart,
	onMaskMove,
	onMaskEnd,
}: CanvasStageProps ) {
	const fitScale = Math.min( STAGE_WIDTH / document.canvas.width, STAGE_HEIGHT / document.canvas.height, 1 );
	const scale = fitScale * zoom;
	const compareImage = useImage( compareUrl );
	const [ spacePressed, setSpacePressed ] = useState( false );

	useEffect( () => {
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( event.code === 'Space' && ! isTypingTarget( event.target ) ) {
				event.preventDefault();
				setSpacePressed( true );
			}
		};
		const onKeyUp = ( event: KeyboardEvent ) => {
			if ( event.code === 'Space' ) {
				setSpacePressed( false );
			}
		};

		window.addEventListener( 'keydown', onKeyDown );
		window.addEventListener( 'keyup', onKeyUp );

		return () => {
			window.removeEventListener( 'keydown', onKeyDown );
			window.removeEventListener( 'keyup', onKeyUp );
		};
	}, [] );

	const handlePointer = ( event: Konva.KonvaEventObject< MouseEvent > ): Point | null => {
		const stage = event.target.getStage();
		const pointer = stage?.getPointerPosition();

		return pointer
			? { x: ( pointer.x - pan.x ) / scale, y: ( pointer.y - pan.y ) / scale }
			: null;
	};

	const flatPoints = maskPoints.flatMap( ( point ) => [ point.x * scale, point.y * scale ] );

	return (
		<Stage
			width={ STAGE_WIDTH }
			height={ STAGE_HEIGHT }
			x={ pan.x }
			y={ pan.y }
			draggable={ spacePressed }
			onDragEnd={ ( event ) => {
				if ( event.target === event.target.getStage() ) {
					onPanChange( { x: event.target.x(), y: event.target.y() } );
				}
			} }
			onWheel={ ( event ) => {
				event.evt.preventDefault();
				const stage = event.target.getStage();
				const pointer = stage?.getPointerPosition();

				if ( ! pointer ) {
					return;
				}

				const direction = event.evt.deltaY < 0 ? 1 : -1;
				const nextZoom = Math.max( 0.1, Math.min( 8, direction > 0 ? zoom * 1.1 : zoom / 1.1 ) );
				const content = { x: ( pointer.x - pan.x ) / scale, y: ( pointer.y - pan.y ) / scale };
				const nextScale = fitScale * nextZoom;

				onPanChange( { x: pointer.x - content.x * nextScale, y: pointer.y - content.y * nextScale } );
				onZoomChange( nextZoom );
			} }
			onMouseDown={ ( event ) => {
				if ( ! maskMode ) {
					return;
				}

				const point = handlePointer( event );

				if ( point ) {
					onMaskStart( point.x, point.y );
				}
			} }
			onMouseMove={ ( event ) => {
				if ( ! maskMode ) {
					return;
				}

				const point = handlePointer( event );

				if ( point ) {
					onMaskMove( point.x, point.y );
				}
			} }
			onMouseUp={ () => {
				if ( maskMode ) {
					onMaskEnd();
				}
			} }
			onMouseLeave={ () => {
				if ( maskMode && maskTool !== 'rect' ) {
					onMaskEnd();
				}
			} }
			style={ { cursor: maskMode ? 'crosshair' : spacePressed ? 'grab' : 'default' } }
		>
			<Layer listening={ ! maskMode }>
				<Rect
					x={ 0 }
					y={ 0 }
					width={ document.canvas.width * scale }
					height={ document.canvas.height * scale }
					fill={ 'opaque' === document.canvas.background ? '#ffffff' : undefined }
					stroke="#dcdcde"
					strokeWidth={ 1 }
					listening={ false }
				/>
				{ document.layers
					.filter( ( layer ) => layer.visible )
					.map( ( layer ) => {
						if ( layer.type === 'raster' ) {
							return (
								<RasterNode
									key={ layer.id }
									layer={ layer }
									scale={ scale }
									selected={ layer.id === selectedId }
									listening={ ! maskMode }
									onSelect={ () => onSelect( layer.id ) }
									onMove={ ( x, y ) => onMove( layer.id, x, y ) }
								/>
							);
						}

						if ( layer.type === 'text' ) {
							return (
								<TextNode
									key={ layer.id }
									layer={ layer }
									scale={ scale }
									selected={ layer.id === selectedId }
									listening={ ! maskMode }
									onSelect={ () => onSelect( layer.id ) }
									onMove={ ( x, y ) => onMove( layer.id, x, y ) }
								/>
							);
						}

						return null;
					} ) }
			</Layer>
			{ compareImage && (
				<Layer listening={ false } opacity={ 0.5 }>
					<KonvaImage
						image={ compareImage }
						x={ 0 }
						y={ 0 }
						width={ document.canvas.width * scale }
						height={ document.canvas.height * scale }
					/>
				</Layer>
			) }
			{ maskMode && maskRect && maskTool === 'rect' && (
				<Layer listening={ false }>
					<Rect
						x={ maskRect.x * scale }
						y={ maskRect.y * scale }
						width={ maskRect.width * scale }
						height={ maskRect.height * scale }
						fill="rgba(255, 255, 255, 0.35)"
						stroke="#ffffff"
						strokeWidth={ 1 }
						dash={ [ 4, 4 ] }
					/>
				</Layer>
			) }
			{ maskMode && maskTool !== 'rect' && maskPoints.length > 0 && (
				<Layer listening={ false }>
					<Line
						points={ flatPoints }
						stroke="#ffffff"
						strokeWidth={ maskTool === 'brush' ? Math.max( 1, brushSize * scale ) : 2 }
						lineCap="round"
						lineJoin="round"
						closed={ maskTool === 'lasso' }
						fill={ maskTool === 'lasso' ? 'rgba(255, 255, 255, 0.35)' : undefined }
						tension={ maskTool === 'brush' ? 0.4 : 0 }
					/>
				</Layer>
			) }
		</Stage>
	);
}
