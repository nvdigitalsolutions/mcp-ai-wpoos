#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview
 * NV oOS — Capture Session Assembler
 *
 * Turns a folder recorded by NV oOS Cognition's Capture Studio into a
 * publish-ready MP4. The app writes the session; this script does the encoding,
 * because the desktop app is deliberately encoder-free (no bundled FFmpeg —
 * see Proposal 071/175).
 *
 * Session contract (`nvoos.capture.session/1`):
 *
 *   <session-dir>/
 *     session.json          manifest (see docs/project/proposals/175-…)
 *     audio.wav             mono 16-bit PCM
 *     frames/               frame-000000.jpg, frame-000001.jpg, …
 *     frames.jsonl          optional; one {"file","t_ms"} per line
 *
 * Two frame modes are supported:
 *
 *   constant  a fixed frame rate (`-framerate N -i frame-%06d.jpg`)
 *   timeline  variable timing from frames.jsonl via the concat demuxer.
 *             This is what a "capture only when the screen changes" session
 *             produces, and it is 5–10× smaller than constant-rate footage
 *             for typical tutorial material (static screens between actions).
 *
 * Usage:
 *   node bin/assemble-capture-session.mjs <session-dir>
 *   node bin/assemble-capture-session.mjs <session-dir> --out clip.mp4
 *   node bin/assemble-capture-session.mjs <session-dir> --fps 15 --width 1920
 *   node bin/assemble-capture-session.mjs <session-dir> --prune-frames
 *   node bin/assemble-capture-session.mjs <session-dir> --dry-run
 *   node bin/assemble-capture-session.mjs --self-test
 *
 * Requires FFmpeg + ffprobe on PATH.
 */

import fs from 'node:fs';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { pathToFileURL } from 'node:url';

// ── Contract ──────────────────────────────────────────────────

const SCHEMA_PREFIX = 'nvoos.capture.session/';
const DEFAULT_FPS = 12;
const DEFAULT_WIDTH = 1920;
const DEFAULT_CRF = 20;
const DEFAULT_TAIL_MS = 1000;

// ── Manifest ──────────────────────────────────────────────────

/**
 * Read and minimally validate a session manifest.
 *
 * @param {string} sessionDir
 * @returns {{ manifest: object, audioPath: string|null, framesDir: string }}
 */
function readSession(sessionDir) {
	const manifestPath = path.join(sessionDir, 'session.json');
	if (!fs.existsSync(manifestPath)) {
		throw new Error(`session.json not found in ${sessionDir}`);
	}

	const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf-8'));

	if (typeof manifest.schema !== 'string' || !manifest.schema.startsWith(SCHEMA_PREFIX)) {
		throw new Error(
			`unsupported session schema "${manifest.schema}" (expected ${SCHEMA_PREFIX}1)`
		);
	}

	if (manifest.audio && manifest.audio.file) {
		const audioPath = path.join(sessionDir, manifest.audio.file);
		if (!fs.existsSync(audioPath)) {
			throw new Error(`audio file referenced by manifest is missing: ${audioPath}`);
		}
	}

	const framesDir = path.join(sessionDir, (manifest.video && manifest.video.dir) || 'frames');
	if (!fs.existsSync(framesDir)) {
		throw new Error(`frames directory missing: ${framesDir}`);
	}

	return {
		manifest,
		audioPath: manifest.audio && manifest.audio.file
			? path.join(sessionDir, manifest.audio.file)
			: null,
		framesDir,
	};
}

/**
 * Read the optional per-frame timeline.
 *
 * @param {string} framesDir
 * @returns {{ file: string, t_ms: number }[]|null}
 */
function readTimeline(framesDir) {
	const timelinePath = path.join(framesDir, '..', 'frames.jsonl');
	if (!fs.existsSync(timelinePath)) {
		return null;
	}

	const entries = fs
		.readFileSync(timelinePath, 'utf-8')
		.split('\n')
		.map((line) => line.trim())
		.filter(Boolean)
		.map((line, index) => {
			const parsed = JSON.parse(line);
			if (typeof parsed.file !== 'string' || typeof parsed.t_ms !== 'number') {
				throw new Error(`frames.jsonl line ${index + 1} needs {file, t_ms}`);
			}
			return { file: parsed.file, t_ms: parsed.t_ms };
		});

	return entries.length > 0 ? entries : null;
}

