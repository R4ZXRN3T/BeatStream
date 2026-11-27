<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Create</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/mainStyle.css" rel="stylesheet">
</head>

<body>

<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/topBar.php"); ?>

<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php
		$activePage = 'create';
		include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/sidebar.php");
		?>

		<!-- Main Content -->
		<main class="main col-md" style="min-height: 80vh; padding: 2rem;">

			<div class="container mt-5">
				<h2>Create</h2>
				<!-- Shown when the user has no artist profile -->
				<div id="createNoArtist" class="d-none">
					<div class="alert alert-info">
						<p>You are not an artist yet. To create albums and songs, please become an artist.</p>
						<a href="artist.php" class="btn btn-primary">Become an Artist</a>
					</div>
					<div class="card mt-4">
						<div class="card-body">
							<h5 class="card-title">Create Playlist</h5>
							<a href="playlist.php" class="btn btn-success">Create Playlist</a>
						</div>
					</div>
				</div>
				<!-- Shown for artists and admins -->
				<div id="createArtist" class="row d-none">
					<div class="col-md-4">
						<div class="card mb-3">
							<div class="card-body">
								<h5 class="card-title">Create Album</h5>
								<a href="album.php" class="btn btn-primary">Create Album</a>
							</div>
						</div>
					</div>
					<div class="col-md-4">
						<div class="card mb-3">
							<div class="card-body">
								<h5 class="card-title">Create Song</h5>
								<a href="song.php" class="btn btn-primary">Create Song</a>
							</div>
						</div>
					</div>
					<div class="col-md-4">
						<div class="card mb-3">
							<div class="card-body">
								<h5 class="card-title">Create Playlist</h5>
								<a href="playlist.php" class="btn btn-success">Create Playlist</a>
							</div>
						</div>
					</div>
				</div>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script>
	Api.requireAccess().then(user => {
		// Admins can create releases for any artist
		const canRelease = user.artistID !== null && user.artistID !== undefined || user.isAdmin;
		document.getElementById(canRelease ? 'createArtist' : 'createNoArtist').classList.remove('d-none');
	});
</script>
</body>
</html>
