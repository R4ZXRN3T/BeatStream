const PROJECT_ROOT = window.PROJECT_ROOT ?? '';

function createSongCard(song, options = {}) {
	const {
		showIndex = false,
		showDuration = true,
		showArtistLinks = true,
		index = 0,
		containerClass = 'col-12 col-md-6',
		albumView = false
	} = options;

	const template = document.getElementById('song-card-template');
	const element = template.content.firstElementChild.cloneNode(true);

	// Container
	element.className = containerClass;

	const body = element.querySelector('.card-body');

	// Store only the ID on the element
	body.dataset.songId = song.songID;

	if (options.queueData) {
		body.dataset.songQueue = JSON.stringify(options.queueData);
	}

	// Image
	const image = element.querySelector('.song-image');

	if (albumView) {
		image.classList.add('d-none');

		const coverIndex = element.querySelector('.song-cover-index-container');
		coverIndex.classList.remove('d-none');

		coverIndex.querySelector('.song-cover-index').textContent = index + 1;
	} else {
		image.src = Api.imageUrl(song.imageID, 'thumbnail', 'song');

		image.alt = song.title;
	}

	// Index
	if (showIndex) {
		const indexElement = element.querySelector('.song-index');

		indexElement.textContent = index + 1;
		indexElement.classList.remove('d-none');
	}

	// Title (links to the song page; the rest of the card still plays the song)
	const titleLink = document.createElement('a');
	titleLink.href = `${PROJECT_ROOT}/view/song.php?id=${encodeURIComponent(song.songID)}`;
	titleLink.className = 'custom-link';
	titleLink.textContent = song.title;
	titleLink.addEventListener('click', event => {
		event.stopPropagation();
	});
	element.querySelector('.song-title').replaceChildren(titleLink);
	const badge = Api.hdBadge(song);
	if (badge) element.querySelector('.song-title-row').append(badge);

	// Artists
	const artistContainer = element.querySelector('.song-artist');

	renderArtists(
		artistContainer,
		song.artists ?? [],
		showArtistLinks
	);

	marquee(element.querySelector('.song-title'));
	marquee(artistContainer);

	// Liked Music toggle
	Likes.bind(element.querySelector('.song-like-btn'), song.songID);

	// Duration
	const durationContainer = element.querySelector(
		'.song-duration-menu-container'
	);

	if (showDuration) {
		element.querySelector('.song-duration').textContent =
			formatDuration(song.songLength);
	} else {
		durationContainer.classList.add('d-none');
	}

	return element;
}

function renderArtists(container, artists, showLinks) {
	container.replaceChildren();

	artists.forEach((artist, index) => {
		if (index > 0) {
			container.appendChild(document.createTextNode(', '));
		}

		if (showLinks && artist.id) {
			const link = document.createElement('a');

			link.href = `${PROJECT_ROOT}/view/artist.php?id=${encodeURIComponent(artist.id)}`;
			link.className = 'custom-link';

			// Prevent clicking the artist from triggering the song card.
			link.addEventListener('click', event => {
				event.stopPropagation();
			});

			link.textContent = artist.name;

			container.appendChild(link);
		} else {
			container.appendChild(
				document.createTextNode(artist.name)
			);
		}
	});
}

function formatDuration(milliseconds) {
	return Api.formatDuration(milliseconds);
}

function normalizeSong(song) {
	const artists = (song.artists ?? []).map((artist, index) => (
		typeof artist === 'string'
			? {name: artist, id: song.artistIDs?.[index]}
			: artist
	));

	return {
		...song,
		songID: song.songID ?? song.id,
		artists,
		artistIDs: song.artistIDs ?? artists.map(artist => artist.id)
	};
}

/**
 * Loads songs from an API endpoint (relative to /api/v1, e.g. 'songs/random' or `albums/${id}/songs`)
 * and renders them. options.params is sent as query parameters.
 */
async function loadSongs(endpoint, options = {}) {
	const songs = (await Api.get(endpoint, options.params)).map(normalizeSong);

	renderSongs(songs, options);
	return songs;
}

function renderSongs(songs, options = {}) {
	const container = document.getElementById(options.containerId ?? 'song-list');
	if (!container) throw new Error('Song list container not found');

	if (songs.length === 0) {
		container.innerHTML = `<p class="col-12 text-center">${options.emptyMessage ?? 'No songs available.'}</p>`;
		return;
	}

	const fragment = document.createDocumentFragment();
	const queueData = songs.map(song => toQueueSong(song, options.queueAlbum));

	songs.forEach((song, index) => {
		const card = createSongCard(song, {
			...options,
			index,
			queueData
		});

		fragment.appendChild(card);
	});

	container.replaceChildren(fragment);
	if (typeof window.initializeSongMenus === 'function') {
		window.initializeSongMenus(container);
	}
	container.dispatchEvent(new CustomEvent('songsRendered', {bubbles: true}));
}

/**
 * The song format used by the player queue (data-song-queue attributes and window.player).
 * album ({albumID, title, imageID}) is optional: when given (album view), the player shows the
 * album cover and knows the album while the song plays. imageID stays the song's own image.
 */
function toQueueSong(song, album = null) {
	const normalized = normalizeSong(song);
	const entry = {
		songID: normalized.songID,
		title: normalized.title,
		artists: normalized.artists.map(artist => artist.name).join(', '),
		artistIDs: normalized.artistIDs,
		audioID: normalized.audioID ?? null,
		imageID: normalized.imageID ?? null,
		songLength: normalized.songLength ?? 0,
		bitDepth: normalized.bitDepth ?? null,
		sampleRate: normalized.sampleRate ?? null
	};
	if (album && album.albumID !== undefined && album.albumID !== null) {
		entry.albumID = album.albumID;
		entry.albumTitle = album.title ?? null;
		entry.albumImageID = album.imageID ?? null;
	}
	return entry;
}
