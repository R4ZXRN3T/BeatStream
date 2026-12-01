<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Playlist</title>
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
		// id=LM is the user's Liked Music (see PlaylistController::LIKES_ALIAS)
		includeComponent('sidebar.php', ['activePage' => strtoupper((string)($_GET['id'] ?? '')) === 'LM' ? 'likes' : '']);
		?>

		<main class="main col-md ms-sm-auto px-0 py-0 justify-content-center">
			<!-- Not found / error message -->
			<div class="container mt-4 d-none" id="playlist-message">
				<div class="no-results">
					<h3 id="playlist-message-title">Playlist not found</h3>
					<p id="playlist-message-text">This playlist does not exist, has been deleted or is private.</p>
					<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/discover/playlists.php" class="btn btn-primary">Discover
						Playlists</a>
				</div>
			</div>

			<div id="playlist-content" class="d-none">
				<!-- Playlist Header -->
				<div class="container mt-4">
					<div class="row">
						<div class="col-md-4 text-center">
							<img id="playlist-image" src="../assets/images/defaultPlaylist.webp"
								 class="img-fluid rounded shadow" alt="" style="max-width: 300px;">
						</div>
						<div class="col-md-8">
							<h1 class="mb-2" id="playlist-name"></h1>
							<p id="playlist-info"></p>
							<p class="text-start mb-3 d-none" id="playlist-creator" style="color: #96a3af"></p>
							<div class="d-none" id="playlist-actions">
								<a href="#" id="edit-playlist-btn" class="btn btn-primary mb-3 me-2">Edit Playlist</a>
								<button type="button" id="visibility-playlist-btn"
										class="btn btn-outline-secondary mb-3 me-2"></button>
								<button type="button" id="delete-playlist-btn" class="btn btn-danger mb-3">Delete
									Playlist
								</button>
								<div class="alert alert-danger d-none" id="playlist-action-error" role="alert"></div>
							</div>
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
	/** @type {?Playlist} */
	let currentPlaylist = null;
	/** @type {?CurrentUser} */
	let currentUser = null;

	function showPlaylistMessage(title, text) {
		document.getElementById('playlist-content').classList.add('d-none');
		document.getElementById('playlist-message-title').textContent = title;
		document.getElementById('playlist-message-text').textContent = text;
		document.getElementById('playlist-message').classList.remove('d-none');
	}

	function showActionError(message) {
		const errorBox = document.getElementById('playlist-action-error');
		errorBox.textContent = message ?? '';
		errorBox.classList.toggle('d-none', !message);
	}

	/** @param {Playlist} playlist */
	function renderPlaylist(playlist) {
		currentPlaylist = playlist;
		const isLikes = playlist.kind === 'likes';
		setPageTitle(`BeatStream - ${playlist.name}`);

		const image = document.getElementById('playlist-image');
		image.src = Api.playlistImageUrl(playlist, 'large');
		image.alt = playlist.name;

		document.getElementById('playlist-name').textContent = playlist.name;
		document.getElementById('playlist-info').textContent = [
			`${playlist.length} ${playlist.length === 1 ? 'song' : 'songs'}`,
			Api.formatDuration(playlist.duration),
			playlist.isPublic ? 'Public' : 'Private'
		].join(' · ');

		const isCreator = playlist.creatorID !== null && playlist.creatorID === currentUser.userID;
		const creator = document.getElementById('playlist-creator');
		creator.textContent = `Created by: ${playlist.creatorName ?? ''}`;
		creator.classList.toggle('d-none', isCreator || !playlist.creatorName);

		if (isCreator || currentUser.isAdmin) {
			// Liked Music can't be edited or deleted, only published
			document.getElementById('edit-playlist-btn').href =
				`${Api.ROOT}/create/editPlaylist.php?id=${encodeURIComponent(playlist.playlistID)}`;
			document.getElementById('edit-playlist-btn').classList.toggle('d-none', isLikes);
			document.getElementById('delete-playlist-btn').classList.toggle('d-none', isLikes);
			document.getElementById('visibility-playlist-btn').textContent = playlist.isPublic ? 'Make Private' : 'Make Public';
			document.getElementById('playlist-actions').classList.remove('d-none');
		}

		document.getElementById('playlist-content').classList.remove('d-none');
	}

	function loadPlaylistSongs(playlist) {
		return loadSongs(`playlists/${encodeURIComponent(playlist.playlistID)}/songs`, {
			showIndex: true,
			showDuration: true,
			showArtistLinks: false,
			containerClass: 'col-12',
			emptyMessage: playlist.kind === 'likes'
				? 'No liked songs yet. Use the heart next to a song to add it here.'
				: 'No songs available in this playlist.'
		}).catch(error => {
			console.error(error);
			document.getElementById('song-list').innerHTML =
				'<p class="text-center">Unable to load songs for this playlist.</p>';
		});
	}

	async function toggleVisibility() {
		const button = document.getElementById('visibility-playlist-btn');
		button.disabled = true;
		showActionError(null);
		try {
			await Api.patch(`playlists/${encodeURIComponent(currentPlaylist.playlistID)}`, {isPublic: !currentPlaylist.isPublic});
			renderPlaylist(await Api.get(`playlists/${encodeURIComponent(currentPlaylist.playlistID)}`));
		} catch (error) {
			console.error(error);
			showActionError(error.message);
		} finally {
			button.disabled = false;
		}
	}

	async function deletePlaylist() {
		const playlist = currentPlaylist;
		if (!confirm(`Delete the playlist "${playlist.name}"? This cannot be undone.`)) return;

		const button = document.getElementById('delete-playlist-btn');
		button.disabled = true;
		showActionError(null);
		try {
			await Api.del(`playlists/${encodeURIComponent(playlist.playlistID)}`);
			location.href = `${Api.ROOT}/discover/playlists.php`;
		} catch (error) {
			console.error(error);
			showActionError(error.message);
			button.disabled = false;
		}
	}

	(async () => {
		currentUser = await Api.requireAccess();

		// A playlist ID or LM (the user's Liked Music)
		const playlistParam = Api.pageParam('id');
		if (!Api.isPlaylistID(playlistParam)) {
			showPlaylistMessage('Playlist not found', 'No valid playlist was specified.');
			return;
		}

		try {
			renderPlaylist(await Api.get(`playlists/${encodeURIComponent(playlistParam)}`));
		} catch (error) {
			console.error(error);
			if (error.status === 404) showPlaylistMessage('Playlist not found', 'This playlist does not exist, has been deleted or is private.');
			else showPlaylistMessage('Unable to load playlist', error.message);
			return;
		}

		document.getElementById('visibility-playlist-btn').addEventListener('click', toggleVisibility);
		document.getElementById('delete-playlist-btn').addEventListener('click', deletePlaylist);
		void loadPlaylistSongs(currentPlaylist);

		// Own Liked Music: songs (un)liked anywhere on the page appear / disappear right away
		if (currentPlaylist.kind === 'likes' && currentPlaylist.creatorID === currentUser.userID) {
			document.addEventListener('likesChanged', async () => {
				try {
					renderPlaylist(await Api.get(`playlists/${encodeURIComponent(currentPlaylist.playlistID)}`));
					void loadPlaylistSongs(currentPlaylist);
				} catch (error) {
					console.error(error);
				}
			});
		}
	})();
</script>
</body>
</html>
