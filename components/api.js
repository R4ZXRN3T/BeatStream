/**
 * Shared client for the BeatStream API (/api/v1). Loaded on every page by components/topBar.php.
 *
 * Usage:
 *   const songs = await Api.get('songs/random', {limit: 20});
 *   await Api.post('playlists', formData);
 *   await Api.patch(`users/${id}/access`, {access: true});
 *   await Api.del(`songs/${id}`);
 *   const me = await Api.me();                 // current user or null
 *   const me = await Api.requireAccess();      // redirects to login / blocked page if needed
 *   img.src = Api.imageUrl(song.imageID, 'thumbnail', 'song');
 *
 * Errors are thrown as ApiError with .status and .message (the API's "error" field).
 */

/*
 * Shapes of the JSON objects returned by the API (see api/v1/DOCUMENTATION.md and the jsonSerialize()/toArray()
 * methods in objects/*.php). IDs are 7 character alphanumeric strings, dates are 'YYYY-MM-DD' strings.
 */

/**
 * @typedef {Object} Song
 * @property {string} songID
 * @property {string} title
 * @property {string[]} artists credited artist names, same order as artistIDs
 * @property {string[]} artistIDs
 * @property {?string} genre
 * @property {?string} releaseDate
 * @property {number} songLength milliseconds
 * @property {?string} audioID
 * @property {?string} imageID
 * @property {?string} isrc
 * @property {?string} lyricsID
 * @property {number} playcount number of plays (rows in the plays table)
 * @property {?number} bitDepth bit depth of the audio, null if unknown. See isHiRes().
 * @property {?number} sampleRate sample rate of the audio in Hz, null if unknown
 */

/**
 * @typedef {Object} Album
 * @property {string} albumID
 * @property {string} title
 * @property {string[]} songIDs track order
 * @property {string[]} artists
 * @property {string[]} artistIDs
 * @property {number} length number of songs
 * @property {number} duration total milliseconds
 * @property {?string} releaseDate
 * @property {?string} descriptionID
 * @property {boolean} isSingle
 * @property {?string} labelID
 * @property {?string} labelName
 * @property {?string} catalogNumber
 * @property {?string} imageID
 * @property {number} playcount plays of the album's songs that were played from this album
 */

/**
 * @typedef {Object} Artist
 * @property {string} artistID
 * @property {string} name
 * @property {?string} activeSince
 * @property {?string} descriptionID
 * @property {?string} imageID
 * @property {?string} userID linked user account
 */

/**
 * @typedef {Object} Playlist
 * @property {string} playlistID
 * @property {string} name
 * @property {string[]} songIDs playlist order (Liked Music: most recently added first)
 * @property {number} length number of songs
 * @property {number} duration total milliseconds
 * @property {?string} imageID
 * @property {?string} creatorID
 * @property {?string} creatorName
 * @property {boolean} isPublic private playlists are only visible to their creator and admins
 * @property {'normal'|'likes'} kind 'likes' = the creator's Liked Music (also reachable as playlists/LM)
 */

/**
 * @typedef {Object} Label
 * @property {string} labelID
 * @property {string} name
 * @property {?string} descriptionID
 * @property {?string} imageID
 */

/**
 * @typedef {Object} User
 * @property {string} userID
 * @property {string} username
 * @property {boolean} hasAccess
 * @property {boolean} isAdmin
 * @property {boolean} isArtist
 * @property {?string} imageID
 * @property {string} [email] only included for the user themselves and for admins
 */

/**
 * The logged-in user as returned by GET /auth/me.
 * @typedef {User & {email: string, artistID: ?string, viaApiKey: boolean, recommendationsEnabled: boolean,
 *     historyPaused: boolean}} CurrentUser
 */

/**
 * Entry of GET /api-keys.
 * @typedef {Object} ApiKey
 * @property {string} apiKey
 * @property {boolean} canExpire
 * @property {?string} expirationDate 'YYYY-MM-DD HH:MM:SS', null if the key can't expire
 * @property {boolean} adminAccess
 * @property {boolean} expired
 */

/**
 * State of one scrobbling service in GET /integrations.
 * @typedef {Object} IntegrationState
 * @property {boolean} available whether the server supports it (secret key, Last.fm API key)
 * @property {boolean} connected
 * @property {?string} remoteUsername user name at the service
 * @property {boolean} isEnabled
 * @property {?string} lastError last failed submission, cleared by the next successful one
 * @property {?string} lastErrorAt 'YYYY-MM-DD HH:MM:SS'
 * @property {?string} connectedAt 'YYYY-MM-DD HH:MM:SS'
 */

