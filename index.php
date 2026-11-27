<!Doctype html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Home</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="favicon.ico" rel="icon">
	<link href="mainStyle.css" rel="stylesheet">
</head>

<body>

<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/topBar.php"); ?>

<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php
		$activePage = 'home';
		include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/sidebar.php");
		?>
		<!-- Main Content -->
		<main class="main col-md">
			<div class="container" style="max-width: 1700px;">
				<h1 class="text-start mb-4" id="greeting" style="font-weight: bold;">Good Day!</h1>

				<div class="row">
					<!-- Songs Section -->
					<div class="col-md-8">
						<section class="mb-5">
							<h2 class="text-start mb-4 recommended-header">Recommended Songs:</h2>
							<div id="homepage-song-list" class="row g-3"></div>
						</section>
					</div>

					<!-- Albums and Playlists Section -->
					<div class="col-md-4">
						<section class="mb-5 g-4 a-p-column">
							<h2 class="text-start mb-4 recommended-header">Recommended Albums:</h2>
							<div id="homepage-album-list" class="row g-3"></div>
						</section>

						<section class="mb-5 g-4 a-p-column">
							<h2 class="text-start mb-4 recommended-header">Recommended Playlists:</h2>
							<div id="homepage-playlist-list" class="row g-3"></div>
						</section>
					</div>
				</div>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/player.php"); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/addMenuContent.js"></script>
<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/song-card-template.html"); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createSongCard.js"></script>
<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/collection-card-templates.html"); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createCollectionCards.js"></script>
<script>
	function timeOfDay(hour) {
		if (hour >= 5 && hour < 12) return 'Morning';
		if (hour === 12) return 'Noon';
		if (hour > 12 && hour < 18) return 'Afternoon';
		if (hour >= 18 && hour < 21) return 'Evening';
		return 'Night';
	}

	document.getElementById('greeting').textContent = `Good ${timeOfDay(new Date().getHours())}!`;

	(async () => {
		await Api.requireAccess();

		loadSongs('songs/random', {
			containerId: 'homepage-song-list',
			containerClass: 'col-12 col-md-6',
			showIndex: false,
			showDuration: true,
			showArtistLinks: true,
			emptyMessage: 'No recommended songs available.'
		}).catch(error => {
			console.error(error);
			document.getElementById('homepage-song-list').innerHTML =
				'<p class="text-center">Unable to load recommended songs.</p>';
		});

		loadCollectionCards(
			'album',
			'albums/random',
			{
				containerId: 'homepage-album-list',
				containerClass: 'col-12',
				emptyMessage: 'No recommended albums available.'
			}
		).catch(error => {
			console.error(error);
			document.getElementById('homepage-album-list').innerHTML =
				'<p class="text-center">Unable to load recommended albums.</p>';
		});

		loadCollectionCards(
			'playlist',
			'playlists/random',
			{
				containerId: 'homepage-playlist-list',
				containerClass: 'col-12',
				showCreator: true,
				emptyMessage: 'No recommended playlists available.'
			}
		).catch(error => {
			console.error(error);
			document.getElementById('homepage-playlist-list').innerHTML =
				'<p class="text-center">Unable to load recommended playlists.</p>';
		});
	})();
</script>
</body>
</html>
