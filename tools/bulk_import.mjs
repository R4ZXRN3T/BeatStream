#!/usr/bin/env node
/**
 * BeatStream bulk importer (CLI), uses API v1.
 *
 * Expects one folder per album below --root, each containing "00 - cover.png" and the (lossless) audio files.
 * Optional per album folder: "description.txt" (album description). Optional per track: "<track>.lrc" / "<track>.txt"
 * next to the audio file (lyrics, overrides embedded lyrics). LRC timestamps are kept as they are.
 *
 * Setup:   cd tools && npm install
 * Usage:   node tools/bulk_import.mjs --root "/music/ToImport" --api http://localhost/api/v1 --api-key <key> --dry-run
 *
 * The API key must belong to an admin and be created with adminAccess (POST /api/v1/api-keys, adminAccess=true).
 */

import {readdir, readFile, stat} from 'node:fs/promises';
import {openAsBlob} from 'node:fs';
import path from 'node:path';
import process from 'node:process';
import {parseFile} from 'music-metadata';

// -------- options --------

function usageAndExit(code = 0) {
	console.log(`BeatStream bulk importer (API v1)

Options:
  --root <path>          Root folder containing album folders (required)
  --api <url>            API v1 base URL (default: $BEATSTREAM_API or http://localhost/api/v1)
  --api-key <key>        Admin API key (default: $BEATSTREAM_API_KEY)
  --dry-run              Only print what would be imported
  --skip-existing        Skip if an album with same title+artist+date exists (default: YES)
  --no-skip-existing     Import even if duplicates are found (default: NO)
  --create-labels        Create missing record labels instead of aborting (default: NO)
  --limit <n>            Max number of album folders to process
`);
	process.exit(code);
}

/**
 * Parsed command line options: '--name value' for the options taking a value, '--flag' -> true.
 * @typedef {Object} CliOptions
 * @property {string} [root]
 * @property {string} [api]
 * @property {string} [limit]
 * @property {boolean} [help]
 * @property {boolean} [h]
 */

/**
 * @param {string[]} argv
 * @returns {CliOptions & Object<string, string|boolean>} also 'api-key', 'dry-run', 'no-skip-existing', 'create-labels'
 */
function parseArgs(argv) {
	const opts = {};
	for (let i = 0; i < argv.length; i++) {
		const arg = argv[i];
		if (!arg.startsWith('--')) continue;
		if (['--root', '--api', '--api-key', '--limit'].includes(arg)) {
			// Join unquoted paths with spaces, like the PHP version did for Windows shells.
			const parts = [];
			while (i + 1 < argv.length && !argv[i + 1].startsWith('--')) parts.push(argv[++i]);
			opts[arg.slice(2)] = parts.join(' ');
		} else {
			opts[arg.slice(2)] = true;
		}
	}
	return opts;
}

// -------- tiny helpers --------

const LOSSLESS = ['wav', 'flac', 'caf', 'aiff', 'aif', 'ape', 'wv', 'tta', 'shn', 'pcm', 'au', 'snd', 'w64', 'rf64', 'bwf', 'tak', 'als'];
const LOSSY = ['mp3', 'aac', 'm4a', 'ogg', 'oga', 'opus', 'wma', 'ac3', 'eac3', 'dts', 'amr', 'awb', 'gsm', 'qcp', 'evrc',
	'mp4', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'webm', 'ogv', '3gp', '3g2', 'asf', 'vob', 'ts', 'mts', 'm2ts',
	'ra', 'rm', 'mlp', 'truehd', 'atrac', 'vqf', 'spx', 'mka', 'mpc', 'mp2', 'mp1', 'mpga'];
const COVER_NAME = '00 - cover.png';

const normName = s => String(s ?? '').replace(/\s+/g, ' ').trim();
const key = s => normName(s).toLowerCase();
const isUnknown = s => key(s) === '' || key(s) === 'unknown artist';
const collator = new Intl.Collator(undefined, {numeric: true, sensitivity: 'base'});
const extOf = p => path.extname(p).slice(1).toLowerCase();

/** Throws an Error with the message if condition is falsy. */
function assert(condition, message) {
	if (!condition) throw new Error(message);
}

