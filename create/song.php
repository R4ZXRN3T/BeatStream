<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Create Song</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/mainStyle.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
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
		<main class="main col-md ms-sm-auto px-0 py-0">
			<div class="container mt-5">
				<h1>Create New Song</h1>

				<div id="noArtistInfo" class="alert alert-info d-none">
					<p>You are not an artist yet. To create songs, please create your artist profile first.</p>
					<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/create/artist.php" class="btn btn-primary">Become an
						Artist</a>
				</div>
				<div id="songError" class="alert alert-danger d-none"></div>
				<div id="songSuccess" class="alert alert-success d-none"></div>

				<form id="createSongForm" class="d-none" enctype="multipart/form-data">
					<div class="form-group mb-3">
						<label for="title">Title:</label>
						<input type="text" id="title" name="title" class="form-control"
							   placeholder="Enter song title" required>
					</div>

					<div class="form-group mb-3">
						<label>Artists:</label>
						<div id="artistFields"></div>
						<button type="button" id="addArtistButton" class="btn btn-info mt-2">Add Collaborator</button>
					</div>

					<div class="form-group mb-3">
						<label for="genre">Genre:</label>
						<input type="text" id="genre" name="genre" class="form-control" placeholder="Enter genre"
							   required>
					</div>

					<div class="form-group mb-3">
						<label for="releaseDate">Release Date:</label>
						<input type="date" id="releaseDate" name="releaseDate" class="form-control" required>
					</div>

					<div class="form-group mb-3">
						<label for="isrc">ISRC:&nbsp;&nbsp;&nbsp;&nbsp;(not required)</label>
						<input type="text" id="isrc" name="isrc" class="form-control" placeholder="e.g. USRC17607839">
					</div>

					<div class="form-group mb-3">
						<label for="lyrics">Lyrics:&nbsp;&nbsp;&nbsp;&nbsp;(not required)</label>
						<textarea id="lyrics" name="lyrics" class="form-control" rows="4"
								  placeholder="Enter lyrics"></textarea>
					</div>

					<div class="form-group mb-3">
						<label for="songFile">Audio File:</label>
						<input type="file" id="songFile" name="audio" class="form-control" accept="audio/*,.flac,.wav"
							   required>
						<small class="form-text text-muted">Supported formats: FLAC, WAV, MP3, AAC, OGG, and many
							others. Lossless formats recommended.</small>
					</div>

					<div class="form-group mb-3">
						<label for="songImage">Cover Image (optional):</label>
						<input type="file" id="songImage" name="image" class="form-control" accept="image/*">
						<small class="form-text text-muted">Will be converted to WebP format and resized
							automatically.</small>
					</div>

					<button type="submit" class="btn btn-primary mt-3" id="songSubmit">Upload Song</button>
				</form>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/create/releaseForm.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/duplicateCheck.js"></script>
<script>
	(async () => {
		const user = await Api.requireAccess();
		/** @type {HTMLFormElement & {image: HTMLInputElement}} */
		const form = document.getElementById('createSongForm');
		const errorBox = document.getElementById('songError');
		const successBox = document.getElementById('songSuccess');
		const submit = document.getElementById('songSubmit');

		if (!ReleaseForm.canCreateReleases(user)) {
			document.getElementById('noArtistInfo').classList.remove('d-none');
			return;
		}

		/** @type {Artist[]} */
		let artists;
		try {
			artists = await Api.get('artists');
		} catch (error) {
			errorBox.textContent = `Unable to load artists: ${error.message}`;
			errorBox.classList.remove('d-none');
			return;
		}

		const artistFields = ReleaseForm.initArtistFields({
			container: document.getElementById('artistFields'),
			addButton: document.getElementById('addArtistButton'),
			artists,
			user
		});
		form.classList.remove('d-none');

		form.addEventListener('submit', async event => {
			event.preventDefault();
			errorBox.classList.add('d-none');
			successBox.classList.add('d-none');

			// The own artist select is disabled for non-admins, so the IDs are collected separately
			const formData = new FormData(form);
			formData.delete('artistIDs[]');
			artistFields.selectedIDs().forEach(id => formData.append('artistIDs[]', id));
			if (!form.image.files.length) formData.delete('image');

			submit.disabled = true;
			submit.textContent = 'Uploading...';
			try {
				// Large files are uploaded in chunks first (components/api.js), then the server converts the audio.
				// If the song exists already (e.g. in another quality), a dialog asks what to do, see duplicateCheck.js.
				const result = await DuplicateCheck.post('songs', formData, {
					onUploadProgress: ({loaded, total}) => submit.textContent = loaded >= total
						? 'Processing...'
						: `Uploading... ${Math.floor(loaded / total * 100)} %`
				});
				if (result === null) {
					errorBox.textContent = 'Upload cancelled.';
					errorBox.classList.remove('d-none');
					return;
				}
				successBox.textContent = result.message ?? 'Song uploaded successfully!';
				successBox.classList.remove('d-none');
				form.reset();
			} catch (error) {
				errorBox.textContent = error.message;
				errorBox.classList.remove('d-none');
			} finally {
				submit.disabled = false;
				submit.textContent = 'Upload Song';
			}
		});
	})();
</script>
</body>
</html>
