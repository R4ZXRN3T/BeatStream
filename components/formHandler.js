/**
 * Sends a form to the API (components/api.js) as multipart/form-data and shows the API's
 * message / error as a Bootstrap toast.
 *
 * The endpoint is `endpoint` (relative to /api/v1, e.g. 'songs') or, if omitted, the form's action
 * (e.g. '/api/v1/songs'). Empty entries of list fields (`name[]`) and empty file inputs are not sent.
 */

/** Accepts 'songs' or a full '/api/v1/songs' URL and returns the path relative to the API. */
function apiPath(endpoint) {
	const url = new URL(endpoint, window.location.href);
	const base = `${window.Api.BASE}/`;
	return url.pathname.startsWith(base) ? url.pathname.slice(base.length) + url.search : endpoint;
}

/**
 * Shows a Bootstrap toast in the given container.
 * @param {string} message
 * @param {string} [type] Bootstrap color, e.g. 'success' or 'danger'
 * @param {string} [toastContainerId]
 */
export function showToast(message, type = 'success', toastContainerId = 'toast-container') {
	const toastContainer = document.getElementById(toastContainerId);
	if (!toastContainer) {
		console.error('Toast container not found!');
		return;
	}

	const div = document.createElement('div');
	div.id = `toast-${Date.now()}`;
	div.className = `toast align-items-center text-bg-${type} border-0 mb-2`;
	div.setAttribute('role', 'alert');
	div.setAttribute('aria-live', 'assertive');
	div.setAttribute('aria-atomic', 'true');

	div.innerHTML = `
            <div class="d-flex">
                <div class="toast-body"></div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto"
                        data-bs-dismiss="toast" aria-label="Close"></button>
            </div>`;
	div.querySelector('.toast-body').textContent = message;
	toastContainer.appendChild(div);

	const bsToast = new bootstrap.Toast(div, {delay: 4000});
	bsToast.show();

	div.addEventListener('hidden.bs.toast', () => div.remove());
}

/**
 * FormData of the form without empty list entries and empty file inputs.
 * @param {HTMLFormElement} form
 * @returns {FormData}
 */
export function collectFormData(form) {
	const formData = new FormData();
	for (const [key, value] of new FormData(form)) {
		if (value instanceof File && value.name === '' && value.size === 0) continue;
		if (key.endsWith('[]') && value === '') continue;
		formData.append(key, value);
	}
	return formData;
}

/**
 * @param {object} options
 * @param {string} options.selector CSS selector for the <form>
 * @param {?string} [options.spinnerSelector] overlay element that shows while loading
 * @param {string} [options.toastContainerId] container for the Bootstrap toasts
 * @param {?string} [options.endpoint] API path, defaults to the form's action
 * @param {?function(FormData, HTMLFormElement): (FormData|object|void|Promise<FormData|object|void>)} [options.prepareData]
 *     may modify or replace the data that is sent
 * @param {boolean} [options.resetOnSuccess] clear the form after a successful request
 * @param {?function(string, FormData|object, Object): Promise<*>} [options.request] sends the data instead of
 *     Api.post (path, data, options), e.g. DuplicateCheck.post. Resolving with null means the user cancelled.
 * @param {function(*): void} [options.onSuccess] called with the response after a 2xx response
 * @param {function(*): void} [options.onError] called after a non-2xx response or a network error
 * @returns {Promise<void>}
 */
export async function initForm({
								   selector,          								// CSS selector for the <form>
								   spinnerSelector = null,   				// optional: overlay element that shows while loading
								   toastContainerId = 'toast-container', 	// default container for Bootstrap toasts
								   endpoint = null,							// optional: API path, defaults to the form's action
								   prepareData = null,						// optional: (formData, form) => FormData|object|void
								   resetOnSuccess = true,					// clear the form after a successful request
								   request = null,							// optional: (path, data, options) => Promise, instead of Api.post
								   onSuccess = () => {
								   },   						// callback after a 2xx response
								   onError = () => {
								   }      						// callback after non‑2xx or network error
							   }) {

	/** @type {?HTMLFormElement} */
	const form = document.querySelector(selector);
	if (!form) return;

	const spinner = spinnerSelector ? document.querySelector(spinnerSelector) : null;
	if (!document.getElementById(toastContainerId)) {
		console.error('Toast container not found!');
		return;
	}

	/* ---- form submit handler ---- */
	form.addEventListener('submit', async (e) => {
		e.preventDefault();
		if (spinner) spinner.classList.remove('d-none');
		const submitButtons = [...form.querySelectorAll('[type="submit"]')];
		const buttonContents = submitButtons.map(button => button.innerHTML);
		submitButtons.forEach(button => button.disabled = true);

		try {
			let data = collectFormData(form);
			if (prepareData) data = (await prepareData(data, form)) ?? data;

			const send = request ?? ((path, body, options) => window.Api.post(path, body, options));
			const json = await send(apiPath(endpoint ?? form.getAttribute('action')), data, {
				// Large files are uploaded in chunks first, show the progress on the submit button
				onUploadProgress: progress => submitButtons.forEach(button => button.textContent = uploadProgressText(progress))
			});
			if (json === null) {
				showToast('Cancelled.', 'secondary', toastContainerId);
				return;
			}

			showToast(json?.message || 'Success!', 'success', toastContainerId);
			if (resetOnSuccess) form.reset();
			onSuccess(json);
		} catch (err) {
			console.warn(err);
			showToast(err.message || 'Error', 'danger', toastContainerId);
			onError(err.data ?? err);
		} finally {
			if (spinner) spinner.classList.add('d-none');
			submitButtons.forEach((button, index) => {
				button.disabled = false;
				button.innerHTML = buttonContents[index];
			});
		}
	});
}

/**
 * "Uploading... 42 %" while large files are uploaded (Api.post's onUploadProgress), then "Processing..." while the
 * server works on them (e.g. converting audio).
 * @param {{loaded: number, total: number}} progress
 * @returns {string}
 */
export function uploadProgressText({loaded, total}) {
	if (total > 0 && loaded >= total) return 'Processing...';
	return `Uploading... ${total > 0 ? Math.floor(loaded / total * 100) : 0} %`;
}
