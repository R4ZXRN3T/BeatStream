<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Search</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="../favicon.ico" rel="icon">
	<link href="../mainStyle.css" rel="stylesheet">
</head>
<body>

<?php includeComponent('topBar.php'); ?>

<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php includeComponent('sidebar.php'); ?>

		<!-- Main Content -->
		<main class="main col-md">
			<div class="container" style="max-width: 1700px;">
				<h1 class="text-start mb-4" style="font-weight: bold;">Search</h1>

				<!-- Search Form -->
				<div class="search-container">
					<form action="" method="GET" class="mb-4">
						<div class="input-group mb-3">
							<input type="text" class="form-control"
								   placeholder="Search for songs, artists, albums, or playlists..."
								   name="q" id="search-query" aria-label="Search" required>
							<button class="btn btn-primary" type="submit">Search</button>
						</div>
						<div class="form-group">
							<label class="mb-2">Filter by:</label>
							<div class="form-check form-check-inline">
								<input class="form-check-input" type="radio" name="c" id="all" value="all" checked>
								<label class="form-check-label" for="all">All</label>
							</div>
							<div class="form-check form-check-inline">
								<input class="form-check-input" type="radio" name="c" id="songs" value="songs">
								<label class="form-check-label" for="songs">Songs</label>
							</div>
							<div class="form-check form-check-inline">
								<input class="form-check-input" type="radio" name="c" id="artists"
									   value="artists">
								<label class="form-check-label" for="artists">Artists</label>
							</div>
							<div class="form-check form-check-inline">
								<input class="form-check-input" type="radio" name="c" id="albums" value="albums">
								<label class="form-check-label" for="albums">Albums</label>
							</div>
							<div class="form-check form-check-inline">
								<input class="form-check-input" type="radio" name="c" id="playlists"
									   value="playlists">
								<label class="form-check-label" for="playlists">Playlists</label>
							</div>
						</div>
					</form>
				</div>

				<div id="search-results" class="d-none">
					<h2 class="mb-4" id="search-results-title"></h2>

					<div class="no-results d-none" id="search-no-results">
						<h3 id="search-no-results-title">No results found</h3>
						<p id="search-no-results-text">Try a different search term or filter.</p>
					</div>

					<?php includeComponent('collection-card-templates.html'); ?>

					<!-- Songs Results -->
					<div class="results-section d-none" id="search-songs-section">
						<h3>Songs</h3>
						<div class="result-count" id="search-songs-count"></div>
						<?php includeComponent('song-card-template.html'); ?>
					</div>

					<!-- Artists Results -->
					<div class="results-section d-none" id="search-artists-section">
						<h3>Artists</h3>
						<div class="result-count" id="search-artists-count"></div>
						<div class="row g-3" id="search-artist-list"></div>
					</div>

					<!-- Albums Results -->
					<div class="results-section d-none" id="search-albums-section">
						<h3>Albums</h3>
						<div class="result-count" id="search-albums-count"></div>
						<div class="row g-3" id="search-album-list"></div>
					</div>

					<!-- Playlists Results -->
					<div class="results-section d-none" id="search-playlists-section">
						<h3>Playlists</h3>
						<div class="result-count" id="search-playlists-count"></div>
						<div class="row g-3" id="search-playlist-list"></div>
					</div>
				</div>
			</div>
		</main>
	</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<?php includeComponent('player.php'); ?>

