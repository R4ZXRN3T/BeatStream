/**
 * Volume, volume normalization and the analyser for the spectrum, for the player's <audio> element
 * (used by components/player.js).
 *
 * Normalization: every audio has a measured loudness (EBU R128, see GET /audio/{id}/analysis), the player turns each
 * song up or down to the target loudness of the selected level (Api.normalization()). A song is only turned up until
 * its highest peak reaches the level's ceiling, so nothing ever clips and nothing is compressed (no limiter, which
 * would audibly duck the loud parts of songs that are turned up):
 *   loud   -11 LUFS, peaks up to  0.00 dBFS
 *   medium -14 LUFS, peaks up to -1.00 dBFS
 *   quiet  -19 LUFS, peaks up to -1.00 dBFS
 *
 * Web Audio graph (only built while the spectrum or normalization is on, see wanted()):
 *   <audio> -> normalization gain -> volume gain -> speakers
 *                                \-> analyser (spectrum)
 * The element has to be routed through an AudioContext for the analyser and to turn songs up. That's only possible
 * once the browser allows audio (a click or key press on the page). Until then, and in browsers without Web Audio,
 * the element's own volume is used: songs can only be turned down then, and there is no spectrum.
 * Once routed, the element can't go back, so turning both features off keeps the graph (with neutral settings).
 */
(function (window) {
	'use strict';

	/** Target loudness of each level in LUFS, and the highest peak (dBFS) a song may be turned up to. */
	const LEVELS = {
		loud: {target: -11, ceiling: 0},
		medium: {target: -14, ceiling: -1},
		quiet: {target: -19, ceiling: -1}
	};
	/** Songs are never turned up or down by more than this (dB), e.g. for silent intros measured very low. */
	const MAX_BOOST_DB = 12;
	const MAX_CUT_DB = -24;
	/** Time constant of gain changes in seconds, so changes don't click. */
	const RAMP_SECONDS = 0.05;

	const dbToGain = db => Math.pow(10, db / 20);

	class AudioEngine {
		/** @param {HTMLAudioElement} audio */
		constructor(audio) {
			this.audio = audio;
			this.volume = 1;
			this.muted = false;
			this.level = 'off';
			/** @type {?{loudness: ?number, samplePeak: ?number}} measured loudness of the current song */
			this.track = null;
			/** Normalization gain of the current song (linear). Kept while the next song's loudness is unknown. */
			this.normalizationGain = 1;
			this.spectrumWanted = false;

			/** @type {?AudioContext} */
			this.context = null;
			/** @type {?AnalyserNode} null until the graph is running, see onReady() */
			this.analyser = null;
			this.nodes = null;
			/** @type {Array<function(AnalyserNode): void>} */
			this.readyListeners = [];

			this.apply();

			// Autoplay rules: an AudioContext may only start after an interaction with the page
			const activate = () => this.activate();
			['pointerdown', 'keydown'].forEach(type => document.addEventListener(type, activate, {capture: true}));
			audio.addEventListener('play', activate);
		}

		/** @param {number} volume 0..1 */
		setVolume(volume) {
			this.volume = Math.min(Math.max(Number(volume) || 0, 0), 1);
			this.apply();
		}

		/** @param {boolean} muted */
		setMuted(muted) {
			this.muted = Boolean(muted);
			this.apply();
		}

		/** @param {string} level one of Api.NORMALIZATION_LEVELS */
		setNormalization(level) {
			this.level = level in LEVELS ? level : 'off';
			this.updateNormalizationGain();
			this.activate();
		}

		/**
		 * Loudness of the song that is playing now, null while it is unknown (the previous song's gain is kept until
		 * then, so a song never starts at full volume first).
		 * @param {?{loudness: ?number, samplePeak: ?number}} analysis
		 */
		setTrack(analysis) {
			this.track = analysis;
			if (analysis !== null) this.updateNormalizationGain();
		}

		/** Whether the spectrum needs the analyser. */
		setSpectrumWanted(wanted) {
			this.spectrumWanted = Boolean(wanted);
			this.activate();
		}

		/** Calls listener with the analyser as soon as the graph runs (right away if it does already). */
		onReady(listener) {
			if (this.analyser) listener(this.analyser);
			else this.readyListeners.push(listener);
		}

		/** Gain in dB for the current song at the current level. */
		normalizationDb() {
			const loudness = this.track?.loudness;
			if (this.level === 'off' || typeof loudness !== 'number') return 0;
			const {target, ceiling} = LEVELS[this.level];
			let db = target - loudness;
			// A song is only turned up until its highest peak reaches the ceiling
			if (db > 0 && typeof this.track.samplePeak === 'number') {
				db = Math.min(db, Math.max(0, ceiling - this.track.samplePeak));
			}
			return Math.min(Math.max(db, MAX_CUT_DB), MAX_BOOST_DB);
		}

		updateNormalizationGain() {
			if (this.level === 'off') this.normalizationGain = 1;
			else if (this.track !== null) this.normalizationGain = dbToGain(this.normalizationDb());
			this.apply();
		}

		/** The graph is only built when one of the features needs it. */
		wanted() {
			return this.spectrumWanted || this.level !== 'off';
		}

		/** Creates/resumes the AudioContext if it is wanted, the graph is built once it runs. */
		activate() {
			if (!this.wanted()) return;
			if (this.context === null) {
				const Context = window.AudioContext ?? window.webkitAudioContext;
				if (!Context) return;
				try {
					this.context = new Context({latencyHint: 'playback'});
				} catch (error) {
					console.error('Web Audio is not available:', error);
					return;
				}
				this.context.addEventListener('statechange', () => this.connect());
			}
			if (this.context.state !== 'running') this.context.resume().catch(() => {
			});
			this.connect();
		}

		/** Routes the element through the graph, only while the context runs (a suspended one would mute it). */
		connect() {
			if (this.nodes !== null || this.context?.state !== 'running') return;
			const context = this.context;
			let source;
			try {
				source = context.createMediaElementSource(this.audio);
			} catch (error) {
				console.error('Could not route the player through Web Audio:', error);
				return;
			}

			const normalization = context.createGain();
			const volume = context.createGain();
			// Only a tap for the newest samples, components/spectrum.js runs its own FFTs and sets fftSize (the number of
			// samples kept) to what it needs.
			const analyser = context.createAnalyser();
			analyser.fftSize = 32768;

			source.connect(normalization);
			normalization.connect(volume);
			normalization.connect(analyser);
			volume.connect(context.destination);

			this.nodes = {normalization, volume};
			this.analyser = analyser;
			this.apply();
			this.readyListeners.splice(0).forEach(listener => listener(analyser));
		}

		/** Applies volume, mute and normalization to the graph, or to the element while there is no graph. */
		apply() {
			if (this.nodes === null) {
				// The element can't turn songs up
				this.audio.muted = this.muted;
				this.audio.volume = this.volume * Math.min(this.normalizationGain, 1);
				return;
			}
			this.audio.muted = false;
			this.audio.volume = 1;
			const now = this.context.currentTime;
			this.nodes.normalization.gain.setTargetAtTime(this.normalizationGain, now, RAMP_SECONDS);
			this.nodes.volume.gain.setTargetAtTime(this.muted ? 0 : this.volume, now, RAMP_SECONDS);
		}
	}

	window.AudioEngine = AudioEngine;
})(window);
