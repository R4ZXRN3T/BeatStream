/**
 * Settings page (account/settings.php). Every section is a <section data-section="..."> that is shown for the matching
 * URL hash and initialized the first time it is shown.
 */
(async () => {
	const user = await Api.requireAccess();

	const DEFAULT_SECTION = 'account';
	const sections = {
		'account': () => initAccount(user),
		'playback': initPlayback,
		'scrobbling': initScrobbling,
		'api-keys': () => initApiKeys(user),
	};
	const initialized = new Set();

	function showSection() {
		let name = location.hash.slice(1);
		if (!(name in sections)) name = DEFAULT_SECTION;
		document.querySelectorAll('section[data-section]').forEach(section => {
			section.classList.toggle('d-none', section.dataset.section !== name);
		});
		document.querySelectorAll('#settingsNav [data-section]').forEach(link => {
			const active = link.dataset.section === name;
			link.classList.toggle('active', active);
			if (active) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
		});
		if (!initialized.has(name)) {
			initialized.add(name);
			sections[name]();
		}
	}

	window.addEventListener('hashchange', showSection);
	// Last.fm redirects back with ?token=...&lastfmState=..., see initScrobbling()
	if (new URLSearchParams(location.search).has('lastfmState')) history.replaceState(null, '', `${location.pathname}${location.search}#scrobbling`);
	showSection();
})();

/** Sets a button's content to an icon followed by a label (both are fixed strings, never user input) */
function setButtonContent(button, icon, label) {
	button.innerHTML = `<i class="bi ${icon} me-2"></i>${label}`;
}

/** 'YYYY-MM-DD HH:MM:SS' from the API (server time) as a local date string */
function formatDateTime(value) {
	return value ? new Date(value.replace(' ', 'T')).toLocaleString() : '';
}

// ---------------------------------------------------------------- account

/** @param {CurrentUser} initialUser */
function initAccount(initialUser) {
	/**
	 * @type {HTMLFormElement & {username: HTMLInputElement, email: HTMLInputElement, currentPassword: HTMLInputElement,
	 *     newPassword: HTMLInputElement, image: HTMLInputElement, removeImage: HTMLInputElement}}
	 */
	const form = document.getElementById('editProfileForm');
	const successBox = document.getElementById('editSuccess');
	const errorBox = document.getElementById('editError');
	const submit = document.getElementById('editSubmit');
	let user = initialUser;

	/** @param {User} user */
	function fill(user) {
		form.username.value = user.username;
		form.email.value = user.email;
		form.currentPassword.value = '';
		form.newPassword.value = '';
		form.image.value = '';
		form.removeImage.checked = false;
		document.getElementById('currentImage').src = Api.imageUrl(user.imageID, 'thumbnail', 'user');
	}

	fill(user);

	form.addEventListener('submit', async event => {
		event.preventDefault();
		successBox.classList.add('d-none');
		errorBox.classList.add('d-none');

		const emailChanged = form.email.value.trim().toLowerCase() !== user.email.toLowerCase();
		if ((emailChanged || form.newPassword.value !== '') && form.currentPassword.value === '') {
			errorBox.textContent = 'Please enter your current password to change the email or password.';
			errorBox.classList.remove('d-none');
			return;
		}

		const formData = new FormData(form);
		if (!form.image.files.length) formData.delete('image');
		if (!form.removeImage.checked) formData.delete('removeImage');
		if (form.newPassword.value === '') formData.delete('newPassword');
		if (form.currentPassword.value === '') formData.delete('currentPassword');

		submit.disabled = true;
		try {
			/** @type {{success: boolean, message: string, user: User}} */
			const result = await Api.patch('auth/me', formData);
			user = await Api.me({refresh: true}) ?? result.user;
			fill(user);
			successBox.textContent = result.message ?? 'Profile updated successfully.';
			successBox.classList.remove('d-none');
		} catch (error) {
			errorBox.textContent = error.message;
			errorBox.classList.remove('d-none');
		} finally {
			submit.disabled = false;
		}
	});
}

