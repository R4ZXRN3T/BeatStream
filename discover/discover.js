/**
 * Options shared by all discover lists.
 * @typedef {Object} DiscoverListOptions
 * @property {string} endpoint     list endpoint relative to /api/v1, e.g. 'songs'
 * @property {string} containerId  element the items are rendered into
 * @property {string} selectId     sort <select>
 * @property {string} emptyMessage
 * @property {number} [pageSize]
 */

/**
 * Options of the song / collection lists, cardOptions are passed on to createSongCard() / renderCollectionCards().
 * @typedef {DiscoverListOptions & {cardOptions?: Object}} DiscoverCardListOptions
 */

/**
 * Infinite scrolling list for the discover pages.
 *
 * The sort <select> uses values like "title:asc". The selected sort is kept in the page URL
 * (?sortBy=title&sortOrder=asc) so reloading or navigating back keeps it.
 *
 * @param {DiscoverListOptions & {renderPage: function(Array, boolean): void}} config renderPage renders a page of
 *     items, second argument: is first page
 */
function initDiscoverList(config) {
	const {endpoint, containerId, selectId, renderPage, emptyMessage, pageSize = 48} = config;
	const container = document.getElementById(containerId);
	const select = document.getElementById(selectId);

	const sentinel = document.createElement('div');
	sentinel.className = 'text-center my-4';
	container.after(sentinel);

	let offset = 0;
	let done = false;
	let loading = false;
	let generation = 0;

	// Restore the sort from the URL, if it is one of the options.
	const params = new URLSearchParams(location.search);
	const urlSort = `${params.get('sortBy')}:${(params.get('sortOrder') ?? 'asc').toLowerCase()}`;
	if ([...select.options].some(option => option.value === urlSort)) select.value = urlSort;

	function currentSort() {
		const [sortBy, sortOrder] = select.value.split(':');
		return {sortBy, sortOrder};
	}

	function setStatus(text) {
		sentinel.textContent = text;
	}

	function sentinelVisible() {
		return sentinel.getBoundingClientRect().top < window.innerHeight + 400;
	}

	async function loadMore() {
		if (loading || done) return;
		loading = true;
		const currentGeneration = generation;
		setStatus('Loading...');

		try {
			const items = await Api.get(endpoint, {...currentSort(), limit: pageSize, offset});
			if (currentGeneration !== generation) return;

			const first = offset === 0;
			offset += items.length;
			if (items.length < pageSize) done = true;

			if (first && items.length === 0) {
				container.innerHTML = `<p class="col-12 text-center">${Api.escapeHtml(emptyMessage)}</p>`;
			} else if (items.length > 0) {
				renderPage(items, first);
			}
			setStatus('');
		} catch (error) {
			if (currentGeneration !== generation) return;
			console.error(error);
			done = true;
			setStatus(`Unable to load more items: ${error.message}`);
		} finally {
			if (currentGeneration === generation) loading = false;
		}

		// Keep loading while the end of the list is still on screen.
		if (currentGeneration === generation && !done && sentinelVisible()) void loadMore();
	}

	function reset() {
		generation++;
		offset = 0;
		done = false;
		loading = false;
		container.replaceChildren();
		void loadMore();
	}

	select.addEventListener('change', () => {
		const {sortBy, sortOrder} = currentSort();
		const url = new URL(location.href);
		url.searchParams.set('sortBy', sortBy);
		url.searchParams.set('sortOrder', sortOrder);
		history.replaceState(null, '', url);
		reset();
	});

	new IntersectionObserver(entries => {
		if (entries.some(entry => entry.isIntersecting)) void loadMore();
	}, {rootMargin: '400px'}).observe(sentinel);

	reset();
}

/**
 * Discover list of song cards. All loaded songs form the player queue when a song is clicked.
 * @param {DiscoverCardListOptions} config
 */
function initDiscoverSongList(config) {
	const {cardOptions = {}, ...listConfig} = config;
	const container = document.getElementById(listConfig.containerId);
	let queue = [];

	// Set the queue right before the player's click handler (on document) reads it.
	container.addEventListener('click', event => {
		const card = event.target.closest('.card-body[data-song-id]');
		if (card) card.dataset.songQueue = JSON.stringify(queue);
	});

	initDiscoverList({
		...listConfig,
		renderPage(items, first) {
			if (first) queue = [];
			const songs = items.map(normalizeSong);
			const fragment = document.createDocumentFragment();
			songs.forEach((song, index) => {
				fragment.appendChild(createSongCard(song, {...cardOptions, index: queue.length + index}));
			});
			queue.push(...songs.map(toQueueSong));
			container.appendChild(fragment);
			if (typeof window.initializeSongMenus === 'function') window.initializeSongMenus(container);
		}
	});
}

/**
 * Discover list of album / artist / playlist cards (see components/createCollectionCards.js).
 * @param {'album'|'artist'|'playlist'} type
 * @param {DiscoverCardListOptions} config
 */
function initDiscoverCollectionList(type, config) {
	const {cardOptions = {}, ...listConfig} = config;
	let items = [];

	initDiscoverList({
		...listConfig,
		renderPage(page, first) {
			items = first ? page : items.concat(page);
			// renderCollectionCards replaces the content, so render everything loaded so far.
			renderCollectionCards(type, items, {...cardOptions, containerId: listConfig.containerId});
		}
	});
}
