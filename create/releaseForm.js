/**
 * Shared logic of create/song.php and create/album.php: the credited artist selects.
 *
 * Non-admins can only create releases they are credited on, so their own artist is the fixed first entry
 * and further artists can only be added as collaborators. Admins can pick any artists.
 */
(function (window) {
	'use strict';

	/**
	 * @param {object} options
	 * @param {Element} options.container element the .artist-field rows are added to
	 * @param {Element} options.addButton "add collaborator" button
	 * @param {Artist[]} options.artists from GET /artists
	 * @param {CurrentUser} options.user from Api.me()
	 * @param {function} [options.onChange] called whenever the selected artists change
	 */
	function initArtistFields({
								  container, addButton, artists, user, onChange = () => {
		}
							  }) {
		const ownArtistID = user.artistID ?? null;

		function updateRemoveButtons() {
			const fields = container.querySelectorAll('.artist-field');
			fields.forEach(field => {
				const button = field.querySelector('.remove-artist');
				const locked = field.querySelector('select').disabled;
				button.style.display = (!locked && fields.length > 1) ? 'inline-block' : 'none';
			});
		}

		function addField(value = '', locked = false) {
			const field = document.createElement('div');
			field.className = 'artist-field d-flex mb-2';

			const select = document.createElement('select');
			select.name = 'artistIDs[]';
			select.className = 'form-control me-2';
			select.required = true;
			select.disabled = locked;
			select.add(new Option('--Please Select--', ''));
			artists.forEach(artist => select.add(new Option(artist.name, artist.artistID)));
			select.value = value === null ? '' : String(value);
			// Keep the value when the form is reset
			if (select.selectedOptions[0]) select.selectedOptions[0].defaultSelected = true;
			select.addEventListener('change', onChange);

			const removeButton = document.createElement('button');
			removeButton.type = 'button';
			removeButton.className = 'btn btn-danger remove-artist';
			removeButton.textContent = '-';
			removeButton.addEventListener('click', () => {
				field.remove();
				updateRemoveButtons();
				onChange();
			});

			field.append(select, removeButton);
			container.appendChild(field);
			updateRemoveButtons();
		}

		container.replaceChildren();
		addField(ownArtistID ?? '', !user.isAdmin);
		addButton.addEventListener('click', () => addField());

		return {
			/** The selected artist IDs without duplicates, in display order. */
			selectedIDs() {
				const ids = [...container.querySelectorAll('select')].map(select => select.value).filter(value => value !== '');
				return [...new Set(ids)];
			}
		};
	}

	/**
	 * Whether the user may create releases at all (has an artist profile or is an admin).
	 * @param {CurrentUser} user
	 * @returns {boolean}
	 */
	function canCreateReleases(user) {
		return user.isAdmin || (user.artistID !== null && user.artistID !== undefined);
	}

	window.ReleaseForm = {initArtistFields, canCreateReleases};
})(window);
