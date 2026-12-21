// Three-dot menus for song cards and the player (download audio/image, add to playlist, view album).
// Requires components/api.js (Api) to be loaded first.

/**
 * Media IDs of a song. Read from the card's data-song-queue (toQueueSong() entries) or,
 * as a fallback, fetched from the API.
 * @returns {Promise<{songID, audioID, imageID}>}
 */
async function getSongMediaInfo(songId, card = null) {
	if (card && card.dataset.songQueue) {
		try {
			const queue = JSON.parse(card.dataset.songQueue);
			const entry = Array.isArray(queue) ? queue.find(song => String(song.songID) === String(songId)) : null;
			if (entry && 'audioID' in entry && 'imageID' in entry) {
				return {songID: entry.songID, audioID: entry.audioID, imageID: entry.imageID};
			}
		} catch (_) {
			// fall through to the API
		}
	}
	const song = await Api.get(`songs/${encodeURIComponent(songId)}`);
	return {songID: song.songID, audioID: song.audioID ?? null, imageID: song.imageID ?? null};
}

function handleSongMenuError(error, fallbackMessage) {
	if (error && error.status === 401) {
		redirectToLogin();
		return;
	}
	alert(error?.message || fallbackMessage);
}

/**
 * Fills a dropdown menu with the song actions.
 * @param {HTMLElement} menu
 * @param {string|number} songId
 * @param {function(): Promise<{audioID, imageID}>} getInfo
 * @param {function(): void} closeMenu
 * @param {?(string|number)} albumId known album (e.g. song queued from an album view); otherwise looked up
 */
function fillSongMenu(menu, songId, getInfo, closeMenu, albumId = null) {
	menu.replaceChildren();

	function addItem(label, handler) {
		const button = document.createElement('button');
		button.type = 'button';
		button.className = 'dropdown-item';
		button.textContent = label;
		button.addEventListener('click', function (e) {
			e.stopPropagation();
			handler();
		});
		menu.appendChild(button);
	}

	function addDivider() {
		const divider = document.createElement('div');
		divider.className = 'dropdown-divider';
		menu.appendChild(divider);
	}

	// Recommendation actions, removed again below if the user turned the recommendations off
	const firstItem = menu.childElementCount;
	addItem('Start radio', function () {
		closeMenu();
		if (window.player) void window.player.startRadio(String(songId));
	});
	addItem('Not interested', async function () {
		closeMenu();
		try {
			await Api.post('recommendations/not-interested', {songID: String(songId)});
			Api.toast("You won't get this song recommended anymore. Undo it in Settings → Recommendations.");
			document.dispatchEvent(new CustomEvent('songNotInterested', {detail: {songId: String(songId)}}));
		} catch (error) {
			handleSongMenuError(error, 'Failed to save that.');
		}
	});
	addItem("Don't recommend this artist", async function () {
		closeMenu();
		try {
			/** @type {Song} */
			const song = await Api.get(`songs/${encodeURIComponent(songId)}`);
			const artistID = song.artistIDs?.[0];
			if (!artistID) return;
			await Api.post('recommendations/not-interested', {artistID});
			Api.toast(`You won't get songs of ${song.artists[0]} recommended anymore. Undo it in Settings → Recommendations.`);
		} catch (error) {
			handleSongMenuError(error, 'Failed to save that.');
		}
	});
	addDivider();
	const recommendationItems = [...menu.children].slice(firstItem);
	Api.me().then(user => {
		if (!user?.recommendationsEnabled) recommendationItems.forEach(item => item.remove());
	}).catch(() => {
	});

	addItem('Download Audio', async function () {
		closeMenu();
		try {
			const info = await getInfo();
			if (info.audioID === null || info.audioID === undefined) {
				alert('This song has no audio file.');
				return;
			}
			window.location.href = Api.audioDownloadUrl(info.audioID);
		} catch (error) {
			handleSongMenuError(error, 'Failed to download the audio.');
		}
	});

	addDivider();

	[['original', 'Original'], ['large', 'Large'], ['thumbnail', 'Thumbnail']].forEach(([size, label]) => {
		addItem(`Download Image (${label})`, async function () {
			closeMenu();
			try {
				const info = await getInfo();
				if (info.imageID === null || info.imageID === undefined) {
					alert('This song has no image.');
					return;
				}
				window.location.href = Api.imageDownloadUrl(info.imageID, size);
			} catch (error) {
				handleSongMenuError(error, 'Failed to download the image.');
			}
		});
	});

	addDivider();

	addItem('Add to Playlist…', function () {
		closeMenu();
		ensureAddToPlaylistModal();
		void openAddToPlaylistModal(songId);
	});

	addDivider();

	addItem('View Album', async function () {
		if (albumId !== null && albumId !== undefined) {
			window.location.href = `${Api.ROOT}/view/album.php?id=${encodeURIComponent(albumId)}`;
			return;
		}
		/** @type {?SongAlbum} */
		let data;
		try {
			data = await Api.get(`songs/${encodeURIComponent(songId)}/album`);
		} catch (error) {
			if (error && error.status === 401) {
				redirectToLogin();
				return;
			}
			data = null;
		}
		if (!data || !data.album || !data.album.albumID) {
			alert('Album not found for this song.');
			return;
		}
		window.location.href = `${Api.ROOT}/view/album.php?id=${encodeURIComponent(data.album.albumID)}`;
	});
}

