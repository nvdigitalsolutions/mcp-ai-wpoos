// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * NV oOS Media Studio — Media Player mode.
 *
 * Native <video>/<audio> playback for the URL you supply. HLS manifests are
 * played with the locally bundled hls.js library (or the browser's native HLS
 * support). No third-party player SDK is loaded and no analytics or telemetry
 * is sent.
 *
 * Controls: Play/Pause · Seek slider · Volume · Mute · Duration display.
 *
 * @since 0.1.0
 */

import { __ } from '@wordpress/i18n';
import { useCallback, useEffect, useRef, useState } from 'react';
import Hls from 'hls.js';

const AUDIO_EXTENSIONS = /\.(m4a|m4b|mp4a|mpga|mp2|mp2a|mp3|m2a|m3a|wav|weba|aac|oga|spx|flac|opus)($|\?)/i;
const HLS_EXTENSIONS = /\.(m3u8)($|\?)/i;

interface MediaPlayerProps {
	src?: string;
	toolkit?: string;
}

export function MediaPlayer( { src, toolkit }: MediaPlayerProps ) {
	const [ playing, setPlaying ] = useState( false );
	const [ played, setPlayed ] = useState( 0 );
	const [ seeking, setSeeking ] = useState( false );
	const [ duration, setDuration ] = useState( 0 );
	const [ volume, setVolume ] = useState( 0.8 );
	const [ muted, setMuted ] = useState( false );
	const [ ready, setReady ] = useState( false );
	const mediaRef = useRef< HTMLMediaElement | null >( null );

	const isAudio = Boolean( src && AUDIO_EXTENSIONS.test( src ) );
	const isHls = Boolean( src && HLS_EXTENSIONS.test( src ) );

	// Attach the source. HLS uses hls.js when the browser cannot play it
	// natively; everything else is a plain media URL.
	useEffect( () => {
		const media = mediaRef.current;

		if ( ! media || ! src ) {
			return undefined;
		}

		let hls: Hls | null = null;

		if ( isHls ) {
			const nativeHls = media.canPlayType( 'application/vnd.apple.mpegurl' ) !== '';

			if ( ! nativeHls && Hls.isSupported() ) {
				hls = new Hls();
				hls.loadSource( src );
				hls.attachMedia( media );
			} else {
				media.src = src;
			}
		} else {
			media.src = src;
		}

		return () => {
			if ( hls ) {
				hls.destroy();
			}
		};
	}, [ src, isHls ] );

	// Keep the element in sync with the custom controls.
	useEffect( () => {
		const media = mediaRef.current;

		if ( ! media ) {
			return;
		}

		if ( playing && media.paused ) {
			const promise = media.play();

			if ( promise && typeof promise.catch === 'function' ) {
				promise.catch( () => setPlaying( false ) );
			}
		} else if ( ! playing && ! media.paused ) {
			media.pause();
		}
	}, [ playing, ready ] );

	useEffect( () => {
		const media = mediaRef.current;

		if ( ! media ) {
			return;
		}

		media.volume = volume;
		media.muted = muted;
	}, [ volume, muted ] );

	const handleLoadedMetadata = useCallback( () => {
		const media = mediaRef.current;

		if ( ! media ) {
			return;
		}

		setDuration( Number.isFinite( media.duration ) ? media.duration : 0 );
		setReady( true );
	}, [] );

	const handleTimeUpdate = useCallback( () => {
		const media = mediaRef.current;

		if ( ! media || seeking ) {
			return;
		}

		setPlayed( media.duration > 0 ? media.currentTime / media.duration : 0 );
	}, [ seeking ] );

	const handleSeekMouseDown = () => setSeeking( true );

	const handleSeekChange = ( e: React.ChangeEvent< HTMLInputElement > ) =>
		setPlayed( parseFloat( e.target.value ) );

	const handleSeekMouseUp = ( e: React.MouseEvent< HTMLInputElement > ) => {
		setSeeking( false );

		const media = mediaRef.current;
		const fraction = parseFloat( ( e.target as HTMLInputElement ).value );

		if ( media && media.duration > 0 ) {
			media.currentTime = fraction * media.duration;
		}
	};

	const formatTime = ( seconds: number ) => {
		const safe = Number.isFinite( seconds ) ? Math.max( 0, seconds ) : 0;
		const m = Math.floor( safe / 60 );
		const s = Math.floor( safe % 60 );

		return `${ m }:${ String( s ).padStart( 2, '0' ) }`;
	};

	const mediaEvents = {
		onLoadedMetadata: handleLoadedMetadata,
		onTimeUpdate: handleTimeUpdate,
		onEnded: () => setPlaying( false ),
		onPlay: () => setPlaying( true ),
		onPause: () => setPlaying( false ),
	};

	if ( ! src ) {
		return (
			<div className="nvoos-ms-empty-state">
				<p>
					Pass a <code>src</code> URL (MP4, WebM, MP3, WAV, HLS…) via the
					shortcode to load the player.
				</p>
				{ toolkit && <p className="nvoos-ms-toolkit-label">{ __( 'Toolkit: ', 'nvoos-media-studio' ) }{ toolkit }</p> }
			</div>
		);
	}

	return (
		<div className="nvoos-ms-media-player">
			<div className="nvoos-ms-player-wrapper">
				{ isAudio ? (
					// eslint-disable-next-line jsx-a11y/media-has-caption -- User-supplied audio; captions are not available for arbitrary sources.
					<audio
						ref={ ( el ) => {
							mediaRef.current = el;
						} }
						className="nvoos-ms-media-el"
						preload="metadata"
						{ ...mediaEvents }
					/>
				) : (
					// eslint-disable-next-line jsx-a11y/media-has-caption -- User-supplied video; captions are not available for arbitrary sources.
					<video
						ref={ ( el ) => {
							mediaRef.current = el;
						} }
						className="nvoos-ms-media-el"
						playsInline
						preload="metadata"
						{ ...mediaEvents }
					/>
				) }
			</div>
			<div
				className={ 'nvoos-ms-player-controls' + ( ! ready ? ' nvoos-ms-player-controls--loading' : '' ) }
				role="group"
				aria-label={ __( 'Player controls', 'nvoos-media-studio' ) }
			>
				<button
					type="button"
					className="nvoos-ms-toolbar-btn"
					onClick={ () => setPlaying( ( p ) => ! p ) }
					aria-label={ playing ? __( 'Pause', 'nvoos-media-studio' ) : __( 'Play', 'nvoos-media-studio' ) }
					disabled={ ! ready }
				>
					{ playing ? '⏸' : '▶' }
				</button>
				<input
					type="range"
					className="nvoos-ms-seek"
					min={ 0 }
					max={ 1 }
					step={ 0.001 }
					value={ played }
					onMouseDown={ handleSeekMouseDown }
					onChange={ handleSeekChange }
					onMouseUp={ handleSeekMouseUp }
					aria-label={ __( 'Seek', 'nvoos-media-studio' ) }
					disabled={ ! ready }
				/>
				<span className="nvoos-ms-time" aria-live="off">
					{ formatTime( played * duration ) } / { formatTime( duration ) }
				</span>
				<button
					type="button"
					className={ 'nvoos-ms-toolbar-btn' + ( muted ? ' nvoos-ms-toolbar-btn--active' : '' ) }
					onClick={ () => setMuted( ( m ) => ! m ) }
					aria-pressed={ muted }
					aria-label={ muted ? __( 'Unmute', 'nvoos-media-studio' ) : __( 'Mute', 'nvoos-media-studio' ) }
				>
					{ muted ? '🔇' : '🔊' }
				</button>
				<input
					type="range"
					className="nvoos-ms-volume"
					min={ 0 }
					max={ 1 }
					step={ 0.05 }
					value={ volume }
					onChange={ ( e ) => setVolume( parseFloat( e.target.value ) ) }
					aria-label={ __( 'Volume', 'nvoos-media-studio' ) }
				/>
			</div>
		</div>
	);
}
