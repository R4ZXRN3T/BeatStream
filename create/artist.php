<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - become an artist</title>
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
				<h1 class="mb-4">Become an Artist</h1>

				<div id="artistExists" class="alert alert-info d-none">
					<p>You already have an artist profile.</p>
					<a href="#" id="artistExistsLink" class="btn btn-primary">View Artist Profile</a>
				</div>
				<div id="artistError" class="alert alert-danger d-none" role="alert"></div>

				<form id="createArtistForm" class="d-none" enctype="multipart/form-data">
					<div class="mb-3">
						<label for="artistName" class="form-label">Your Name:</label>
						<input type="text" class="form-control" id="artistName" name="name" required>
					</div>
					<div class="mb-3">
						<label for="description" class="form-label">Description:&nbsp;&nbsp;&nbsp;&nbsp;(not
							required)</label>
						<textarea class="form-control" id="description" name="description" rows="3"></textarea>
					</div>
					<div class="mb-3">
						<label for="activeSince" class="form-label">Active since:&nbsp;&nbsp;&nbsp;&nbsp;(not
							required)</label>
						<input type="date" class="form-control" id="activeSince" name="activeSince">
					</div>
					<div class="form-group">
						<label for="image" class="form-label">Your image:</label>
						<input type="file" class="form-control" id="image" name="image" accept="image/*">
					</div>
					<input type="submit" class="btn btn-primary mt-3" value="Become an artist!" id="artistSubmit">
				</form>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script>
	(async () => {
		const user = await Api.requireAccess();
		/** @type {HTMLFormElement & {image: HTMLInputElement}} */
		const form = document.getElementById('createArtistForm');

		// A user can only have one artist profile
		if (user.artistID !== null && user.artistID !== undefined) {
			document.getElementById('artistExistsLink').href = `${Api.ROOT}/view/artist.php?id=${encodeURIComponent(user.artistID)}`;
			document.getElementById('artistExists').classList.remove('d-none');
			return;
		}
		form.classList.remove('d-none');

		form.addEventListener('submit', async event => {
			event.preventDefault();
			const errorBox = document.getElementById('artistError');
			const submit = document.getElementById('artistSubmit');
			errorBox.classList.add('d-none');

			const formData = new FormData(form);
			if (!form.image.files.length) formData.delete('image');

			submit.disabled = true;
			try {
				await Api.post('artists', formData);
				location.href = `${Api.ROOT}/account/profile.php`;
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
