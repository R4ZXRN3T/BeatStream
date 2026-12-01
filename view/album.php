<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Album</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="../favicon.ico" rel="icon">
	<link href="../mainStyle.css" rel="stylesheet">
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
			<div class="container mt-4 d-none" id="album-message">
				<div class="no-results">
					<h3 id="album-message-title">Album not found</h3>
					<p id="album-message-text">This album does not exist or has been deleted.</p>
					<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/discover/albums.php" class="btn btn-primary">Discover
						Albums</a>
				</div>
			</div>

			<div id="album-content" class="d-none">
				<!-- Album Header -->
				<div class="container mt-4">
					<div class="row">
						<div class="col-md-4 text-center">
							<img id="album-image" src="../assets/images/defaultAlbum.webp"
								 class="img-fluid rounded shadow"
								 alt="" style="max-width: 300px;">
						</div>
						<div class="col-md-8">
							<h4 class="text mb-2 d-none" id="album-single" style="color: #7c8991">Single</h4>
							<h1 class="mb-2" id="album-title"></h1>
							<p class="text mb-2" id="album-artists" style="color: #6c757d; font-size: 20px"></p>
							<p id="album-release-date"></p>
							<p id="album-info"></p>
							<p class="mb-2 d-none" id="album-label" style="color: #96a3af"></p>
							<p class="d-none" id="album-description" style="white-space: pre-line;"></p>
						</div>
					</div>
				</div>

				<!-- Song List -->
				<div class="container" style="max-width: 800px; margin-top: 50px;">
					<?php includeComponent('song-card-template.html'); ?>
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
<script>
	function showAlbumMessage(title, text) {
		document.getElementById('album-content').classList.add('d-none');
		document.getElementById('album-message-title').textContent = title;
		document.getElementById('album-message-text').textContent = text;
		document.getElementById('album-message').classList.remove('d-none');
	}

	/** 'YYYY-MM-DD' -> 'January 05, 2024' (parsed as local date to avoid timezone shifts). */
	function formatReleaseDate(date) {
		const [year, month, day] = String(date).split('-').map(Number);
		return new Date(year, month - 1, day).toLocaleDateString('en-US', {
			year: 'numeric', month: 'long', day: '2-digit'
		});
	}

	function renderAlbum(album) {
		setPageTitle(`BeatStream - ${album.title}`);

		const image = document.getElementById('album-image');
		image.src = Api.imageUrl(album.imageID, 'large', 'album');
		image.alt = album.title;

		document.getElementById('album-single').classList.toggle('d-none', !album.isSingle);
		document.getElementById('album-title').textContent = album.title;

		const artists = document.getElementById('album-artists');
		(album.artists ?? []).forEach((name, index) => {
			if (index > 0) artists.append(', ');
			const link = document.createElement('a');
			link.className = 'custom-link';
			link.href = `${Api.ROOT}/view/artist.php?id=${encodeURIComponent(album.artistIDs[index])}`;
			link.textContent = name;
			artists.append(link);
		});

		document.getElementById('album-release-date').textContent =
			album.releaseDate ? formatReleaseDate(album.releaseDate) : '';
		const plays = Number(album.playcount ?? 0);
		document.getElementById('album-info').textContent = [
			`${album.length} songs`,
			Api.formatDuration(album.duration),
			`${plays.toLocaleString('en-US')} ${plays === 1 ? 'play' : 'plays'}`
		].join(' · ');

		const label = document.getElementById('album-label');
		label.replaceChildren();
		if (album.labelName) {
			const labelLink = document.createElement('a');
			labelLink.className = 'custom-link';
			labelLink.href = `${Api.ROOT}/view/label.php?id=${encodeURIComponent(album.labelID)}`;
			labelLink.textContent = album.labelName;
			label.append(labelLink);
		}
		if (album.catalogNumber) {
			if (album.labelName) label.append(' · ');
			label.append(album.catalogNumber);
		}
		label.classList.toggle('d-none', !album.labelName && !album.catalogNumber);

		Api.loadDescription(album.descriptionID, document.getElementById('album-description'));

		document.getElementById('album-content').classList.remove('d-none');
	}

	(async () => {
		await Api.requireAccess();

		const albumID = Api.pageParam('id');
		if (!Api.isValidID(albumID)) {
			showAlbumMessage('Album not found', 'No valid album was specified.');
			return;
		}

		let album;
		try {
			album = await Api.get(`albums/${albumID}`);
			renderAlbum(album);
		} catch (error) {
			console.error(error);
			if (error.status === 404) showAlbumMessage('Album not found', 'This album does not exist or has been deleted.');
			else showAlbumMessage('Unable to load album', error.message);
			return;
		}

		loadSongs(`albums/${albumID}/songs`, {
			showIndex: false,
			showDuration: true,
			showArtistLinks: true,
			containerClass: 'col-12',
			emptyMessage: 'No songs available in this album.',
			albumView: true,
			// Songs played from here use the album cover and know their album
			queueAlbum: {albumID, title: album.title, imageID: album.imageID ?? null}
		}).catch(error => {
			console.error('Unable to load album songs:', error);
			document.getElementById('song-list').innerHTML =
				'<p class="text-center">Unable to load songs for this album.</p>';
		});
	})();
</script>
</body>
</html>