function initializeSongMenus(root = document) {
	root.querySelectorAll('.song-card .song-menu-container').forEach(function (container) {
		if (container.querySelector('.song-menu-btn')) return;
		const card = container.closest('.song-card .card-body');
		if (!card) return;
		const parent = container.closest('.song-duration-menu-container') || container.parentElement;
		const songId = card.getAttribute('data-song-id');

		const menuBtn = document.createElement('button');
		menuBtn.className = 'btn song-menu-btn';
		menuBtn.innerHTML = '<i class="bi bi-three-dot"></i>';

		const menu = document.createElement('div');
		menu.className = 'dropdown-menu song-dropdown-menu';
		menu.style.display = 'none';

		function closeMenu() {
			menu.style.display = 'none';
			container.classList.remove('menu-open');
			parent.classList.remove('menu-open');
		}

		let infoPromise = null;
		const getInfo = () => {
			if (infoPromise === null) {
				infoPromise = getSongMediaInfo(songId, card).catch(error => {
					infoPromise = null;
					throw error;
				});
			}
			return infoPromise;
		};

		fillSongMenu(menu, songId, getInfo, closeMenu);

		menuBtn.addEventListener('click', function (e) {
			e.stopPropagation();
			if (menu.style.display === 'block') {
				closeMenu();
			} else {
				menu.style.display = 'block';
				container.classList.add('menu-open');
				parent.classList.add('menu-open');
			}
		});

		// Prevent clicks inside the menu from bubbling up (to the card / closing it)
		menu.addEventListener('click', function (e) {
			e.stopPropagation();
		});

		// Close only when clicking outside this parent container
		document.body.addEventListener('click', function (e) {
			if (!parent.contains(e.target)) closeMenu();
		});

		container.appendChild(menuBtn);
		container.appendChild(menu);
	});
}

window.initializeSongMenus = initializeSongMenus;
initializeSongMenus();
document.addEventListener('songsRendered', event => {
	initializeSongMenus(event.target);
});

// Player-level three-dot menu, always visible near the queue button
(function initPlayerMenu() {
	const container = document.getElementById('playerMenuContainer');
	if (!container) return;

	const menuBtn = document.createElement('button');
	menuBtn.className = 'btn song-menu-btn';
	menuBtn.innerHTML = '<i class="bi bi-three-dot"></i>';

	const menu = document.createElement('div');
	menu.className = 'dropdown-menu song-dropdown-menu';
	menu.style.display = 'none';

	function getCurrentSong() {
		if (!window.player || !Array.isArray(window.player.queue)) return null;
		const idx = window.player.currentIndex;
		if (idx == null || idx < 0 || idx >= window.player.queue.length) return null;
		return window.player.queue[idx];
	}

	function closeMenu() {
		menu.style.display = 'none';
		container.classList.remove('menu-open');
	}

	function buildMenuItems() {
		const song = getCurrentSong();
		menu.replaceChildren();

		if (!song) {
			const disabled = document.createElement('div');
			disabled.className = 'dropdown-item text-muted';
			disabled.textContent = 'No song playing';
			menu.appendChild(disabled);
			return;
		}

		const getInfo = ('audioID' in song && 'imageID' in song)
			? () => Promise.resolve({songID: song.songID, audioID: song.audioID, imageID: song.imageID})
			: () => getSongMediaInfo(song.songID);
		fillSongMenu(menu, song.songID, getInfo, closeMenu, song.albumID ?? null);
	}

	menuBtn.addEventListener('click', function (e) {
		e.stopPropagation();
		if (menu.style.display === 'block') {
			closeMenu();
		} else {
			buildMenuItems(); // rebuild with the current song
			menu.style.display = 'block';
			container.classList.add('menu-open');
		}
	});

	menu.addEventListener('click', function (e) {
		e.stopPropagation();
	});

	document.body.addEventListener('click', function (e) {
		if (!container.contains(e.target)) closeMenu();
	});

	container.appendChild(menuBtn);
	container.appendChild(menu);
})();


