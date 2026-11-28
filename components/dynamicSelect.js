/**
 * Fills <select> elements with the results of an API list endpoint (components/api.js).
 *
 * `url` is a path relative to /api/v1 (e.g. 'artists') or a full '/api/v1/artists' URL.
 * Resolves with the loaded records (empty array on error).
 */

/** Accepts 'artists' or a full '/api/v1/artists' URL and returns the path relative to the API. */
function apiPath(url) {
	const base = `${window.Api.BASE}/`;
	const absolute = new URL(url, window.location.href);
	if (absolute.pathname.startsWith(base)) return absolute.pathname.slice(base.length) + absolute.search;
	return url.replace(/^\/+/, '');
}

/**
 * @param {object} options
 * @param {string} options.selector the <select> elements to fill
 * @param {string} options.url API list endpoint
 * @param {string} options.valueKey record key used as option value
 * @param {function(Object): string} options.textFormatter option text of a record
 * @param {string} [options.placeholder] text of the empty first option
 * @param {?object} [options.params] query parameters
 * @returns {Promise<Object[]>}
 */
export async function populateSelect({
										 selector,
										 url,
										 valueKey,
										 textFormatter,
										 placeholder = '--Please Select--',
										 params = null
									 }) {
	const selects = document.querySelectorAll(selector);

	if (!selects.length) {
		return [];
	}

	let data;

	try {
		data = await window.Api.get(apiPath(url), params);
	} catch (error) {
		console.error(`Failed to load ${url}:`, error);
		return [];
	}

	selects.forEach(select => {
		// Keep the placeholder
		select.innerHTML = '';

		const placeholderOption = document.createElement('option');
		placeholderOption.value = '';
		placeholderOption.textContent = placeholder;

		select.appendChild(placeholderOption);

		data.forEach(item => {
			const option = document.createElement('option');

			option.value = item[valueKey];
			option.textContent = textFormatter(item);

			select.appendChild(option);
		});
	});

	return data;
}
