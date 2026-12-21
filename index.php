<!Doctype html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - Home</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="favicon.ico" rel="icon">
	<link href="mainStyle.css" rel="stylesheet">
</head>

<body>

<?php includeComponent('topBar.php'); ?>

<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php
		includeComponent('sidebar.php', ['activePage' => 'home']);
		?>
		<!-- Main Content -->
		<main class="main col-md">
			<div class="container" style="max-width: 1700px;">

				<div class="row">
					<!-- Songs Section -->
					<div class="col-md-8">
						<section class="mb-5">
							<h2 class="text-start mb-4 recommended-header" id="homepage-song-title">Recommended
								Songs:</h2>
							<div id="homepage-song-list" class="row g-3"></div>
						</section>
					</div>

					<!-- Albums and mixes. The mix list fills the rest of the column, so it ends with the songs (mainStyle.css). -->
					<div class="col-md-4 home-side-column">
						<section class="mb-5 g-4 a-p-column">
							<h2 class="text-start mb-4 recommended-header">Recommended Albums:</h2>
							<div id="homepage-album-list" class="row g-3"></div>
						</section>

						<!-- Mixes (GET recommendations/mixes), only with recommendations on. Scrolls by itself. -->
						<section class="mb-5 g-4 a-p-column home-mix-section d-none" id="homepage-mix-section">
							<h2 class="text-start mb-4 recommended-header">Mixed for you:</h2>
							<div id="homepage-mix-list" class="home-mix-list"></div>
						</section>
					</div>
				</div>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<?php includeComponent('player.php'); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/addMenuContent.js"></script>
<?php includeComponent('song-card-template.html'); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/marquee.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createSongCard.js"></script>
<?php includeComponent('collection-card-templates.html'); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/createCollectionCards.js"></script>
<script>
	/**
	 * Starts a queue when a card is clicked (or Enter is pressed on it), shows a spinner cursor while loading. After a
	 * mouse click the card loses the focus, so Space (the play/pause hotkey, components/player.js) doesn't start it
	 * again.
	 * @param {HTMLElement} element
	 * @param {function(): Promise<void>} start
	 */
	function bindPlay(element, start) {
		const run = async () => {
			if (element.classList.contains('loading')) return;
			element.classList.add('loading');
			try {
				await start();
			} catch (error) {
				Api.toast(error.message, 'danger');
			} finally {
				element.classList.remove('loading');
			}
		};
		element.addEventListener('click', event => {
			if (event.detail > 0) element.blur();
			void run();
		});
		// Only Enter, Space is the play/pause hotkey
		element.addEventListener('keydown', event => {
			if (event.key === 'Enter') {
				event.preventDefault();
				void run();
			}
		});
	}

	/**
	 * A mix card (see RecommendationController::mixes()): as tall as a song card, with up to four covers and the
	 * subtitle instead of the creator. Clicking it loads the mix's songs (GET recommendations/mix) and plays them.
	 * @param {{key: string, title: string, subtitle: string, imageIDs: Array<string|null>}} mix
	 */
	function createMixCard(mix) {
		const card = document.createElement('div');
		card.className = 'card shadow-sm border-0 playlist-card compact mix-card';
		card.tabIndex = 0;
		card.setAttribute('role', 'button');
		card.setAttribute('aria-label', `Play ${mix.title}`);

		const images = mix.imageIDs.length >= 4 ? mix.imageIDs.slice(0, 4) : mix.imageIDs.slice(0, 1);
		const cover = document.createElement('div');
		cover.className = `rounded song-image mix-cover${images.length === 4 ? '' : ' single'}`;
		(images.length ? images : [null]).forEach(imageID => {
			const image = document.createElement('img');
			image.src = Api.imageUrl(imageID, 'thumbnail', 'playlist');
			image.alt = '';
			image.loading = 'lazy';
			cover.appendChild(image);
		});
		const coverWrap = document.createElement('div');
		coverWrap.className = 'position-relative me-3';
		const playIcon = document.createElement('span');
		playIcon.className = 'mix-play';
		playIcon.innerHTML = '<i class="bi bi-play-fill"></i>';
		coverWrap.append(cover, playIcon);

		const details = document.createElement('div');
		details.className = 'flex-grow-1 card-text-container';
		const title = document.createElement('h5');
		title.className = 'card-title mb-1 song-title';
		title.textContent = mix.title;
		const subtitle = document.createElement('p');
		subtitle.className = 'card-text mb-0 song-artist';
		subtitle.textContent = mix.subtitle;
		details.append(title, subtitle);

		const body = document.createElement('div');
		body.className = 'card-body d-flex align-items-center p-3 position-relative';
		body.append(coverWrap, details);
		card.appendChild(body);
		[title, subtitle].forEach(element => marquee(element));

		bindPlay(card, async () => {
			const result = await Api.get('recommendations/mix', {key: mix.key});
			playCollectionSongs(result.songs, {type: 'mix', title: result.title});
		});
		return card;
	}

	async function loadMixes() {
		const mixes = await Api.get('recommendations/mixes');
		if (mixes.length === 0) return;
		document.getElementById('homepage-mix-list').replaceChildren(...mixes.map(createMixCard));
		document.getElementById('homepage-mix-section').classList.remove('d-none');
	}

	(async () => {
		const user = await Api.requireAccess();
		// With recommendations on: quick picks (what the user listens to right now) and albums for them (a new random part
		// on every visit). Otherwise random songs and albums.
		const recommended = !!user?.recommendationsEnabled;

		if (recommended) {
			document.getElementById('homepage-song-title').textContent = 'Quick picks:';
			loadMixes().catch(error => console.error(error));
			// "Not interested" from a song menu: take the song off the page
			document.addEventListener('songNotInterested', event => {
				document.querySelectorAll(`#homepage-song-list .card-body[data-song-id="${CSS.escape(event.detail.songId)}"]`)
					.forEach(card => card.closest('#homepage-song-list > *')?.remove());
			});
		}

		loadSongs(recommended ? 'recommendations/quick-picks' : 'songs/random', {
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
			recommended ? 'albums' : 'albums/random',
			{
				// Albums only, like albums/random
				params: recommended ? {
					sortBy: 'forYou',
					seed: Math.random().toString(36).slice(2, 12),
					limit: 3,
					includeSingles: false
				} : {},
				containerId: 'homepage-album-list',
				containerClass: 'col-12',
				emptyMessage: 'No recommended albums available.'
			}
		).catch(error => {
			console.error(error);
			document.getElementById('homepage-album-list').innerHTML =
				'<p class="text-center">Unable to load recommended albums.</p>';
		});
	})();
</script>
</body>
</html>
