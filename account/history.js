/**
 * History page (account/history.php): the user's plays grouped by day, with deleting single plays, a selection, a
 * time range or everything, and pausing the history. Admins can open it for another user with ?userID=...
 */
(async () => {
	const me = await Api.requireAccess();
	const PAGE_SIZE = 100;

	const requestedUserID = Api.pageParam('userID');
	const otherUserID = requestedUserID && requestedUserID.toLowerCase() !== me.userID ? requestedUserID.toLowerCase() : null;
	if (otherUserID && !me.isAdmin) {
		location.replace(`${Api.ROOT}/account/history.php`);
		return;
	}
	/** Sent with every request: the user whose history is shown (admins only) */
	const userParam = otherUserID ? {userID: otherUserID} : {};

	const title = document.getElementById('historyTitle');
	const message = document.getElementById('historyMessage');
	const list = document.getElementById('historyList');
	const status = document.getElementById('historyStatus');
	const loadMore = /** @type {HTMLButtonElement} */ (document.getElementById('loadMore'));
	const deleteSelected = /** @type {HTMLButtonElement} */ (document.getElementById('deleteSelected'));
	const deleteAll = /** @type {HTMLButtonElement} */ (document.getElementById('deleteAll'));
	const selectAllGroup = document.getElementById('selectAllGroup');
	const selectAll = /** @type {HTMLInputElement} */ (document.getElementById('selectAll'));
	const rangeForm = /** @type {HTMLFormElement} */ (document.getElementById('rangeForm'));
	const pausedSwitch = /** @type {HTMLInputElement} */ (document.getElementById('historyPausedSwitch'));

	let offset = 0;
	let total = 0;
	let lastDay = null;

	function showMessage(text, type = 'danger') {
		message.textContent = text;
		message.className = `alert alert-${type}`;
	}

	// ---------------------------------------------------------------- whose history

	/** @type {CurrentUser|User} */
	let owner = me;
	if (otherUserID) {
		try {
			owner = await Api.get(`users/${encodeURIComponent(otherUserID)}`);
			title.textContent = `Listening history of ${owner.username}`;
			document.title = `History of ${owner.username} - BeatStream`;
		} catch (error) {
			showMessage(`User not found: ${error.message}`);
			status.textContent = '';
			return;
		}
	}

	pausedSwitch.checked = !!owner.historyPaused;
	pausedSwitch.addEventListener('change', async () => {
		pausedSwitch.disabled = true;
		try {
			if (otherUserID) await Api.patch(`users/${encodeURIComponent(otherUserID)}`, {historyPaused: pausedSwitch.checked});
			else await Api.patch('auth/me', {historyPaused: pausedSwitch.checked});
			message.className = 'alert d-none';
		} catch (error) {
			pausedSwitch.checked = !pausedSwitch.checked;
			showMessage(`Unable to save: ${error.message}`);
		} finally {
			pausedSwitch.disabled = false;
		}
	});

	// ---------------------------------------------------------------- list

	/** 'YYYY-MM-DD HH:MM:SS' (server time) as a Date */
	const toDate = value => new Date(value.replace(' ', 'T'));

	function dayLabel(date) {
		const today = new Date();
		const yesterday = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 1);
		if (date.toDateString() === today.toDateString()) return 'Today';
		if (date.toDateString() === yesterday.toDateString()) return 'Yesterday';
		return date.toLocaleDateString(undefined, {weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'});
	}

	/** @param {{playID: number, playedDate: string, albumID: ?string, song: Song}} entry */
	function createItem(entry) {
		const played = toDate(entry.playedDate);
		const item = document.createElement('li');
		item.className = 'list-group-item d-flex align-items-center gap-3 history-item';
		item.dataset.playId = String(entry.playID);

		const checkbox = document.createElement('input');
		checkbox.type = 'checkbox';
		checkbox.className = 'form-check-input mt-0 history-select';
		checkbox.setAttribute('aria-label', `Select ${entry.song.title}`);
		checkbox.addEventListener('change', updateSelection);

		const image = document.createElement('img');
		image.src = Api.imageUrl(entry.song.imageID, 'thumbnail', 'song');
		image.alt = '';
		image.loading = 'lazy';
		image.className = 'rounded';
		image.style.cssText = 'width: 44px; height: 44px; object-fit: cover;';

		const text = document.createElement('div');
		text.className = 'flex-grow-1 text-truncate';
		const songLink = document.createElement('a');
		songLink.className = 'custom-link fw-semibold';
		songLink.href = `${Api.ROOT}/view/song.php?id=${encodeURIComponent(entry.song.songID)}`;
		songLink.textContent = entry.song.title;
		const artists = document.createElement('div');
		artists.className = 'small text-muted text-truncate';
		entry.song.artists.forEach((name, index) => {
			if (index > 0) artists.append(', ');
			const id = entry.song.artistIDs?.[index];
			if (!id) {
				artists.append(name);
				return;
			}
			const link = document.createElement('a');
			link.className = 'custom-link';
			link.href = `${Api.ROOT}/view/artist.php?id=${encodeURIComponent(id)}`;
			link.textContent = name;
			artists.append(link);
		});
		text.append(songLink, artists);

		const time = document.createElement('span');
		time.className = 'small text-muted';
		time.textContent = played.toLocaleTimeString(undefined, {hour: '2-digit', minute: '2-digit'});

		const remove = document.createElement('button');
		remove.type = 'button';
		remove.className = 'btn btn-sm btn-secondary';
		remove.title = 'Delete from history';
		remove.setAttribute('aria-label', `Delete ${entry.song.title} from the history`);
		remove.innerHTML = '<i class="bi bi-trash"></i>';
		remove.addEventListener('click', () => deleteHistory({playIDs: [entry.playID]}));

		item.append(checkbox, image, text, time, remove);
		return item;
	}

	function appendItems(items) {
		items.forEach(entry => {
			const day = toDate(entry.playedDate).toDateString();
			if (day !== lastDay) {
				lastDay = day;
				const heading = document.createElement('h2');
				heading.className = 'h6 mt-4 mb-2 text-muted';
				heading.textContent = dayLabel(toDate(entry.playedDate));
				const group = document.createElement('ul');
				group.className = 'list-group history-day';
				list.append(heading, group);
			}
			list.lastElementChild.appendChild(createItem(entry));
		});
	}

	function updateStatus() {
		const shown = list.querySelectorAll('.history-item').length;
		status.textContent = total === 0 ? 'Nothing here yet.' : `${shown.toLocaleString()} of ${total.toLocaleString()} plays`;
		loadMore.classList.toggle('d-none', shown >= total);
		selectAllGroup.classList.toggle('d-none', shown === 0);
		deleteAll.disabled = total === 0;
	}

	async function loadPage() {
		loadMore.disabled = true;
		status.textContent = 'Loading...';
		try {
			/** @type {{total: number, items: Array<{playID: number, playedDate: string, albumID: ?string, song: Song}>}} */
			const result = await Api.get('history', {...userParam, limit: PAGE_SIZE, offset});
			total = result.total;
			offset += result.items.length;
			appendItems(result.items);
			updateStatus();
		} catch (error) {
			status.textContent = `Unable to load the history: ${error.message}`;
		} finally {
			loadMore.disabled = false;
		}
	}

	/** Loads everything again from the start, e.g. after deleting */
	async function reload() {
		offset = 0;
		lastDay = null;
		list.replaceChildren();
		selectAll.checked = false;
		updateSelection();
		await loadPage();
	}

	// ---------------------------------------------------------------- deleting

	function selectedPlayIDs() {
		return [...list.querySelectorAll('.history-select:checked')].map(box => Number(box.closest('.history-item').dataset.playId));
	}

	function updateSelection() {
		const count = selectedPlayIDs().length;
		deleteSelected.disabled = count === 0;
		deleteSelected.innerHTML = `<i class="bi bi-trash me-2"></i>Delete selected${count ? ` (${count})` : ''}`;
	}

	/** @param {{playIDs?: number[], from?: string, to?: string, all?: boolean}} what see DELETE /history */
	async function deleteHistory(what) {
		try {
			const result = await Api.del('history', {...userParam, ...what});
			showMessage(result.message, 'success');
			await reload();
		} catch (error) {
			showMessage(`Unable to delete: ${error.message}`);
		}
	}

	selectAll.addEventListener('change', () => {
		list.querySelectorAll('.history-select').forEach(box => box.checked = selectAll.checked);
		updateSelection();
	});

	deleteSelected.addEventListener('click', () => {
		const playIDs = selectedPlayIDs();
		if (playIDs.length && confirm(`Delete ${playIDs.length} play(s) from the history?`)) void deleteHistory({playIDs});
	});

	rangeForm.addEventListener('submit', event => {
		event.preventDefault();
		const from = /** @type {HTMLInputElement} */ (document.getElementById('rangeFrom')).value;
		const to = /** @type {HTMLInputElement} */ (document.getElementById('rangeTo')).value;
		if (!from || !to) return;
		const day = value => toDate(`${value} 00:00:00`).toLocaleDateString();
		const label = from === to ? day(from) : `${day(from)} – ${day(to)}`;
		if (confirm(`Delete everything you listened to on ${label}?`)) void deleteHistory({from, to});
	});

	deleteAll.addEventListener('click', () => {
		const whose = otherUserID ? `${owner.username}'s` : 'your';
		if (confirm(`Delete ${whose} whole listening history (${total.toLocaleString()} plays)? This can't be undone.`)) {
			void deleteHistory({all: true});
		}
	});

	loadMore.addEventListener('click', () => void loadPage());

	await loadPage();
})();