function uniqueNames(names) {
	const seen = new Set();
	return names.map(normName).filter(n => {
		if (isUnknown(n) || seen.has(n.toLowerCase())) return false;
		seen.add(n.toLowerCase());
		return true;
	});
}

/** Splits tag values on commas only (as before), drops "Unknown Artist", de-duplicates preserving order. */
function splitArtists(values, fallback = []) {
	const out = uniqueNames((values ?? []).filter(v => typeof v === 'string').flatMap(v => v.split(',')));
	return out.length ? out : uniqueNames(fallback);
}

function parseDate(input) {
	const today = new Date().toISOString().slice(0, 10);
	if (input === undefined || input === null || input === '') return today;
	const s = String(input).trim().replace(/[./]/g, '-');
	if (/^\d{4}$/.test(s)) return `${s}-01-01`;
	if (/^\d{4}-\d{2}$/.test(s)) return `${s}-01`;
	const m = s.match(/^(\d{4}-\d{2}-\d{2})/); // also accepts full timestamps
	return m ? m[1] : today;
}

const first = arr => (Array.isArray(arr) ? arr.find(v => typeof v === 'string' && v.trim() !== '')?.trim() : undefined);

async function readTextIfExists(file) {
	try {
		const text = (await readFile(file, 'utf8')).trim();
		return text === '' ? undefined : text;
	} catch {
		return undefined;
	}
}

function formatLrcTimestamp(ms) {
	const min = Math.floor(ms / 60000);
	const sec = ((ms % 60000) / 1000).toFixed(2).padStart(5, '0');
	return `[${String(min).padStart(2, '0')}:${sec}]`;
}

// Native tag IDs that hold lyrics (Vorbis, ID3v2.3/4, ID3v2.2, APEv2, MP4, ASF), compared case-insensitively
const LYRICS_TAG_IDS = new Set(['lyrics', 'unsyncedlyrics', 'syncedlyrics', 'uslt', 'sylt', 'ult', 'slt', '©lyr', 'wm/lyrics']);
const LRC_TIMESTAMP = /^\s*\[\d{1,3}:\d{2}(?:[.:]\d{1,3})?]/m;

const syncTextToLrc = syncText => syncText.map(line => (line.timestamp != null ? formatLrcTimestamp(line.timestamp) : '') + (line.text ?? '')).join('\n');

/** Lyrics text of a tag value, keeping LRC timestamps. */
function lyricsFromTagValue(value) {
	if (typeof value === 'string') return value;
	if (value?.syncText?.length) return syncTextToLrc(value.syncText);
	if (typeof value?.text === 'string') return value.text;
	return undefined;
}

const cleanLyrics = text => (typeof text === 'string' ? text.replace(/\r\n?/g, '\n').trim() : '') || undefined;

/**
 * Sidecar .lrc/.txt first, then the raw embedded lyrics tags, synced (LRC) preferred over unsynced.
 * The raw tags are used because music-metadata's common.lyrics[].text has the LRC timestamps stripped.
 */
async function extractLyrics(audioPath, common, native) {
	const base = audioPath.slice(0, -path.extname(audioPath).length);
	for (const ext of ['.lrc', '.txt']) {
		const text = cleanLyrics(await readTextIfExists(base + ext));
		if (text) return text;
	}

	/** @type {string[]} */
	const candidates = [
		...Object.values(native ?? {}).flat()
			.filter(tag => LYRICS_TAG_IDS.has(String(tag.id).toLowerCase()))
			.map(tag => lyricsFromTagValue(tag.value)),
		...(common.lyrics ?? []).map(lyricsFromTagValue),
	].map(cleanLyrics).filter(Boolean);

	return candidates.find(text => LRC_TIMESTAMP.test(text)) ?? candidates[0];
}

async function listAlbumFolders(root) {
	const entries = await readdir(root, {withFileTypes: true});
	return entries.filter(e => e.isDirectory()).map(e => path.join(root, e.name)).sort(collator.compare);
}

async function findAudioFiles(dir) {
	const entries = await readdir(dir, {withFileTypes: true});
	const lossless = [], lossy = [];
	for (const e of entries) {
		if (!e.isFile() || e.name.toLowerCase() === COVER_NAME) continue;
		const ext = extOf(e.name);
		if (LOSSLESS.includes(ext)) lossless.push(path.join(dir, e.name));
		else if (LOSSY.includes(ext)) lossy.push(path.join(dir, e.name));
	}
	return {lossless: lossless.sort(collator.compare), lossy};
}

