<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Label</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="../mainStyle.css" rel="stylesheet">
	<link href="../favicon.ico" rel="icon">
</head>
<body>

<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/topBar.php"); ?>
<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php
		include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/sidebar.php");
		?>
		<main class="main col-md ms-sm-auto px-0 py-0 justify-content-center">
			<!-- Not found / error message -->
			<div class="container mt-4 d-none" id="label-message">
				<div class="no-results">
					<h3 id="label-message-title">Label not found</h3>
					<p id="label-message-text">This label does not exist or has been deleted.</p>
					<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/discover/albums.php" class="btn btn-primary">Discover
						Albums</a>
				</div>
			</div>

			<div class="container-fluid py-3 d-none" id="label-content">
				<!-- Label Header (same as the artist header, with a square image) -->
				<div class="artist-header container mb-5">
					<div class="container">
						<div class="row align-items-center">
							<div class="col-md-4 text-center">
								<img id="label-image" src="../images/defaultAlbum.webp" alt=""
									 class="label-image mb-3">
							</div>
							<div class="col-md-8">
								<h1 id="label-name"></h1>
								<p class="d-none" id="label-description" style="white-space: pre-line;"></p>
								<p>Total songs: <span id="label-song-count">Loading...</span></p>
								<p>Total albums: <span id="label-album-count">Loading...</span></p>
							</div>
						</div>
					</div>
				</div>

				<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/collection-card-templates.html"); ?>

				<!-- Albums Section -->
				<div class="container mb-5 d-none" id="label-albums-section">
					<h2 class="mb-4">Albums</h2>
					<div id="label-album-list" class="row g-3"></div>
				</div>

				<!-- Singles Section -->
				<div class="container mb-5 d-none" id="label-singles-section">
					<h2 class="mb-4">Singles</h2>
					<div id="label-single-list" class="row g-3"></div>
				</div>

				<!-- No releases -->
				<div class="container mb-5 d-none" id="label-empty">
					<p class="text-center">No releases available for this label.</p>
				</div>
			</div>
		</main>
	</div>
</div>

<!-- Include the music player -->
<?php include($GLOBALS['PROJECT_ROOT_DIR'] . "/components/player.php"); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/addMenuContent.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createCollectionCards.js"></script>
<script>
	function showLabelMessage(title, text) {
		document.getElementById('label-content').classList.add('d-none');
		document.getElementById('label-message-title').textContent = title;
		document.getElementById('label-message-text').textContent = text;
		document.getElementById('label-message').classList.remove('d-none');
	}

	function renderLabel(label) {
		document.title = `${label.name} - Label`;

		const image = document.getElementById('label-image');
		image.src = Api.imageUrl(label.imageID, 'large', 'label');
		image.alt = label.name;

		document.getElementById('label-name').textContent = label.name;

		Api.loadDescription(label.descriptionID, document.getElementById('label-description'));

		document.getElementById('label-content').classList.remove('d-none');
	}

	function renderLabelAlbums(albums) {
		const fullAlbums = albums.filter(album => !album.isSingle);
		const singles = albums.filter(album => album.isSingle);

		// A song can be on several releases of the label, count it once
		const songIDs = new Set(albums.flatMap(album => album.songIDs ?? []));
		document.getElementById('label-song-count').textContent = songIDs.size;
		document.getElementById('label-album-count').textContent = albums.length;

		if (fullAlbums.length > 0) {
			renderCollectionCards('album', fullAlbums, {
				containerId: 'label-album-list',
				containerClass: 'col-md-3 mb-3',
				large: true
			});
			document.getElementById('label-albums-section').classList.remove('d-none');
		}

		if (singles.length > 0) {
			renderCollectionCards('album', singles, {
				containerId: 'label-single-list',
				containerClass: 'col-md-4 mb-2',
				compact: true
			});
			document.getElementById('label-singles-section').classList.remove('d-none');
		}

		document.getElementById('label-empty').classList.toggle('d-none', albums.length > 0);
	}

	(async () => {
		await Api.requireAccess();

		const labelID = Api.pageParam('id');
		if (!/^\d+$/.test(labelID ?? '')) {
			showLabelMessage('Label not found', 'No valid label was specified.');
			return;
		}

		try {
			renderLabel(await Api.get(`labels/${labelID}`));
		} catch (error) {
			console.error(error);
			if (error.status === 404) showLabelMessage('Label not found', 'This label does not exist or has been deleted.');
			else showLabelMessage('Unable to load label', error.message);
			return;
		}

		Api.get(`labels/${labelID}/albums`)
			.then(renderLabelAlbums)
			.catch(error => {
				console.error(error);
				document.getElementById('label-song-count').textContent = 'Unavailable';
				document.getElementById('label-album-count').textContent = 'Unavailable';
			});
	})();
</script>
</body>
</html>
