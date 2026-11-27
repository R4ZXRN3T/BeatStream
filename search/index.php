<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Search</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="../favicon.ico" rel="icon">
	<link href="../mainStyle.css" rel="stylesheet">
</head>
<body>

<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/topBar.php"); ?>

<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/sidebar.php"); ?>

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
								   name="q" id="search-query" required>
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

					<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/collection-card-templates.html"); ?>

					<!-- Songs Results -->
					<div class="results-section d-none" id="search-songs-section">
						<h3>Songs</h3>
						<div class="result-count" id="search-songs-count"></div>
						<?php include('../components/song-card-template.html'); ?>
					</div>

					<!-- Artists Results -->
					<div class="results-section d-none" id="search-artists-section">
						<h3>Artists</h3>
						<div class="result-count" id="search-artists-count"></div>
						<div class="row g-4" id="search-artist-list"></div>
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
<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/player.php"); ?>

<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/addMenuContent.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createSongCard.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createCollectionCards.js"></script>
<script>
	const SEARCH_CATEGORIES = ['all', 'songs', 'artists', 'albums', 'playlists'];

	document.querySelectorAll('input[name="c"]').forEach(radio => {
		radio.addEventListener('change', function () {
			// Only submit if there's a search term
			if (document.querySelector('input[name="q"]').value.trim() !== '') {
				this.form.submit();
			}
		});
	});

	function showSection(type, count) {
		document.getElementById(`search-${type}-count`).textContent = `${count} results`;
		document.getElementById(`search-${type}-section`).classList.remove('d-none');
	}

	/** Same look as before: small rounded artist image instead of the large discover card. */
	function renderArtistResults(artists) {
		const container = document.getElementById('search-artist-list');
		container.replaceChildren(...artists.map(artist => {
			const column = document.createElement('div');
			column.className = 'col-md-4 mb-4';
			column.innerHTML = `
				<a class="text-decoration-none">
					<div class="card shadow-sm border-0" style="border-radius: 10px;">
						<div class="card-body d-flex align-items-center p-3">
							<img class="me-3 rounded" loading="lazy" style="width: 60px; height: 60px; object-fit: cover;">
							<div>
								<h5 class="card-title mb-1" style="font-size: 1.1rem; font-weight: bold;"></h5>
							</div>
						</div>
					</div>
				</a>`;
			column.querySelector('a').href = `${Api.ROOT}/view/artist.php?id=${encodeURIComponent(artist.artistID)}`;
			const image = column.querySelector('img');
			image.src = Api.imageUrl(artist.imageID, 'thumbnail', 'artist');
			image.alt = artist.name;
			column.querySelector('h5').textContent = artist.name;
			return column;
		}));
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

		const wanted = type => category === 'all' || category === type;
		const search = type => wanted(type) ? Api.get(`${type}/search`, {query}) : Promise.resolve([]);

		let songs, artists, albums, playlists;
		try {
			[songs, artists, albums, playlists] = await Promise.all(
				['songs', 'artists', 'albums', 'playlists'].map(search)
			);
		} catch (error) {
			console.error(error);
			document.getElementById('search-no-results-title').textContent = 'Search failed';
			document.getElementById('search-no-results-text').textContent = error.message;
			document.getElementById('search-no-results').classList.remove('d-none');
			return;
		}

		if (songs.length + artists.length + albums.length + playlists.length === 0) {
			document.getElementById('search-no-results').classList.remove('d-none');
			return;
		}

		if (songs.length > 0) {
			renderSongs(songs.map(normalizeSong), {
				showIndex: false,
				showDuration: true,
				showArtistLinks: true,
				containerClass: 'col-12 col-md-6 col-lg-4',
				emptyMessage: 'No songs found.'
			});
			showSection('songs', songs.length);
		}

		if (artists.length > 0) {
			renderArtistResults(artists);
			showSection('artists', artists.length);
		}

		if (albums.length > 0) {
			renderCollectionCards('album', albums, {
				containerId: 'search-album-list',
				containerClass: 'col-12 col-md-6 col-lg-4',
				compact: true,
				emptyMessage: 'No albums found.'
			});
			showSection('albums', albums.length);
		}

		if (playlists.length > 0) {
			renderCollectionCards('playlist', playlists, {
				containerId: 'search-playlist-list',
				containerClass: 'col-12 col-md-6 col-lg-4',
				showCreator: true,
				emptyMessage: 'No playlists found.'
			});
			showSection('playlists', playlists.length);
		}
	})();
</script>
</body>
</html>