async function fileExists(p) {
	try {
		return (await stat(p)).isFile();
	} catch {
		return false;
	}
}

async function readTrack(file, folderName) {
	const {common, native} = await parseFile(file, {skipCovers: true, duration: false});
	const artists = splitArtists(common.artists ?? (common.artist ? [common.artist] : []));
	const albumArtists = splitArtists(common.albumartists ?? (common.albumartist ? [common.albumartist] : []), artists.slice(0, 1));
	const genres = uniqueNames(common.genre ?? []);

	return {
		path: file,
		title: normName(common.title) || path.basename(file, path.extname(file)),
		artists,
		album: normName(common.album) || folderName,
		albumArtists,
		genre: genres.length ? genres.join(', ') : 'Unknown',
		releaseDate: parseDate(common.date ?? common.year ?? common.originaldate),
		trackNo: common.track?.no ?? 0,
		discNo: common.disk?.no ?? 0,
		isrc: first(common.isrc)?.toUpperCase().replace(/[^A-Z0-9]/g, ''),
		lyrics: await extractLyrics(file, common, native),
		label: normName(first(common.label)) || undefined,
		catalogNumber: first(common.catalognumber),
		releaseTypes: (common.releasetype ?? []).map(t => String(t).toLowerCase()),
	};
}

// -------- API client --------

class BeatStreamApi {
	constructor(baseUrl, apiKey) {
		this.baseUrl = baseUrl.replace(/\/+$/, '');
		this.apiKey = apiKey;
	}

	/**
	 * @param {object} [options] body (FormData or Blob, with contentType) or json (object sent as JSON)
	 * @throws {Error & {status?: number}} status is missing for network errors
	 * @param method
	 * @param route
	 */
	async request(method, route, {query, body, json, contentType} = {}) {
		const url = new URL(this.baseUrl + route);
		for (const [k, v] of Object.entries(query ?? {})) if (v !== undefined) url.searchParams.set(k, String(v));

		const headers = {'X-API-Key': this.apiKey, Accept: 'application/json'};
		if (json !== undefined) {
			body = JSON.stringify(json);
			contentType = 'application/json';
		}
		if (contentType) headers['Content-Type'] = contentType;

		const res = await fetch(url, {method, headers, body});
		const text = await res.text();
		let data;
		try {
			data = text === '' ? null : JSON.parse(text);
		} catch {
			throw Object.assign(new Error(`${method} ${route}: HTTP ${res.status}, invalid JSON response: ${text.slice(0, 200)}`), {status: res.status});
		}
		if (!res.ok || data?.success === false) {
			throw Object.assign(new Error(`${method} ${route}: ${data?.error ?? `HTTP ${res.status}`}`), {status: res.status});
		}
		return data;
	}

	get(route, query) {
		return this.request('GET', route, {query});
	}

	delete(route) {
		return this.request('DELETE', route);
	}

	/**
	 * Multipart POST. Values that are Blobs are sent as files ({blob, name}), arrays as name[]=..., undefined is skipped.
	 * Files above DIRECT_UPLOAD_LIMIT are uploaded in chunks first and sent as <field>Upload=<uploadID>, like
	 * components/api.js does (keeps every request below the size limit of reverse proxies, Cloudflare: 100 MB).
	 */
	async post(route, fields) {
		const form = new FormData();
		for (const [k, v] of Object.entries(fields)) {
			if (v === undefined || v === null) continue;
			if (Array.isArray(v)) v.forEach(item => form.append(`${k}[]`, String(item)));
			else if (v?.blob instanceof Blob && v.blob.size > DIRECT_UPLOAD_LIMIT) form.append(`${k}Upload`, await this.uploadInChunks(v.blob, v.name));
			else if (v?.blob instanceof Blob) form.append(k, v.blob, v.name);
			else form.append(k, String(v));
		}
		return this.request('POST', route, {body: form});
	}