// ── Timeline maths (pure, self-tested) ────────────────────────

/**
 * Convert absolute frame timestamps into concat-demuxer durations.
 *
 * Each frame is displayed until the next one starts. The final frame is held
 * for `tailMs` (or until `totalMs`, whichever is longer), so the last action
 * is not cut off mid-transition.
 *
 * @param {{ t_ms: number }[]} entries
 * @param {number} [totalMs=0]
 * @param {number} [tailMs=DEFAULT_TAIL_MS]
 * @returns {number[]} Duration per frame, in milliseconds.
 */
export function frameDurations(entries, totalMs = 0, tailMs = DEFAULT_TAIL_MS) {
	if (entries.length === 0) {
		return [];
	}

	const durations = [];

	for (let i = 0; i < entries.length; i++) {
		const start = entries[i].t_ms;
		const next = i + 1 < entries.length ? entries[i + 1].t_ms : null;
		const end = next !== null ? next : Math.max(totalMs, start + tailMs);
		durations.push(Math.max(1, Math.round(end - start)));
	}

	return durations;
}

/**
 * Build the ffmpeg concat-demuxer file body.
 *
 * Entries MUST be bare filenames relative to the list file's directory.
 * Absolute Windows paths inside single quotes make the demuxer mis-parse the
 * `duration` directives (measured: every hold but the first was lost).
 *
 * @param {{ file: string }[]} entries
 * @param {number[]} durationsMs
 * @returns {string}
 */
export function concatFileBody(entries, durationsMs) {
	const lines = [];
	for (let i = 0; i < entries.length; i++) {
		lines.push(`file '${path.basename(entries[i].file).replace(/'/g, "'\\''")}'`);
		lines.push(`duration ${(durationsMs[i] / 1000).toFixed(3)}`);
	}
	// The concat demuxer ignores the final `duration` unless another file
	// follows it; repeating the last frame anchors the last hold.
	if (entries.length > 0) {
		lines.push(`file '${path.basename(entries[entries.length - 1].file).replace(/'/g, "'\\''")}'`);
	}
	return lines.join('\n') + '\n';
}

// ── ffmpeg ────────────────────────────────────────────────────

/**
 * Build the ffmpeg argument list for a session.
 *
 * @param {object} options
 * @returns {string[]}
 */
export function buildFfmpegArgs(options) {
	const {
		framesDir,
		audioPath,
		outputPath,
		mode,
		fps,
		width,
		crf,
		pattern,
		durationsMs = [],
		entries = [],
		manifest = {},
		concatPath,
	} = options;

	const args = ['-y'];

	if (mode === 'timeline') {
		if (!concatPath) {
			throw new Error('timeline mode needs concatPath');
		}
		// `-fps_mode vfr` (added on the output side below) is required: the
		// concat demuxer emits per-entry durations, and the default CFR
		// conversion silently resamples them.
		args.push('-f', 'concat', '-safe', '0', '-i', concatPath);
	} else {
		const resolvedPattern = pattern || 'frame-%06d.jpg';
		args.push('-framerate', String(fps), '-i', path.join(framesDir, resolvedPattern));
	}

	if (audioPath) {
		args.push('-i', audioPath);
	}

	// Downscale only when the source is wider than requested; never upscale.
	const sourceWidth = manifest.video && manifest.video.width;
	const scaleWidth = sourceWidth && sourceWidth <= width ? sourceWidth : width;
	const videoFilter = `scale=${scaleWidth}:-2:flags=lanczos,format=yuv420p`;

	args.push(
		'-vf', videoFilter,
		'-c:v', 'libx264',
		'-preset', 'medium',
		'-crf', String(crf),
		'-pix_fmt', 'yuv420p'
	);

	if (mode === 'timeline') {
		// Screen content seeks and scrubs better without B-frames, and their
		// reordering is what corrupts the muxer's duration accounting here.
		args.push('-bf', '0', '-fps_mode', 'vfr');
	}

	if (audioPath) {
		// 96k is the ceiling for 16 kHz mono AAC (6144 bits per 1024-sample
		// frame); higher requests are silently clamped by the encoder.
		args.push('-c:a', 'aac', '-b:a', '96k');
	}

	args.push('-movflags', '+faststart', outputPath);

	return args;
}

