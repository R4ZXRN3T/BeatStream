<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - create an album</title>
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
		<!-- Main Content -->
		<main class="main col-md" style="min-height: 80vh; margin-left: 150px; padding: 2rem;">

			<div class="container" style="max-width: 1700px;">
				<h1 class="mb-4">Create an Album</h1>

				<div id="noArtistInfo" class="alert alert-info d-none">
					<p>You are not an artist yet. To create albums, please create your artist profile first.</p>
					<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/create/artist.php" class="btn btn-primary">Become an
						Artist</a>
				</div>
				<div id="albumError" class="alert alert-danger d-none"></div>
				<div id="albumSuccess" class="alert alert-success d-none"></div>

				<form id="createAlbumForm" class="d-none" enctype="multipart/form-data">
					<div class="mb-3">
						<label for="albumName" class="form-label">Album Name:</label>
						<input type="text" class="form-control" id="albumName" name="title" required>
					</div>

					<div class="form-group">
						<label>Artists:</label>
						<div id="artistFields"></div>
						<button type="button" id="addArtistButton" class="btn btn-info mt-2">+</button>
					</div>

					<div class="form-group mb-3">
						<label>Add Songs:</label>
						<small class="form-text text-muted d-block">Songs of the selected artists.</small>
						<div id="songFields"></div>
						<button type="button" id="addSongButton" class="btn btn-info mt-2">+</button>
					</div>

					<div class="form-group mb-3">
						<label for="imageFile">Album Cover Image (optional):</label>
						<input type="file" id="imageFile" name="image" class="form-control" accept="image/*">
					</div>

					<div class="mb-3">
						<label for="releaseDateInput" class="form-label">Release Date:</label>
						<input type="date" class="form-control" id="releaseDateInput" name="releaseDate" required>
					</div>

					<div class="mb-3">
						<label for="description" class="form-label">Description:&nbsp;&nbsp;&nbsp;&nbsp;(not
							required)</label>
						<textarea class="form-control" id="description" name="description" rows="3"></textarea>
					</div>

					<div class="mb-3">
						<label for="labelSelect" class="form-label">Label:&nbsp;&nbsp;&nbsp;&nbsp;(not required)</label>
						<select class="form-control" id="labelSelect" name="labelID">
							<option value="">--No Label--</option>
						</select>
					</div>

					<div class="mb-3">
						<label for="catalogNumber" class="form-label">Catalog Number:&nbsp;&nbsp;&nbsp;&nbsp;(not
							required)</label>
						<input type="text" class="form-control" id="catalogNumber" name="catalogNumber">
					</div>

					<div class="mb-3">
						<label for="isSingleInput" class="form-label">Is this a single?</label>
						<input type="checkbox" id="isSingleInput" name="isSingle" value="1">
					</div>

					<input type="submit" class="btn btn-primary mt-3" value="Create Album" id="albumSubmit">
				</form>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/create/releaseForm.js"></script>
<script>
	(async () => {
		const user = await Api.requireAccess();
		/** @type {HTMLFormElement & {image: HTMLInputElement, isSingle: HTMLInputElement}} */
		const form = document.getElementById('createAlbumForm');
		const errorBox = document.getElementById('albumError');
		const successBox = document.getElementById('albumSuccess');
		const submit = document.getElementById('albumSubmit');
		const songFields = document.getElementById('songFields');

		function showError(message) {
			errorBox.textContent = message;
			errorBox.classList.remove('d-none');
		}

		if (!ReleaseForm.canCreateReleases(user)) {
			document.getElementById('noArtistInfo').classList.remove('d-none');
			return;
		}

		/** @type {Artist[]} */
		let artists;
		/** @type {Label[]} */
		let labels;
		try {
			[artists, labels] = await Promise.all([Api.get('artists'), Api.get('labels')]);
		} catch (error) {
			showError(`Unable to load artists and labels: ${error.message}`);
			return;
		}

		/** @type {HTMLSelectElement} */
		const labelSelect = document.getElementById('labelSelect');
		labels.forEach(label => labelSelect.add(new Option(label.name, label.labelID)));

		// ---- songs: the songs of all selected artists
		const artistSongs = new Map(); // artistID -> Promise<Song[]>
		let availableSongs = [];

		function updateSongRemoveButtons() {
			const fields = songFields.querySelectorAll('.song-field');
			fields.forEach(field => {
				field.querySelector('.remove-song').style.display = fields.length > 1 ? 'inline-block' : 'none';
			});
		}

		function fillSongSelect(select) {
			const value = select.value;
			select.replaceChildren(new Option('--Please Select--', ''));
			availableSongs.forEach(song => {
				select.add(new Option(`${song.title} - ${(song.artists ?? []).join(', ')}`, song.songID));
			});
			select.value = availableSongs.some(song => String(song.songID) === value) ? value : '';
		}

		function addSongField() {
			const field = document.createElement('div');
			field.className = 'song-field d-flex mb-2';

			const select = document.createElement('select');
			select.name = 'songIDs[]';
			select.className = 'form-control me-2';
			select.required = true;
			fillSongSelect(select);

			const removeButton = document.createElement('button');
			removeButton.type = 'button';
			removeButton.className = 'btn btn-danger remove-song';
			removeButton.textContent = '-';
			removeButton.addEventListener('click', () => {
				field.remove();
				updateSongRemoveButtons();
			});

			field.append(select, removeButton);
			songFields.appendChild(field);
			updateSongRemoveButtons();
		}

		async function refreshSongs() {
			const ids = artistFields.selectedIDs();
			try {
				const lists = await Promise.all(ids.map(id => {
					if (!artistSongs.has(id)) artistSongs.set(id, Api.get(`artists/${encodeURIComponent(id)}/songs`));
					return artistSongs.get(id);
				}));
				const songs = new Map();
				lists.flat().forEach(song => songs.set(song.songID, song));
				availableSongs = [...songs.values()].sort((a, b) => a.title.localeCompare(b.title));
			} catch (error) {
				showError(`Unable to load songs: ${error.message}`);
				availableSongs = [];
			}
			songFields.querySelectorAll('select').forEach(fillSongSelect);
		}

		const artistFields = ReleaseForm.initArtistFields({
			container: document.getElementById('artistFields'),
			addButton: document.getElementById('addArtistButton'),
			artists,
			user,
			onChange: refreshSongs
		});
		document.getElementById('addSongButton').addEventListener('click', addSongField);
		addSongField();
		await refreshSongs();
		form.classList.remove('d-none');

		form.addEventListener('submit', async event => {
			event.preventDefault();
			errorBox.classList.add('d-none');
			successBox.classList.add('d-none');

			// The own artist select is disabled for non-admins, so the IDs are collected separately
			const formData = new FormData(form);
			formData.delete('artistIDs[]');
			artistFields.selectedIDs().forEach(id => formData.append('artistIDs[]', id));
			const songIDs = [...new Set(formData.getAll('songIDs[]').filter(id => id !== ''))];
			formData.delete('songIDs[]');
			songIDs.forEach(id => formData.append('songIDs[]', id));
			formData.set('isSingle', form.isSingle.checked ? '1' : '0');
			if (!form.image.files.length) formData.delete('image');

			submit.disabled = true;
			try {
				const result = await Api.post('albums', formData);
				location.href = `${Api.ROOT}/view/album.php?id=${encodeURIComponent(result.albumID)}`;
			} catch (error) {
				showError(error.message);
				submit.disabled = false;
			}
		});
	})();
</script>
</body>
</html>
