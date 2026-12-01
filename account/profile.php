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
							<img id="profileImage" src="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/images/defaultUser.webp"
								 class="card-img-top" alt="Profile Image"
								 style="object-fit: cover; height: 300px; width: 100%;">
							<div class="card-body">
								<h4 class="card-title" id="profileUsername"></h4>
								<p class="card-text" id="profileEmail"></p>
								<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/edit.php" class="btn btn-primary">
									<i class="bi bi-pencil me-2"></i>
									Edit Profile</a>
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
						<div class="card mt-3" id="apiKeyCard">
							<div class="card-body">
								<div class="d-flex justify-content-between align-items-center">
									<h5 class="card-title mb-0">API Keys</h5>
									<button class="btn btn-sm btn-outline-secondary" type="button" id="apiKeyToggle"
											data-bs-toggle="collapse" data-bs-target="#apiKeySection"
											aria-expanded="false" aria-controls="apiKeySection">
										<i class="bi bi-eye me-2"></i>Show
									</button>
								</div>
								<div class="collapse" id="apiKeySection">
									<div id="apiKeyMessage" class="alert d-none mt-3 mb-0 small" role="alert"></div>
									<ul id="apiKeyList" class="list-group mt-3"></ul>
									<form id="apiKeyForm" class="mt-3">
										<div class="form-check">
											<input class="form-check-input" type="checkbox" id="apiKeyNeverExpires">
											<label class="form-check-label" for="apiKeyNeverExpires">Never
												expires</label>
										</div>
										<div class="mt-2" id="apiKeyExpiresGroup">
											<label class="form-label small mb-1" for="apiKeyExpiresAt">Expires
												on</label>
											<input type="date" class="form-control form-control-sm"
												   id="apiKeyExpiresAt">
										</div>
										<div class="form-check mt-2 d-none" id="apiKeyAdminGroup">
											<input class="form-check-input" type="checkbox" id="apiKeyAdminAccess">
											<label class="form-check-label" for="apiKeyAdminAccess">Admin access</label>
										</div>
										<button type="submit" class="btn btn-primary btn-sm mt-3"><i
												class="bi bi-plus-square me-2"></i>Create API Key
										</button>
									</form>
								</div>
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

		initApiKeys(user);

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

	/** @param {CurrentUser} user */
	function initApiKeys(user) {
		const section = document.getElementById('apiKeySection');
		const toggle = document.getElementById('apiKeyToggle');
		const list = document.getElementById('apiKeyList');
		const message = document.getElementById('apiKeyMessage');
		const form = document.getElementById('apiKeyForm');
		const neverExpires = /** @type {HTMLInputElement} */ (document.getElementById('apiKeyNeverExpires'));
		const expiresGroup = document.getElementById('apiKeyExpiresGroup');
		const expiresAt = /** @type {HTMLInputElement} */ (document.getElementById('apiKeyExpiresAt'));
		const adminAccess = /** @type {HTMLInputElement} */ (document.getElementById('apiKeyAdminAccess'));
		let loaded = false;

		if (user.isAdmin) document.getElementById('apiKeyAdminGroup').classList.remove('d-none');

		const toDateInput = date => date.toISOString().slice(0, 10);
		const inDays = days => new Date(Date.now() + days * 86400000);
		expiresAt.min = toDateInput(inDays(1));
		expiresAt.value = toDateInput(inDays(30));

		neverExpires.addEventListener('change', () => expiresGroup.classList.toggle('d-none', neverExpires.checked));

		/** Sets a button's content to an icon followed by a label (both are fixed strings, never user input) */
		const setButtonContent = (button, icon, label) => button.innerHTML = `<i class="bi ${icon} me-2"></i>${label}`;

		// Keys are only fetched once the section is opened for the first time
		section.addEventListener('show.bs.collapse', () => {
			setButtonContent(toggle, 'bi-eye-crossed', 'Hide');
			if (!loaded) loadKeys();
		});
		section.addEventListener('hide.bs.collapse', () => setButtonContent(toggle, 'bi-eye', 'Show'));

		function showMessage(text, type = 'danger') {
			message.textContent = text;
			message.className = `alert alert-${type} mt-3 mb-0 small`;
		}

		function hideMessage() {
			message.className = 'alert d-none mt-3 mb-0 small';
		}

		/** @param {?string} [revealKey] key to show unmasked after loading */
		async function loadKeys(revealKey = null) {
			list.innerHTML = '<li class="list-group-item text-muted small">Loading...</li>';
			try {
				/** @type {ApiKey[]} */
				const keys = await Api.get('api-keys');
				loaded = true;
				renderKeys(keys, revealKey);
			} catch (error) {
				list.innerHTML = '';
				showMessage(`Unable to load your API keys: ${error.message}`);
			}
		}

		/**
		 * @param {ApiKey[]} keys
		 * @param {?string} revealKey
		 */
		function renderKeys(keys, revealKey) {
			list.innerHTML = '';
			if (!keys.length) {
				const empty = document.createElement('li');
				empty.className = 'list-group-item text-muted small';
				empty.textContent = 'No API keys yet.';
				list.appendChild(empty);
				return;
			}
			keys.forEach(key => list.appendChild(createKeyItem(key, key.apiKey === revealKey)));
		}

		/**
		 * @param {ApiKey} key
		 * @param {boolean} revealed
		 * @returns {HTMLLIElement}
		 */
		function createKeyItem(key, revealed) {
			const masked = '•'.repeat(12) + key.apiKey.slice(-4);
			const item = document.createElement('li');
			item.className = 'list-group-item small';

			const code = document.createElement('code');
			code.className = 'd-block text-break user-select-all';
			code.textContent = revealed ? key.apiKey : masked;

			const meta = document.createElement('div');
			meta.className = 'text-muted mt-1';
			const expiry = !key.canExpire ? 'Never expires'
				: `${key.expired ? 'Expired' : 'Expires'} ${new Date(key.expirationDate.replace(' ', 'T')).toLocaleString()}`;
			meta.textContent = expiry + (key.adminAccess ? ' · Admin access' : '');
			if (key.expired) meta.classList.replace('text-muted', 'text-danger');

			const actions = document.createElement('div');
			actions.className = 'd-flex gap-1 mt-2';

			const revealButton = document.createElement('button');
			revealButton.type = 'button';
			revealButton.className = 'btn btn-sm btn-outline-secondary';
			const updateReveal = () => {
				code.textContent = revealed ? key.apiKey : masked;
				setButtonContent(revealButton, revealed ? 'bi-eye-crossed' : 'bi-eye', revealed ? 'Hide' : 'Show');
			};
			updateReveal();
			revealButton.addEventListener('click', () => {
				revealed = !revealed;
				updateReveal();
			});

			const copyButton = document.createElement('button');
			copyButton.type = 'button';
			copyButton.className = 'btn btn-sm btn-outline-secondary';
			setButtonContent(copyButton, 'bi-copy', 'Copy');
			copyButton.addEventListener('click', async () => {
				try {
					await navigator.clipboard.writeText(key.apiKey);
					setButtonContent(copyButton, 'bi-copy', 'Copied!');
					setTimeout(() => setButtonContent(copyButton, 'bi-copy', 'Copy'), 1500);
				} catch (error) {
					showMessage('Copying failed, please copy the key manually.');
				}
			});

			const deleteButton = document.createElement('button');
			deleteButton.type = 'button';
			deleteButton.className = 'btn btn-sm btn-outline-danger ms-auto';
			setButtonContent(deleteButton, 'bi-trash', 'Delete');
			deleteButton.addEventListener('click', async () => {
				if (!confirm('Delete this API key? Applications using it will stop working.')) return;
				deleteButton.disabled = true;
				try {
					await Api.del('api-keys', {key: key.apiKey});
					hideMessage();
					await loadKeys();
				} catch (error) {
					deleteButton.disabled = false;
					showMessage(`Unable to delete API key: ${error.message}`);
				}
			});

			actions.append(revealButton, copyButton, deleteButton);
			item.append(code, meta, actions);
			return item;
		}

		form.addEventListener('submit', async event => {
			event.preventDefault();
			const body = {canExpire: !neverExpires.checked};
			if (!neverExpires.checked) {
				if (!expiresAt.value) return showMessage('Please choose an expiration date.');
				body.expiresAt = `${expiresAt.value} 23:59:59`;
			}
			if (user.isAdmin && adminAccess.checked) body.adminAccess = true;

			const submit = form.querySelector('button[type="submit"]');
			submit.disabled = true;
			try {
				/** @type {CreateResult} */
				const result = await Api.post('api-keys', body);
				showMessage('API key created.', 'success');
				await loadKeys(result.apiKey);
			} catch (error) {
				showMessage(`Unable to create API key: ${error.message}`);
			} finally {
				submit.disabled = false;
			}
		});
	}
</script>
</body>
</html>
