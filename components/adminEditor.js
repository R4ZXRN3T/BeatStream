/**
 * Edit dialog of the admin lists (admin/view/*.php), opened in the middle of the screen.
 *
 *   const updated = await AdminEditor.open({
 *       title: 'Edit song',
 *       endpoint: `songs/${id}`,                 // PATCH target, relative to /api/v1
 *       load: () => Api.get(`songs/${id}`),      // current record, loaded again after saving
 *       fields: song => [                        // field definitions for the loaded record
 *           {type: 'text', name: 'title', label: 'Title', required: true, value: song.title},
 *           {type: 'entities', name: 'artistIDs', label: 'Artists', required: true, ...AdminEditor.pickers.artists,
 *            value: song.artistIDs.map((id, i) => ({id, title: song.artists[i]}))},
 *           ...
 *       ]
 *   });
 *   // updated: the reloaded record, or null if the dialog was closed without saving
 *
 * Only fields whose value changed are sent, so the API keeps everything else as it is.
 *
 * Field types (every field has name, label and optional help):
 *   text, email, password, date: value (string), required, placeholder
 *   textarea: value (string or a promise, e.g. lyrics loaded on demand), rows
 *   checkbox: value (boolean), sent as "true"/"false"
 *   image: value (imageID), imageType (default image), sent as "image" (file) or "removeImage=true"
 *   file: accept (file types), sent as the chosen file if there is one (e.g. new audio for a song)
 *   entities: ordered list of IDs picked by searching, sent as "name[]" (or "name" empty to clear).
 *       value: items {id, title, subtitle?, image?} (or a promise of them), search: API search endpoint,
 *       toItem: search result -> item, single: at most one item (sent as a single ID), ordered: can be reordered
 *       (default true), required, placeholder
 */
