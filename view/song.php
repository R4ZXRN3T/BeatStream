<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Song</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="../favicon.ico" rel="icon">
	<link href="../mainStyle.css" rel="stylesheet">
</head>

<body>
<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/topBar.php"); ?>

<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php
		include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/sidebar.php");
		?>

		<main class="main col-md ms-sm-auto px-0 py-0 justify-content-center">
			<!-- Not found / error message -->
			<div class="container mt-4 d-none" id="song-message">
				<div class="no-results">
					<h3 id="song-message-title">Song not found</h3>
					<p id="song-message-text">This song does not exist or has been deleted.</p>
					<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/discover/songs.php" class="btn btn-primary">Discover
						Songs</a>
				</div>
			</div>

			<div id="song-content" class="d-none">
				<!-- Song Header -->
				<div class="container mt-4">
					<div class="row">
						<div class="col-md-4 text-center">
							<img id="song-image" src="../images/defaultSong.webp" class="img-fluid rounded shadow"
								 alt="" style="max-width: 300px;">
						</div>
						<div class="col-md-8">
							<h1 class="mb-2" id="song-title"></h1>
							<p class="text mb-2" id="song-artists" style="color: #6c757d; font-size: 20px"></p>
							<p id="song-release-date"></p>
							<p id="song-info"></p>
							<p class="mb-2 d-none" id="song-isrc" style="color: #96a3af"></p>
						</div>
					</div>
				</div>

				<!-- The song itself (click to play) -->
				<div class="container" style="max-width: 800px; margin-top: 50px;">
					<?php include('../components/song-card-template.html'); ?>
				</div>

				<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/collection-card-templates.html"); ?>

				<!-- Albums containing the song -->
				<div class="container mb-5 d-none" id="song-albums-section" style="max-width: 800px; margin-top: 50px;">
					<h2 class="mb-4">Appears on</h2>
					<div id="song-album-list" class="row g-3"></div>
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
	function showSongMessage(title, text) {
		document.getElementById('song-content').classList.add('d-none');
		document.getElementById('song-message-title').textContent = title;
		document.getElementById('song-message-text').textContent = text;
		document.getElementById('song-message').classList.remove('d-none');
	}

	/** 'YYYY-MM-DD' -> 'January 05, 2024' (parsed as local date to avoid timezone shifts). */
	function formatReleaseDate(date) {
		const [year, month, day] = String(date).split('-').map(Number);
		return new Date(year, month - 1, day).toLocaleDateString('en-US', {
			year: 'numeric', month: 'long', day: '2-digit'
		});
	}

	function renderSong(song) {
		document.title = `BeatStream - ${song.title}`;

		const image = document.getElementById('song-image');
		image.src = Api.imageUrl(song.imageID, 'large', 'song');
		image.alt = song.title;

		document.getElementById('song-title').textContent = song.title;

		const artists = document.getElementById('song-artists');
		(song.artists ?? []).forEach((name, index) => {
			if (index > 0) artists.append(', ');
			const link = document.createElement('a');
			link.className = 'custom-link';
			link.href = `${Api.ROOT}/view/artist.php?id=${encodeURIComponent(song.artistIDs[index])}`;
			link.textContent = name;
			artists.append(link);
		});

		document.getElementById('song-release-date').textContent =
			song.releaseDate ? formatReleaseDate(song.releaseDate) : '';

		const plays = Number(song.playcount ?? 0);
		document.getElementById('song-info').textContent = [
			song.genre,
			Api.formatDuration(song.songLength),
			`${plays.toLocaleString('en-US')} ${plays === 1 ? 'play' : 'plays'}`
		].filter(Boolean).join(' · ');

		const isrc = document.getElementById('song-isrc');
		isrc.textContent = song.isrc ? `ISRC: ${song.isrc}` : '';
		isrc.classList.toggle('d-none', !song.isrc);

		document.getElementById('song-content').classList.remove('d-none');
	}

	function renderSongAlbums(albums) {
		if (albums.length === 0) return;
		renderCollectionCards('album', albums, {
			containerId: 'song-album-list',
			containerClass: 'col-12 mb-2',
			compact: true
		});
		document.getElementById('song-albums-section').classList.remove('d-none');
	}

	(async () => {
		await Api.requireAccess();

		const songID = Api.pageParam('id');
		if (!/^\d+$/.test(songID ?? '')) {
			showSongMessage('Song not found', 'No valid song was specified.');
			return;
		}

		let song;
		try {
			song = await Api.get(`songs/${songID}`);
			renderSong(song);
		} catch (error) {
			console.error(error);
			if (error.status === 404) showSongMessage('Song not found', 'This song does not exist or has been deleted.');
			else showSongMessage('Unable to load song', error.message);
			return;
		}

		renderSongs([normalizeSong(song)], {
			showIndex: false,
			showDuration: true,
			showArtistLinks: true,
			containerClass: 'col-12'
		});

		Api.get(`songs/${songID}/albums`)
			.then(renderSongAlbums)
			.catch(error => console.error('Unable to load albums for this song:', error));
	})();
</script>
</body>
</html>
