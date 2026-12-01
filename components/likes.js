/**
 * Liked Music of the current user, i.e. the playlist "LM" (see PlaylistController). Loaded on every page by
 * components/topBar.php, after api.js.
 *
 *   Likes.bind(button, songID)  turns a button into a heart toggle. Every bound button of a song stays in sync.
 *                               Call it again to switch the song (e.g. in the player), null disables the button.
 *   Likes.isLiked(songID)       false until the liked songs are loaded (Likes.load())
 *   await Likes.toggle(songID)
 *
 * Fires 'likesChanged' on document with {detail: {songID, liked}} after a change.
 */
(function (window) {
	'use strict';

	const ENDPOINT = `playlists/${Api.LIKES_ALIAS}`;

	/** @type {?Set<string>} null until loaded */
	let likedIDs = null;
	let loadPromise = null;

	/** @returns {Promise<Set<string>>} the IDs of the liked songs (empty if not logged in) */
	function load() {
		if (loadPromise === null) {
			loadPromise = Api.me()
				.then(user => (user?.hasAccess ? Api.get(ENDPOINT).then(playlist => playlist.songIDs) : []))
				.catch(error => {
					console.error('Unable to load Liked Music:', error);
					return [];
				})
				.then(songIDs => {
					likedIDs = new Set(songIDs.map(String));
					refreshButtons();
					return likedIDs;
				});
		}
		return loadPromise;
	}

	function isLiked(songID) {
		return likedIDs !== null && likedIDs.has(String(songID));
	}

	/** @returns {Promise<boolean>} the new state */
	async function setLiked(songID, liked) {
		songID = String(songID);
		await load();
		try {
			if (liked) await Api.post(`${ENDPOINT}/songs`, {songID});
			else await Api.del(`${ENDPOINT}/songs/${encodeURIComponent(songID)}`);
		} catch (error) {
			// Already liked / not liked anymore (e.g. changed in another tab): just take over that state
			const alreadyDone = liked ? error.status === 409 : error.status === 404;
			if (!alreadyDone) throw error;
		}

		if (liked) likedIDs.add(songID);
		else likedIDs.delete(songID);
		refreshButtons();
		document.dispatchEvent(new CustomEvent('likesChanged', {detail: {songID, liked}}));
		return liked;
	}

	function toggle(songID) {
		return setLiked(songID, !isLiked(songID));
	}

	function updateButton(button) {
		const songID = button.dataset.likeSongId;
		const liked = Boolean(songID) && isLiked(songID);
		const label = liked ? 'Remove from Liked Music' : 'Add to Liked Music';

		button.classList.toggle('liked', liked);
		button.setAttribute('aria-pressed', String(liked));
		button.setAttribute('aria-label', label);
		button.title = label;
		// Not the disabled attribute: Bootstrap gives disabled buttons pointer-events: none, so the click would reach the song card
		const inactive = !songID || likedIDs === null || button.dataset.likeBusy === '1';
		button.classList.toggle('like-btn-inactive', inactive);
		button.setAttribute('aria-disabled', String(inactive));

		let icon = button.querySelector('.bi');
		if (icon === null) icon = button.appendChild(document.createElement('i'));
		icon.className = `bi ${liked ? 'bi-heart-fill' : 'bi-heart'}`;
	}

	function refreshButtons(root = document) {
		root.querySelectorAll('.like-btn').forEach(updateButton);
	}

	/**
	 * @param {HTMLButtonElement} button
	 * @param {?string} songID
	 */
	function bind(button, songID) {
		button.type = 'button';
		button.classList.add('like-btn');
		button.dataset.likeSongId = songID === null || songID === undefined ? '' : String(songID);

		if (button.dataset.likeBound !== '1') {
			button.dataset.likeBound = '1';
			button.addEventListener('click', event => {
				// Song cards play the song when clicked anywhere else
				event.preventDefault();
				event.stopPropagation();
				const id = button.dataset.likeSongId;
				if (!id || button.classList.contains('like-btn-inactive')) return;

				button.dataset.likeBusy = '1';
				updateButton(button);
				toggle(id)
					.catch(error => {
						if (error.status === 401) location.assign(Api.loginUrl());
						else alert(error.message || 'Unable to update Liked Music.');
					})
					.finally(() => {
						delete button.dataset.likeBusy;
						updateButton(button);
					});
			});
		}

		updateButton(button);
		void load();
	}

	window.Likes = {load, isLiked, setLiked, toggle, bind, refreshButtons};
})(window);
