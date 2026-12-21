<!Doctype html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Discover Albums</title>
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
		includeComponent('sidebar.php', ['activePage' => 'discover']);
		?>

		<div class="tab">
			<ul class="nav nav-tabs justify-content-center">
				<li class="nav-item"><a class="nav-link" href="songs.php">Songs</a></li>
				<li class="nav-item"><a class="nav-link" href="artists.php">Artists</a></li>
				<li class="nav-item"><a class="nav-link" href="playlists.php">Playlists</a></li>
				<li class="nav-item"><a class="nav-link active" href="albums.php">Albums</a></li>
			</ul>
		</div>

		<main class="main col-md ms-sm-auto px-0 py-0 justify-content-center">
			<!-- Header -->
			<div class="container mt-4">
				<h1 class="text-center" style=" font-weight: bold">Discover Albums</h1>
				<p class="text-center">Explore all albums on our platform</p>
			</div>

			<div class="container mt-4 justify-content-center" style="width: 600px">
				<form class="d-flex" onsubmit="return false;">
					<label for="sortInput" class="form-label me-2" style="width: 70px; align-content: center">Sort
						by:</label>
					<select class="form-select" id="sortInput" style="align-content: center">
						<!-- Fits the user's taste, not heard (recently). Removed by discover.js if recommendations are off. -->
						<option value='forYou:asc'>For you</option>
						<option value='title:asc'>Title ascending</option>
						<option value='title:desc'>Title descending</option>
						<option value='artistName:asc'>Artist ascending</option>
						<option value='artistName:desc'>Artist descending</option>
						<option value='releaseDate:desc'>Newest first</option>
						<option value='releaseDate:asc'>Oldest first</option>
						<option value='playcount:desc'>Most played</option>
					</select>
				</form>
			</div>

			<!-- Album List -->
			<div class="container mt-4">
				<?php includeComponent('collection-card-templates.html'); ?>
				<div id="discover-album-list" class="row g-3"></div>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<?php includeComponent('player.php'); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/marquee.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createCollectionCards.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/discover/discover.js"></script>
<script>
	(async () => {
		await Api.requireAccess();
		initDiscoverCollectionList('album', {
			endpoint: 'albums',
			containerId: 'discover-album-list',
			selectId: 'sortInput',
			emptyMessage: 'No albums available at the moment.',
			cardOptions: {
				containerClass: 'col-md-4',
				compact: true
			}
		});
	})();
</script>
</body>
</html>
