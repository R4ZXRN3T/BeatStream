/**
 * Admin table with search and infinite scroll, backed by the API's /search endpoints.
 *
 * AdminList.create({
 *     bodyId, formId, searchInputId,
 *     searchEndpoint: 'songs/search',        // relative to /api/v1 (a full /api/v1/... URL works too)
 *     deleteEndpoint: 'songs',               // DELETE {deleteEndpoint}/{id}
 *     deleteButtonClass: 'delete-song',
 *     idAttribute: 'songId',                 // dataset key of the delete button
 *     deleteErrorMessage: 'Failed to delete song.',
 *     confirmMessage: id => `Delete song ${id}?`, // optional, false to skip the confirmation
 *     params: {sortBy: 'songID'},            // optional extra query parameters
 *     transform: record => record,           // optional
 *     renderRow: record => '<tr>...</tr>',
 *     editButtonClass: 'edit-song',          // optional, the row's edit button (same idAttribute as delete)
 *     edit: id => AdminEditor.open({...})    // optional, resolves with the updated record (null = unchanged)
 * });
 *
 * AdminList.actionButtons('song', id) renders the edit and delete buttons (classes edit-song / delete-song).
 */
(function (window) {
	'use strict';

	/** Accepts 'songs/search' or a full '/api/v1/songs/search' URL and returns the path relative to the API. */
	function apiPath(endpoint) {
		const base = `${Api.BASE}/`;
		return endpoint.startsWith(base) ? endpoint.slice(base.length) : endpoint.replace(/^\/+/, '');
	}

	function create(config) {
		const state = {
			limit: config.limit || 20,
			offset: 0,
			isLoading: false,
			hasMore: true,
			searchQuery: '',
			generation: 0
		};

		const body = document.getElementById(config.bodyId);
		const form = document.getElementById(config.formId);
		const searchInput = document.getElementById(config.searchInputId);
		const searchPath = apiPath(config.searchEndpoint);
		const deletePath = apiPath(config.deleteEndpoint);

		async function load() {
			if (state.isLoading || !state.hasMore) return;

			const generation = state.generation;
			state.isLoading = true;
			try {
				const response = await Api.get(searchPath, {
					...(config.params || {}),
					query: state.searchQuery,
					limit: state.limit,
					offset: state.offset
				});
				if (generation !== state.generation) return;
				const records = response.map(config.transform || (record => record));

				if (records.length === 0) {
					state.hasMore = false;
					return;
				}

				records.forEach(record => {
					body.insertAdjacentHTML('beforeend', config.renderRow(record));
				});
				state.offset += records.length;
				state.hasMore = records.length === state.limit;
			} catch (error) {
				console.error(error);
				if (generation === state.generation) {
					// Stop loading on errors, otherwise the scroll check below would retry forever
					state.hasMore = false;
					alert(error.message);
				}
			} finally {
				state.isLoading = false;
				if (generation !== state.generation) {
					void load();
				} else if (state.hasMore && document.documentElement.scrollHeight <= window.innerHeight + 200) {
					void load();
				}
			}
		}

		function reset() {
			state.generation++;
			body.replaceChildren();
			state.offset = 0;
			state.hasMore = true;
			window.scrollTo(0, 0);
			void load();
		}

		async function remove(id, button) {
			const confirmMessage = config.confirmMessage === undefined
				? `Delete entry ${id}?`
				: (typeof config.confirmMessage === 'function' ? config.confirmMessage(id) : config.confirmMessage);
			if (confirmMessage && !confirm(confirmMessage)) return;

			button.disabled = true;
			try {
				await Api.del(`${deletePath}/${encodeURIComponent(id)}`);
				button.closest('tr').remove();
				state.offset = Math.max(0, state.offset - 1);
				state.hasMore = true;
				void load();
			} catch (error) {
				console.error(error);
				alert(error.message || config.deleteErrorMessage);
				button.disabled = false;
			}
		}

		async function edit(id, button) {
			button.disabled = true;
			try {
				const record = await config.edit(id);
				if (record === null || record === undefined) return;
				// Replace the row with one rendered from the updated record
				const row = button.closest('tr');
				const template = document.createElement('template');
				template.innerHTML = config.renderRow((config.transform || (value => value))(record)).trim();
				row.replaceWith(...template.content.childNodes);
			} catch (error) {
				console.error(error);
				alert(error.message || 'Failed to edit the entry.');
			} finally {
				button.disabled = false;
			}
		}

		window.addEventListener('scroll', () => {
			if (window.innerHeight + window.scrollY >= document.body.offsetHeight - 200) {
				void load();
			}
		});

		form.addEventListener('submit', event => {
			event.preventDefault();
			state.searchQuery = searchInput.value.trim();
			reset();
		});

		body.addEventListener('click', event => {
			const button = event.target.closest(`.${config.deleteButtonClass}`);
			if (button) void remove(button.dataset[config.idAttribute], button);

			const editButton = config.editButtonClass && config.edit ? event.target.closest(`.${config.editButtonClass}`) : null;
			if (editButton) void edit(editButton.dataset[config.idAttribute], editButton);

			const descriptionButton = event.target.closest('.load-description');
			if (descriptionButton) void showDescription(descriptionButton);
		});

		void load();

		return {load, reset};
	}

	/**
	 * Table cell content for a description. Descriptions are stored separately, so they are only fetched on click.
	 */
	function descriptionCell(descriptionID) {
		if (descriptionID === null || descriptionID === undefined) return '';
		return `<button class="btn btn-sm btn-outline-secondary load-description" type="button" data-description-id="${Api.escapeHtml(descriptionID)}">Show</button>`;
	}

	async function showDescription(button) {
		const cell = button.parentElement;
		button.disabled = true;
		try {
			const {description} = await Api.get(`descriptions/${encodeURIComponent(button.dataset.descriptionId)}`);
			cell.style.whiteSpace = 'pre-line';
			cell.textContent = description ?? '';
		} catch (error) {
			console.error(error);
			button.disabled = false;
			button.textContent = 'Retry';
		}
	}

	/**
	 * Edit and delete buttons of a row, e.g. actionButtons('song', id) for the classes edit-song and delete-song and
	 * the attribute data-song-id. options.remove = false leaves out the delete button, options.extra is HTML of
	 * further buttons in front of them.
	 */
	function actionButtons(kind, id, {edit = true, remove = true, extra = ''} = {}) {
		const attribute = `data-${kind}-id="${Api.escapeHtml(id)}"`;
		return `<div class="admin-row-actions">${extra}${edit
			? `<button class="btn btn-secondary edit-${kind}" type="button" title="Edit" aria-label="Edit" ${attribute}><i class="bi bi-pencil"></i></button>`
			: ''}${remove
			? `<button class="btn btn-danger delete-${kind}" type="button" title="Delete" aria-label="Delete" ${attribute}><i class="bi bi-trash"></i></button>`
			: ''}</div>`;
	}

	window.AdminList = {create, descriptionCell, actionButtons};
})(window);
