<!Doctype html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - create a playlist</title>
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
				<h1 class="mb-4">Create a Playlist</h1>
				<div id="playlistError" class="alert alert-danger d-none"></div>
				<form id="createPlaylistForm" enctype="multipart/form-data">
					<div class="mb-3">
						<label for="playlistName" class="form-label">Playlist Name:</label>
						<input type="text" class="form-control" id="playlistName" name="name" required>
					</div>
					<div class="form-check mb-3">
						<input class="form-check-input" type="checkbox" id="playlistPublic" name="isPublic"
							   value="true">
						<label class="form-check-label" for="playlistPublic">Public (everyone can see it, otherwise only
							you)</label>
					</div>
					<div class="form-group">
						<label>Add Songs:</label>
						<div id="songFields"></div>
						<button type="button" id="addSongButton" class="btn btn-info mt-2">+</button>
					</div>

					<div class="form-group">
						<label for="imageFile">Image:&nbsp;&nbsp;&nbsp;&nbsp;(not required)</label>
						<input type="file" id="imageFile" name="image" class="form-control" accept="image/*"
							   placeholder="Upload an image">
					</div>
					<input type="submit" class="btn btn-primary mt-3" value="Create Playlist" id="playlistSubmit">
				</form>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script>
	(async () => {
		await Api.requireAccess();
		/** @type {HTMLFormElement & {image: HTMLInputElement}} */
		const form = document.getElementById('createPlaylistForm');
		const errorBox = document.getElementById('playlistError');
		const submit = document.getElementById('playlistSubmit');
		const songFields = document.getElementById('songFields');

		/** @type {Song[]} */
		let songs = [];
		try {
			songs = await Api.get('songs', {sortBy: 'title'});
		} catch (error) {
			errorBox.textContent = `Unable to load songs: ${error.message}`;
			errorBox.classList.remove('d-none');
		}

		function updateRemoveButtons() {
			const fields = songFields.querySelectorAll('.song-field');
			fields.forEach(field => {
				field.querySelector('.remove-song').style.display = fields.length > 1 ? 'inline-block' : 'none';
			});
		}

		function addSongField() {
			const field = document.createElement('div');
			field.className = 'song-field d-flex mb-2';

			/** @type {HTMLSelectElement} */
			const select = document.createElement('select');
			select.name = 'songIDs[]';
			select.className = 'form-control me-2';
			select.add(new Option('--Please Select--', ''));
			songs.forEach(song => select.add(new Option(`${song.title} - ${(song.artists ?? []).join(', ')}`, song.songID)));

			const removeButton = document.createElement('button');
			removeButton.type = 'button';
			removeButton.className = 'btn btn-danger remove-song';
			removeButton.textContent = '-';
			removeButton.addEventListener('click', () => {
				field.remove();
				updateRemoveButtons();
			});

			field.append(select, removeButton);
			songFields.appendChild(field);
			updateRemoveButtons();
		}

		document.getElementById('addSongButton').addEventListener('click', addSongField);
		addSongField();

		form.addEventListener('submit', async event => {
			event.preventDefault();
			errorBox.classList.add('d-none');

			// Empty selects are skipped, a playlist may be created without songs
			const formData = new FormData(form);
			const songIDs = [...new Set(formData.getAll('songIDs[]').filter(id => id !== ''))];
			formData.delete('songIDs[]');
			songIDs.forEach(id => formData.append('songIDs[]', id));
			if (!form.image.files.length) formData.delete('image');

			submit.disabled = true;
			try {
				/** @type {CreateResult} */
				const result = await Api.post('playlists', formData);
				location.href = `${Api.ROOT}/view/playlist.php?id=${encodeURIComponent(result.playlistID)}`;
			} catch (error) {
				errorBox.textContent = error.message;
				errorBox.classList.remove('d-none');
				submit.disabled = false;
			}
		});
	})();
</script>
</body>
</html>