// ----- Modal helpers -----

function redirectToLogin() {
	window.location.assign(Api.loginUrl());
}

function showPlaylistModalError(message) {
	const err = document.getElementById('playlistError');
	err.textContent = message;
	err.style.display = message ? 'block' : 'none';
}

function ensureAddToPlaylistModal() {
	if (document.getElementById('addToPlaylistModal')) return;

	// Styled by "Add to playlist dialog" in mainStyle.css, shown with style.display = 'flex'
	const modal = document.createElement('div');
	modal.id = 'addToPlaylistModal';
	modal.className = 'playlist-dialog-backdrop';
	modal.innerHTML = `
		<div class="playlist-dialog">
			<div class="playlist-dialog-header">Add to Playlist</div>
			<div class="playlist-dialog-body">
				<label for="playlistSelect" class="form-label small">Choose playlist</label>
				<select id="playlistSelect" class="form-select"></select>
				<div id="playlistError" class="text-danger small mt-2" style="display: none;"></div>
			</div>
			<div class="playlist-dialog-footer">
				<button id="cancelAddToPlaylistBtn" class="btn btn-secondary">Cancel</button>
				<button id="saveToPlaylistBtn" class="btn btn-primary">Add</button>
			</div>
			<input type="hidden" id="addToPlaylistSongId" />
		</div>
	`;
	document.body.appendChild(modal);

	// Wire buttons
	modal.querySelector('#cancelAddToPlaylistBtn').addEventListener('click', closeAddToPlaylistModal);
	modal.addEventListener('click', function (e) {
		if (e.target === modal) closeAddToPlaylistModal();
	});

	// Save action
	const saveBtn = modal.querySelector('#saveToPlaylistBtn');
	saveBtn.addEventListener('click', async function () {
		const songId = document.getElementById('addToPlaylistSongId').value;
		const playlistId = document.getElementById('playlistSelect').value;
		showPlaylistModalError('');

		if (!playlistId) {
			showPlaylistModalError('Please select a playlist.');
			return;
		}

		saveBtn.disabled = true;
		try {
			await Api.post(`playlists/${encodeURIComponent(playlistId)}/songs`, {songID: String(songId)});
			closeAddToPlaylistModal();
		} catch (error) {
			if (error.status === 401) {
				redirectToLogin();
				return;
			}
			if (error.status === 409) {
				showPlaylistModalError('This song is already in that playlist.');
				return;
			}
			showPlaylistModalError(error.message || 'Failed to add to playlist.');
		} finally {
			saveBtn.disabled = false;
		}
	});
}

async function openAddToPlaylistModal(songId) {
	const modal = document.getElementById('addToPlaylistModal');
	const select = document.getElementById('playlistSelect');
	document.getElementById('addToPlaylistSongId').value = songId;
	showPlaylistModalError('');
	select.innerHTML = '<option value="">Loading…</option>';
	modal.style.display = 'flex';

	try {
		const user = await Api.me();
		if (user === null) {
			redirectToLogin();
			return;
		}
		/** @type {Playlist[]} */
		const list = await Api.get(`users/${encodeURIComponent(user.userID)}/playlists`);
		select.innerHTML = '';
		if (!Array.isArray(list) || list.length === 0) {
			select.innerHTML = '<option value="">No playlists found</option>';
			return;
		}
		for (const playlist of list) {
			const opt = document.createElement('option');
			opt.value = playlist.playlistID;
			opt.textContent = playlist.name;
			select.appendChild(opt);
		}
	} catch (error) {
		if (error.status === 401) {
			redirectToLogin();
			return;
		}
		select.innerHTML = '<option value="">Failed to load</option>';
	}
}

function closeAddToPlaylistModal() {
	const modal = document.getElementById('addToPlaylistModal');
	if (modal) modal.style.display = 'none';
}
