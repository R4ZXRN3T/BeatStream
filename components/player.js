/**
 * Pages call this instead of setting document.title directly. The page title is only shown
 * while nothing is playing; otherwise the player keeps the "now playing" title. Works no matter
 * whether the page data or the player state finishes loading first.
 */
window.pageTitle = document.title;
window.setPageTitle = function (title) {
	window.pageTitle = title;
	if (window.player) window.player.updateDocumentTitle();
	else document.title = title;
};

document.addEventListener('DOMContentLoaded', function () {
	class MusicPlayer {
		constructor() {
			this.basePath = Api.ROOT;
			this.defaultCover = Api.imageUrl(null, 'thumbnail', 'song');

			// Cached DOM
			this.playerUI = document.getElementById('musicPlayer');
			this.audio = document.getElementById('audioPlayer');
			this.playPauseBtn = document.getElementById('playPauseBtn');
			this.volumeControl = document.getElementById('volumeControl');
			this.volumeIcon = document.getElementById('volumeIcon');
			this.playerCoverLarge = document.getElementById('playerCoverLarge');
			this.playerCoverSmall = document.getElementById('playerCoverSmall');
			this.playerTitle = document.getElementById('playerTitle');
			this.playerArtist = document.getElementById('playerArtist');
			this.currentTimeEl = document.getElementById('currentTime');
			this.totalTimeEl = document.getElementById('totalTime');
			this.prevBtn = document.getElementById('prevBtn');
			this.nextBtn = document.getElementById('nextBtn');
			this.killPlayerBtn = document.getElementById('killPlayerBtn');
			this.coverBgBtn = document.getElementById('coverBgBtn');
			this.spectrumBtn = document.getElementById('spectrumBtn');
			this.queueBtn = document.getElementById('queueBtn');
			this.queuePanel = document.getElementById('queuePanel');
			this.queueList = document.getElementById('queueList');
			this.clearQueueBtn = document.getElementById('clearQueueBtn');
			this.queueTitle = document.getElementById('queueTitle');
			this.coverPanel = document.getElementById('coverPanel');
			this.likeBtn = document.getElementById('playerLikeBtn');
			this.shuffleBtn = document.getElementById('shuffleBtn');
			this.repeatBtn = document.getElementById('repeatBtn');

			// Volume, normalization and the analyser (components/audioEngine.js). Volume and mute go through it,
			// never directly to the <audio> element.
			this.engine = new AudioEngine(this.audio);
			this.spectrum = new Spectrum(document.getElementById('playerSpectrum'), this.engine, this.audio);
			/** True while the seek bar is dragged, the time display then shows the dragged position. */
			this.scrubbing = false;
			this.seekbar = new WaveformSeekbar(document.getElementById('waveformSeek'), {
				onSeek: seconds => this.seekTo(seconds),
				onScrub: seconds => {
					this.scrubbing = seconds !== null;
					if (this.scrubbing) this.currentTimeEl.textContent = this.formatTime(seconds);
					else this.updateProgress();
				},
				formatTime: seconds => this.formatTime(seconds)
			});
			/**
			 * Loudness and waveform per audioID (GET /audio/{id}/analysis): {promise, data}, data is set once loaded.
			 * @type {Map<string, {promise: Promise<?object>, data: ?object}>}
			 */
			this.analyses = new Map();

			this.icons = {
				play: '<i class="bi bi-play-fill"></i>',
				pause: '<i class="bi bi-pause-fill"></i>',
				spinner: '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>'
			};
			this.isLoading = false;
			this.retryCount = 0;
			this.maxRetries = 3;
			this.retryDelayMs = 2000;
			this._retryTimeout = null;
			this.currentSongSrc = '';

			this.queue = [];
			this.currentIndex = -1;

			/** 'off', 'on' or 'smart' (spreads the songs of each artist evenly), see toggleShuffle() */
			this.shuffleMode = 'off';
			/** 'off', 'queue' (starts over after the last song) or 'one' (repeats the current song), see toggleRepeat() */
			this.repeatMode = 'off';
			/**
			 * The queue in its order from before shuffling (the same song objects as this.queue), restored when shuffle
			 * is turned off. Null while shuffle is off.
			 * @type {?Array<object>}
			 */
			this.originalQueue = null;
			/**
			 * Where the queue came from, shown as the title of the queue panel (e.g. a mix or a radio). Null: a normal
			 * queue ("Queue").
			 * @type {?{type: string, title: string}}
			 */
			this.queueSource = null;

			// Plays (see PlayController): POST songs/{id}/listen when playback of a song begins (also sends "now
			// playing" to ListenBrainz/Last.fm), then POST songs/{id}/play once it was actually listened to for half
			// of its length or 4 minutes, whichever comes first (the ListenBrainz/Last.fm rule, checked by the
			// server). Seeking does not count, listening time only counts once the server started the listen.
			this._playPending = false;
			this._listenedSeconds = 0;
			this._lastPlaybackPos = null;
			/** @type {?string} listenID from POST songs/{id}/listen */
			this._listenID = null;
			this._listenStarting = false;
			/** Changes with every song, so late responses of POST songs/{id}/listen for an earlier song are ignored */
			this._listenToken = 0;
			this.playCountRatio = 0.5;
			this.playCountMaxSeconds = 240;

			// Autoplay: similar songs are appended when the queue is about to end (see extendQueue()), if it is on in
			// this browser (Settings -> Playback) and the user's recommendations are on (Settings -> Recommendations)
			this.autoplayEnabled = Api.autoplay();
			this.recommendationsEnabled = false;
			this._autoplayLoading = false;

			// Throttle / save control
			this._lastQueueSave = 0;
			this._queueSaveIntervalMs = 20_000;
			this._lastDurationSave = 0;
			this._durationSaveIntervalMs = 250;

			this.init();
		}

		init() {
			Api.me().then(user => this.recommendationsEnabled = !!user?.recommendationsEnabled).catch(() => {
			});
			document.addEventListener('autoplayChanged', event => this.autoplayEnabled = event.detail.enabled);
			Likes.bind(this.likeBtn, null);
			this.restoreVolume();
			this.playerUI.classList.add('d-none');
			this.setupEventListeners();
			this.applyCoverBackground(Api.coverBackground());
			this.applySpectrum(Api.spectrum());
			this.engine.setNormalization(Api.normalization());
			// Before restoreState(), which needs the shuffle mode to restore the order from before shuffling
			this.restorePlaybackModes();
			this.restoreState();
		}

		/**
		 * Converts a song (API song or toQueueSong() format) to the queue format.
		 * Returns null for entries without the new fields (e.g. old localStorage data with file names or numeric IDs).
		 */
		normalizeQueueSong(song) {
			if (!song || typeof song !== 'object' || !Api.isValidID(song.songID)) return null;
			if (!('audioID' in song)) return null;
			const artists = Array.isArray(song.artists) ? song.artists.map(artist => (typeof artist === 'string' ? artist : artist?.name ?? '')).join(', ') : String(song.artists ?? '');
			let artistIDs = Array.isArray(song.artistIDs) ? song.artistIDs : [];
			if (artistIDs.length === 0 && Array.isArray(song.artists)) {
				artistIDs = song.artists.map(artist => (typeof artist === 'object' ? artist?.id : undefined));
			}
			const normalized = {
				songID: song.songID,
				title: song.title ?? '',
				artists,
				artistIDs,
				audioID: song.audioID ?? null,
				imageID: song.imageID ?? null,
				songLength: song.songLength ?? 0,
				bitDepth: song.bitDepth ?? null,
				sampleRate: song.sampleRate ?? null
			};
			// Added by autoplay, see extendQueue()
			if (song.autoplay === true) normalized.autoplay = true;
			// Album context (set when the queue was started from an album view)
			if (song.albumID !== undefined && song.albumID !== null) {
				normalized.albumID = song.albumID;
				normalized.albumTitle = song.albumTitle ?? null;
				normalized.albumImageID = song.albumImageID ?? null;
			}
			return normalized;
		}

		/** Cover shown while a song plays: the album cover if the song was queued from an album, else its own image. */
		coverUrl(song, size) {
			if (song.albumImageID !== undefined && song.albumImageID !== null) {
				return Api.imageUrl(song.albumImageID, size, 'album');
			}
			return Api.imageUrl(song.imageID, size, 'song');
		}

		setupEventListeners() {
			this.playPauseBtn.addEventListener('click', () => this.togglePlayPause());
			this.nextBtn.addEventListener('click', () => this.playNext());
			this.prevBtn.addEventListener('click', () => this.playPrevious());
			this.queueBtn.addEventListener('click', (e) => {
				e.stopPropagation();
				this.queuePanel.classList.toggle('d-none');
				this.updateQueueDisplay();
			});
			this.clearQueueBtn.addEventListener('click', () => this.clearQueue());

			this.audio.addEventListener('ended', () => this.handleEnded());
			this.audio.addEventListener('timeupdate', () => {
				this.updateProgress();
				this.trackListening();
				const now = Date.now();
				if (now - this._lastQueueSave > this._queueSaveIntervalMs) {
					this.saveQueue();
					this._lastQueueSave = now;
				}

				if (now - this._lastDurationSave > this._durationSaveIntervalMs) {
					this.saveDuration();
					this._lastDurationSave = now;
				}
			});
			this.audio.addEventListener('loadedmetadata', () => this.updateTotalTime());
			// Loading state events
			this.audio.addEventListener('loadstart', () => this.setLoading(true));
			this.audio.addEventListener('waiting', () => this.setLoading(true));
			this.audio.addEventListener('stalled', () => this.setLoading(true));
			this.audio.addEventListener('canplay', () => this.setLoading(false));
			this.audio.addEventListener('canplaythrough', () => this.setLoading(false));
			this.audio.addEventListener('playing', () => {
				this.setLoading(false);
				this._lastPlaybackPos = this.audio.currentTime;
				this.startListen();
			});
			// A jump in position must not be counted as listening time
			this.audio.addEventListener('seeking', () => {
				this._lastPlaybackPos = null;
			});
			this.audio.addEventListener('error', () => this.handleAudioError());
			this.audio.addEventListener('play', () => {
				if (!this.isLoading) this.playPauseBtn.innerHTML = this.icons.pause;
				this.savePlayingState();
			});
			this.audio.addEventListener('pause', () => {
				if (!this.isLoading) this.playPauseBtn.innerHTML = this.icons.play;
				this.savePlayingState();
			});

			this.audio.addEventListener('durationchange', () => this.updateProgress());
			this.volumeControl.addEventListener('input', () => {
				this.engine.setVolume(this.volumeControl.value / 100);
				this.updateVolumeIcon();
				this.saveVolume();
			});
			this.volumeIcon.addEventListener('click', () => this.toggleMute());
			this.killPlayerBtn.addEventListener('click', () => this.killPlayer());
			this.coverBgBtn.addEventListener('click', () => Api.setCoverBackground(!this.coverBackground));
			this.spectrumBtn.addEventListener('click', () => Api.setSpectrum(!this.spectrum.enabled));
			this.repeatBtn.addEventListener('click', () => this.toggleRepeat());
			this.shuffleBtn.addEventListener('click', () => this.toggleShuffle());
			// From the buttons above, the settings page or another tab
			document.addEventListener('coverBackgroundChanged', (e) => this.applyCoverBackground(e.detail.enabled));
			document.addEventListener('spectrumChanged', (e) => this.applySpectrum(e.detail.enabled));
			document.addEventListener('normalizationChanged', (e) => this.engine.setNormalization(e.detail.level));

			// API-rendered song lists can arrive after the current song was highlighted
			document.addEventListener('songsRendered', () => {
				if (window.currentPlayingSongId) this.updateCurrentlyPlaying(window.currentPlayingSongId);
			});

			// Switch the current song to the other format when the top bar toggle is used
			document.addEventListener('audioFormatChanged', () => this.reloadCurrentSource());

			// Event delegation for song cards - handles dynamic content
			document.addEventListener('click', (e) => {
				const card = e.target.closest('.card-body[data-song-id]');
				if (card) {
					e.preventDefault();
					const songId = card.dataset.songId;
					let queueData = null;
					try {
						if (card.dataset.songQueue) queueData = JSON.parse(card.dataset.songQueue);
					} catch (err) {
						queueData = null;
					}
					if (!Array.isArray(queueData) || !this.loadQueueFromData(queueData, songId)) {
						void this.loadSingleSong(songId);
					}
				} else {
					// Hide queue when clicking outside
					if (!this.queuePanel.contains(e.target) && e.target !== this.queueBtn) {
						this.queuePanel.classList.add('d-none');
					}
				}
			});

			document.addEventListener('keydown', (e) => {
				if (e.ctrlKey || e.altKey || e.shiftKey || e.metaKey) {
					return;
				}
				if ((e.code === 'Space' && !e.target.matches('input, textarea')) || (e.code === 'KeyK' && !e.target.matches('input, textarea'))) {
					e.preventDefault();
					this.togglePlayPause();
				}
				if ((e.code === 'KeyN') && !e.target.matches('input, textarea')) {
					e.preventDefault();
					this.playNext();
				}
				if ((e.code === 'KeyP') && !e.target.matches('input, textarea')) {
					e.preventDefault();
					this.playPrevious();
				}
			});

			// Save on unload to keep state consistent
			window.addEventListener('beforeunload', () => this.saveQueue());
			window.addEventListener('beforeunload', () => this.saveDuration());
			window.addEventListener('beforeunload', () => this.savePlayProgress());
		}

		// --- Shuffle / repeat ---

		/** Shuffle and repeat are kept in this browser across queues and page loads. */
		restorePlaybackModes() {
			const shuffle = localStorage.getItem('shuffleMode');
			const repeat = localStorage.getItem('repeatMode');
			this.shuffleMode = shuffle === 'on' || shuffle === 'smart' ? shuffle : 'off';
			this.repeatMode = repeat === 'queue' || repeat === 'one' ? repeat : 'off';
			this.updateShuffleButton();
			this.updateRepeatButton();
		}

		/** Shuffle button: off -> shuffle -> smart shuffle -> off */
		toggleShuffle() {
			this.setShuffleMode({off: 'on', on: 'smart', smart: 'off'}[this.shuffleMode] ?? 'off');
		}

		/** Repeat button: off -> repeat queue -> repeat one -> off */
		toggleRepeat() {
			this.repeatMode = {off: 'queue', queue: 'one', one: 'off'}[this.repeatMode] ?? 'off';
			try {
				localStorage.setItem('repeatMode', this.repeatMode);
			} catch (err) {
			}
			this.updateRepeatButton();
			// With repeat queue, the first song follows the last one
			this.preloadNextAnalysis();
		}

		/**
		 * Turning shuffle on keeps the queue's order and shuffles it with the current song first. Switching between
		 * shuffle and smart shuffle reshuffles the songs after the current one. Turning it off restores the order.
		 */
		setShuffleMode(mode) {
			const previous = this.shuffleMode;
			this.shuffleMode = mode;
			try {
				localStorage.setItem('shuffleMode', mode);
			} catch (err) {
			}
			this.updateShuffleButton();
			if (mode === 'off') this.unshuffleQueue();
			else if (previous === 'off') this.shuffleQueue();
			else this.reshuffleUpcoming();
			this.updateQueueDisplay();
			this.saveQueue();
			this.preloadNextAnalysis();
		}

		updateShuffleButton() {
			const state = {
				off: {icon: 'bi-shuffle', title: 'Enable shuffle'},
				on: {icon: 'bi-shuffle', title: 'Enable smart shuffle'},
				smart: {icon: 'bi-shuffle-smart', title: 'Disable shuffle'}
			}[this.shuffleMode];
			this.shuffleBtn.querySelector('i').className = `bi ${state.icon}`;
			this.shuffleBtn.title = state.title;
			this.shuffleBtn.setAttribute('aria-pressed', String(this.shuffleMode !== 'off'));
		}

		updateRepeatButton() {
			const state = {
				off: {icon: 'bi-repeat', title: 'Enable repeat'},
				queue: {icon: 'bi-repeat', title: 'Enable repeat one'},
				one: {icon: 'bi-repeat-one', title: 'Disable repeat'}
			}[this.repeatMode];
			this.repeatBtn.querySelector('i').className = `bi ${state.icon}`;
			this.repeatBtn.title = state.title;
			this.repeatBtn.setAttribute('aria-pressed', String(this.repeatMode !== 'off'));
		}

		/**
		 * Replaces the queue (a new list was started). With shuffle on, it is shuffled right away with the song at
		 * index first; its given order is what turning shuffle off restores. source: see queueSource.
		 */
		setQueue(queue, index, source = null) {
			this.queue = queue;
			this.currentIndex = index;
			this.queueSource = source;
			this.originalQueue = null;
			if (this.shuffleMode !== 'off') this.shuffleQueue();
		}

		/** Keeps the current order, then puts the current song first and shuffles all other songs after it. */
		shuffleQueue() {
			this.originalQueue = this.queue.slice();
			const current = this.queue[this.currentIndex];
			if (!current) {
				this.queue = this.shuffleSongs(this.queue);
				return;
			}
			const others = this.queue.filter(song => song !== current);
			this.queue = [current, ...this.shuffleSongs(others, current)];
			this.currentIndex = 0;
		}

		/** Shuffles the songs after the current one again (the played ones stay), e.g. when switching to smart shuffle. */
		reshuffleUpcoming() {
			if (this.originalQueue === null) {
				this.shuffleQueue();
				return;
			}
			const played = this.queue.slice(0, this.currentIndex + 1);
			const upcoming = this.queue.slice(this.currentIndex + 1);
			this.queue = [...played, ...this.shuffleSongs(upcoming, this.queue[this.currentIndex] ?? null)];
		}

		/** Restores the order from before shuffling, the current song keeps playing at its original position. */
		unshuffleQueue() {
			const original = this.originalQueue;
			this.originalQueue = null;
			if (original === null) return;
			const current = this.queue[this.currentIndex];
			const index = current ? original.indexOf(current) : -1;
			// Can't happen as long as both lists are changed together, but never lose the playing song
			if (current && index < 0) return;
			this.queue = original;
			this.currentIndex = index;
		}

		/** Random order for shuffle, an artist-spreading one for smart shuffle. previous: the song played before them. */
		shuffleSongs(songs, previous = null) {
			return this.shuffleMode === 'smart' ? this.smartShuffle(songs, previous) : this.randomShuffle(songs);
		}

		/** Fisher-Yates shuffle, returns a new array. */
		randomShuffle(songs) {
			const result = songs.slice();
			for (let i = result.length - 1; i > 0; i--) {
				const j = Math.floor(Math.random() * (i + 1));
				[result[i], result[j]] = [result[j], result[i]];
			}
			return result;
		}

		/**
		 * A random shuffle lets songs of the same artist cluster. This one spreads them evenly instead: the songs of
		 * each artist (in random order) get evenly spaced positions in [0, 1) with a random start and some jitter, and
		 * all songs are sorted by position. Where two songs of the same artist still end up next to each other (also
		 * with the song before them), the next song of another artist is moved in between, if there is one.
		 */
		smartShuffle(songs, previous = null) {
			const byArtist = new Map();
			for (const song of songs) {
				const key = this.artistKey(song);
				if (!byArtist.has(key)) byArtist.set(key, []);
				byArtist.get(key).push(song);
			}
			const placed = [];
			for (const group of byArtist.values()) {
				const spacing = 1 / group.length;
				const start = Math.random() * spacing;
				this.randomShuffle(group).forEach((song, i) => {
					const jitter = (Math.random() - 0.5) * 0.2 * spacing;
					placed.push({song, position: start + i * spacing + jitter});
				});
			}
			placed.sort((a, b) => a.position - b.position);
			const result = placed.map(entry => entry.song);

			let before = previous ? this.artistKey(previous) : null;
			for (let i = 0; i < result.length; i++) {
				if (this.artistKey(result[i]) === before) {
					for (let j = i + 1; j < result.length; j++) {
						if (this.artistKey(result[j]) !== before) {
							result.splice(i, 0, ...result.splice(j, 1));
							break;
						}
					}
				}
				before = this.artistKey(result[i]);
			}
			return result;
		}

		/** The song's main (first) artist, for smart shuffle. */
		artistKey(song) {
			const id = song.artistIDs?.[0];
			if (id !== undefined && id !== null && id !== '') return `id:${id}`;
			return `name:${String(song.artists ?? '').split(', ')[0].toLowerCase()}`;
		}

		/** Whether similar songs are appended when the queue ends, see extendQueue(). Not with repeat, which loops. */
		canAutoplay() {
			return this.autoplayEnabled && this.recommendationsEnabled && this.repeatMode === 'off' && this.queue.length > 0;
		}

		/**
		 * Appends songs that continue from the last ones in the queue (GET recommendations/radio), so playback goes on
		 * like a radio when the queue ends. They are marked as autoplay in the queue. Runs once at a time.
		 * @returns {Promise<boolean>} whether songs were added
		 */
		async extendQueue() {
			if (this._autoplayLoading || !this.canAutoplay()) return false;
			this._autoplayLoading = true;
			try {
				const seeds = this.queue.slice(-5).map(song => song.songID);
				const exclude = [...new Set(this.queue.map(song => song.songID))].slice(-300);
				const songs = await Api.get('recommendations/radio', {
					songIDs: seeds.join(','),
					exclude: exclude.join(','),
					limit: 20
				});
				const added = songs.map(song => this.normalizeQueueSong(song)).filter(Boolean);
				if (added.length === 0) return false;
				added.forEach(song => song.autoplay = true);
				this.queue.push(...added);
				if (this.originalQueue) this.originalQueue.push(...added);
				this.updateQueueDisplay();
				this.saveQueue();
				return true;
			} catch (error) {
				console.error('Autoplay failed:', error);
				return false;
			} finally {
				this._autoplayLoading = false;
			}
		}

		/** Replaces the queue with the song and songs that sound like it (GET recommendations/radio). */
		async startRadio(songId) {
			try {
				const [seed, radio] = await Promise.all([
					Api.get(`songs/${encodeURIComponent(songId)}`),
					Api.get('recommendations/radio', {songIDs: songId, limit: 25})
				]);
				const queue = [seed, ...radio].map(song => this.normalizeQueueSong(song)).filter(Boolean);
				if (queue.length === 0) return;
				this.setQueue(queue, 0, {type: 'radio', title: `Radio: ${seed.title}`});
				this.playSong(this.queue[this.currentIndex]);
				this.playerUI.classList.remove('d-none');
				this.updateQueueDisplay();
				Api.toast(`Radio based on "${seed.title}"`);
			} catch (error) {
				if (error.status === 401) location.assign(Api.loginUrl());
				else Api.toast(`Unable to start the radio: ${error.message}`, 'danger');
			}
		}

		/** Index of the song after the current one, the first one after the last with repeat on, else -1. */
		nextIndex() {
			if (this.queue.length === 0) return -1;
			if (this.currentIndex < this.queue.length - 1) return this.currentIndex + 1;
			return this.repeatMode !== 'off' ? 0 : -1;
		}

		/** The song ended on its own: repeat one plays it again, otherwise the next song follows. */
		handleEnded() {
			if (this.repeatMode === 'one' && this.queue[this.currentIndex]) {
				// Listening to it again counts as another play
				this.resetListen(true);
				this.audio.currentTime = 0;
				this.audio.play().catch(() => {
				});
				return;
			}
			this.playNext();
		}

		/**
		 * Shows or hides the blurred cover of the current song behind the page (see "Cover background" in
		 * playerStyle.css). The choice is saved in this browser by Api.setCoverBackground().
		 */
		applyCoverBackground(enabled) {
			this.coverBackground = enabled;
			document.body.classList.toggle('player-bg-off', !enabled);
			this.coverBgBtn.setAttribute('aria-pressed', String(enabled));
			this.coverBgBtn.title = enabled ? 'Hide cover background' : 'Show cover background';
			const icon = this.coverBgBtn.querySelector('i');
			icon.classList.toggle('bi-image', enabled);
			icon.classList.toggle('bi-image-crossed', !enabled);
		}

		/** Shows or hides the spectrum behind the player, saved by Api.setSpectrum(). */
		applySpectrum(enabled) {
			this.spectrum.setEnabled(enabled);
			this.spectrumBtn.setAttribute('aria-pressed', String(enabled));
			this.spectrumBtn.title = enabled ? 'Hide spectrum' : 'Show spectrum';
		}

		/**
		 * Loudness and waveform of the song's audio, null if unavailable. Cached per page load, failed requests are
		 * tried again next time.
		 * @returns {Promise<?{loudness: ?number, samplePeak: ?number, waveform: number[]}>}
		 */
		loadAnalysis(song) {
			const audioID = song?.audioID;
			if (!Api.isValidID(audioID)) return Promise.resolve(null);
			let entry = this.analyses.get(audioID);
			if (entry === undefined) {
				entry = {data: null, promise: null};
				entry.promise = Api.get(`audio/${encodeURIComponent(audioID)}/analysis`).then(data => {
					entry.data = data;
					return data;
				}).catch(error => {
					this.analyses.delete(audioID);
					if (error.status !== 404) console.error('Unable to load the audio analysis:', error);
					return null;
				});
				this.analyses.set(audioID, entry);
				// Small entries, but don't grow without limit in a long session
				if (this.analyses.size > 200) this.analyses.delete(this.analyses.keys().next().value);
			}
			return entry.promise;
		}

		/** Shows the waveform and applies the loudness of the song that started, then preloads the next song's. */
		applyAnalysis(song) {
			const cached = this.analyses.get(song.audioID)?.data;
			// Known already (preloaded): applied before the audio starts, no placeholder in between
			if (cached) {
				this.seekbar.setWaveform(cached.waveform);
				this.engine.setTrack(cached);
			} else {
				this.seekbar.setWaveform(null);
				this.engine.setTrack(null);
			}
			this.loadAnalysis(song).then(analysis => {
				if (this.queue[this.currentIndex] !== song) return;
				if (!cached) {
					this.seekbar.setWaveform(analysis?.waveform ?? null);
					// Unknown loudness: not normalized rather than keeping the previous song's gain
					this.engine.setTrack(analysis ?? {loudness: null, samplePeak: null});
				}
				this.preloadNextAnalysis();
			});
		}

		/** Loads the analysis of the song that plays next, so it is applied without a placeholder. */
		preloadNextAnalysis() {
			const next = this.queue[this.nextIndex()];
			if (next) void this.loadAnalysis(next);
		}

		saveQueue() {
			// Save minimal state only when needed
			try {
				const state = {
					queue: this.queue,
					currentIndex: this.currentIndex,
					// The order from before shuffling, as indexes into queue
					originalOrder: this.originalQueue ? this.originalQueue.map(song => this.queue.indexOf(song)) : null,
					source: this.queueSource
				};
				localStorage.setItem('queueState', JSON.stringify(state));
			} catch (err) {
			}
		}

		saveDuration() {
			// Save minimal state only when needed
			try {
				const currentTime = this.audio.currentTime;
				localStorage.setItem('currentTime', JSON.stringify(currentTime));
			} catch (err) {
			}
		}

		/** Restores the saved volume (0..1), independent of whether a queue was saved. */
		restoreVolume() {
			let volume = 1;
			try {
				const saved = JSON.parse(localStorage.getItem('volume'));
				if (typeof saved === 'number' && Number.isFinite(saved)) volume = Math.min(Math.max(saved, 0), 1);
			} catch (err) {
			}
			this.engine.setVolume(volume);
			this.volumeControl.value = Math.round(volume * 100);
			this.updateVolumeIcon();
		}

		saveVolume() {
			try {
				localStorage.setItem('volume', JSON.stringify(this.engine.volume));
			} catch (err) {
			}
		}

		/** Keeps the listening progress of the current song across page loads. */
		savePlayProgress() {
			try {
				const song = this.queue[this.currentIndex];
				if (!song) {
					localStorage.removeItem('playProgress');
					return;
				}
				localStorage.setItem('playProgress', JSON.stringify({
					songID: song.songID,
					pending: this._playPending,
					listened: this._listenedSeconds,
					listenID: this._listenID
				}));
			} catch (err) {
			}
		}

		restorePlayProgress(song) {
			try {
				const saved = JSON.parse(localStorage.getItem('playProgress'));
				if (!saved || !song || String(saved.songID) !== String(song.songID)) return;
				this._playPending = saved.pending === true;
				// The server only knows listens with a listenID, without one (saved by an older version) the
				// listening time starts over with the next listen
				this._listenID = Api.isValidID(saved.listenID) ? saved.listenID : null;
				this._listenedSeconds = this._listenID !== null && Number.isFinite(saved.listened) ? saved.listened : 0;
			} catch (err) {
			}
		}

		savePlayingState() {
			try {
				const paused = this.audio.paused;
				localStorage.setItem('isPaused', JSON.stringify(paused))
			} catch (err) {
			}
		}

		restoreState() {
			try {
				const queueState = JSON.parse(localStorage.getItem('queueState'));
				const currentTime = JSON.parse(localStorage.getItem('currentTime'));
				const isPaused = JSON.parse(localStorage.getItem('isPaused'));

				if (!queueState || !Array.isArray(queueState.queue) || queueState.queue.length === 0) return;

				// Drop entries from the old format (file names instead of audioID/imageID)
				const savedCurrent = queueState.queue[queueState.currentIndex || 0];
				const queue = [];
				/** Saved index -> restored song */
				const restored = new Map();
				queueState.queue.forEach((saved, i) => {
					const song = this.normalizeQueueSong(saved);
					if (!song) return;
					restored.set(i, song);
					queue.push(song);
				});
				if (queue.length === 0) {
					localStorage.removeItem('queueState');
					localStorage.removeItem('currentTime');
					return;
				}

				this.queue = queue;
				this.queueSource = queueState.source ?? null;
				this.originalQueue = this.restoreOriginalQueue(queueState.originalOrder, restored);
				const restoredIndex = savedCurrent ? queue.findIndex(s => String(s.songID) === String(savedCurrent.songID)) : -1;
				const currentSongSurvived = restoredIndex >= 0;
				this.currentIndex = currentSongSurvived ? restoredIndex : 0;
				this.playerUI.classList.remove('d-none');
				this.updateQueueDisplay();
				// Continuing a song after a page load is not a new play
				this.playSong(this.queue[this.currentIndex], {countPlay: false});
				// ...but the listening progress from before the reload still counts towards the threshold
				if (currentSongSurvived) this.restorePlayProgress(this.queue[this.currentIndex]);

				this.audio.addEventListener('loadedmetadata', () => {
					this.audio.currentTime = currentSongSurvived ? (currentTime || 0) : 0;
					if (isPaused === false) {
						this.audio.play().catch(() => {
						});
					} else {
						this.audio.pause();
					}
				}, {once: true});
			} catch (err) {
			}
		}

		/**
		 * The order from before shuffling from saveQueue()'s originalOrder. If the saved order doesn't match the queue
		 * (e.g. saved without shuffle), the current order becomes the one restored when shuffle is turned off.
		 * @param {?number[]} originalOrder
		 * @param {Map<number, object>} restored saved queue index -> restored song
		 */
		restoreOriginalQueue(originalOrder, restored) {
			if (this.shuffleMode === 'off') return null;
			if (!Array.isArray(originalOrder)) return this.queue.slice();
			const original = [...new Set(originalOrder.map(i => restored.get(i)).filter(Boolean))];
			return original.length === this.queue.length ? original : this.queue.slice();
		}

		killPlayer() {
			this.audio.pause();
			this.audio.removeAttribute('src');
			this.audio.load();
			this.currentSongSrc = '';
			this.resetListen(false);
			// reset loading/retry state
			this.setLoading(false);
			clearTimeout(this._retryTimeout);
			this.retryCount = 0;
			this.playerUI.classList.add('d-none');
			this.queue = [];
			this.currentIndex = -1;
			this.originalQueue = null;
			this.queueSource = null;
			this.updateQueueDisplay();
			Likes.bind(this.likeBtn, null);
			this.seekbar.setWaveform(null);
			this.seekbar.setProgress(0, 0);
			this.playerCoverLarge.classList.add('d-none');
			this.coverPanel.classList.add('d-none');
			this.updateDocumentTitle();
			// remove blurred background
			document.body.classList.remove('player-bg');
			document.body.style.removeProperty('--player-bg');
			if ('mediaSession' in navigator) navigator.mediaSession.metadata = null;
			localStorage.removeItem('queueState');
			localStorage.removeItem('currentTime');
			localStorage.removeItem('playProgress');
		}

		/** Returns false if the data contained no playable songs. source: see queueSource. */
		loadQueueFromData(queueData, clickedSongId, source = null) {
			const queue = queueData.map(song => this.normalizeQueueSong(song)).filter(Boolean);
			if (queue.length === 0) return false;

			const index = queue.findIndex(s => String(s.songID) === String(clickedSongId));
			this.setQueue(queue, Math.max(index, 0), source);
			this.playSong(this.queue[this.currentIndex]);
			this.playerUI.classList.remove('d-none');
			this.updateQueueDisplay();
			return true;
		}

		/** Plays a single song as a one-item queue, fetching it from the API. */
		async loadSingleSong(songId) {
			if (songId === undefined || songId === null || songId === '') return;
			try {
				const song = this.normalizeQueueSong(await Api.get(`songs/${encodeURIComponent(songId)}`));
				if (!song) return;
				this.setQueue([song], 0);
				this.playSong(song);
				this.playerUI.classList.remove('d-none');
				this.updateQueueDisplay();
			} catch (error) {
				if (error.status === 401) location.assign(Api.loginUrl()); else console.error(error);
			}
		}

		audioSource(song, cacheBust = false) {
			const url = Api.audioUrl(song.audioID);
			if (url === null) return '';
			return cacheBust ? `${url}&r=${Date.now()}` : url;
		}

		/** Reloads the current song in the selected format, keeping position and play state. */
		reloadCurrentSource() {
			const song = this.queue[this.currentIndex];
			if (!song || !this.currentSongSrc) return;
			const src = this.audioSource(song);
			if (!src) return;
			const position = this.audio.currentTime;
			const wasPaused = this.audio.paused;
			this.audio.src = src;
			this.currentSongSrc = src;
			this.audio.addEventListener('loadedmetadata', () => {
				this.audio.currentTime = position || 0;
				if (!wasPaused) this.audio.play().catch(() => {
				});
			}, {once: true});
			this.audio.load();
		}

		/** Adds the actually played time since the last timeupdate and counts the play once the threshold is reached. */
		trackListening() {
			const pos = this.audio.currentTime;
			const last = this._lastPlaybackPos;
			this._lastPlaybackPos = pos;
			if (!this._playPending || this._listenID === null || this.audio.paused || last === null) return;

			const delta = pos - last;
			// timeupdate fires every ~250ms; bigger jumps are seeks, not listening
			if (delta <= 0 || delta > 2) return;
			this._listenedSeconds += delta;

			const duration = Number.isFinite(this.audio.duration) && this.audio.duration > 0 ? this.audio.duration : (this.queue[this.currentIndex]?.songLength || 0);
			const threshold = duration > 0 ? Math.min(duration * this.playCountRatio, this.playCountMaxSeconds) : this.playCountMaxSeconds;
			if (this._listenedSeconds >= threshold) this.registerPlay(); else if (Math.floor(this._listenedSeconds) % 5 === 0) this.savePlayProgress();
		}

		/** Clears the listen state when a new song is loaded. countPlay: whether this song's play should be counted. */
		resetListen(countPlay) {
			this._playPending = countPlay;
			this._listenedSeconds = 0;
			this._lastPlaybackPos = null;
			this._listenID = null;
			this._listenStarting = false;
			this._listenToken++;
		}

		/**
		 * Starts the listen of the current song on the server when it actually begins playing (once per song), with the
		 * album it was queued from (without one, the server uses the song's earliest album).
		 */
		startListen() {
			if (!this._playPending || this._listenID !== null || this._listenStarting) return;
			const song = this.queue[this.currentIndex];
			if (!song) return;
			const token = this._listenToken;
			this._listenStarting = true;
			const body = song.albumID !== undefined && song.albumID !== null ? {albumID: song.albumID} : {};
			Api.post(`songs/${encodeURIComponent(song.songID)}/listen`, body).then(result => {
				if (token !== this._listenToken) return;
				this._listenID = result.listenID;
				this._listenedSeconds = 0;
				this.savePlayProgress();
			}).catch(() => {
				// Not counted, unless the next 'playing' event (e.g. after pausing) succeeds
			}).finally(() => {
				if (token === this._listenToken) this._listenStarting = false;
			});
		}

		/** Completes the listen once the listening threshold is reached, the server records the play. */
		registerPlay() {
			if (!this._playPending || this._listenID === null) return;
			const song = this.queue[this.currentIndex];
			const listenID = this._listenID;
			this._playPending = false;
			this.savePlayProgress();
			if (!song) return;
			Api.post(`songs/${encodeURIComponent(song.songID)}/play`, {listenID}).catch(() => {
			});
		}

		updateMediaSession(song) {
			if (!('mediaSession' in navigator)) return;
			const artwork = new URL(this.coverUrl(song, 'large'), location.origin).href;
			const metadata = new MediaMetadata({
				title: song.title, artist: song.artists, album: song.albumTitle ?? '', artwork: [{src: artwork}]
			});
			navigator.mediaSession.metadata = metadata;
			navigator.mediaSession.setActionHandler('play', () => this.togglePlayPause());
			navigator.mediaSession.setActionHandler('pause', () => this.togglePlayPause());
			navigator.mediaSession.setActionHandler('previoustrack', () => this.playPrevious());
			navigator.mediaSession.setActionHandler('nexttrack', () => this.playNext());

			if (song.albumTitle) return;
			Api.get(`songs/${encodeURIComponent(song.songID)}/album`)
				.then(data => {
					if (navigator.mediaSession.metadata === metadata && data?.album?.title) {
						metadata.album = data.album.title;
					}
				})
				.catch(() => {
				});
		}

		playSong(song, {countPlay = true} = {}) {
			if (!song) return;
			// start loading state and reset retry
			clearTimeout(this._retryTimeout);
			this.setLoading(true);
			this.retryCount = 0;
			this.resetListen(countPlay);
			// Before the source changes, so the loudness is known when the audio starts if it was preloaded
			this.applyAnalysis(song);
			this.seekbar.setProgress(0, (song.songLength || 0) / 1000);
			this.currentTimeEl.textContent = this.formatTime(0);
			this.totalTimeEl.textContent = this.formatTime((song.songLength || 0) / 1000);
			this.audio.src = this.audioSource(song);
			this.currentSongSrc = this.audio.src;
			this.playerTitle.replaceChildren(...[this.createSongLink(song), Api.hdBadge(song)].filter(Boolean));
			Likes.bind(this.likeBtn, song.songID);
			if (song.artistIDs && song.artistIDs.length > 0) {
				this.playerArtist.innerHTML = this.generateArtistLinks(song.artists, song.artistIDs);
			} else {
				this.playerArtist.textContent = song.artists;
			}

			const largeCover = this.coverUrl(song, 'large');
			this.playerCoverLarge.src = largeCover;
			this.playerCoverSmall.src = this.coverUrl(song, 'thumbnail');

			// Update blurred page background to current song cover
			try {
				document.body.style.setProperty('--player-bg', `url("${largeCover}")`);
				document.body.classList.add('player-bg');
			} catch (err) {
				// ignore failures setting background
			}

			this.audio.play().catch(() => { /* ignore play errors */
			});

			this.updateMediaSession(song);

			document.dispatchEvent(new CustomEvent('songPlaying', {detail: {songId: song.songID}}));
			this.updateCurrentlyPlaying(song.songID);

			this.updateDocumentTitle();
			this.saveDuration();
			this.saveQueue();

			if (this.coverPanel) {
				this.coverPanel.classList.remove('d-none');
				this.playerCoverLarge.classList.remove('d-none');
			}

			// Autoplay: load the next songs while the last ones of the queue play, so there is no gap
			if (this.currentIndex >= this.queue.length - 2) void this.extendQueue();
		}

		/** Single place that writes document.title: current song if one is loaded, else the page title. */
		updateDocumentTitle() {
			const song = this.queue[this.currentIndex];
			document.title = (song && this.currentSongSrc)
				? `${song.title} • ${song.artists} - BeatStream`
				: window.pageTitle;
		}

		playFromQueue(index) {
			if (index >= 0 && index < this.queue.length) {
				this.currentIndex = index;
				this.playSong(this.queue[index]);
				this.updateQueueDisplay();
			}
		}

		togglePlayPause() {
			// disable toggling while loading
			if (this.isLoading) return;
			if (this.currentIndex < 0 && this.queue.length > 0) {
				this.currentIndex = 0;
				this.playSong(this.queue[0]);
				return;
			}
			if (this.audio.paused) {
				this.audio.play();
			} else {
				this.audio.pause();
			}
			this.updateDocumentTitle();
			this.saveDuration();
			this.savePlayingState();
		}

		playNext() {
			if (this.queue.length === 0) return;
			// If current track hasn't loaded yet, try to load it instead of skipping
			if (this.isLoading || this.audio.readyState < 2) {
				this.retryLoadCurrentSong();
				return;
			}
			const next = this.nextIndex();
			if (next >= 0) {
				this.currentIndex = next;
				this.playSong(this.queue[this.currentIndex]);
			} else if (this.canAutoplay()) {
				// The songs from autoplay weren't loaded in time (or there are none)
				this.audio.pause();
				this.setLoading(true);
				this.extendQueue().then(added => {
					this.setLoading(false);
					if (added && this.currentIndex < this.queue.length - 1) {
						this.currentIndex++;
						this.playSong(this.queue[this.currentIndex]);
					} else {
						this.showEndOfQueue();
					}
					this.updateQueueDisplay();
				});
				return;
			} else {
				this.showEndOfQueue();
			}
			this.updateQueueDisplay();
			this.saveQueue();
			this.saveDuration();
		}

		showEndOfQueue() {
			this.audio.pause();
			this.playerTitle.textContent = 'End of queue';
			this.playerArtist.textContent = 'Play again or add more songs';
			this.playerCoverSmall.src = this.defaultCover;
			this.playerCoverLarge.classList.add('d-none');
		}

		playPrevious() {
			if (this.queue.length === 0) return;
			if (this.audio.currentTime > 3) {
				this.audio.currentTime = 0;
				return;
			}
			// With repeat on, the last song comes before the first one
			const previous = this.currentIndex > 0 ? this.currentIndex - 1
				: this.repeatMode !== 'off' ? this.queue.length - 1 : -1;
			if (previous >= 0 && previous !== this.currentIndex) {
				this.currentIndex = previous;
				this.playSong(this.queue[this.currentIndex]);
				this.updateQueueDisplay();
				this.saveDuration();
				this.saveQueue();
			}
		}

		removeFromQueue(index) {
			if (index < 0 || index >= this.queue.length) return;
			const removingCurrent = index === this.currentIndex;
			const [removed] = this.queue.splice(index, 1);
			if (this.originalQueue) {
				const originalIndex = this.originalQueue.indexOf(removed);
				if (originalIndex >= 0) this.originalQueue.splice(originalIndex, 1);
			}
			if (removingCurrent) {
				if (this.queue.length === 0) {
					this.currentIndex = -1;
					this.audio.pause();
					this.playerTitle.textContent = 'No song selected';
					this.playerArtist.textContent = '';
					Likes.bind(this.likeBtn, null);
					this.playerCoverLarge.classList.add('d-none');
					this.playerCoverSmall.src = this.defaultCover;
				} else {
					if (this.currentIndex >= this.queue.length) this.currentIndex = 0;
					this.playSong(this.queue[this.currentIndex]);
				}
			} else if (index < this.currentIndex) {
				this.currentIndex--;
			}
			this.updateQueueDisplay();
			this.saveQueue();
			this.saveDuration();
		}

		clearQueue() {
			if (!confirm('Clear queue?')) return;
			const currentSong = this.currentIndex >= 0 ? this.queue[this.currentIndex] : null;
			this.queue = currentSong ? [currentSong] : [];
			this.currentIndex = currentSong ? 0 : -1;
			this.queueSource = null;
			if (this.originalQueue) this.originalQueue = this.queue.slice();
			this.updateQueueDisplay();
			this.saveQueue();
			this.saveDuration();
		}

		updateQueueDisplay() {
			this.queueTitle.textContent = this.queueSource?.title ?? 'Queue';
			this.queueList.innerHTML = '';
			if (this.queue.length === 0) {
				// clear blurred background if queue is empty
				try {
					document.body.classList.remove('player-bg');
					document.body.style.removeProperty('--player-bg');
				} catch (err) {
				}
				const emptyMessage = document.createElement('li');
				emptyMessage.className = 'list-group-item';
				emptyMessage.textContent = 'Queue is empty';
				this.queueList.appendChild(emptyMessage);
				this.updateCurrentlyPlaying(null);
				return;
			}

			this.queue.forEach((song, index) => {
				// Heading before the songs that autoplay added
				if (song.autoplay && !this.queue[index - 1]?.autoplay) {
					const heading = document.createElement('li');
					heading.className = 'list-group-item small text-muted';
					heading.innerHTML = '<i class="bi bi-broadcast me-2"></i>Autoplay: similar songs';
					this.queueList.appendChild(heading);
				}
				const li = document.createElement('li');
				li.className = `list-group-item d-flex align-items-center ${index === this.currentIndex ? 'active' : ''}`;

				const img = document.createElement('img');
				img.src = this.coverUrl(song, 'thumbnail');
				img.className = 'me-2';
				img.style.cssText = 'width:50px;height:50px;object-fit:cover;border-radius:5px;';
				img.alt = song.title;
				img.loading = 'lazy';

				const info = document.createElement('div');
				info.className = 'flex-grow-1';
				info.style.minWidth = '0';
				// Title truncated on its own so the HD badge stays visible after it
				const titleDiv = document.createElement('div');
				titleDiv.className = 'd-flex align-items-center';
				const titleText = document.createElement('span');
				titleText.className = 'text-truncate';
				titleText.appendChild(this.createSongLink(song));
				titleDiv.appendChild(titleText);
				const badge = Api.hdBadge(song);
				if (badge) titleDiv.appendChild(badge);
				const small = document.createElement('small');
				small.style.color = 'rgb(200,200,200)';
				if (song.artistIDs && song.artistIDs.length > 0) {
					small.innerHTML = this.generateArtistLinks(song.artists, song.artistIDs);
				} else {
					small.textContent = song.artists;
				}
				small.querySelectorAll('a').forEach(link => link.addEventListener('click', e => e.stopPropagation()));

				info.appendChild(titleDiv);
				info.appendChild(small);

				const removeBtn = document.createElement('button');
				removeBtn.className = 'btn btn-sm text-danger';
				removeBtn.innerHTML = '<i class="bi bi-x"></i>';
				removeBtn.addEventListener('click', (e) => {
					e.stopPropagation();
					this.removeFromQueue(index);
				});

				li.appendChild(img);
				li.appendChild(info);
				li.appendChild(removeBtn);

				li.addEventListener('click', () => this.playFromQueue(index));
				this.queueList.appendChild(li);
			});

			this.updateCurrentlyPlaying(this.currentIndex >= 0 ? this.queue[this.currentIndex].songID : null);
		}

		/** Seconds -> "m:ss" */
		formatTime(seconds) {
			const total = Number.isFinite(seconds) && seconds > 0 ? Math.floor(seconds) : 0;
			return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
		}

		updateProgress() {
			if (!Number.isFinite(this.audio.duration)) return;
			this.seekbar.setProgress(this.audio.currentTime, this.audio.duration);
			if (!this.scrubbing) this.currentTimeEl.textContent = this.formatTime(this.audio.currentTime);
		}

		updateTotalTime() {
			if (!Number.isFinite(this.audio.duration)) return;
			this.totalTimeEl.textContent = this.formatTime(this.audio.duration);
			this.updateProgress();
		}

		/** Jumps to a position in seconds (from the seek bar). */
		seekTo(seconds) {
			if (!Number.isFinite(this.audio.duration)) return;
			this.audio.currentTime = Math.min(Math.max(seconds, 0), this.audio.duration);
			this.updateProgress();
			this.saveDuration();
		}

		toggleMute() {
			this.engine.setMuted(!this.engine.muted);
			this.updateVolumeIcon();
			this.saveVolume();
		}

		updateVolumeIcon() {
			const {muted, volume} = this.engine;
			const iconClass = muted || volume === 0 ? 'volume-mute' : volume < 0.5 ? 'volume-down' : 'volume-up';
			this.volumeIcon.className = `bi bi-${iconClass} me-2`;
		}

		/** Link to the song page; clicks on it don't trigger the surrounding element (e.g. playing a queue entry). */
		createSongLink(song) {
			if (song.songID === undefined || song.songID === null || song.songID === '') {
				return document.createTextNode(song.title ?? '');
			}
			const link = document.createElement('a');
			link.href = `${this.basePath}/view/song.php?id=${encodeURIComponent(song.songID)}`;
			link.className = 'custom-link';
			link.textContent = song.title ?? '';
			link.addEventListener('click', e => e.stopPropagation());
			return link;
		}

		/** HTML with artist links; names are escaped. */
		generateArtistLinks(artistsString, artistIDs) {
			const artists = String(artistsString ?? '').split(', ');
			return artists.map((artist, idx) => {
				const id = artistIDs?.[idx];
				const name = Api.escapeHtml(artist);
				return id ? `<a href="${this.basePath}/view/artist.php?id=${encodeURIComponent(id)}" class="custom-link">${name}</a>` : name;
			}).join(', ');
		}

		updateCurrentlyPlaying(songId) {
			window.currentPlayingSongId = songId ? String(songId) : null;
			document.querySelectorAll('.card-body[data-song-id]').forEach(card => {
				card.classList.toggle('playing', String(card.dataset.songId) === String(songId));
			});
		}

		// --- Loading / Retry helpers ---
		setLoading(isLoading) {
			this.isLoading = isLoading;
			if (isLoading) {
				this.playPauseBtn.innerHTML = this.icons.spinner;
			} else {
				// clear any pending retry when playback becomes possible
				clearTimeout(this._retryTimeout);
				this.playPauseBtn.innerHTML = this.audio.paused ? this.icons.play : this.icons.pause;
			}
		}

		handleAudioError() {
			// Ignore errors from an intentionally emptied source (kill player)
			if (!this.currentSongSrc) return;
			this.retryLoadCurrentSong();
		}

		retryLoadCurrentSong() {
			if (this.currentIndex < 0 || !this.queue[this.currentIndex]) return;
			if (this.retryCount >= this.maxRetries) {
				this.setLoading(false);
				return;
			}
			this.retryCount++;
			this.setLoading(true);
			clearTimeout(this._retryTimeout);
			this._retryTimeout = setTimeout(() => {
				const song = this.queue[this.currentIndex];
				const src = this.audioSource(song, true);
				if (!src) {
					this.setLoading(false);
					return;
				}
				const currentTime = JSON.parse(localStorage.getItem('currentTime'));
				// Bust cache just in case
				this.audio.src = src;
				this.currentSongSrc = this.audio.src;
				this.audio.load();
				this.audio.play().catch(() => {
				});
				this.audio.currentTime = currentTime || 0;
			}, this.retryDelayMs);
		}
	}

	window.player = new MusicPlayer();
});