// ---------------------------------------------------------------- playback

/**
 * Same values as the top bar selector and the player buttons, see Api.setAudioFormat(), Api.setNormalization(),
 * Api.setSpectrum() and Api.setCoverBackground().
 */
function initPlayback() {
	const format = /** @type {HTMLSelectElement} */ (document.getElementById('settingsAudioFormat'));
	const formatRate = document.getElementById('settingsAudioFormatRate');
	const coverBackground = /** @type {HTMLInputElement} */ (document.getElementById('settingsCoverBackground'));

	const updateFormatRate = () => formatRate.textContent = format.selectedOptions[0]?.dataset.rate ?? '';

	format.value = Api.audioFormat();
	updateFormatRate();
	format.addEventListener('change', () => {
		Api.setAudioFormat(format.value);
		updateFormatRate();
	});
	document.addEventListener('audioFormatChanged', () => {
		format.value = Api.audioFormat();
		updateFormatRate();
	});

	const normalization = /** @type {HTMLSelectElement} */ (document.getElementById('settingsNormalization'));
	const normalizationDescription = document.getElementById('settingsNormalizationDescription');
	const updateNormalization = () => {
		normalization.value = Api.normalization();
		normalizationDescription.textContent = normalization.selectedOptions[0]?.dataset.description ?? '';
	};
	updateNormalization();
	normalization.addEventListener('change', () => Api.setNormalization(normalization.value));
	document.addEventListener('normalizationChanged', updateNormalization);

	const spectrum = /** @type {HTMLInputElement} */ (document.getElementById('settingsSpectrum'));
	spectrum.checked = Api.spectrum();
	spectrum.addEventListener('change', () => Api.setSpectrum(spectrum.checked));
	document.addEventListener('spectrumChanged', event => spectrum.checked = event.detail.enabled);

	coverBackground.checked = Api.coverBackground();
	coverBackground.addEventListener('change', () => Api.setCoverBackground(coverBackground.checked));
	document.addEventListener('coverBackgroundChanged', event => coverBackground.checked = event.detail.enabled);
}

// ---------------------------------------------------------------- scrobbling

async function initScrobbling() {
	const message = document.getElementById('scrobblingMessage');
	const loading = document.getElementById('scrobblingLoading');

	function showMessage(text, type = 'danger') {
		message.textContent = text;
		message.className = `alert alert-${type}`;
	}

	function hideMessage() {
		message.className = 'alert d-none';
	}

	// Back from Last.fm (see GET integrations/lastfm/authorize): ?token=...&lastfmState=...
	const params = new URLSearchParams(location.search);
	if (params.has('lastfmState')) {
		const token = params.get('token');
		const state = params.get('lastfmState');
		history.replaceState(null, '', `${location.pathname}#scrobbling`);
		if (token) {
			try {
				await Api.put('integrations/lastfm', {token, state});
				showMessage('Last.fm connected.', 'success');
			} catch (error) {
				showMessage(`Unable to connect Last.fm: ${error.message}`);
			}
		} else {
			showMessage('Last.fm was not connected.', 'secondary');
		}
	}

	/** @type {Integrations} */
	let state;
	try {
		state = await Api.get('integrations');
	} catch (error) {
		loading.classList.add('d-none');
		showMessage(`Unable to load your scrobbling settings: ${error.message}`);
		return;
	}
	loading.classList.add('d-none');
	if (!state.available) document.getElementById('scrobblingUnavailable').classList.remove('d-none');

	const listenBrainz = initListenBrainz(state.listenbrainz, {showMessage, hideMessage, reload});
	const lastFm = initLastFm(state.lastfm, {showMessage, hideMessage, reload}, state.available);

	async function reload() {
		try {
			state = await Api.get('integrations');
			listenBrainz.render(state.listenbrainz);
			lastFm.render(state.lastfm);
		} catch (error) {
			showMessage(`Unable to load your scrobbling settings: ${error.message}`);
		}
	}
}