	/** Chunked upload (see controller/UploadController.php), returns the uploadID. */
	async uploadInChunks(blob, name) {
		const {uploadID, chunkSize, chunks} = await this.request('POST', '/uploads', {
			json: {name, size: blob.size}
		});
		try {
			let next = 0;
			const worker = async () => {
				while (next < chunks) {
					const index = next++;
					const chunk = blob.slice(index * chunkSize, Math.min(blob.size, (index + 1) * chunkSize));
					for (let attempt = 1; ; attempt++) {
						try {
							await this.request('PUT', `/uploads/${uploadID}`, {
								query: {index},
								body: chunk,
								contentType: 'application/octet-stream'
							});
							break;
						} catch (e) {
							if (attempt >= 4 || (e.status !== undefined && e.status < 500)) throw e;
							await new Promise(resolve => setTimeout(resolve, 1000 * 2 ** (attempt - 1)));
						}
					}
				}
			};
			await Promise.all(Array.from({length: Math.min(3, chunks)}, worker));
		} catch (e) {
			await this.request('DELETE', `/uploads/${uploadID}`).catch(() => {
			});
			throw e;
		}
		return uploadID;
	}
}

/** Files up to this size are sent inside the request, larger ones in chunks (same as components/api.js). */
const DIRECT_UPLOAD_LIMIT = 16 * 1024 * 1024;

async function fileField(p) {
	return {blob: await openAsBlob(p), name: path.basename(p)};
}

// -------- main --------

const opts = parseArgs(process.argv.slice(2));
if (opts.help || opts.h) usageAndExit(0);