/**
 * Probe a media file's duration in milliseconds.
 *
 * @param {string} filePath
 * @returns {number}
 */
function probeDurationMs(filePath) {
	const result = spawnSync(
		'ffprobe',
		['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', filePath],
		{ encoding: 'utf-8' }
	);
	if (result.status !== 0) {
		return 0;
	}
	const seconds = parseFloat(String(result.stdout).trim());
	return Number.isFinite(seconds) ? Math.round(seconds * 1000) : 0;
}

/**
 * Count frames matching the manifest pattern.
 *
 * @param {string} framesDir
 * @param {string} pattern
 * @returns {number}
 */
function countFrames(framesDir, pattern) {
	if (!fs.existsSync(framesDir)) {
		return 0;
	}
	const escaped = pattern.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace('%06d', '\\d{6}');
	const matcher = new RegExp(`^${escaped}$`);
	return fs.readdirSync(framesDir).filter((f) => matcher.test(f)).length;
}

// ── CLI ───────────────────────────────────────────────────────

/**
 * Parse `--flag value` / `--flag` arguments.
 *
 * @param {string[]} argv
 * @returns {Record<string, string|boolean>}
 */
function parseArgs(argv) {
	const out = {};
	for (let i = 0; i < argv.length; i++) {
		const token = argv[i];
		if (!token.startsWith('--')) {
			out._ = out._ || [];
			out._.push(token);
			continue;
		}
		const key = token.slice(2);
		const next = argv[i + 1];
		if (next && !next.startsWith('--')) {
			out[key] = next;
			i++;
		} else {
			out[key] = true;
		}
	}
	return out;
}

/**
 * Assertion harness for the pure helpers.
 */
function selfTest() {
	const assert = (condition, message) => {
		if (!condition) {
			throw new Error(`self-test failed: ${message}`);
		}
	};

	// Monotonic timestamps -> durations that span the whole clip.
	const entries = [{ t_ms: 0 }, { t_ms: 500 }, { t_ms: 2000 }];
	const durations = frameDurations(entries, 4000, 1000);
	assert(durations.length === 3, 'one duration per frame');
	assert(durations[0] === 500, 'first frame held until the second');
	assert(durations[1] === 1500, 'second frame held until the third');
	assert(durations[2] === 2000, 'last frame held to total duration');

	// A zero/negative gap must never produce a zero-length still.
	const tight = frameDurations([{ t_ms: 0 }, { t_ms: 0 }], 0, 0);
	assert(tight.every((d) => d >= 1), 'durations are always positive');

	// Concat body repeats the final entry so its duration is honoured.
	const body = concatFileBody([{ file: 'a.jpg' }, { file: 'b.jpg' }], [500, 1500]);
	assert(body.includes("file 'a.jpg'"), 'concat lists the first frame');
	assert(body.trim().endsWith("file 'b.jpg'"), 'concat repeats the last frame');

	// Quotes in a filename must not break the demuxer.
	const quoted = concatFileBody([{ file: "o'brien.jpg" }], [1000]);
	assert(quoted.includes("'\\''"), 'single quotes are escaped');

	// File: constant-rate input uses -framerate, timeline uses concat.
	const constant = buildFfmpegArgs({
		framesDir: '/s/frames',
		audioPath: '/s/audio.wav',
		outputPath: '/s/out.mp4',
		mode: 'constant',
		fps: 12,
		width: 1920,
		crf: 20,
		pattern: 'frame-%06d.jpg',
	});
	assert(constant.includes('-framerate'), 'constant mode sets a frame rate');
	assert(constant.includes('yuv420p'), 'browser-safe pixel format');
	assert(constant.includes('+faststart'), 'faststart for progressive download');

	// Never upscale: a 720p capture assembled with --width 1920 stays 720p.
	const narrow = buildFfmpegArgs({
		framesDir: '/s/frames',
		audioPath: '/s/audio.wav',
		outputPath: '/s/out.mp4',
		mode: 'constant',
		fps: 12,
		width: 1920,
		crf: 20,
		pattern: 'frame-%06d.jpg',
		manifest: { video: { width: 1280, height: 720 } },
	});
	const filter = narrow[narrow.indexOf('-vf') + 1];
	assert(filter.startsWith('scale=1280:'), `source width is preserved (got ${filter})`);

	console.log('✅ assemble-capture-session self-test passed');
}

