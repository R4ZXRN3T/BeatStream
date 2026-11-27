<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Playlist</title>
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
			<div class="container mt-4 d-none" id="playlist-message">
				<div class="no-results">
					<h3 id="playlist-message-title">Playlist not found</h3>
					<p id="playlist-message-text">This playlist does not exist or has been deleted.</p>
					<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/discover/playlists.php" class="btn btn-primary">Discover
						Playlists</a>
				</div>
			</div>

			<div id="playlist-content" class="d-none">
				<!-- Playlist Header -->
				<div class="container mt-4">
					<div class="row">
						<div class="col-md-4 text-center">
							<img id="playlist-image" src="../images/defaultPlaylist.webp"
								 class="img-fluid rounded shadow" alt="" style="max-width: 300px;">
						</div>
						<div class="col-md-8">
							<h1 class="mb-2" id="playlist-name"></h1>
							<p id="playlist-info"></p>
							<p class="text-start mb-3 d-none" id="playlist-creator" style="color: #96a3af"></p>
							<div class="d-none" id="playlist-actions">
								<a href="#" id="edit-playlist-btn" class="btn btn-primary mb-3">Edit Playlist</a>
								<button type="button" id="delete-playlist-btn" class="btn btn-danger mb-3 ms-2">Delete
									Playlist
								</button>
								<div class="alert alert-danger d-none" id="playlist-action-error" role="alert"></div>
							</div>
						</div>
					</div>
				</div>

				<!-- Song List -->
				<div class="container" style="max-width: 800px; margin-top: 50px;">
					<?php include('../components/song-card-template.html'); ?>
				</div>
			</div>
		</main>
	</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/player.php"); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/addMenuContent.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createSongCard.js"></script>
<script>
	function showPlaylistMessage(title, text) {
		document.getElementById('playlist-content').classList.add('d-none');
		document.getElementById('playlist-message-title').textContent = title;
		document.getElementById('playlist-message-text').textContent = text;
		document.getElementById('playlist-message').classList.remove('d-none');
	}

	function renderPlaylist(playlist, user) {
		document.title = `BeatStream - ${playlist.name}`;

		const image = document.getElementById('playlist-image');
		image.src = Api.imageUrl(playlist.imageID, 'large', 'playlist');
		image.alt = playlist.name;

		document.getElementById('playlist-name').textContent = playlist.name;
		document.getElementById('playlist-info').textContent =
			`${playlist.length} songs · ${Api.formatDuration(playlist.duration)}`;

		const isCreator = playlist.creatorID !== null && playlist.creatorID === user.userID;
		const creator = document.getElementById('playlist-creator');
		if (!isCreator && playlist.creatorName) {
			creator.textContent = `Created by: ${playlist.creatorName}`;
			creator.classList.remove('d-none');
		}

		if (isCreator || user.isAdmin) {
			document.getElementById('edit-playlist-btn').href =
				`${Api.ROOT}/create/editPlaylist.php?id=${encodeURIComponent(playlist.playlistID)}`;
			document.getElementById('playlist-actions').classList.remove('d-none');
			document.getElementById('delete-playlist-btn').addEventListener('click', () => deletePlaylist(playlist));
		}

		document.getElementById('playlist-content').classList.remove('d-none');
	}

	async function deletePlaylist(playlist) {
		if (!confirm(`Delete the playlist "${playlist.name}"? This cannot be undone.`)) return;

		const button = document.getElementById('delete-playlist-btn');
		const errorBox = document.getElementById('playlist-action-error');
		button.disabled = true;
		errorBox.classList.add('d-none');
		try {
			await Api.del(`playlists/${playlist.playlistID}`);
			location.href = `${Api.ROOT}/discover/playlists.php`;
		} catch (error) {
			console.error(error);
			errorBox.textContent = error.message;
			errorBox.classList.remove('d-none');
			button.disabled = false;
		}
	}

	(async () => {
		const user = await Api.requireAccess();

		const playlistID = Api.pageParam('id');
		if (!/^\d+$/.test(playlistID ?? '')) {
			showPlaylistMessage('Playlist not found', 'No valid playlist was specified.');
			return;
		}

		try {
			renderPlaylist(await Api.get(`playlists/${playlistID}`), user);
		} catch (error) {
			console.error(error);
			if (error.status === 404) showPlaylistMessage('Playlist not found', 'This playlist does not exist or has been deleted.');
			else showPlaylistMessage('Unable to load playlist', error.message);
			return;
		}

		loadSongs(`playlists/${playlistID}/songs`, {
			showIndex: true,
			showDuration: true,
			showArtistLinks: false,
			containerClass: 'col-12',
			emptyMessage: 'No songs available in this playlist.'
		}).catch(error => {
			console.error(error);
			document.getElementById('song-list').innerHTML =
				'<p class="text-center">Unable to load songs for this playlist.</p>';
		});
	})();
</script>
</body>
</html>
