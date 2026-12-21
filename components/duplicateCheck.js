/**
 * Song uploads that may already exist: DuplicateCheck.post() sends the upload with checkDuplicates=true
 * (POST /songs, see api/v1/endpoints/songs/create.php). If the server recognizes the audio as the same recording
 * as existing songs, a dialog shows them next to the quality of the upload and the user chooses:
 *  - replace the audio of an existing song (e.g. with a higher resolution version; plays, likes and playlists stay)
 *  - upload it as a new song anyway
 *  - cancel
 * The request is then sent again. Large files are not uploaded again (components/api.js keeps their chunked upload).
 *
 * Requires components/api.js and Bootstrap's JavaScript.
 */
(function (window) {
	'use strict';

	/** @param {?number} bitDepth @param {?number} sampleRate */
	function qualityLabel(bitDepth, sampleRate) {
		const bits = bitDepth ? `${bitDepth} bit` : '? bit';
		const rate = sampleRate ? `${(sampleRate / 1000).toLocaleString('en-US', {maximumFractionDigits: 1})} kHz` : '? kHz';
		return `${bits} / ${rate}`;
	}

	/** Compares bit depth first, then sample rate: > 0 if a is better */
	function compareQuality(a, b) {
		return ((a.bitDepth ?? 0) - (b.bitDepth ?? 0)) || ((a.sampleRate ?? 0) - (b.sampleRate ?? 0));
	}

	/**
	 * Warnings about the upload's real quality (Converter::qualityCheck()).
	 * @param {{bitDepth: ?number, sampleRate: ?number, effectiveBitDepth?: ?number, ultrasonicLevel?: ?number}} upload
	 * @returns {string[]}
	 */
	function qualityWarnings(upload) {
		const warnings = [];
		// astats counts one bit less than the format for full use (e.g. 23 of 24), so only 16 or less is padding
		if ((upload.bitDepth ?? 0) > 16 && (upload.effectiveBitDepth ?? 99) <= 16) {
			warnings.push(`Only ${upload.effectiveBitDepth} of the ${upload.bitDepth} bits are used: probably a 16 bit file saved as ${upload.bitDepth} bit.`);
		}
		// -100 dB: Converter::ULTRASONIC_SILENCE
		if ((upload.sampleRate ?? 0) > 48000 && (upload.ultrasonicLevel ?? 0) < -100) {
			warnings.push('There is nothing above 25 kHz: probably converted up from 44.1 or 48 kHz, so not really high resolution.');
		}
		return warnings;
	}

	function element(tag, className = '', text = null) {
		const node = document.createElement(tag);
		if (className) node.className = className;
		if (text !== null) node.textContent = text;
		return node;
	}

	/**
	 * Shows the dialog. Resolves with {action: 'replace', songID}, {action: 'new'} or null (cancelled).
	 * @param {{upload: Object, duplicates: Array<{song: Song, similarity: number}>}} data 409 response of POST /songs
	 * @returns {Promise<?{action: string, songID?: string}>}
	 */
	function showDialog(data) {
		return new Promise(resolve => {
			const upload = data.upload ?? {};
			const modal = element('div', 'modal fade');
			modal.tabIndex = -1;
			modal.setAttribute('aria-labelledby', 'duplicateDialogTitle');
			modal.innerHTML = `
				<div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
					<div class="modal-content">
						<div class="modal-header">
							<h5 class="modal-title" id="duplicateDialogTitle">This song seems to exist already</h5>
							<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cancel"></button>
						</div>
						<div class="modal-body"></div>
						<div class="modal-footer">
							<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
							<button type="button" class="btn btn-outline-primary" data-action="new">Upload as a new song</button>
						</div>
					</div>
				</div>`;
			const body = modal.querySelector('.modal-body');

			const uploadInfo = element('p', 'mb-2');
			uploadInfo.append('Your file: ', element('strong', '', qualityLabel(upload.bitDepth, upload.sampleRate)));
			body.appendChild(uploadInfo);
			qualityWarnings(upload).forEach(warning => body.appendChild(element('div', 'alert alert-warning small py-2 mb-2', warning)));

			const list = element('ul', 'list-group mt-3');
			data.duplicates.forEach(({song, similarity}) => {
				const item = element('li', 'list-group-item d-flex align-items-center gap-3');
				const image = element('img', 'rounded');
				image.src = Api.imageUrl(song.imageID, 'thumbnail', 'song');
				image.alt = '';
				image.style.cssText = 'width: 56px; height: 56px; object-fit: cover;';

				const text = element('div', 'flex-grow-1');
				const title = element('a', 'custom-link fw-semibold', song.title);
				title.href = `${Api.ROOT}/view/song.php?id=${encodeURIComponent(song.songID)}`;
				title.target = '_blank';
				const quality = compareQuality(upload, song);
				const details = element('div', 'small text-muted',
					`${song.artists.join(', ')} · ${qualityLabel(song.bitDepth, song.sampleRate)} · `
					+ `${Math.round(similarity * 100)} % match${similarity < 0.95 ? ' (maybe another mix or master)' : ''}`);
				const verdict = element('div', `small ${quality > 0 ? 'text-success' : quality < 0 ? 'text-warning' : 'text-muted'}`,
					quality > 0 ? 'Your file has a higher resolution.' : quality < 0 ? 'Your file has a lower resolution.' : 'Same resolution.');
				text.append(title, details, verdict);

				const replace = element('button', `btn btn-sm ${quality > 0 ? 'btn-primary' : 'btn-outline-secondary'}`, 'Replace its audio');
				replace.type = 'button';
				replace.addEventListener('click', () => finish({action: 'replace', songID: song.songID}));

				item.append(image, text, replace);
				list.appendChild(item);
			});
			body.appendChild(list);
			body.appendChild(element('p', 'small text-muted mt-3 mb-0',
				'Replacing keeps the song with its plays, likes and playlists and only swaps the audio file.'));

			let result = null;
			const finish = choice => {
				result = choice;
				bootstrapModal.hide();
			};
			modal.querySelector('[data-action="new"]').addEventListener('click', () => finish({action: 'new'}));
			modal.addEventListener('hidden.bs.modal', () => {
				bootstrapModal.dispose();
				modal.remove();
				resolve(result);
			});

			document.body.appendChild(modal);
			const bootstrapModal = new window.bootstrap.Modal(modal);
			bootstrapModal.show();
		});
	}

	/**
	 * Api.post() for song uploads with the duplicate check. Resolves with the response, or null if the user cancelled
	 * in the dialog.
	 * @param {string} path 'songs'
	 * @param {FormData} formData
	 * @param {Object} [options] see Api.post()
	 * @returns {Promise<?Object>}
	 */
	async function post(path, formData, options = {}) {
		formData.set('checkDuplicates', 'true');
		try {
			return await Api.post(path, formData, options);
		} catch (error) {
			if (error.status !== 409 || !Array.isArray(error.data?.duplicates)) throw error;
			const choice = await showDialog(error.data);
			if (choice === null) return null;
			formData.delete('checkDuplicates');
			if (choice.action === 'replace') formData.set('replaceSongID', choice.songID);
			return Api.post(path, formData, options);
		}
	}

	window.DuplicateCheck = {post};
})(window);