async function main() {
	const args = parseArgs(process.argv.slice(2));

	if (args['self-test']) {
		selfTest();
		return;
	}

	const sessionDir = args._ && args._[0];
	if (!sessionDir) {
		console.error('Usage: node bin/assemble-capture-session.mjs <session-dir> [options]');
		console.error('       node bin/assemble-capture-session.mjs --self-test');
		process.exit(1);
	}

	const { manifest, audioPath, framesDir } = readSession(sessionDir);

	const mode = args.mode
		|| (manifest.video && manifest.video.mode)
		|| 'constant';
	const fps = Number(args.fps || (manifest.video && manifest.video.fps) || DEFAULT_FPS);
	const width = Number(args.width || DEFAULT_WIDTH);
	const crf = Number(args.crf || DEFAULT_CRF);
	const pattern = (manifest.video && manifest.video.pattern) || 'frame-%06d.jpg';
	const outputPath = path.resolve(
		args.out || path.join(sessionDir, `${manifest.name || 'capture'}.mp4`)
	);

	let entries = [];
	let durationsMs = [];
	let concatPath = null;

	if (mode === 'timeline') {
		const timeline = readTimeline(framesDir);
		if (!timeline) {
			throw new Error('timeline mode selected but frames.jsonl is missing or empty');
		}
		entries = timeline.map((entry) => ({
			...entry,
			file: path.join(framesDir, entry.file),
		}));
		durationsMs = frameDurations(timeline, manifest.duration_ms || 0);

		// The list lives beside the frames so its `file` entries can be bare
		// filenames (see concatFileBody).
		concatPath = path.join(framesDir, '.assemble-concat.txt');
		fs.writeFileSync(concatPath, concatFileBody(entries, durationsMs), 'utf-8');
	} else {
		const frames = countFrames(framesDir, pattern);
		if (frames === 0) {
			throw new Error(`no frames matching ${pattern} in ${framesDir}`);
		}
		console.log(`  frames: ${frames} @ ${fps} fps`);
	}

	if (audioPath) {
		const audioMs = probeDurationMs(audioPath);
		if (audioMs > 0) {
			console.log(`  audio:  ${(audioMs / 1000).toFixed(1)}s`);
		}
	}

	const ffmpegArgs = buildFfmpegArgs({
		framesDir,
		audioPath,
		outputPath,
		mode,
		fps,
		width,
		crf,
		pattern,
		durationsMs,
		entries,
		manifest,
		concatPath,
	});

	if (args['dry-run']) {
		console.log('\nffmpeg ' + ffmpegArgs.join(' '));
		return;
	}

	console.log('  encoding…');
	const result = spawnSync('ffmpeg', ffmpegArgs, { stdio: 'inherit' });

	const cleanupPath = mode === 'timeline'
		? path.join(framesDir, '.assemble-concat.txt')
		: null;
	if (cleanupPath && fs.existsSync(cleanupPath)) {
		fs.rmSync(cleanupPath, { force: true });
	}

	if (result.status !== 0) {
		throw new Error(`ffmpeg exited with status ${result.status}`);
	}

	const outMs = probeDurationMs(outputPath);
	const sizeMb = (fs.statSync(outputPath).size / (1024 * 1024)).toFixed(1);

	console.log(`\n✅ ${outputPath}`);
	console.log(`   ${(outMs / 1000).toFixed(1)}s · ${sizeMb} MB`);

	if (args['prune-frames']) {
		fs.rmSync(framesDir, { recursive: true, force: true });
		console.log('   frames pruned');
	}
}

// Only run when invoked as a script (keeps the exports testable).
if (process.argv[1] && import.meta.url === pathToFileURL(path.resolve(process.argv[1])).href) {
	main().catch((error) => {
		console.error(`❌ ${error.message}`);
		process.exit(1);
	});
}