<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/addMenuContent.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/marquee.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createSongCard.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createCollectionCards.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/expandableList.js"></script>
<script>
	const SEARCH_CATEGORIES = ['all', 'songs', 'artists', 'albums', 'playlists'];
	/** Results loaded per request and category, "Load more" fetches the next page. */
	const SEARCH_PAGE_SIZE = 30;
	/** Rows shown per category before "Show more". */
	const SEARCH_ROWS = 2;
	/** Every category uses the same compact cards in the same grid. */
	const SEARCH_COLUMN_CLASS = 'col-12 col-md-6 col-lg-4';

	document.querySelectorAll('input[name="c"]').forEach(radio => {
		radio.addEventListener('change', function () {
			// Only submit if there's a search term
			if (document.querySelector('input[name="q"]').value.trim() !== '') {
				this.form.submit();
			}
		});
	});

	const SEARCH_TYPES = {
		songs: {
			containerId: 'song-list',
			render: songs => renderSongs(songs.map(normalizeSong), {
				showIndex: false,
				showDuration: true,
				showArtistLinks: true,
				containerClass: SEARCH_COLUMN_CLASS,
				emptyMessage: 'No songs found.'
			})
		},
		artists: {
			containerId: 'search-artist-list',
			render: artists => renderCollectionCards('artist', artists, {
				containerId: 'search-artist-list',
				containerClass: SEARCH_COLUMN_CLASS,
				emptyMessage: 'No artists found.'
			})
		},
		albums: {
			containerId: 'search-album-list',
			render: albums => renderCollectionCards('album', albums, {
				containerId: 'search-album-list',
				containerClass: SEARCH_COLUMN_CLASS,
				compact: true,
				emptyMessage: 'No albums found.'
			})
		},
		playlists: {
			containerId: 'search-playlist-list',
			render: playlists => renderCollectionCards('playlist', playlists, {
				containerId: 'search-playlist-list',
				containerClass: SEARCH_COLUMN_CLASS,
				compact: true,
				showCreator: true,
				emptyMessage: 'No playlists found.'
			})
		}
	};

	/**
	 * One page of results. One more than SEARCH_PAGE_SIZE is requested to know whether there is another page.
	 * @returns {Promise<{items: Object[], hasMore: boolean}>}
	 */
	async function searchPage(type, query, offset) {
		const items = await Api.get(`${type}/search`, {query, limit: SEARCH_PAGE_SIZE + 1, offset});
		return {items: items.slice(0, SEARCH_PAGE_SIZE), hasMore: items.length > SEARCH_PAGE_SIZE};
	}

	function showCount(type, count, hasMore) {
		document.getElementById(`search-${type}-count`).textContent = `${count}${hasMore ? '+' : ''} results`;
	}

	/** Renders the first page of a category and lets "Show more" / "Load more" reveal and fetch the rest. */
	function showResults(type, query, {items, hasMore}) {
		const config = SEARCH_TYPES[type];
		const loaded = [...items];

		config.render(loaded);
		showCount(type, loaded.length, hasMore);
		document.getElementById(`search-${type}-section`).classList.remove('d-none');

		const list = ExpandableList.limit(document.getElementById(config.containerId), {
			rows: SEARCH_ROWS,
			loadMore: async () => {
				const page = await searchPage(type, query, loaded.length);
				loaded.push(...page.items);
				config.render(loaded);
				showCount(type, loaded.length, page.hasMore);
				return page.hasMore;
			}
		});
		list.setHasMore(hasMore);
	}

	(async () => {
		await Api.requireAccess();

		const query = (Api.pageParam('q') ?? '').trim();
		let category = Api.pageParam('c') ?? 'all';
		if (!SEARCH_CATEGORIES.includes(category)) category = 'all';

		document.getElementById('search-query').value = query;
		document.getElementById(category).checked = true;
		if (query === '') return;

		document.getElementById('search-results-title').textContent = `Results for "${query}"`;
		document.getElementById('search-results').classList.remove('d-none');

		const types = Object.keys(SEARCH_TYPES).filter(type => category === 'all' || category === type);

		let pages;
		try {
			pages = await Promise.all(types.map(type => searchPage(type, query, 0)));
		} catch (error) {
			console.error(error);
			document.getElementById('search-no-results-title').textContent = 'Search failed';
			document.getElementById('search-no-results-text').textContent = error.message;
			document.getElementById('search-no-results').classList.remove('d-none');
			return;
		}

		if (pages.every(page => page.items.length === 0)) {
			document.getElementById('search-no-results').classList.remove('d-none');
			return;
		}

		types.forEach((type, index) => {
			if (pages[index].items.length > 0) showResults(type, query, pages[index]);
		});
	})();
</script>
</body>
</html>
