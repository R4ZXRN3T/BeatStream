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
 * @property {number} playcount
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
 * @property {string[]} songIDs playlist order
 * @property {number} length number of songs
 * @property {number} duration total milliseconds
 * @property {?string} imageID
 * @property {?string} creatorID
 * @property {?string} creatorName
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
 * @typedef {User & {email: string, artistID: ?string, viaApiKey: boolean}} CurrentUser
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
		song: '/assets/images/defaultSong.webp',
		album: '/assets/images/defaultAlbum.webp',
		playlist: '/assets/images/defaultPlaylist.webp',
		artist: '/assets/images/defaultArtist.webp',
		user: '/assets/images/defaultUser.webp',
		label: '/assets/images/defaultAlbum.webp'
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

	/**
	 * @param {string} method
	 * @param {string} path   e.g. 'songs/5' (relative to /api/v1)
	 * @param {object} [options]
	 * @param {object} [options.params] query parameters
	 * @param {FormData|object} [options.body] FormData is sent as multipart, plain objects as JSON
	 * @returns {Promise<any>} the parsed JSON response (null for an empty body), see the typedefs above
	 */
	async function request(method, path, {params = null, body = null} = {}) {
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

	function imageDownloadUrl(imageID, size = 'original') {
		return `${BASE}/images/${encodeURIComponent(imageID)}/download?size=${encodeURIComponent(size)}`;
	}

	/** Preferred format from the top bar toggle ('opus' or 'flac'). */
	function audioFormat() {
		return localStorage.getItem('audioFormat') === 'flac' ? 'flac' : 'opus';
	}

	function audioUrl(audioID, format = audioFormat()) {
		if (audioID === null || audioID === undefined) return null;
		return `${BASE}/audio/${encodeURIComponent(audioID)}?format=${encodeURIComponent(format)}`;
	}

	function audioDownloadUrl(audioID, format = 'flac') {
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

	window.ApiError = ApiError;
	window.Api = {
		ROOT,
		BASE,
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
		 * @returns {Promise<any>}
		 */
		post: (path, body) => request('POST', path, {body: body ?? {}}),
		/**
		 * @param {string} path
		 * @param {FormData|object} [body]
		 * @returns {Promise<any>}
		 */
		patch: (path, body) => request('PATCH', path, {body: body ?? {}}),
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
		imageDownloadUrl,
		audioFormat,
		audioUrl,
		audioDownloadUrl,
		escapeHtml,
		formatDuration,
		loadDescription,
		pageParam,
		isValidID
	};
})(window);
