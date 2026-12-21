<!Doctype html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Discover Songs</title>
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
				<li class="nav-item"><a class="nav-link active" href="songs.php">Songs</a></li>
				<li class="nav-item"><a class="nav-link" href="artists.php">Artists</a></li>
				<li class="nav-item"><a class="nav-link" href="playlists.php">Playlists</a></li>
				<li class="nav-item"><a class="nav-link" href="albums.php">Albums</a></li>
			</ul>
		</div>

		<main class="main col-md ms-sm-auto px-0 py-0 justify-content-center">
			<!-- Header -->
			<div class="container mt-4">
				<h1 class="text-center" style=" font-weight: bold">Discover Songs</h1>
				<p class="text-center">Explore our collection of songs</p>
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

			<!-- Song List -->
			<div class="container mt-4">
				<!-- The template file already provides the #song-list row; a second .row.g-3 would
				     stack its negative top margin and pull the cards into the sort dropdown. -->
				<?php includeComponent('song-card-template.html'); ?>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<?php includeComponent('player.php'); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/addMenuContent.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/marquee.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createSongCard.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/discover/discover.js"></script>
<script>
	(async () => {
		await Api.requireAccess();
		initDiscoverSongList({
			endpoint: 'songs',
			containerId: 'song-list',
			selectId: 'sortInput',
			emptyMessage: 'No songs available at the moment.',
			cardOptions: {
				showIndex: false,
				showDuration: true,
				showArtistLinks: true,
				containerClass: 'col-md-4'
			}
		});
	})();
</script>
</body>
</html>