/**
 * Status line, enabled switch, last error and disconnect button, shared by both services.
 * @param {'listenbrainz'|'lastfm'} service
 * @param {string} label
 * @param showMessage
 * @param hideMessage
 * @param reload
 */
function serviceControls(service, label, {showMessage, hideMessage, reload}) {
	const status = document.getElementById(`${service}Status`);
	const enabledGroup = document.getElementById(`${service}EnabledGroup`);
	const enabled = /** @type {HTMLInputElement} */ (document.getElementById(`${service}Enabled`));
	const errorBox = document.getElementById(`${service}Error`);
	const disconnect = document.getElementById(`${service}Disconnect`);

	enabled.addEventListener('change', async () => {
		enabled.disabled = true;
		try {
			await Api.patch('integrations', {service, enabled: enabled.checked});
			hideMessage();
		} catch (error) {
			enabled.checked = !enabled.checked;
			showMessage(`Unable to change ${label}: ${error.message}`);
		} finally {
			enabled.disabled = false;
		}
	});

	disconnect.addEventListener('click', async () => {
		if (!confirm(`Disconnect ${label}? Your plays won't be submitted anymore.`)) return;
		disconnect.disabled = true;
		try {
			await Api.del('integrations', {service});
			showMessage(`${label} disconnected.`, 'success');
			await reload();
		} catch (error) {
			showMessage(`Unable to disconnect ${label}: ${error.message}`);
		} finally {
			disconnect.disabled = false;
		}
	});

	/**
	 * @param {IntegrationState} integration
	 * @param {string} [server] shown after the user name
	 */
	return function render(integration, server = '') {
		status.replaceChildren();
		if (integration.connected) {
			status.append('Connected as ');
			const name = document.createElement('strong');
			name.textContent = integration.remoteUsername ?? '?';
			status.append(name);
			if (server) status.append(` on ${server}`);
			if (!integration.available) status.append(' (currently not available on this server)');
		} else {
			status.textContent = 'Not connected';
		}

		enabledGroup.classList.toggle('d-none', !integration.connected);
		enabled.checked = integration.isEnabled;
		disconnect.classList.toggle('d-none', !integration.connected);

		errorBox.classList.toggle('d-none', !integration.connected || !integration.lastError);
		errorBox.textContent = integration.lastError
			? `Last problem (${formatDateTime(integration.lastErrorAt)}): ${integration.lastError}` : '';
	};
}

/** @param {Integrations['listenbrainz']} initial
 * @param callbacks
 */
function initListenBrainz(initial, callbacks) {
	const card = document.getElementById('listenbrainzCard');
	const form = document.getElementById('listenbrainzForm');
	const apiUrl = /** @type {HTMLInputElement} */ (document.getElementById('listenbrainzApiUrl'));
	const token = /** @type {HTMLInputElement} */ (document.getElementById('listenbrainzToken'));
	const submit = document.getElementById('listenbrainzSubmit');
	const serverHelp = document.getElementById('listenbrainzServerHelp');
	const renderControls = serviceControls('listenbrainz', 'ListenBrainz', callbacks);
	let current = initial;

	form.addEventListener('submit', async event => {
		event.preventDefault();
		submit.disabled = true;
		try {
			const url = apiUrl.value.trim();
			await Api.put('integrations/listenbrainz', {token: token.value.trim(), apiUrl: url === '' ? null : url});
			token.value = '';
			callbacks.showMessage('ListenBrainz connected.', 'success');
			await callbacks.reload();
		} catch (error) {
			callbacks.showMessage(`Unable to connect ListenBrainz: ${error.message}`);
		} finally {
			submit.disabled = false;
		}
	});

	/** @param {Integrations['listenbrainz']} integration */
	function render(integration) {
		current = integration;
		card.classList.toggle('d-none', !integration.available && !integration.connected);
		const isDefault = !integration.apiUrl || integration.apiUrl === integration.defaultApiUrl;
		renderControls(integration, isDefault ? '' : integration.apiUrl);

		apiUrl.placeholder = integration.defaultApiUrl;
		apiUrl.value = isDefault ? '' : integration.apiUrl;
		token.placeholder = integration.connected ? 'Enter a new token to change it' : '';
		token.required = true;
		submit.textContent = integration.connected ? 'Update' : 'Connect';
		form.classList.toggle('d-none', !integration.available);

		// Only the servers the admin allowed (BEATSTREAM_LISTENBRAINZ_HOSTS)
		const hosts = integration.allowedHosts;
		serverHelp.textContent = `Leave empty for listenbrainz.org. Self-hosted servers: enter the API address, e.g. https://192.168.1.10:8100. `
			+ (hosts === null ? 'Any server can be used.' : `This server allows: ${hosts.join(', ')}.`);
	}

	render(current);
	return {render};
}