/**
 * GET /integrations
 * @typedef {Object} Integrations
 * @property {boolean} available false if the server has no BEATSTREAM_SECRET_KEY
 * @property {IntegrationState & {apiUrl: ?string, defaultApiUrl: string, allowedHosts: ?string[]}} listenbrainz
 *     allowedHosts: ListenBrainz servers users may use, null = any
 * @property {IntegrationState} lastfm
 */

/**
 * GET /songs/{id}/album
 * @typedef {Object} SongAlbum
 * @property {Album} album
 * @property {number} index
 */

/**
 * GET /descriptions/{id}
 * @typedef {Object} Description
 * @property {string} descriptionID
 * @property {string} description
 */

/**
 * GET /lyrics/{id}
 * @typedef {Object} Lyrics
 * @property {string} lyricsID
 * @property {string} lyrics
 * @property {boolean} synced
 */

/**
 * Response of the create/update endpoints (POST /playlists, PATCH /playlists/{id}, POST /songs, ...).
 * Only the IDs of the affected resource are set.
 * @typedef {Object} CreateResult
 * @property {boolean} [success]
 * @property {string} [message]
 * @property {string} [songID]
 * @property {string} [albumID]
 * @property {string} [artistID]
 * @property {string} [playlistID]
 * @property {string} [labelID]
 * @property {string} [userID]
 * @property {string} [audioID]
 * @property {?string} [imageID]
 * @property {string} [apiKey]
 */