let root = String(opts.root ?? '').trim().replace(/^["']|["']$/g, '');
if (root === '') usageAndExit(1);
root = path.resolve(root);
if (!(await stat(root).catch(() => null))?.isDirectory()) {
	console.log(`Root folder does not exist:\n  parsed: ${root}\n  cwd:    ${process.cwd()}`);
	process.exit(1);
}

const apiUrl = String(opts.api || process.env.BEATSTREAM_API || 'http://localhost/api/v1');
const apiKey = String(opts['api-key'] || process.env.BEATSTREAM_API_KEY || '');
if (apiKey === '') {
	console.log('Missing API key: pass --api-key <key> or set BEATSTREAM_API_KEY.');
	process.exit(1);
}

const dryRun = !!opts['dry-run'];
const skipExisting = !opts['no-skip-existing'];
const createLabels = !!opts['create-labels'];
const limitN = opts.limit ? Math.max(1, parseInt(opts.limit, 10) || 1) : null;

const api = new BeatStreamApi(apiUrl, apiKey);

// Prereq: valid admin key
try {
	const me = await api.get('/auth/me');
	assert(me.hasAccess && me.isAdmin, `user '${me.username}' needs access and admin rights (API key must be created with adminAccess)`);
	console.log(`Connected to ${apiUrl} as ${me.username}`);
} catch (e) {
	console.log('Prereq check failed: ' + e.message);
	process.exit(1);
}

let albumDirs = await listAlbumFolders(root);
if (limitN !== null) albumDirs = albumDirs.slice(0, limitN);
console.log(`Found ${albumDirs.length} album folders under: ${root}`);

// Pass 1: read tags of all albums, collect required artists and labels
const albums = [];
let skipped = 0;
for (const dir of albumDirs) {
	const folder = path.basename(dir);
	const album = {dir, folder, cover: path.join(dir, COVER_NAME), tracks: [], skipReason: null};
	albums.push(album);

	if (!(await fileExists(album.cover))) {
		album.skipReason = `Missing cover: ${album.cover}`;
		continue;
	}
	const {lossless, lossy} = await findAudioFiles(dir);
	album.lossy = lossy;
	if (!lossless.length) {
		album.skipReason = lossy.length ? `Only lossy audio files found (${lossy.length}), the API only accepts lossless` : 'No audio files found';
		continue;
	}
	try {
		for (const file of lossless) album.tracks.push(await readTrack(file, folder));
	} catch (e) {
		album.skipReason = `Failed to read tags: ${e.message}`;
		album.tracks = [];
		continue;
	}
	album.tracks.sort((a, b) => ((a.discNo || 9999) - (b.discNo || 9999)) || ((a.trackNo || 9999) - (b.trackNo || 9999)) || collator.compare(a.path, b.path));

	// Album artists = union over all tracks, falling back to the first track's primary artist
	album.artistNames = uniqueNames(album.tracks.flatMap(t => t.albumArtists));
	if (!album.artistNames.length && album.tracks[0].artists[0]) album.artistNames = [album.tracks[0].artists[0]];

	const t0 = album.tracks[0];
	album.title = t0.album;
	album.releaseDate = t0.releaseDate;
	album.label = album.tracks.find(t => t.label)?.label;
	album.catalogNumber = album.tracks.find(t => t.catalogNumber)?.catalogNumber;
	album.isSingle = album.tracks.length === 1 || album.tracks.some(t => t.releaseTypes.includes('single'));
	album.description = await readTextIfExists(path.join(dir, 'description.txt'));
}

const neededArtists = uniqueNames(albums.flatMap(a => [...(a.artistNames ?? []), ...a.tracks.flatMap(t => t.artists)]));
const neededLabels = uniqueNames(albums.map(a => a.label).filter(Boolean));

const artistMap = new Map((await api.get('/artists')).map(a => [key(a.name), a.artistID]));
const labelMap = new Map((await api.get('/labels')).map(l => [key(l.name), l.labelID]));

const missingArtists = neededArtists.filter(n => !artistMap.has(key(n))).sort(collator.compare);
const missingLabels = neededLabels.filter(n => !labelMap.has(key(n))).sort(collator.compare);

if (missingArtists.length || (missingLabels.length && !createLabels)) {
	if (missingArtists.length) {
		console.log('\nMissing artists (create these first, then re-run importer):');
		// Names that only differ in invisible or look-alike characters (e.g. U+2010 instead of '-') are listed with their code points
		const skeleton = s => key(s).normalize('NFKC').replace(/[^\p{L}\p{N}]/gu, '');
		const escape = s => [...s].map(c => /[!-~ ]/.test(c) ? c : `<U+${c.codePointAt(0).toString(16).toUpperCase().padStart(4, '0')}>`).join('');
		const existingNames = [...artistMap.keys()];
		missingArtists.forEach(n => {
			const similar = existingNames.find(e => skeleton(e) !== '' && skeleton(e) === skeleton(n));
			console.log(`  - ${n}${escape(n) !== n ? `  [tag: ${escape(n)}]` : ''}${similar !== undefined ? `  (similar existing artist: ${escape(similar)})` : ''}`);
		});
		console.log(`  (checked against ${artistMap.size} artists from ${apiUrl})`);
	}
	if (missingLabels.length && !createLabels) {
		console.log('\nMissing labels (create these first or re-run with --create-labels):');
		missingLabels.forEach(n => console.log(`  - ${n}`));
	}
	console.log('\nAborting: importer does not auto-create artists.');
	process.exit(2);
}

if (missingLabels.length) {
	for (const name of missingLabels) {
		if (dryRun) {
			console.log(`DRY-RUN: Would create label '${name}'`);
			continue;
		}
		const res = await api.post('/labels', {name});
		labelMap.set(key(name), res.labelID);
		console.log(`Created label '${name}' (#${res.labelID})`);
	}
}

console.log(`\nAll required artists exist (${neededArtists.length}). Proceeding...`);

const artistIdsFor = names => names.map(n => {
	const id = artistMap.get(key(n));
	if (id === undefined) throw new Error(`Missing artist (unexpected): ${n}`);
	return id;
});

async function findExistingAlbum(title, primaryArtistId, releaseDate) {
	const results = await api.get('/albums/search', {query: title, limit: 100});
	return results.find(a => key(a.title) === key(title) && a.releaseDate === releaseDate && a.artistIDs[0] === primaryArtistId);
}

/** Reuses an existing song with the same ISRC, or the same title and primary artist. */
async function findExistingSong(track, primaryArtistId) {
	if (track.isrc) {
		const byIsrc = (await api.get('/songs/search', {
			query: track.isrc,
			limit: 20
		})).find(s => s.isrc?.toUpperCase() === track.isrc);
		if (byIsrc) return byIsrc;
	}
	const results = await api.get('/songs/search', {query: track.title, limit: 100});
	return results.find(s => key(s.title) === key(track.title) && s.artistIDs[0] === primaryArtistId);
}

let processed = 0, createdAlbums = 0, createdSongs = 0, reusedSongs = 0, errors = 0;

for (const album of albums) {
	processed++;
	console.log(`\n[${processed}/${albums.length}] ${album.folder}`);

	if (album.skipReason) {
		console.log(`  SKIP: ${album.skipReason}`);
		skipped++;
		continue;
	}
	if (album.lossy?.length) console.log(`  WARN: Ignoring ${album.lossy.length} lossy file(s): ${album.lossy.map(p => path.basename(p)).join(', ')}`);

	let albumArtistIds, labelID;
	try {
		albumArtistIds = artistIdsFor(album.artistNames);
		assert(albumArtistIds.length, 'Missing album artist (unexpected)');
		labelID = album.label ? labelMap.get(key(album.label)) : undefined;

		if (skipExisting) {
			const existing = await findExistingAlbum(album.title, albumArtistIds[0], album.releaseDate);
			if (existing) {
				console.log(`  SKIP: Album already exists (#${existing.albumID})`);
				skipped++;
				continue;
			}
		}
	} catch (e) {
		console.log(`  ERROR: ${e.message}`);
		errors++;
		continue;
	}

	if (dryRun) {
		const extra = [album.isSingle ? 'single' : null, album.label ? `label: ${album.label}` : null, album.catalogNumber ? `cat#: ${album.catalogNumber}` : null].filter(Boolean);
		console.log(`  DRY-RUN: Would import album '${album.title}' by '${album.artistNames.join(', ')}' (${album.releaseDate}) with ${album.tracks.length} tracks${extra.length ? ` [${extra.join(', ')}]` : ''}`);
		for (const t of album.tracks) {
			const no = t.trackNo ? (t.discNo > 1 ? `${t.discNo}-${t.trackNo}` : t.trackNo) : '-';
			const meta = [t.genre, t.isrc ? `ISRC ${t.isrc}` : null, t.lyrics ? (LRC_TIMESTAMP.test(t.lyrics) ? 'synced lyrics' : 'lyrics') : null].filter(Boolean).join(', ');
			console.log(`    - [${no}] ${t.title} — ${t.artists.join(', ')} (${meta})`);
		}
		continue;
	}

	// The API has no transactions across requests: remember created songs and delete them again on failure.
	const createdSongIds = [];
	let imageID;
	try {
		const songIds = [];
		for (const t of album.tracks) {
			assert(t.artists.length, `Missing song artist tags for: ${t.title}`);
			const artistIds = artistIdsFor(t.artists);

			const existing = await findExistingSong(t, artistIds[0]);
			if (existing) {
				songIds.push(existing.songID);
				reusedSongs++;
				continue;
			}

			// Upload the cover once, then reuse its imageID
			const res = await api.post('/songs', {
				title: t.title,
				artistIDs: artistIds,
				genre: t.genre,
				releaseDate: t.releaseDate,
				isrc: t.isrc,
				lyrics: t.lyrics,
				audio: await fileField(t.path),
				...(imageID === undefined ? {image: await fileField(album.cover)} : {imageID}),
			});
			imageID ??= res.imageID;
			createdSongIds.push(res.songID);
			songIds.push(res.songID);
		}

		const res = await api.post('/albums', {
			title: album.title,
			artistIDs: albumArtistIds,
			releaseDate: album.releaseDate,
			songIDs: songIds,
			isSingle: album.isSingle,
			description: album.description,
			labelID,
			catalogNumber: album.catalogNumber,
			...(imageID === undefined ? {image: await fileField(album.cover)} : {imageID}),
		});

		createdSongs += createdSongIds.length;
		createdAlbums++;
		console.log(`  OK: Imported album '${album.title}' (#${res.albumID}, tracks: ${songIds.length}, new songs: ${createdSongIds.length})`);
	} catch (e) {
		errors++;
		console.log(`  ERROR: ${e.message}`);
		// Deleting a song also deletes its audio and its image (if unused)
		for (const id of createdSongIds) {
			try {
				await api.delete(`/songs/${id}`);
			} catch (cleanupError) {
				console.log(`  WARN: Failed to roll back song #${id}: ${cleanupError.message}`);
			}
		}
		if (createdSongIds.length) console.log(`  Rolled back ${createdSongIds.length} created song(s)`);
	}
}

console.log(`\nDone. Albums created: ${createdAlbums}, songs created: ${createdSongs}, songs reused: ${reusedSongs}, skipped: ${skipped}, errors: ${errors}`);
