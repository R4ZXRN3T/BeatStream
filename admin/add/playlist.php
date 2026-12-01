<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - add a playlist</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/mainStyle.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
</head>

<body>

<?php includeComponent('topBar.php'); ?>

<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php includeComponent('sidebar.php', ['activePage' => 'admin']); ?>
		<!-- Main Content -->
		<main class="main col-md ms-sm-auto px-0 py-0">

			<!-- Admin Navigation Bar -->
			<?php
			includeComponent('adminNavBar.php', ['activePage' => 'add']);
			includeComponent('adminTabBar.php', ['activePage' => 'playlist', 'currentNavigation' => 'add']);
			?>

			<div class="container mt-5">
				<h1>Add Playlist</h1>
				<form action="<?= $GLOBALS['PROJECT_ROOT'] ?>/api/v1/playlists" method="post" id="addPlaylistForm"
					  enctype="multipart/form-data">
					<div class="form-group">
						<label for="nameInput">Playlist title:</label>
						<input type="text" id="nameInput" name="name" class="form-control"
							   placeholder="Enter playlist name" required>
					</div>

					<div class="form-group">
						<label for="song-select">Songs:</label>
						<div id="songFields">
							<div class="song-field d-flex mb-2">
								<select id="song-select" name="songIDs[]" class="form-control me-2">
									<option value="">--Please Select--</option>
								</select>
								<button type="button" class="btn btn-danger remove-song">-</button>
							</div>
						</div>
						<button type="button" id="addSongButton" class="btn btn-info mt-2">+</button>
					</div>

					<div class="form-check mt-2">
						<input class="form-check-input" type="checkbox" id="isPublicInput" name="isPublic" value="true">
						<label class="form-check-label" for="isPublicInput">Public (otherwise only the creator and
							admins
							can see it)</label>
					</div>

					<div class="form-group">
						<label for="imageInput">Image:&nbsp;&nbsp;&nbsp;&nbsp;(not required)</label>
						<input type="file" id="imageInput" name="image" class="form-control" accept="image/*">
					</div>
					<div class="form-group">
						<div id="userFields">
							<label for="creatorID">Creator:</label>
							<select name="creatorID" id="creatorID" class="form-control" required>
								<option value="">--Please Select--</option>
							</select>
						</div>
					</div>
					<input type="submit" class="btn btn-primary mt-3" value="Submit">
				</form>
				<div id="toast-container" class="position-fixed bottom-10 start-50 translate-middle-x p-3"
					 style="z-index:1200;"></div>
				<div id="spinner"
					 class="position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center bg-dark opacity-75 d-none"
					 style="pointer-events:none;">
					<div class="spinner-border text-primary" role="status">
						<span class="visually-hidden">Loading…</span>
					</div>
				</div>
			</div>
		</main>
	</div>
	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
	<script type="module">
		import {initForm} from '../../components/formHandler.js';
		import {initDynamicFields} from '../../components/dynamicFields.js';
		import {populateSelect} from '../../components/dynamicSelect.js';

		await window.Api.requireAccess({admin: true});

		initForm({
			selector: '#addPlaylistForm',
			spinnerSelector: '#spinner'
		});

		await Promise.all([
			populateSelect({
				selector: '#songFields select',
				url: 'songs',
				valueKey: 'songID',
				textFormatter: song => `${song.title} – ${song.artists.join(', ')}`
			}),
			populateSelect({
				selector: '#userFields select',
				url: 'users',
				valueKey: 'userID',
				textFormatter: user => user.username
			})
		]);

		initDynamicFields({
			containerSelector: '#songFields',
			fieldSelector: '.song-field',
			removeButtonSelector: '.remove-song',
			addButtonSelector: '#addSongButton'
		});
	</script>
</div>
</body>
</html>