(function (window) {
	'use strict';

	const ROOT = window.PROJECT_ROOT ?? '';
	const BASE = `${ROOT}/api/v1`;

	const DEFAULT_IMAGES = {
		song: '/assets/images/defaultSong.svg',
		album: '/assets/images/defaultAlbum.svg',
		playlist: '/assets/images/defaultPlaylist.svg',
		artist: '/assets/images/defaultArtist.svg',
		user: '/assets/images/defaultUser.svg',
		label: '/assets/images/defaultAlbum.svg'
	};

	class ApiError extends Error {
		constructor(message, status, data = null) {
			super(message);
			this.name = 'ApiError';
			this.status = status;
			this.data = data;
		}
	}

	function buildUrl(path, params) {
		const url = new URL(`${BASE}/${String(path).replace(/^\/+/, '')}`, window.location.origin);
		if (params) {
			Object.entries(params).forEach(([key, value]) => {
				if (value === undefined || value === null || value === '') return;
				if (Array.isArray(value)) value.forEach(item => url.searchParams.append(`${key}[]`, item));
				else url.searchParams.set(key, String(value));
			});
		}
		return url.pathname + url.search;
	}

	/*
	 * Chunked uploads: files in a FormData that are larger than DIRECT_UPLOAD_LIMIT are uploaded in chunks first
	 * (POST /uploads, PUT /uploads/{id}?index=N, see controller/UploadController.php) and the request then only
	 * contains "<field>Upload=<uploadID>" instead of the file. So no request is larger than a chunk, which keeps
	 * large lossless files below the request size limit of reverse proxies (Cloudflare: 100 MB).
	 */

	/** Files up to this size are sent inside the request itself. */
	const DIRECT_UPLOAD_LIMIT = 16 * 1024 * 1024;
	/** Chunks sent at the same time, so the connection stays busy between the requests of the chunks. */
	const PARALLEL_CHUNKS = 3;
	/** Attempts per chunk on network errors and 5xx responses. */
	const CHUNK_ATTEMPTS = 4;

	/**
	 * Completed (or running) uploads: File -> Promise<uploadID>. If the request fails (e.g. a missing form field),
	 * sending the form again reuses the upload instead of uploading the file again.
	 * @type {WeakMap<File, Promise<string>>}
	 */
	const uploads = new WeakMap();

	/**
	 * @callback UploadProgress
	 * @param {{loaded: number, total: number}} progress bytes of the chunked uploads of the request
	 */

	/**
	 * Sends one chunk, retrying network errors and server errors with a growing pause.
	 * XMLHttpRequest instead of fetch() because only it reports the upload progress.
	 * @param uploadID
	 * @param index
	 * @param blob
	 * @param {function(number): void} onProgress bytes of this chunk sent so far
	 */
	function sendChunk(uploadID, index, blob, onProgress) {
		const attempt = number => new Promise((resolve, reject) => {
			const xhr = new XMLHttpRequest();
			xhr.open('PUT', buildUrl(`uploads/${encodeURIComponent(uploadID)}`, {index}));
			xhr.withCredentials = true;
			xhr.setRequestHeader('Accept', 'application/json');
			xhr.setRequestHeader('Content-Type', 'application/octet-stream');
			xhr.upload.onprogress = event => onProgress(event.loaded);
			xhr.onload = () => {
				let data = null;
				try {
					data = xhr.responseText === '' ? null : JSON.parse(xhr.responseText);
				} catch (error) {
					data = null;
				}
				if (xhr.status >= 200 && xhr.status < 300) resolve(data);
				else reject(new ApiError(data?.error ?? `Upload failed (${xhr.status})`, xhr.status, data));
			};
			xhr.onerror = () => reject(new ApiError('Network error during the upload, please try again.', 0));
			xhr.send(blob);
		}).catch(async error => {
			const retry = error.status === 0 || error.status >= 500 || error.status === 408 || error.status === 429;
			if (!retry || number >= CHUNK_ATTEMPTS) throw error;
			onProgress(0);
			await new Promise(resolve => setTimeout(resolve, 1000 * 2 ** (number - 1)));
			return attempt(number + 1);
		});
		return attempt(1);
	}

	/**
	 * Uploads a file in chunks and returns its uploadID.
	 * @param {File} file
	 * @param {function(number): void} onProgress bytes uploaded so far
	 * @returns {Promise<string>}
	 */
	async function uploadInChunks(file, onProgress) {
		const {uploadID, chunkSize, chunks} = await send('POST', 'uploads', {body: {name: file.name, size: file.size}});
		const loaded = new Array(chunks).fill(0);
		let next = 0;
		let failed = false;

		// Each worker sends one chunk after the other, PARALLEL_CHUNKS workers run at the same time
		const worker = async () => {
			while (!failed && next < chunks) {
				const index = next++;
				const blob = file.slice(index * chunkSize, Math.min(file.size, (index + 1) * chunkSize));
				await sendChunk(uploadID, index, blob, bytes => {
					loaded[index] = bytes;
					onProgress(loaded.reduce((sum, value) => sum + value, 0));
				});
				loaded[index] = blob.size;
			}
		};
		try {
			await Promise.all(Array.from({length: Math.min(PARALLEL_CHUNKS, chunks)}, worker));
		} catch (error) {
			failed = true;
			send('DELETE', `uploads/${encodeURIComponent(uploadID)}`).catch(() => {
			});
			throw error;
		}
		onProgress(file.size);
		return uploadID;
	}

	/** Large files of the FormData, see DIRECT_UPLOAD_LIMIT. */
	function largeFiles(formData) {
		return [...formData.values()].filter(value => value instanceof File && value.size > DIRECT_UPLOAD_LIMIT);
	}

	/**
	 * Replaces the large files of formData with uploadIDs of chunked uploads.
	 * Without login (e.g. the profile picture at sign up) chunked uploads aren't possible, then the file is sent as it is.
	 * @param {FormData} formData
	 * @param {?UploadProgress} onUploadProgress
	 * @returns {Promise<FormData>}
	 */
	async function uploadLargeFiles(formData, onUploadProgress) {
		const files = largeFiles(formData);
		const total = files.reduce((sum, file) => sum + file.size, 0);
		const loaded = new Map(files.map(file => [file, 0]));
		const report = () => onUploadProgress?.({
			loaded: [...loaded.values()].reduce((sum, value) => sum + value, 0),
			total
		});

		const result = new FormData();
		for (const [key, value] of formData) {
			if (!files.includes(value)) {
				result.append(key, value);
				continue;
			}
			let upload = uploads.get(value);
			if (upload === undefined) {
				upload = uploadInChunks(value, bytes => {
					loaded.set(value, bytes);
					report();
				});
				uploads.set(value, upload);
				upload.catch(() => uploads.delete(value));
			}
			try {
				result.append(`${key}Upload`, await upload);
				loaded.set(value, value.size);
				report();
			} catch (error) {
				if (error.status !== 401) throw error;
				result.append(key, value);
			}
		}
		return result;
	}

	/**
	 * @param {string} method
	 * @param {string} path   e.g. 'songs/5' (relative to /api/v1)
	 * @param {object} [options]
	 * @param {object} [options.params] query parameters
	 * @param {FormData|object} [options.body] FormData is sent as multipart, plain objects as JSON. Large files in a
	 *     FormData are uploaded in chunks first (see DIRECT_UPLOAD_LIMIT).
	 * @param {?UploadProgress} [options.onUploadProgress] progress of the chunked uploads, e.g. for a progress bar
	 * @returns {Promise<any>} the parsed JSON response (null for an empty body), see the typedefs above
	 */
	async function request(method, path, {params = null, body = null, onUploadProgress = null} = {}) {
		if (!(body instanceof FormData) || largeFiles(body).length === 0) return send(method, path, {params, body});

		const files = largeFiles(body);
		const forget = () => files.forEach(file => uploads.delete(file));
		for (let attempt = 1; ; attempt++) {
			const data = await uploadLargeFiles(body, onUploadProgress);
			try {
				const result = await send(method, path, {params, body: data});
				forget(); // the server deleted the uploads after using them
				return result;
			} catch (error) {
				// 410: an upload expired in the meantime, upload the files again
				if (error.status !== 410 || attempt > 1) throw error;
				forget();
			}
		}
	}

	/** request() without chunked uploads. */
	async function send(method, path, {params = null, body = null} = {}) {
		const init = {method, credentials: 'same-origin', headers: {'Accept': 'application/json'}};
		if (body instanceof FormData) {
			init.body = body;
			// PHP < 8.4 only parses multipart bodies of POST requests, so other methods are tunneled through POST
			if (method !== 'POST') {
				init.method = 'POST';
				init.headers['X-HTTP-Method-Override'] = method;
			}
		} else if (body !== null && body !== undefined) {
			init.body = JSON.stringify(body);
			init.headers['Content-Type'] = 'application/json';
		}

		let response;
		try {
			response = await fetch(buildUrl(path, params), init);
		} catch (error) {
			throw new ApiError('Network error, please try again.', 0);
		}

		let data = null;
		const text = await response.text();
		if (text !== '') {
			try {
				data = JSON.parse(text);
			} catch (error) {
				data = null;
			}
		}

		if (!response.ok) {
			const message = data?.error ?? data?.message ?? `Request failed (${response.status})`;
			throw new ApiError(message, response.status, data);
		}
		return data;
	}

	let mePromise = null;

	/**
	 * The logged-in user (incl. email, artistID) or null. Cached per page load.
	 * @returns {Promise<?CurrentUser>}
	 */
	function me({refresh = false} = {}) {
		if (mePromise === null || refresh) {
			mePromise = request('GET', 'auth/me').catch(error => {
				if (error.status === 401) return null;
				throw error;
			});
		}
		return mePromise;
	}

	function loginUrl() {
		return `${ROOT}/account/login.php?redirect=${encodeURIComponent(location.pathname + location.search)}`;
	}

	/**
	 * Resolves with the current user if they may see the page, otherwise redirects
	 * (not logged in -> login, no access -> /blocked.php, not admin -> /admin/blocked.php)
	 * and returns a promise that never resolves, so callers can simply `await` it.
	 * @returns {Promise<CurrentUser>}
	 */
	async function requireAccess({admin = false} = {}) {
		/** @type {?CurrentUser} */
		let user;
		try {
			user = await me();
		} catch (error) {
			console.error(error);
			user = null;
		}
		let target = null;
		if (user === null) target = loginUrl();
		else if (!user.hasAccess) target = `${ROOT}/blocked.php`;
		else if (admin && !user.isAdmin) target = `${ROOT}/admin/blocked.php`;

		if (target !== null) {
			location.replace(target);
			return new Promise(() => {
			});
		}
		return user;
	}

	/**
	 * @param {?string} imageID
	 * @param {'thumbnail'|'large'|'jpeg'|'original'} size
	 * @param {'song'|'album'|'playlist'|'artist'|'user'|'label'} fallback default image when imageID is empty
	 */
	function imageUrl(imageID, size = 'thumbnail', fallback = 'song') {
		if (imageID === null || imageID === undefined || imageID === '') {
			return ROOT + (DEFAULT_IMAGES[fallback] ?? DEFAULT_IMAGES.song);
		}
		return `${BASE}/images/${encodeURIComponent(imageID)}?size=${encodeURIComponent(size)}`;
	}

	/** Cover of Liked Music: the filled heart on a gradient. */
	const LIKED_MUSIC_COVER = '/assets/images/likedMusic.svg';

	/**
	 * Cover of a playlist. Liked Music has no image of its own and always shows LIKED_MUSIC_COVER.
	 * @param {Playlist} playlist
	 * @param {'thumbnail'|'large'|'jpeg'|'original'} size
	 */
	function playlistImageUrl(playlist, size = 'thumbnail') {
		if (playlist.kind === 'likes') return ROOT + LIKED_MUSIC_COVER;
		return imageUrl(playlist.imageID, size, 'playlist');
	}

	/** Songs with at least this bit depth are hi-res and get the HD badge. */
	const HI_RES_BIT_DEPTH = 24;

	/** @param {{bitDepth?: ?number}} song API song or queue entry */
	function isHiRes(song) {
		return Number(song?.bitDepth) >= HI_RES_BIT_DEPTH;
	}

	/**
	 * HD badge shown next to the title of hi-res songs (song cards, player, queue), null for other songs.
	 * The tooltip shows bit depth and sample rate, e.g. "Hi-Res: 24 bit / 96 kHz". Styles: .hd-badge in mainStyle.css.
	 * @param {{bitDepth?: ?number, sampleRate?: ?number}} song
	 * @returns {?HTMLElement}
	 */
	function hdBadge(song) {
		if (!isHiRes(song)) return null;
		const badge = document.createElement('i');
		badge.className = 'bi bi-hd-badge hd-badge';
		const sampleRate = Number(song.sampleRate) > 0
			? ` / ${(Number(song.sampleRate) / 1000).toLocaleString('en-US', {maximumFractionDigits: 3})} kHz`
			: '';
		badge.title = `Hi-Res: ${Number(song.bitDepth)} bit${sampleRate}`;
		badge.setAttribute('role', 'img');
		badge.setAttribute('aria-label', badge.title);
		return badge;
	}

	function imageDownloadUrl(imageID, size = 'original') {
		return `${BASE}/images/${encodeURIComponent(imageID)}/download?size=${encodeURIComponent(size)}`;
	}

	/** Values of the API's format parameter, see AudioFormat in objects/Audio.php. */
	const AUDIO_FORMATS = ['flac-max', 'flac-normal', 'opus-high', 'opus-medium', 'opus-low'];
	const DEFAULT_AUDIO_FORMAT = 'flac-normal';
	/** Values saved before the qualities existed. */
	const OLD_AUDIO_FORMATS = {flac: 'flac-max', opus: 'opus-high'};

	/*
	 * Playback preferences of this browser (localStorage), changed from the top bar / player and the settings page.
	 * Changes are announced with the events 'audioFormatChanged' ({format}), 'coverBackgroundChanged' ({enabled}),
	 * 'normalizationChanged' ({level}) and 'spectrumChanged' ({enabled}),
	 * also when another tab changed them.
	 */

	/** Preferred streaming format, one of AUDIO_FORMATS. */
	function audioFormat() {
		const saved = localStorage.getItem('audioFormat');
		const format = OLD_AUDIO_FORMATS[saved] ?? saved;
		return AUDIO_FORMATS.includes(format) ? format : DEFAULT_AUDIO_FORMAT;
	}

	/** @param {string} format one of AUDIO_FORMATS */
	function setAudioFormat(format) {
		if (!AUDIO_FORMATS.includes(format) || format === localStorage.getItem('audioFormat')) return;
		localStorage.setItem('audioFormat', format);
		document.dispatchEvent(new CustomEvent('audioFormatChanged', {detail: {format}}));
	}

	/** Whether the blurred cover of the current song is shown behind the page (see playerStyle.css). */
	function coverBackground() {
		return localStorage.getItem('playerCoverBackground') !== 'off';
	}

	/** @param {boolean} enabled */
	function setCoverBackground(enabled) {
		localStorage.setItem('playerCoverBackground', enabled ? 'on' : 'off');
		document.dispatchEvent(new CustomEvent('coverBackgroundChanged', {detail: {enabled}}));
	}

	/**
	 * Volume normalization levels, see components/audioEngine.js for the target loudness of each.
	 * 'off' plays every song as it was mastered.
	 */
	const NORMALIZATION_LEVELS = ['off', 'loud', 'medium', 'quiet'];

	/** Volume normalization level, one of NORMALIZATION_LEVELS. */
	function normalization() {
		const saved = localStorage.getItem('playerNormalization');
		return NORMALIZATION_LEVELS.includes(saved) ? saved : 'off';
	}

	/** @param {string} level one of NORMALIZATION_LEVELS */
	function setNormalization(level) {
		if (!NORMALIZATION_LEVELS.includes(level)) return;
		localStorage.setItem('playerNormalization', level);
		document.dispatchEvent(new CustomEvent('normalizationChanged', {detail: {level}}));
	}

	/** Whether the spectrum is shown behind the player. Off by default for users who prefer reduced motion. */
	function spectrum() {
		const saved = localStorage.getItem('playerSpectrum');
		if (saved === 'on' || saved === 'off') return saved === 'on';
		return !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
	}

	/** @param {boolean} enabled */
	function setSpectrum(enabled) {
		localStorage.setItem('playerSpectrum', enabled ? 'on' : 'off');
		document.dispatchEvent(new CustomEvent('spectrumChanged', {detail: {enabled}}));
	}

	/**
	 * Whether similar songs are played when the queue ends (see MusicPlayer.extendQueue() in components/player.js).
	 * Only has an effect while the user's recommendations are on (Settings -> Recommendations).
	 */
	function autoplay() {
		return localStorage.getItem('playerAutoplay') !== 'off';
	}

	/** @param {boolean} enabled */
	function setAutoplay(enabled) {
		localStorage.setItem('playerAutoplay', enabled ? 'on' : 'off');
		document.dispatchEvent(new CustomEvent('autoplayChanged', {detail: {enabled}}));
	}

	/**
	 * Short message at the bottom of the page (Bootstrap toast), e.g. after an action from a song menu.
	 * @param {string} message
	 * @param {string} [type] Bootstrap color, e.g. 'success' or 'danger'
	 */
	function toast(message, type = 'dark') {
		let container = document.getElementById('api-toast-container');
		if (!container) {
			container = document.createElement('div');
			container.id = 'api-toast-container';
			container.className = 'toast-container position-fixed bottom-0 start-50 translate-middle-x p-3';
			container.style.zIndex = '1200';
			document.body.appendChild(container);
		}
		const element = document.createElement('div');
		element.className = `toast align-items-center text-bg-${type} border-0`;
		element.setAttribute('role', 'status');
		element.setAttribute('aria-live', 'polite');
		element.innerHTML = '<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>';
		element.querySelector('.toast-body').textContent = message;
		container.appendChild(element);
		element.addEventListener('hidden.bs.toast', () => element.remove());
		if (window.bootstrap?.Toast) {
			new window.bootstrap.Toast(element, {delay: 4000}).show();
		} else {
			element.classList.add('show');
			setTimeout(() => element.remove(), 4000);
		}
	}

	// Changes from other tabs
	window.addEventListener('storage', event => {
		if (event.key === 'audioFormat') {
			document.dispatchEvent(new CustomEvent('audioFormatChanged', {detail: {format: audioFormat()}}));
		} else if (event.key === 'playerCoverBackground') {
			document.dispatchEvent(new CustomEvent('coverBackgroundChanged', {detail: {enabled: coverBackground()}}));
		} else if (event.key === 'playerNormalization') {
			document.dispatchEvent(new CustomEvent('normalizationChanged', {detail: {level: normalization()}}));
		} else if (event.key === 'playerSpectrum') {
			document.dispatchEvent(new CustomEvent('spectrumChanged', {detail: {enabled: spectrum()}}));
		} else if (event.key === 'playerAutoplay') {
			document.dispatchEvent(new CustomEvent('autoplayChanged', {detail: {enabled: autoplay()}}));
		}
	});

	function audioUrl(audioID, format = audioFormat()) {
		if (audioID === null || audioID === undefined) return null;
		return `${BASE}/audio/${encodeURIComponent(audioID)}?format=${encodeURIComponent(format)}`;
	}

	function audioDownloadUrl(audioID, format = 'flac-max') {
		return `${BASE}/audio/${encodeURIComponent(audioID)}/download?format=${encodeURIComponent(format)}`;
	}

	/** Escapes text for use inside HTML strings (prefer textContent where possible). */
	function escapeHtml(value) {
		return String(value ?? '').replace(/[&<>"']/g, char => ({
			'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
		})[char]);
	}

	/** Milliseconds -> "m:ss", or "1h 02 min 03 sec" for an hour or more. */
	function formatDuration(milliseconds) {
		if (!Number.isFinite(Number(milliseconds))) return '';
		const totalSeconds = Math.floor(Number(milliseconds) / 1000);
		const minutes = Math.floor(totalSeconds / 60);
		const seconds = String(totalSeconds % 60).padStart(2, '0');
		if (minutes >= 60) {
			const hours = Math.floor(minutes / 60);
			return `${hours}h ${String(minutes % 60).padStart(2, '0')} min ${seconds} sec`;
		}
		return `${minutes}:${seconds}`;
	}

	/**
	 * Fills element with the description text (descriptions are stored separately and referenced by descriptionID).
	 * The element is hidden while empty.
	 */
	async function loadDescription(descriptionID, element) {
		element.textContent = '';
		element.classList.add('d-none');
		if (descriptionID === null || descriptionID === undefined) return;
		try {
			const {description} = await request('GET', `descriptions/${encodeURIComponent(descriptionID)}`);
			element.textContent = description ?? '';
			element.classList.toggle('d-none', !description);
		} catch (error) {
			console.error('Unable to load description:', error);
		}
	}

	/** Query parameter of the current page, e.g. Api.pageParam('id'). */
	function pageParam(name) {
		return new URLSearchParams(location.search).get(name);
	}

	/** Whether value has the format of an entity ID (7 alphanumeric characters, case-insensitive, see Database::isValidID()). */
	function isValidID(value) {
		return typeof value === 'string' && /^[0-9a-z]{7}$/i.test(value);
	}

	/** Can be used instead of the ID of the current user's Liked Music playlist, e.g. Api.get('playlists/LM'). */
	const LIKES_ALIAS = 'LM';

	/** Whether value is a playlist ID or LIKES_ALIAS (case-insensitive). */
	function isPlaylistID(value) {
		return isValidID(value) || (typeof value === 'string' && value.toUpperCase() === LIKES_ALIAS);
	}

	window.ApiError = ApiError;
	window.Api = {
		ROOT,
		BASE,
		AUDIO_FORMATS,
		LIKES_ALIAS,
		request,
		/**
		 * @param {string} path
		 * @param {object} [params] query parameters
		 * @returns {Promise<any>}
		 */
		get: (path, params) => request('GET', path, {params}),
		/**
		 * @param {string} path
		 * @param {FormData|object} [body]
		 * @param {{onUploadProgress?: UploadProgress}} [options] progress of chunked uploads of large files
		 * @returns {Promise<any>}
		 */
		post: (path, body, options = {}) => request('POST', path, {body: body ?? {}, ...options}),
		/**
		 * @param {string} path
		 * @param {FormData|object} [body]
		 * @param {{onUploadProgress?: UploadProgress}} [options] progress of chunked uploads of large files
		 * @returns {Promise<any>}
		 */
		patch: (path, body, options = {}) => request('PATCH', path, {body: body ?? {}, ...options}),
		/**
		 * @param {string} path
		 * @param {FormData|object} [body]
		 * @returns {Promise<any>}
		 */
		put: (path, body) => request('PUT', path, {body: body ?? {}}),
		/**
		 * @param {string} path
		 * @param {FormData|object} [body]
		 * @returns {Promise<any>}
		 */
		del: (path, body) => request('DELETE', path, {body: body ?? null}),
		me,
		requireAccess,
		loginUrl,
		imageUrl,
		playlistImageUrl,
		imageDownloadUrl,
		hdBadge,
		audioFormat,
		setAudioFormat,
		coverBackground,
		setCoverBackground,
		NORMALIZATION_LEVELS,
		normalization,
		setNormalization,
		spectrum,
		setSpectrum,
		autoplay,
		setAutoplay,
		toast,
		audioUrl,
		audioDownloadUrl,
		escapeHtml,
		formatDuration,
		loadDescription,
		pageParam,
		isValidID,
		isPlaylistID
	};
})(window);
