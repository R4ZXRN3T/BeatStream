(function () {
	const COLLECTION_PROJECT_ROOT = window.PROJECT_ROOT ?? '';

	function collectionImage(type, imageID, resolution = 'thumbnail') {
		return Api.imageUrl(imageID, resolution, type);
	}

	function collectionDuration(milliseconds) {
		const totalSeconds = Math.floor(Number(milliseconds || 0) / 1000);
		const minutes = Math.floor(totalSeconds / 60);
		return `${minutes}:${String(totalSeconds % 60).padStart(2, '0')}`;
	}

	function renderCollectionCards(type, items, options = {}) {
		const container = document.getElementById(options.containerId);
		const template = document.getElementById(`${type}-card-template`);
		if (!container || !template) throw new Error(`Missing ${type} card container or template`);

		if (!items.length) {
			container.innerHTML = `<p class="col-12 text-center">${options.emptyMessage ?? `No ${type}s available.`}</p>`;
			return;
		}

		const fragment = document.createDocumentFragment();
		items.forEach(item => {
			const wrapper = template.content.firstElementChild.cloneNode(true);
			let link = wrapper.querySelector('a');
			wrapper.className = options.containerClass ?? 'col-12 col-md-6 col-lg-4';

			if (type === 'album') {
				const compact = options.compact === true;
				const large = options.large === true;
				const href = `${COLLECTION_PROJECT_ROOT}/view/album.php?id=${encodeURIComponent(item.albumID)}`;
				// Album cards contain artist links and links can't be nested, so the card is a div that navigates on click.
				link = createClickableCard(link, href, item.title);
				link.classList.add(compact ? 'compact' : (large ? 'album-card-large' : 'album-card-standard'));
				const image = createImage('album-image', collectionImage('album',
					item.imageID, large ? 'large' : 'thumbnail'), item.title);
				const title = createElement('h5', 'album-title');
				title.append(createLink(href, item.title));
				const artists = createElement('p', 'album-artist');
				appendArtistLinks(artists, item.artists ?? [], item.artistIDs ?? []);
				const info = createText('p', 'album-info', `${item.length ?? 0} songs • ${collectionDuration(item.duration)}`);

				if (compact) {
					const body = createElement('div', 'card-body d-flex align-items-center p-3 position-relative');
					const imageWrap = createElement('div', 'position-relative me-3');
					image.classList.add('song-image');
					imageWrap.append(image);
					const details = createElement('div', 'flex-grow-1 card-text-container');
					title.classList.add('card-title', 'mb-1', 'song-title');
					artists.classList.add('card-text', 'mb-0', 'song-artist');
					details.append(title, artists);
					const meta = createElement('div', 'ms-auto');
					info.classList.add('card-text', 'mb-0', 'song-duration');
					meta.append(info);
					body.append(imageWrap, details, meta);
					link.append(body);
				} else if (large) {
					image.classList.add('mb-2');
					const body = createElement('div', 'card-body p-3');
					const details = createElement('div', 'mb-2');
					title.classList.add('card-title', 'mb-1', 'album-title');
					artists.classList.add('card-text', 'mb-0', 'album-artist');
					info.classList.add('card-text', 'mb-0', 'album-info');
					const date = createText('p', 'card-text mb-0 text-end album-date',
						item.releaseDate ? new Date(item.releaseDate).getFullYear() : '');
					const meta = createElement('div', 'd-flex align-items-center justify-content-between');
					meta.append(info, date);
					details.append(title, artists, meta);
					body.append(details);
					link.append(image, body);
				} else {
					const body = createElement('div', 'card-body d-flex align-items-center p-3');
					image.classList.add('me-3', 'album-image');
					const details = createElement('div', 'card-body card-text-container');
					title.classList.add('card-title', 'mb-1', 'album-title');
					artists.classList.add('card-text', 'mb-0', 'album-artist');
					details.append(title, artists);
					body.append(image, details);
					link.append(body);
				}
			} else if (type === 'playlist') {
				const compact = options.compact === true;
				const large = options.large === true;
				link.href = `${COLLECTION_PROJECT_ROOT}/view/playlist.php?id=${encodeURIComponent(item.playlistID)}`;
				link.classList.add(compact ? 'compact' : (large ? 'playlist-card-large' : 'playlist-card-standard'));
				const image = createImage('playlist-image', collectionImage('playlist', item.imageID, large ? 'large' : 'thumbnail'), item.name);
				const title = createText('h5', 'playlist-title', item.name);
				const creator = createText('p', 'playlist-creator', item.creatorName ?? '');
				creator.classList.toggle('d-none', options.showCreator !== true);
				if (compact) {
					const body = createElement('div', 'card-body d-flex align-items-center p-3 position-relative');
					const imageWrap = createElement('div', 'position-relative me-3');
					// .playlist-image would force 80px; compact cards use the 64px song image size.
					image.classList.replace('playlist-image', 'song-image');
					imageWrap.append(image);
					const details = createElement('div', 'flex-grow-1 card-text-container');
					title.classList.add('card-title', 'mb-1', 'song-title');
					creator.classList.add('card-text', 'mb-0', 'song-artist');
					details.append(title, creator);
					body.append(imageWrap, details);
					link.append(body);
				} else if (large) {
					image.classList.add('mb-2');
					const body = createElement('div', 'card-body p-3');
					title.classList.add('card-title', 'mb-1', 'playlist-title');
					creator.classList.add('card-text', 'mb-0', 'playlist-creator');
					body.append(title, creator);
					link.append(image, body);
				} else {
					const body = createElement('div', 'card-body d-flex align-items-center p-3');
					image.classList.add('me-3', 'playlist-image');
					const details = createElement('div', 'card-body card-text-container');
					title.classList.add('card-title', 'mb-1', 'playlist-title');
					creator.classList.add('card-text', 'mb-0', 'playlist-creator');
					details.append(title, creator);
					body.append(image, details);
					link.append(body);
				}
			} else {
				link.href = `${COLLECTION_PROJECT_ROOT}/view/artist.php?id=${encodeURIComponent(item.artistID)}`;
				link.classList.add('compact');
				// Same layout as the compact album/playlist cards, with a round image.
				const body = createElement('div', 'card-body d-flex align-items-center p-3 position-relative');
				const imageWrap = createElement('div', 'position-relative me-3');
				const image = createImage('song-image rounded-circle', collectionImage('artist', item.imageID), item.name);
				imageWrap.append(image);
				const details = createElement('div', 'flex-grow-1 card-text-container');
				details.append(createText('h5', 'card-title mb-0 song-title', item.name));
				body.append(imageWrap, details);
				link.append(body);
			}

			wrapper.querySelectorAll('.album-title, .album-artist, .playlist-title, .playlist-creator, .song-title')
				.forEach(element => marquee(element));
			fragment.appendChild(wrapper);
		});
		container.replaceChildren(fragment);
	}

	function createElement(tag, className) {
		const element = document.createElement(tag);
		element.className = className;
		return element;
	}

	function createText(tag, className, text) {
		const element = createElement(tag, className);
		element.textContent = text;
		return element;
	}

	function createLink(href, text) {
		const link = createText('a', 'custom-link', text);
		link.href = href;
		return link;
	}

	function appendArtistLinks(container, names, ids) {
		names.forEach((name, index) => {
			if (index > 0) container.append(', ');
			const id = ids[index];
			container.append(id !== undefined && id !== null
				? createLink(`${COLLECTION_PROJECT_ROOT}/view/artist.php?id=${encodeURIComponent(id)}`, name)
				: name);
		});
	}

	/** Replaces the template's card link with a div that behaves like a link but may contain links itself. */
	function createClickableCard(link, href, label) {
		const card = createElement('div', link.className);
		card.setAttribute('role', 'link');
		card.setAttribute('aria-label', label ?? '');
		card.tabIndex = 0;
		link.replaceWith(card);

		const open = event => {
			if (event.target.closest('a')) return; // Inner links handle themselves.
			if (event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1) {
				window.open(href, '_blank');
			} else {
				window.location.href = href;
			}
		};
		card.addEventListener('click', open);
		card.addEventListener('auxclick', event => {
			if (event.button === 1) open(event);
		});
		card.addEventListener('keydown', event => {
			if (event.key === 'Enter' && event.target === card) open(event);
		});
		return card;
	}

	function createImage(className, src, alt) {
		const image = createElement('img', `rounded ${className}`);
		image.src = src;
		image.alt = alt;
		image.loading = 'lazy';
		return image;
	}

	/** endpoint is relative to /api/v1, options.params is sent as query parameters. */
	async function loadCollectionCards(type, endpoint, options = {}) {
		const items = await Api.get(endpoint, options.params);
		renderCollectionCards(type, items, options);
		return items;
	}

	window.renderCollectionCards = renderCollectionCards;
	window.loadCollectionCards = loadCollectionCards;
})();
