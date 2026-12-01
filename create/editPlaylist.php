<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Edit Playlist</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/mainStyle.css" rel="stylesheet">
</head>

<body>
<?php includeComponent('topBar.php'); ?>

<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php
		includeComponent('sidebar.php', ['activePage' => 'create']);
		?>

		<main class="main col-md ms-sm-auto px-0 py-0 justify-content-center">
			<div class="container mt-4" style="max-width: 800px;">
				<h1 class="mb-4">Edit Playlist</h1>

				<div id="alertContainer"></div>

				<form id="editPlaylistForm" class="d-none" enctype="multipart/form-data">
					<div class="row">
						<div class="col-md-4 text-center">
							<div class="mb-3">
								<img id="playlistImage"
									 src="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/images/defaultPlaylist.webp"
									 class="img-fluid rounded shadow mb-2" alt="Playlist Cover"
									 style="max-width: 200px; height: 200px; object-fit: cover;">
								<label for="playlist_image" class="form-label">Change Cover Image</label>
								<input type="file" class="form-control" id="playlist_image" name="image"
									   accept="image/*">
							</div>
						</div>
						<div class="col-md-8">
							<div class="mb-3">
								<label for="playlist_name" class="form-label">Playlist Name</label>
								<input type="text" class="form-control" id="playlist_name" name="name" required>
							</div>

							<div class="form-check mb-3">
								<input class="form-check-input" type="checkbox" id="playlist_public">
								<label class="form-check-label" for="playlist_public">Public (everyone can see it,
									otherwise only you)</label>
							</div>

							<div class="mb-3">
								<p>Current playlist: <span id="playlistInfo"></span></p>
							</div>
						</div>
					</div>

					<div class="row mt-4 edit-playlist">
						<div class="col-md-12">
							<h4 class="mb-3">Manage Songs</h4>
							<div class="row">
								<div class="col-md-5">
									<h5>Available Songs</h5>
									<div class="search-box">
										<input type="text" class="form-control" id="search_available"
											   placeholder="Search available songs..."
											   aria-label="Search available songs">
									</div>
									<div class="song-list" id="available_songs"></div>
								</div>

								<div class="col-md-2 d-flex flex-column align-items-center justify-content-center">
									<button type="button" id="add_song" class="btn btn-primary mb-2"
											title="Add to playlist">&rarr;
									</button>
									<button type="button" id="remove_song" class="btn btn-secondary mb-2"
											title="Remove from playlist">&larr;
									</button>
									<button type="button" id="move_up" class="btn btn-outline-secondary mb-2"
											title="Move up">&uarr;
									</button>
									<button type="button" id="move_down" class="btn btn-outline-secondary"
											title="Move down">&darr;
									</button>
								</div>

								<div class="col-md-5">
									<h5>Selected Songs</h5>
									<div class="search-box">
										<input type="text" class="form-control" id="search_selected"
											   placeholder="Search selected songs..."
											   aria-label="Search selected songs">
									</div>
									<div class="song-list" id="selected_songs"></div>
								</div>
							</div>
						</div>
					</div>

					<div class="row mt-4 mb-5">
						<div class="col-md-12">
							<button type="submit" class="btn btn-success" id="saveChanges">Save Changes</button>
							<a href="#" class="btn btn-secondary" id="cancelLink">Cancel</a>
						</div>
					</div>
				</form>
			</div>
		</main>
	</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script>
	(async () => {
		const playlistID = Api.pageParam('id');
		if (!Api.isValidID(playlistID)) {
			location.replace(`${Api.ROOT}/discover/playlists.php`);
			return;
		}
		const viewUrl = `${Api.ROOT}/view/playlist.php?id=${playlistID}`;

		const user = await Api.requireAccess();

		/** @type {HTMLFormElement & {image: HTMLInputElement}} */
		const form = document.getElementById('editPlaylistForm');
		const availableList = document.getElementById('available_songs');
		const selectedList = document.getElementById('selected_songs');
		const playlistImage = document.getElementById('playlistImage');
		const saveButton = document.getElementById('saveChanges');
		const nameInput = /** @type {HTMLInputElement} */ (document.getElementById('playlist_name'));
		const publicInput = /** @type {HTMLInputElement} */ (document.getElementById('playlist_public'));
		const searchAvailable = /** @type {HTMLInputElement} */ (document.getElementById('search_available'));
		const searchSelected = /** @type {HTMLInputElement} */ (document.getElementById('search_selected'));

		function showAlert(message, type) {
			const alert = document.createElement('div');
			alert.className = `alert alert-${type} alert-dismissible fade show`;
			alert.setAttribute('role', 'alert');
			alert.textContent = message;
			/** @type {HTMLButtonElement} */
			const close = document.createElement('button');
			close.type = 'button';
			close.className = 'btn-close';
			close.dataset.bsDismiss = 'alert';
			close.setAttribute('aria-label', 'Close');
			alert.append(close);
			document.getElementById('alertContainer').replaceChildren(alert);
		}

		/** @type {Playlist} */
		let playlist;
		/** @type {Song[]} */
		let playlistSongs;
		/** @type {Song[]} */
		let allSongs;
		try {
			playlist = await Api.get(`playlists/${playlistID}`);
		} catch (error) {
			if (error.status === 404) location.replace(`${Api.ROOT}/discover/playlists.php`);
			else showAlert(`Unable to load the playlist: ${error.message}`, 'danger');
			return;
		}

		// Only the creator (or an admin) may edit the playlist. Liked Music is edited by (un)liking songs.
		if ((playlist.creatorID !== user.userID && !user.isAdmin) || playlist.kind === 'likes') {
			location.replace(viewUrl);
			return;
		}

		try {
			[playlistSongs, allSongs] = await Promise.all([
				Api.get(`playlists/${playlistID}/songs`),
				Api.get('songs', {sortBy: 'title'})
			]);
		} catch (error) {
			showAlert(`Unable to load songs: ${error.message}`, 'danger');
			return;
		}

		const songsByID = new Map();
		[...allSongs, ...playlistSongs].forEach(song => songsByID.set(song.songID, song));

		// ---- rendering

		/**
		 * @param {Song} song
		 * @returns {HTMLDivElement}
		 */
		function createSongItem(song) {
			/** @type {HTMLDivElement} */
			const item = document.createElement('div');
			item.className = 'song-item';
			item.dataset.songId = song.songID;
			const artists = (song.artists ?? []).join(', ');
			item.dataset.search = `${song.title} ${artists}`.toLowerCase();

			const image = document.createElement('img');
			image.className = 'song-image';
			image.src = Api.imageUrl(song.imageID, 'thumbnail', 'song');
			image.alt = song.title;
			image.loading = 'lazy';

			const info = document.createElement('div');
			info.className = 'song-info';
			const title = document.createElement('p');
			title.className = 'song-title';
			title.textContent = song.title;
			const artist = document.createElement('p');
			artist.className = 'song-artist';
			artist.textContent = artists;
			info.append(title, artist);

			const duration = document.createElement('span');
			duration.className = 'song-duration';
			duration.textContent = Api.formatDuration(song.songLength);

			item.append(image, info, duration);
			return item;
		}

		function updateEmptyMessages() {
			[[availableList, 'No more songs available'], [selectedList, 'No songs selected']].forEach(([list, text]) => {
				let message = list.querySelector('.empty-message');
				const empty = list.querySelector('.song-item') === null;
				if (empty && message === null) {
					message = document.createElement('p');
					message.className = 'text-muted text-center mt-3 empty-message';
					message.textContent = text;
					list.append(message);
				}
				if (message !== null) message.classList.toggle('d-none', !empty);
			});
		}

		function selectedSongIDs() {
			return [...selectedList.querySelectorAll('.song-item')].map(item => item.dataset.songId);
		}

		function updateInfo() {
			const ids = selectedSongIDs();
			const duration = ids.reduce((sum, id) => sum + (songsByID.get(id)?.songLength ?? 0), 0);
			document.getElementById('playlistInfo').textContent = `${ids.length} songs · ${Api.formatDuration(duration)}`;
		}

		function render() {
			nameInput.value = playlist.name;
			publicInput.checked = playlist.isPublic;
			playlistImage.src = Api.imageUrl(playlist.imageID, 'large', 'playlist');
			playlistImage.alt = playlist.name;

			const selectedIDs = new Set(playlist.songIDs);
			selectedList.replaceChildren(...playlist.songIDs
				.map(id => songsByID.get(id)).filter(Boolean).map(createSongItem));
			availableList.replaceChildren(...allSongs
				.filter(song => !selectedIDs.has(song.songID)).map(createSongItem));

			filterList(availableList, searchAvailable.value);
			filterList(selectedList, searchSelected.value);
			updateEmptyMessages();
			updateInfo();
		}

		// ---- selection, moving and searching

		let selectedItem = null;

		function select(item) {
			if (selectedItem) selectedItem.classList.remove('selected');
			selectedItem = item;
			if (item) item.classList.add('selected');
		}

		[availableList, selectedList].forEach(list => list.addEventListener('click', event => {
			const item = event.target.closest('.song-item');
			if (item) select(item);
		}));

		function moveItem(target) {
			if (!selectedItem || selectedItem.parentElement === target) return;
			target.append(selectedItem);
			selectedItem.classList.toggle('d-none', !matches(selectedItem, searchValue(target)));
			updateEmptyMessages();
			updateInfo();
		}

		document.getElementById('add_song').addEventListener('click', () => moveItem(selectedList));
		document.getElementById('remove_song').addEventListener('click', () => moveItem(availableList));

		function siblingItem(item, direction) {
			let sibling = direction < 0 ? item.previousElementSibling : item.nextElementSibling;
			while (sibling && !sibling.classList.contains('song-item')) {
				sibling = direction < 0 ? sibling.previousElementSibling : sibling.nextElementSibling;
			}
			return sibling;
		}

		document.getElementById('move_up').addEventListener('click', () => {
			if (!selectedItem || selectedItem.parentElement !== selectedList) return;
			const previous = siblingItem(selectedItem, -1);
			if (previous) previous.before(selectedItem);
		});
		document.getElementById('move_down').addEventListener('click', () => {
			if (!selectedItem || selectedItem.parentElement !== selectedList) return;
			const next = siblingItem(selectedItem, 1);
			if (next) next.after(selectedItem);
		});

		function searchValue(list) {
			return (list === availableList ? searchAvailable : searchSelected).value;
		}

		function matches(item, query) {
			return query.trim().toLowerCase().split(/\s+/).every(word => item.dataset.search.includes(word));
		}

		function filterList(list, query) {
			list.querySelectorAll('.song-item').forEach(item => item.classList.toggle('d-none', !matches(item, query)));
		}

		document.getElementById('search_available').addEventListener('input', event => filterList(availableList, event.target.value));
		document.getElementById('search_selected').addEventListener('input', event => filterList(selectedList, event.target.value));

		// Preview of a newly chosen cover
		form.image.addEventListener('change', () => {
			const file = form.image.files[0];
			playlistImage.src = file ? URL.createObjectURL(file) : Api.imageUrl(playlist.imageID, 'large', 'playlist');
		});

		// ---- saving

		form.addEventListener('submit', async event => {
			event.preventDefault();

			const formData = new FormData();
			formData.append('name', nameInput.value.trim());
			formData.append('isPublic', publicInput.checked ? 'true' : 'false');
			const songIDs = selectedSongIDs();
			if (songIDs.length) songIDs.forEach(id => formData.append('songIDs[]', id));
			else formData.append('songIDs', ''); // empty value removes all songs
			if (form.image.files.length) formData.append('image', form.image.files[0]);

			saveButton.disabled = true;
			try {
				/** @type {CreateResult} */
				const result = await Api.patch(`playlists/${playlistID}`, formData);
				playlist = await Api.get(`playlists/${playlistID}`);
				form.image.value = '';
				select(null);
				render();
				showAlert(result.message ?? 'Playlist updated successfully!', 'success');
			} catch (error) {
				showAlert(`Error updating playlist: ${error.message}`, 'danger');
			} finally {
				saveButton.disabled = false;
			}
		});

		document.getElementById('cancelLink').href = viewUrl;
		render();
		form.classList.remove('d-none');
	})();
</script>
</body>
</html>