/** @param {IntegrationState} initial
 * @param callbacks
 * @param {boolean} scrobblingAvailable whether scrobbling is set up on this server at all (BEATSTREAM_SECRET_KEY)
 */
function initLastFm(initial, callbacks, scrobblingAvailable) {
	const card = document.getElementById('lastfmCard');
	const connect = document.getElementById('lastfmConnect');
	const renderControls = serviceControls('lastfm', 'Last.fm', callbacks);

	connect.addEventListener('click', async () => {
		connect.disabled = true;
		try {
			// Last.fm sends the browser back to this page with a token, see initScrobbling()
			const callback = new URL(`${Api.ROOT}/account/settings.php`, location.origin).href;
			const result = await Api.get('integrations/lastfm/authorize', {callback});
			location.assign(result.url);
		} catch (error) {
			callbacks.showMessage(`Unable to connect Last.fm: ${error.message}`);
			connect.disabled = false;
		}
	});

	/** @param {IntegrationState} integration */
	function render(integration) {
		card.classList.toggle('d-none', !scrobblingAvailable && !integration.connected);
		renderControls(integration);
		connect.classList.toggle('d-none', integration.connected || !integration.available);
		if (!integration.available && !integration.connected) {
			document.getElementById('lastfmStatus').textContent = 'Not set up on this server. An administrator has to set '
				+ 'BEATSTREAM_LASTFM_API_KEY and BEATSTREAM_LASTFM_SHARED_SECRET.';
		}
	}

	render(initial);
	return {render};
}

// ---------------------------------------------------------------- API keys

/** @param {CurrentUser} user */
function initApiKeys(user) {
	const list = document.getElementById('apiKeyList');
	const message = document.getElementById('apiKeyMessage');
	const form = document.getElementById('apiKeyForm');
	const neverExpires = /** @type {HTMLInputElement} */ (document.getElementById('apiKeyNeverExpires'));
	const expiresGroup = document.getElementById('apiKeyExpiresGroup');
	const expiresAt = /** @type {HTMLInputElement} */ (document.getElementById('apiKeyExpiresAt'));
	const adminAccess = /** @type {HTMLInputElement} */ (document.getElementById('apiKeyAdminAccess'));

	if (user.isAdmin) document.getElementById('apiKeyAdminGroup').classList.remove('d-none');

	const toDateInput = date => date.toISOString().slice(0, 10);
	const inDays = days => new Date(Date.now() + days * 86400000);
	expiresAt.min = toDateInput(inDays(1));
	expiresAt.value = toDateInput(inDays(30));

	neverExpires.addEventListener('change', () => expiresGroup.classList.toggle('d-none', neverExpires.checked));

	function showMessage(text, type = 'danger') {
		message.textContent = text;
		message.className = `alert alert-${type} mb-3 small`;
	}

	function hideMessage() {
		message.className = 'alert d-none mb-3 small';
	}

	/** @param {?string} [revealKey] key to show unmasked after loading */
	async function loadKeys(revealKey = null) {
		list.innerHTML = '<li class="list-group-item text-muted small">Loading...</li>';
		try {
			/** @type {ApiKey[]} */
			const keys = await Api.get('api-keys');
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
			: `${key.expired ? 'Expired' : 'Expires'} ${formatDateTime(key.expirationDate)}`;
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

	loadKeys();
}
