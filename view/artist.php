<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Artist Profile</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="../mainStyle.css" rel="stylesheet">
	<link href="../favicon.ico" rel="icon">
</head>
<body>

<?php includeComponent('topBar.php'); ?>
<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php
		includeComponent('sidebar.php');
		?>
		<main class="main col-md ms-sm-auto px-0 py-0 justify-content-center">
			<!-- Not found / error message -->
			<div class="container mt-4 d-none" id="artist-message">
				<div class="no-results">
					<h3 id="artist-message-title">Artist not found</h3>
					<p id="artist-message-text">This artist does not exist or has been deleted.</p>
					<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/discover/artists.php" class="btn btn-primary">Discover
						Artists</a>
				</div>
			</div>

			<div class="container-fluid py-3 d-none" id="artist-content">
				<!-- Artist Header -->
				<div class="artist-header container mb-5">
					<div class="container">
						<div class="row align-items-center">
							<div class="col-md-4 text-center">
								<img id="artist-image" src="../assets/images/defaultArtist.svg" alt=""
									 class="artist-image mb-3">
							</div>
							<div class="col-md-8">
								<h1 id="artist-name"></h1>
								<p class="text d-none" id="artist-active-since" style="color: #6c757d"></p>
								<p class="d-none" id="artist-description" style="white-space: pre-line;"></p>
								<p>Total songs: <span id="artist-song-count">Loading...</span></p>
								<p>Total albums: <span id="artist-album-count">Loading...</span></p>
							</div>
						</div>
					</div>
				</div>

				<!-- Songs Section -->
				<div class="container mb-5">
					<h2 class="mb-4">Songs</h2>
					<?php includeComponent('song-card-template.html'); ?>
				</div>

				<?php includeComponent('collection-card-templates.html'); ?>

				<!-- Albums Section -->
				<div class="container mb-5 d-none" id="artist-albums-section">
					<h2 class="mb-4">Albums</h2>
					<div id="artist-album-list" class="row g-3"></div>
				</div>

				<!-- Singles Section -->
				<div class="container mb-5 d-none" id="artist-singles-section">
					<h2 class="mb-4">Singles</h2>
					<div id="artist-single-list" class="row g-3"></div>
				</div>
			</div>
		</main>
	</div>
</div>

<!-- Include the music player -->
<?php includeComponent('player.php'); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/addMenuContent.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/marquee.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createSongCard.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createCollectionCards.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/expandableList.js"></script>
<script>
	function showArtistMessage(title, text) {
		document.getElementById('artist-content').classList.add('d-none');
		document.getElementById('artist-message-title').textContent = title;
		document.getElementById('artist-message-text').textContent = text;
		document.getElementById('artist-message').classList.remove('d-none');
	}

	function renderArtist(artist) {
		setPageTitle(`${artist.name} - Artist Profile`);

		const image = document.getElementById('artist-image');
		image.src = Api.imageUrl(artist.imageID, 'large', 'artist');
		image.alt = artist.name;

		document.getElementById('artist-name').textContent = artist.name;

		const activeSince = document.getElementById('artist-active-since');
		if (artist.activeSince) {
			const [year, month] = artist.activeSince.split('-').map(Number);
			activeSince.textContent = 'Active since: ' + new Date(year, month - 1, 1)
				.toLocaleDateString('en-US', {year: 'numeric', month: 'long'});
			activeSince.classList.remove('d-none');
		}

		Api.loadDescription(artist.descriptionID, document.getElementById('artist-description'));

		document.getElementById('artist-content').classList.remove('d-none');
	}

	function renderArtistAlbums(albums) {
		const fullAlbums = albums.filter(album => !album.isSingle);
		const singles = albums.filter(album => album.isSingle);
		document.getElementById('artist-album-count').textContent = albums.length;

		if (fullAlbums.length > 0) {
			renderCollectionCards('album', fullAlbums, {
				containerId: 'artist-album-list',
				containerClass: 'col-md-3 mb-3',
				large: true
			});
			document.getElementById('artist-albums-section').classList.remove('d-none');
		}

		if (singles.length > 0) {
			renderCollectionCards('album', singles, {
				containerId: 'artist-single-list',
				containerClass: 'col-md-4 mb-2',
				compact: true
			});
			document.getElementById('artist-singles-section').classList.remove('d-none');
		}
	}

	// Long lists start with a few rows and a "Show more" button
	ExpandableList.limit(document.getElementById('song-list'), {rows: 2});
	ExpandableList.limit(document.getElementById('artist-album-list'), {rows: 1});
	ExpandableList.limit(document.getElementById('artist-single-list'), {rows: 2});

	(async () => {
		await Api.requireAccess();

		const artistID = Api.pageParam('id');
		if (!Api.isValidID(artistID)) {
			showArtistMessage('Artist not found', 'No valid artist was specified.');
			return;
		}

		try {
			renderArtist(await Api.get(`artists/${artistID}`));
		} catch (error) {
			console.error(error);
			if (error.status === 404) showArtistMessage('Artist not found', 'This artist does not exist or has been deleted.');
			else showArtistMessage('Unable to load artist', error.message);
			return;
		}

		loadSongs(`artists/${artistID}/songs`, {
			showIndex: false,
			showDuration: true,
			showArtistLinks: true,
			containerClass: 'col-md-4 mb-2',
			emptyMessage: 'No songs available for this artist.'
		}).then(songs => {
			document.getElementById('artist-song-count').textContent = songs.length;
		}).catch(error => {
			console.error(error);
			document.getElementById('artist-song-count').textContent = 'Unavailable';
			document.getElementById('song-list').innerHTML =
				'<p class="col-12 text-center">Unable to load songs for this artist.</p>';
		});

		Api.get(`artists/${artistID}/albums`)
			.then(renderArtistAlbums)
			.catch(error => {
				console.error(error);
				document.getElementById('artist-album-count').textContent = 'Unavailable';
			});
	})();
</script>
</body>
</html>