(function (window) {
	'use strict';

	const SEARCH_LIMIT = 10;
	const SEARCH_DELAY = 250;

	function element(tag, className = '', text = null) {
		const node = document.createElement(tag);
		if (className) node.className = className;
		if (text !== null) node.textContent = text;
		return node;
	}

	function iconButton(icon, title, className = 'btn btn-sm btn-outline-secondary') {
		const button = element('button', className);
		button.type = 'button';
		button.title = title;
		button.setAttribute('aria-label', title);
		button.append(element('i', `bi ${icon}`));
		return button;
	}

	let fieldCounter = 0;

	function fieldID(name) {
		return `admin-edit-${name.replace(/[^a-zA-Z0-9_-]/g, '')}-${++fieldCounter}`;
	}

	function labelFor(field, id) {
		const label = element('label', 'form-label', field.label + (field.required ? ' *' : ''));
		if (id) label.htmlFor = id;
		return label;
	}

	function helpText(field) {
		return field.help ? element('div', 'form-text', field.help) : null;
	}

	// ---------------------------------------------------------------- simple inputs

	function inputField(field) {
		const id = fieldID(field.name);
		const wrapper = element('div', 'mb-3');
		const input = element(field.type === 'textarea' ? 'textarea' : 'input', 'form-control');
		input.id = id;
		if (field.type === 'textarea') input.rows = field.rows ?? 4;
		else input.type = field.type;
		if (field.placeholder) input.placeholder = field.placeholder;
		if (field.required) input.required = true;
		if (field.type === 'password') input.autocomplete = 'new-password';
		input.value = field.value ?? '';
		wrapper.append(labelFor(field, id), input);
		const help = helpText(field);
		if (help) wrapper.append(help);

		const initial = input.value;
		return {
			element: wrapper,
			// An empty password means "keep the current one"
			changed: () => field.type === 'password' ? input.value !== '' : input.value !== initial,
			append: data => data.append(field.name, field.type === 'textarea' ? input.value : input.value.trim()),
			validate: () => field.required && input.value.trim() === '' ? `${field.label} is required.` : null
		};
	}

	function checkboxField(field) {
		const id = fieldID(field.name);
		const wrapper = element('div', 'form-check mb-3');
		const input = element('input', 'form-check-input');
		input.type = 'checkbox';
		input.id = id;
		input.checked = Boolean(field.value);
		const label = element('label', 'form-check-label', field.label);
		label.htmlFor = id;
		wrapper.append(input, label);
		const help = helpText(field);
		if (help) wrapper.append(help);

		const initial = input.checked;
		return {
			element: wrapper,
			changed: () => input.checked !== initial,
			append: data => data.append(field.name, input.checked ? 'true' : 'false'),
			validate: () => null
		};
	}

	function imageField(field) {
		const id = fieldID(field.name ?? 'image');
		const wrapper = element('div', 'mb-3');
		const row = element('div', 'd-flex align-items-center gap-3');
		const preview = element('img', 'rounded admin-edit-image');
		preview.alt = '';
		const currentUrl = Api.imageUrl(field.value ?? null, 'thumbnail', field.imageType ?? 'song');
		preview.src = currentUrl;

		const controls = element('div', 'flex-grow-1');
		const input = element('input', 'form-control mb-2');
		input.type = 'file';
		input.accept = 'image/*';
		input.id = id;

		const removeWrapper = element('div', 'form-check');
		const remove = element('input', 'form-check-input');
		remove.type = 'checkbox';
		remove.id = `${id}-remove`;
		const removeLabel = element('label', 'form-check-label', 'Remove image (use the default image)');
		removeLabel.htmlFor = remove.id;
		removeWrapper.append(remove, removeLabel);
		removeWrapper.classList.toggle('d-none', !field.value);

		controls.append(input, removeWrapper);
		row.append(preview, controls);
		wrapper.append(labelFor(field, id), row);

		let objectUrl = null;
		const updatePreview = () => {
			if (objectUrl) URL.revokeObjectURL(objectUrl);
			objectUrl = null;
			if (input.files.length) {
				objectUrl = URL.createObjectURL(input.files[0]);
				preview.src = objectUrl;
			} else {
				preview.src = remove.checked ? Api.imageUrl(null, 'thumbnail', field.imageType ?? 'song') : currentUrl;
			}
		};
		input.addEventListener('change', () => {
			if (input.files.length) remove.checked = false;
			updatePreview();
		});
		remove.addEventListener('change', () => {
			if (remove.checked) input.value = '';
			updatePreview();
		});

		return {
			element: wrapper,
			changed: () => input.files.length > 0 || remove.checked,
			append: data => {
				if (input.files.length) data.append('image', input.files[0]);
				else if (remove.checked) data.append('removeImage', 'true');
			},
			validate: () => null,
			dispose: () => {
				if (objectUrl) URL.revokeObjectURL(objectUrl);
			}
		};
	}

	function fileField(field) {
		const id = fieldID(field.name);
		const wrapper = element('div', 'mb-3');
		const input = element('input', 'form-control');
		input.type = 'file';
		input.id = id;
		if (field.accept) input.accept = field.accept;
		wrapper.append(...[labelFor(field, id), input, helpText(field)].filter(Boolean));
		return {
			element: wrapper,
			changed: () => input.files.length > 0,
			append: data => {
				if (input.files.length) data.append(field.name, input.files[0]);
			},
			validate: () => null,
			dispose: () => {
			}
		};
	}

	// ---------------------------------------------------------------- entity picker

	function entitiesField(field) {
		const id = fieldID(field.name);
		const single = field.single === true;
		const ordered = !single && field.ordered !== false;
		let items = [...(field.value ?? [])];
		const initial = JSON.stringify(items.map(item => item.id));

		const wrapper = element('div', 'mb-3 admin-edit-entities');
		const header = element('div', 'd-flex align-items-baseline justify-content-between');
		const count = element('small', 'text-muted');
		header.append(labelFor(field, id), count);
		const list = element('ol', 'admin-entity-list');
		const empty = element('div', 'admin-entity-empty', single ? 'None' : 'Nothing selected yet');

		const search = element('div', 'admin-entity-search');
		const input = element('input', 'form-control');
		input.type = 'search';
		input.id = id;
		input.autocomplete = 'off';
		input.placeholder = field.placeholder ?? 'Search to add...';
		const results = element('div', 'admin-entity-results d-none');
		results.setAttribute('role', 'listbox');
		search.append(input, results);

		wrapper.append(header, list, empty, search);
		const help = helpText(field);
		if (help) wrapper.append(help);

		function itemRow(item, index) {
			const row = element('li', 'admin-entity-item');
			row.dataset.index = String(index);
			if (ordered) {
				row.draggable = true;
				const grip = element('span', 'admin-entity-grip');
				grip.title = 'Drag to reorder';
				grip.append(element('i', 'bi bi-grip-vertical'));
				row.append(grip, element('span', 'admin-entity-index', String(index + 1)));
			}
			if (item.image) {
				const image = element('img', 'rounded admin-entity-image');
				image.src = item.image;
				image.alt = '';
				image.loading = 'lazy';
				row.append(image);
			}
			const text = element('div', 'admin-entity-text');
			text.append(element('div', 'admin-entity-title', item.title ?? item.id));
			if (item.subtitle) text.append(element('div', 'admin-entity-subtitle', item.subtitle));
			row.append(text);

			const actions = element('div', 'admin-entity-actions');
			if (ordered) {
				const up = iconButton('bi-chevron-up', 'Move up');
				up.disabled = index === 0;
				up.addEventListener('click', () => move(index, index - 1));
				const down = iconButton('bi-chevron-down', 'Move down');
				down.disabled = index === items.length - 1;
				down.addEventListener('click', () => move(index, index + 1));
				actions.append(up, down);
			}
			const remove = iconButton('bi-x', 'Remove', 'btn btn-sm btn-outline-danger');
			remove.addEventListener('click', () => {
				items.splice(index, 1);
				render();
			});
			actions.append(remove);
			row.append(actions);
			return row;
		}

		function render() {
			list.replaceChildren(...items.map(itemRow));
			empty.classList.toggle('d-none', items.length > 0);
			count.textContent = single || items.length === 0 ? '' : `${items.length} selected`;
			if (!results.classList.contains('d-none')) markAdded();
		}

		function move(from, to) {
			if (to < 0 || to >= items.length || from === to) return;
			const [item] = items.splice(from, 1);
			items.splice(to, 0, item);
			render();
		}

		// Drag and drop reordering
		let dragIndex = null;
		list.addEventListener('dragstart', event => {
			const row = event.target.closest('.admin-entity-item');
			if (!row) return;
			dragIndex = Number(row.dataset.index);
			row.classList.add('dragging');
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData('text/plain', row.dataset.index);
		});
		list.addEventListener('dragover', event => {
			if (dragIndex === null) return;
			event.preventDefault();
			const row = event.target.closest('.admin-entity-item');
			list.querySelectorAll('.drop-before, .drop-after').forEach(node => node.classList.remove('drop-before', 'drop-after'));
			if (!row) return;
			const box = row.getBoundingClientRect();
			row.classList.add(event.clientY < box.top + box.height / 2 ? 'drop-before' : 'drop-after');
		});
		list.addEventListener('drop', event => {
			if (dragIndex === null) return;
			event.preventDefault();
			const row = event.target.closest('.admin-entity-item');
			if (row) {
				const target = Number(row.dataset.index);
				const box = row.getBoundingClientRect();
				let to = event.clientY < box.top + box.height / 2 ? target : target + 1;
				if (dragIndex < to) to--;
				move(dragIndex, to);
			}
			dragIndex = null;
		});
		list.addEventListener('dragend', () => {
			dragIndex = null;
			list.querySelectorAll('.dragging, .drop-before, .drop-after')
				.forEach(node => node.classList.remove('dragging', 'drop-before', 'drop-after'));
		});

		// Searching and adding
		let searchTimer = null;
		let searchGeneration = 0;
		let found = [];

		function markAdded() {
			const ids = new Set(items.map(item => item.id));
			results.querySelectorAll('.admin-entity-result').forEach(button => {
				const added = !single && ids.has(button.dataset.id);
				button.classList.toggle('added', added);
				button.querySelector('.admin-entity-added')?.classList.toggle('d-none', !added);
			});
		}

		function add(item) {
			if (single) items = [item];
			else if (!items.some(existing => existing.id === item.id)) items.push(item);
			render();
			if (single) closeResults();
		}

		function closeResults() {
			results.classList.add('d-none');
		}

		function showResults(message = null) {
			results.replaceChildren();
			if (message !== null) {
				results.append(element('div', 'admin-entity-result-message', message));
			} else {
				found.forEach(item => {
					const button = element('button', 'admin-entity-result');
					button.type = 'button';
					button.dataset.id = item.id;
					if (item.image) {
						const image = element('img', 'rounded admin-entity-image');
						image.src = item.image;
						image.alt = '';
						image.loading = 'lazy';
						button.append(image);
					}
					const text = element('div', 'admin-entity-text');
					text.append(element('div', 'admin-entity-title', item.title ?? item.id));
					if (item.subtitle) text.append(element('div', 'admin-entity-subtitle', item.subtitle));
					button.append(text, element('span', 'admin-entity-added d-none', 'added'));
					// mousedown, so the input's blur doesn't close the results before the click
					button.addEventListener('mousedown', event => event.preventDefault());
					button.addEventListener('click', () => add(item));
					results.append(button);
				});
				markAdded();
			}
			results.classList.remove('d-none');
		}

		async function runSearch() {
			const query = input.value.trim();
			const generation = ++searchGeneration;
			showResults('Searching...');
			try {
				const records = await Api.get(field.search, {
					...(field.searchParams ?? {}),
					query,
					limit: SEARCH_LIMIT
				});
				if (generation !== searchGeneration) return;
				found = records.map(field.toItem);
				showResults(found.length ? null : 'No results');
			} catch (error) {
				if (generation !== searchGeneration) return;
				console.error(error);
				showResults(error.message);
			}
		}

		input.addEventListener('input', () => {
			clearTimeout(searchTimer);
			searchTimer = setTimeout(runSearch, SEARCH_DELAY);
		});
		input.addEventListener('focus', () => {
			clearTimeout(searchTimer);
			void runSearch();
		});
		input.addEventListener('blur', () => setTimeout(closeResults, 150));
		input.addEventListener('keydown', event => {
			if (event.key === 'Enter') {
				// Enter adds the first result instead of submitting the dialog
				event.preventDefault();
				if (found.length && !results.classList.contains('d-none')) add(found[0]);
			} else if (event.key === 'Escape' && !results.classList.contains('d-none')) {
				event.preventDefault();
				event.stopPropagation();
				closeResults();
			}
		});

		render();
		return {
			element: wrapper,
			changed: () => JSON.stringify(items.map(item => item.id)) !== initial,
			append: data => {
				if (single) data.append(field.name, items[0]?.id ?? '');
				else if (items.length === 0) data.append(field.name, ''); // an empty value clears the list
				else items.forEach(item => data.append(`${field.name}[]`, item.id));
			},
			validate: () => field.required && items.length === 0 ? `${field.label}: select at least one.` : null,
			dispose: () => clearTimeout(searchTimer)
		};
	}

	const FIELD_TYPES = {
		text: inputField,
		email: inputField,
		password: inputField,
		date: inputField,
		textarea: inputField,
		checkbox: checkboxField,
		image: imageField,
		file: fileField,
		entities: entitiesField
	};

	// ---------------------------------------------------------------- dialog

	function createDialog(title) {
		const dialog = element('dialog', 'admin-editor');
		dialog.innerHTML = `
			<form method="dialog" class="admin-editor-form" novalidate>
				<div class="admin-editor-header">
					<h5 class="mb-0 admin-editor-title"></h5>
					<button type="button" class="btn-close btn-close-white admin-editor-close" aria-label="Close"></button>
				</div>
				<div class="admin-editor-body">
					<div class="admin-editor-loading text-center py-5">
						<div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>
					</div>
				</div>
				<div class="admin-editor-footer">
					<div class="admin-editor-error text-danger small me-auto"></div>
					<button type="button" class="btn btn-secondary admin-editor-cancel">Cancel</button>
					<button type="submit" class="btn btn-primary admin-editor-save" disabled>Save</button>
				</div>
			</form>`;
		dialog.querySelector('.admin-editor-title').textContent = title;
		document.body.append(dialog);
		return dialog;
	}

	/**
	 * @returns {Promise<?Object>} the reloaded record after saving, null if closed without saving
	 */
	function open({title, endpoint, load, fields}) {
		return new Promise(resolve => {
			const dialog = createDialog(title);
			const form = dialog.querySelector('form');
			const body = dialog.querySelector('.admin-editor-body');
			const error = dialog.querySelector('.admin-editor-error');
			const saveButton = dialog.querySelector('.admin-editor-save');
			let controls = [];
			let result = null;
			let saving = false;

			const close = () => {
				if (saving) return;
				dialog.close();
			};
			dialog.addEventListener('close', () => {
				controls.forEach(control => control.dispose?.());
				dialog.remove();
				document.body.classList.remove('admin-editor-open');
				resolve(result);
			});
			// Esc closes the dialog, but not while saving
			dialog.addEventListener('cancel', event => {
				if (saving) event.preventDefault();
			});
			dialog.querySelector('.admin-editor-close').addEventListener('click', close);
			dialog.querySelector('.admin-editor-cancel').addEventListener('click', close);

			document.body.classList.add('admin-editor-open');
			dialog.showModal();

			(async () => {
				try {
					const record = await load();
					const definitions = await Promise.all(fields(record).filter(Boolean).map(async field => ({
						...field,
						value: await field.value
					})));
					controls = definitions.map(field => FIELD_TYPES[field.type](field));
					body.replaceChildren(...controls.map(control => control.element));
					saveButton.disabled = false;
					body.querySelector('input:not([type="file"]):not([type="checkbox"]), textarea')?.focus();
				} catch (loadError) {
					console.error(loadError);
					body.replaceChildren(element('div', 'alert alert-danger mb-0', `Unable to load: ${loadError.message}`));
				}
			})();

			form.addEventListener('submit', async event => {
				event.preventDefault();
				if (saving || saveButton.disabled) return;

				const problem = controls.map(control => control.validate()).find(Boolean);
				if (problem) {
					error.textContent = problem;
					return;
				}

				const changed = controls.filter(control => control.changed());
				if (changed.length === 0) {
					close();
					return;
				}

				const data = new FormData();
				changed.forEach(control => control.append(data));

				saving = true;
				saveButton.disabled = true;
				error.textContent = '';
				const label = saveButton.textContent;
				saveButton.textContent = 'Saving...';
				try {
					await Api.patch(endpoint, data, {
						onUploadProgress: ({loaded, total}) => {
							saveButton.textContent = total > 0 && loaded >= total
								? 'Processing...'
								: `Uploading... ${total > 0 ? Math.floor(loaded / total * 100) : 0} %`;
						}
					});
					result = await load();
					saving = false;
					close();
				} catch (saveError) {
					console.error(saveError);
					error.textContent = saveError.message || 'Saving failed.';
					saving = false;
					saveButton.disabled = false;
					saveButton.textContent = label;
				}
			});
		});
	}

	// ---------------------------------------------------------------- pickers shared by the admin pages

	const songSubtitle = song => [(song.artists ?? []).join(', '), Api.formatDuration(song.songLength)].filter(Boolean).join(' · ');

	const toItem = {
		artist: artist => ({
			id: artist.artistID,
			title: artist.name,
			image: Api.imageUrl(artist.imageID, 'thumbnail', 'artist')
		}),
		song: song => ({
			id: song.songID,
			title: song.title,
			subtitle: songSubtitle(song),
			image: Api.imageUrl(song.imageID, 'thumbnail', 'song')
		}),
		label: label => ({
			id: label.labelID,
			title: label.name,
			image: Api.imageUrl(label.imageID, 'thumbnail', 'label')
		}),
		user: user => ({
			id: user.userID,
			title: user.username,
			subtitle: [user.email, user.isArtist ? 'has an artist profile' : ''].filter(Boolean).join(' · '),
			image: Api.imageUrl(user.imageID, 'thumbnail', 'user')
		})
	};

	/** Spread into an entities field: {...AdminEditor.pickers.songs, name: 'songIDs', ...}. */
	const pickers = {
		artists: {
			type: 'entities',
			search: 'artists/search',
			toItem: toItem.artist,
			placeholder: 'Search artists to add...'
		},
		songs: {type: 'entities', search: 'songs/search', toItem: toItem.song, placeholder: 'Search songs to add...'},
		label: {
			type: 'entities',
			single: true,
			search: 'labels/search',
			toItem: toItem.label,
			placeholder: 'Search labels...'
		},
		user: {
			type: 'entities',
			single: true,
			search: 'users/search',
			toItem: toItem.user,
			placeholder: 'Search users...'
		}
	};

	/**
	 * Picker items of the given artists (with their images), in the given order. names (same order) are used if an
	 * artist can't be loaded.
	 */
	async function artistItems(ids, names = []) {
		return Promise.all(ids.map((id, index) => Api.get(`artists/${encodeURIComponent(id)}`)
			.then(toItem.artist)
			.catch(() => ({id, title: names[index] ?? id}))));
	}

	/** Loads a long text (lyrics/descriptions are stored separately) for a textarea, '' if there is none. */
	async function loadText(kind, id) {
		if (id === null || id === undefined) return '';
		const result = await Api.get(`${kind}/${encodeURIComponent(id)}`);
		return (kind === 'lyrics' ? result.lyrics : result.description) ?? '';
	}

	window.AdminEditor = {open, pickers, toItem, artistItems, loadText};
})(window);
