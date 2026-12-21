<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<title>Profile - BeatStream</title>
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
		includeComponent('sidebar.php');
		?>
		<main class="main col-md" style="min-height: 80vh; margin-left: 150px; padding: 2rem;">
			<div class="container mt-5">
				<div id="profileError" class="alert alert-danger d-none" role="alert"></div>
				<div class="row">
					<!-- Profile Info -->
					<div class="col-md-4">
						<div class="card">
							<img id="profileImage" src="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/images/defaultUser.svg"
								 class="card-img-top" alt="Profile Image"
								 style="object-fit: cover; height: 300px; width: 100%;">
							<div class="card-body">
								<h4 class="card-title" id="profileUsername"></h4>
								<p class="card-text" id="profileEmail"></p>
								<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/settings.php#account"
								   class="btn btn-primary">
									<i class="bi bi-pencil me-2"></i>
									Edit Profile</a>
								<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/settings.php"
								   class="btn btn-outline-secondary">
									<i class="bi bi-gear me-2"></i>
									Settings</a>
								<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/history.php"
								   class="btn btn-outline-secondary">
									<i class="bi bi-clock-history me-2"></i>
									History</a>
							</div>
						</div>
						<div class="card mt-3 d-none" id="artistProfileCard">
							<div class="card-body">
								<h5 class="card-title">Your Artist profile:</h5>
								<a href="#" id="artistProfileLink" class="btn btn-primary"><i
										class="bi bi-person me-2"></i>View Artist Profile</a>
							</div>
						</div>
						<div class="card mt-3 d-none" id="becomeArtistCard">
							<div class="card-body">
								<h5 class="card-title">Become an Artist</h5>
								<p class="card-text">Create your artist profile to share your music with the
									world.</p>
								<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/create/artist.php" class="btn btn-primary">
									<i class="bi bi-plus-square me-2"></i>
									Create Artist Profile</a>
							</div>
						</div>
					</div>
					<!-- Playlists -->
					<div class="col-md-8">
						<div class="d-flex justify-content-between align-items-center mb-3">
							<h3>Your Playlists</h3>
							<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/create/playlist.php" class="btn btn-primary d-none"
							   id="createPlaylistTop"><i class="bi bi-plus-square me-2"></i>Create New Playlist</a>
						</div>
						<?php includeComponent('collection-card-templates.html'); ?>
						<div id="profilePlaylistList" class="row g-3"></div>
						<div class="text-center mt-3 d-none" id="createPlaylistBottom">
							<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/create/playlist.php" class="btn btn-primary">
								<i class="bi bi-plus-square me-2"></i>
								Create Your First Playlist</a>
						</div>
					</div>
				</div>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/marquee.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createCollectionCards.js"></script>
<script>
	(async () => {
		const user = await Api.requireAccess();

		document.getElementById('profileImage').src = Api.imageUrl(user.imageID, 'large', 'user');
		document.getElementById('profileUsername').textContent = user.username;
		document.getElementById('profileEmail').textContent = user.email;

		if (user.artistID !== null && user.artistID !== undefined) {
			document.getElementById('artistProfileLink').href = `${Api.ROOT}/view/artist.php?id=${encodeURIComponent(user.artistID)}`;
			document.getElementById('artistProfileCard').classList.remove('d-none');
		} else {
			document.getElementById('becomeArtistCard').classList.remove('d-none');
		}

		try {
			const playlists = await loadCollectionCards('playlist', `users/${encodeURIComponent(user.userID)}/playlists`, {
				containerId: 'profilePlaylistList',
				containerClass: 'col-md-6 col-lg-4',
				showCreator: false,
				emptyMessage: 'No playlists created yet.'
			});
			document.getElementById(playlists.length ? 'createPlaylistTop' : 'createPlaylistBottom').classList.remove('d-none');
		} catch (error) {
			console.error(error);
			const profileError = document.getElementById('profileError');
			profileError.textContent = `Unable to load your playlists: ${error.message}`;
			profileError.classList.remove('d-none');
		}
	})();
</script>
</body>
</html>
