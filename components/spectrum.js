/**
 * Spectrum analyser drawn behind the player bar (canvas #playerSpectrum, used by components/player.js): one bar per
 * frequency band on a logarithmic scale with falling peak markers. Colors come from the CSS variables
 * --spectrum-bar-top, --spectrum-bar-bottom and --spectrum-peak (playerStyle.css).
 *
 * Analysis: a single FFT size is always a compromise, a window long enough to separate the bass bands keeps every
 * hi-hat on screen for as long as the window is. So the spectrum runs its own FFTs on the samples of the engine's
 * analyser (used as a sample tap only), one per window size, and every bar uses the shortest window that still
 * resolves it (MIN_BINS_PER_BAR): the bass gets ~170 ms, the treble ~20 ms. Windows are centered on the sample that
 * is audible right now (the samples reach the speakers only after the output latency), so the bars move with what is
 * heard instead of after it. Zero padding interpolates between the bins, which keeps narrow bass bars from looking
 * blocky.
 *
 * Only animates while something is playing (and the tab is visible), after a pause the bars fall down and the
 * animation stops. Needs the analyser of the AudioEngine, which exists once the browser allows Web Audio.
 */
(function (window) {
	'use strict';

	/** Frequency range shown, in Hz. */
	const MIN_FREQUENCY = 50;
	const MAX_FREQUENCY = 26000;

	/*
	 * Time vs. frequency resolution. Window sizes are powers of two in samples (at 48 kHz: 1024 = 21 ms,
	 * 2048 = 43 ms, 4096 = 85 ms, 8192 = 171 ms, 16384 = 341 ms). Every bar gets the shortest window from MIN_WINDOW
	 * to MAX_WINDOW whose frequency resolution puts at least MIN_BINS_PER_BAR FFT bins into the bar. Higher
	 * MIN_BINS_PER_BAR: steadier and sharper but slower bars (longer windows), lower: faster but more flicker and
	 * more leakage between neighbouring bars. MAX_WINDOW only affects the bass, MIN_WINDOW only the treble.
	 */
	const MIN_WINDOW = 512;
	const MAX_WINDOW = 4096;
	const MIN_BINS_PER_BAR = 2;
	/** 'hann' (sharpest, most leakage), 'blackman' or 'blackman-harris' (least leakage, widest peaks). */
	const WINDOW_FUNCTION = 'blackman';
	/**
	 * The FFT of the longest window is this many times longer than the window (zero padding), interpolates between
	 * the bins for the bass bars that are narrower than a bin. Shorter windows have enough bins per bar without it.
	 */
	const ZERO_PADDING = 2;
	/** Expected delay between drawing a frame and seeing it, in ms, added to the latency compensation. */
	const DISPLAY_LATENCY_MS = 16;
	/** Highest output latency compensated, in seconds (Bluetooth headphones). Sets how many samples are kept. */
	const MAX_LATENCY = 0.25;

	/*
	 * Frame rate. The spectrum never updates more often than MAX_FPS (high refresh rate screens would otherwise run
	 * the FFTs 120-144 times per second). If a frame takes longer than FRAME_BUDGET_MS on average (slow devices), it
	 * switches to LOW_FPS, and back once frames take less than half of the budget.
	 */
	const MAX_FPS = 60;
	const LOW_FPS = 30;
	const FRAME_BUDGET_MS = 4;

	/** Level of a bar shown as empty and as full, in dB (power in the bar's band, a full scale sine is -3 dB). */
	const FLOOR_DB = -72;
	const CEILING_DB = -12;
	/**
	 * Music has less energy in the highs than in the bass, this many dB per octave (relative to 1 kHz) are added so
	 * the upper bars don't stay small. 0 shows pink noise as a flat line.
	 */
	const TILT_DB_PER_OCTAVE = 1.5;

	/** Width of a bar and of the gap between bars, in CSS pixels. */
	const BAR_WIDTH = 7;
	const BAR_GAP = 2;
	/** Bars rise immediately and fall at this rate (share of the full height per second). */
	const FALL_SPEED = 2.2;
	/** Peak markers stay at the highest value for PEAK_HOLD seconds, then fall with PEAK_GRAVITY (heights / s²). */
	const PEAK_HOLD = 0.5;
	const PEAK_GRAVITY = 3;
	const PEAK_HEIGHT = 2;
	/** The top part of the spectrum (share of its height) fades out towards the top edge. */
	const FADE_HEIGHT = 0.45;

	/** Any CSS color -> [r, g, b, a] (0..255, alpha 0..1), using the canvas' own color parser. */
	const parseColor = (() => {
		const context = document.createElement('canvas').getContext('2d');
		return value => {
			context.fillStyle = '#000';
			context.fillStyle = value;
			// Normalized to "#rrggbb" or "rgba(r, g, b, a)"
			const normalized = context.fillStyle;
			if (normalized.startsWith('#')) return [1, 3, 5].map(i => parseInt(normalized.slice(i, i + 2), 16)).concat(1);
			const parts = normalized.match(/[\d.]+/g).map(Number);
			return [parts[0], parts[1], parts[2], parts[3] ?? 1];
		};
	})();
	const rgba = ([r, g, b, a]) => `rgba(${Math.round(r)}, ${Math.round(g)}, ${Math.round(b)}, ${a})`;

	const WINDOW_FUNCTIONS = {
		'hann': x => 0.5 - 0.5 * Math.cos(x),
		'blackman': x => 0.42 - 0.5 * Math.cos(x) + 0.08 * Math.cos(2 * x),
		'blackman-harris': x => 0.35875 - 0.48829 * Math.cos(x) + 0.14128 * Math.cos(2 * x) - 0.01168 * Math.cos(3 * x)
	};

	/** Radix-2 FFT of a fixed size, in place on re/im. */
	class FFT {
		constructor(size) {
			this.size = size;
			this.re = new Float64Array(size);
			this.im = new Float64Array(size);
			this.cos = new Float64Array(size / 2);
			this.sin = new Float64Array(size / 2);
			for (let k = 0; k < size / 2; k++) {
				this.cos[k] = Math.cos(2 * Math.PI * k / size);
				this.sin[k] = Math.sin(2 * Math.PI * k / size);
			}
			this.reversed = new Uint32Array(size);
			const bits = Math.log2(size);
			for (let i = 0; i < size; i++) {
				let r = 0;
				for (let b = 0; b < bits; b++) r |= ((i >> b) & 1) << (bits - 1 - b);
				this.reversed[i] = r;
			}
		}

		transform() {
			const {size, re, im, cos, sin, reversed} = this;
			for (let i = 0; i < size; i++) {
				const j = reversed[i];
				if (j > i) {
					let t = re[i];
					re[i] = re[j];
					re[j] = t;
					t = im[i];
					im[i] = im[j];
					im[j] = t;
				}
			}
			for (let length = 2; length <= size; length <<= 1) {
				const half = length >> 1;
				const step = size / length;
				for (let start = 0; start < size; start += length) {
					for (let j = 0, k = 0; j < half; j++, k += step) {
						const a = start + j;
						const b = a + half;
						const tRe = re[b] * cos[k] + im[b] * sin[k];
						const tIm = im[b] * cos[k] - re[b] * sin[k];
						re[b] = re[a] - tRe;
						im[b] = im[a] - tIm;
						re[a] += tRe;
						im[a] += tIm;
					}
				}
			}
		}
	}

	/**
	 * FFT of real input (the samples), computed with a complex FFT of half the size: the even samples go into the
	 * real part, the odd ones into the imaginary part, and the two half spectra are separated afterwards. About half
	 * the work of a complex FFT of the full size.
	 */
	class RealFFT {
		constructor(size) {
			this.size = size;
			/** Real input, filled by the caller. Entries that are never written stay 0 (zero padding). */
			this.input = new Float64Array(size);
			this.complex = new FFT(size / 2);
			this.cos = new Float64Array(size / 2 + 1);
			this.sin = new Float64Array(size / 2 + 1);
			for (let k = 0; k <= size / 2; k++) {
				this.cos[k] = Math.cos(2 * Math.PI * k / size);
				this.sin[k] = Math.sin(2 * Math.PI * k / size);
			}
		}

		/** Writes |X[k]|² for k = 0 .. count - 1 (at most size / 2 + 1) into power. */
		powerSpectrum(power, count) {
			const half = this.size / 2;
			const {input, cos, sin} = this;
			const {re, im} = this.complex;
			for (let n = 0; n < half; n++) {
				re[n] = input[2 * n];
				im[n] = input[2 * n + 1];
			}
			this.complex.transform();
			for (let k = 0; k < count; k++) {
				// Z[k] and conj(Z[half - k]) give the spectra of the even (E) and odd (O) samples,
				// X[k] = E[k] + e^(-2πik/size) O[k]
				const a = k % half;
				const b = (half - k) % half;
				const zRe = re[a], zIm = im[a], cRe = re[b], cIm = -im[b];
				const eRe = (zRe + cRe) * 0.5, eIm = (zIm + cIm) * 0.5;
				const oRe = (zIm - cIm) * 0.5, oIm = (cRe - zRe) * 0.5;
				const xRe = eRe + cos[k] * oRe + sin[k] * oIm;
				const xIm = eIm + cos[k] * oIm - sin[k] * oRe;
				power[k] = xRe * xRe + xIm * xIm;
			}
		}
	}

	/** Power spectrum of one window length, recomputed every frame by Spectrum.analyze(). */
	class WindowAnalysis {
		/**
		 * @param {number} length window length in samples
		 * @param {number} padding FFT length / window length
		 */
		constructor(length, padding) {
			this.length = length;
			this.fft = new RealFFT(length * padding);
			this.window = new Float64Array(length);
			const shape = WINDOW_FUNCTIONS[WINDOW_FUNCTION] ?? WINDOW_FUNCTIONS.blackman;
			let sum = 0;
			let sumSquares = 0;
			for (let n = 0; n < length; n++) {
				const value = shape(2 * Math.PI * n / (length - 1));
				this.window[n] = value;
				sum += value;
				sumSquares += value * value;
			}
			/** |X|² -> power of the band (noise) and of a sine in that bin, see Spectrum.bandDb() */
			this.bandScale = 2 / (this.fft.size * sumSquares);
			this.sineScale = 2 / (sum * sum);
			this.power = new Float64Array(this.fft.size / 2 + 1);
			/** Bins above this are not shown by any bar and not computed, set by Spectrum.buildBands() */
			this.binCount = this.power.length;
		}

		/** @param {Float32Array} samples @param {number} start index of the window's first sample
		 * @param start
		 */
		analyze(samples, start) {
			const {fft, window, length} = this;
			const input = fft.input;
			for (let n = 0; n < length; n++) input[n] = samples[start + n] * window[n];
			fft.powerSpectrum(this.power, this.binCount);
		}
	}

	class Spectrum {
		/**
		 * @param {HTMLCanvasElement} canvas
		 * @param {AudioEngine} engine
		 * @param {HTMLAudioElement} audio
		 */
		constructor(canvas, engine, audio) {
			this.canvas = canvas;
			this.context2d = canvas.getContext('2d');
			this.engine = engine;
			this.audio = audio;
			this.enabled = false;
			/** @type {?AnalyserNode} */
			this.analyser = null;
			/** @type {?Float32Array} newest samples from the analyser */
			this.samples = null;
			/** @type {Map<number, WindowAnalysis>} window length -> analysis, only the lengths some bar uses */
			this.analyses = new Map();
			this.frame = null;
			this.lastTime = 0;
			/** Created once, so requesting a frame allocates nothing */
			this.onFrame = time => this.tick(time);
			this.frameInterval = 1000 / MAX_FPS;
			/** Earliest time of the next frame with work, see tick() */
			this.due = 0;
			/** Average duration of a frame's work in ms, decides between MAX_FPS and LOW_FPS */
			this.averageWork = 0;
			this.width = 0;
			this.height = 0;
			/**
			 * One per bar: {analysis, first, last, firstWeight, lastWeight, centerBin, width, tilt}, rebuilt on resize.
			 * Bins first..last overlap the bar, the weights are the overlapping parts of the edge bins.
			 */
			this.bands = [];
			this.levels = new Float32Array(0);
			this.peaks = new Float32Array(0);
			this.peakAge = new Float32Array(0);
			this.peakSpeed = new Float32Array(0);

			new ResizeObserver(() => this.resize()).observe(canvas);
			audio.addEventListener('play', () => this.start());
			document.addEventListener('visibilitychange', () => this.start());
		}

		setEnabled(enabled) {
			this.enabled = Boolean(enabled);
			this.canvas.classList.toggle('d-none', !this.enabled);
			this.engine.setSpectrumWanted(this.enabled);
			if (!this.enabled) {
				this.stop();
				this.levels.fill(0);
				this.peaks.fill(0);
				this.context2d.clearRect(0, 0, this.canvas.width, this.canvas.height);
				return;
			}
			this.engine.onReady(analyser => {
				this.analyser = analyser;
				// Enough samples to center the longest window on the audible sample at MAX_LATENCY. Copied every frame,
				// so not more than that.
				const needed = Math.max(MAX_WINDOW, MAX_WINDOW / 2 + MAX_LATENCY * analyser.context.sampleRate);
				analyser.fftSize = Math.min(32768, Math.max(2048, 2 ** Math.ceil(Math.log2(needed))));
				this.samples = new Float32Array(analyser.fftSize);
				this.buildBands();
				this.start();
			});
			this.resize();
		}

		resize() {
			const ratio = window.devicePixelRatio || 1;
			const rect = this.canvas.getBoundingClientRect();
			if (rect.width === 0 || rect.height === 0) return;
			this.width = rect.width;
			this.height = rect.height;
			this.canvas.width = Math.round(rect.width * ratio);
			this.canvas.height = Math.round(rect.height * ratio);
			this.context2d.setTransform(ratio, 0, 0, ratio, 0, 0);

			const style = getComputedStyle(this.canvas);
			const color = (name, fallback) => parseColor(style.getPropertyValue(name).trim() || fallback);
			const bottom = color('--spectrum-bar-bottom', 'rgba(0, 123, 255, 0.9)');
			const top = color('--spectrum-bar-top', 'rgba(120, 190, 255, 0.9)');
			const peak = color('--spectrum-peak', 'rgba(255, 255, 255, 0.9)');
			this.barFill = this.fadingGradient(bottom, top);
			this.peakFill = this.fadingGradient(peak, peak);

			this.buildBands();
			this.draw();
			this.start();
		}

		/**
		 * Vertical gradient from bottom to top color that fades out over the upper FADE_HEIGHT, so the bars don't end
		 * in a hard edge at the border of the player. The fade is part of the gradient: a separate erasing pass or a
		 * CSS mask would cost GPU time on every frame.
		 * @param {number[]} bottom rgba
		 * @param {number[]} top rgba
		 */
		fadingGradient(bottom, top) {
			const fadeStart = 1 - FADE_HEIGHT;
			const mixed = bottom.map((value, i) => value + (top[i] - value) * fadeStart);
			const gradient = this.context2d.createLinearGradient(0, this.height, 0, 0);
			gradient.addColorStop(0, rgba(bottom));
			gradient.addColorStop(fadeStart, rgba(mixed));
			gradient.addColorStop(1, rgba([top[0], top[1], top[2], 0]));
			return gradient;
		}

		/**
		 * One band per bar, logarithmically spaced between MIN_FREQUENCY and MAX_FREQUENCY, each with the shortest
		 * window that resolves it.
		 */
		buildBands() {
			const count = Math.max(1, Math.floor((this.width + BAR_GAP) / (BAR_WIDTH + BAR_GAP)));
			if (count !== this.levels.length) {
				this.levels = new Float32Array(count);
				this.peaks = new Float32Array(count);
				this.peakAge = new Float32Array(count);
				this.peakSpeed = new Float32Array(count);
			}
			if (!this.analyser) return;

			const sampleRate = this.analyser.context.sampleRate;
			const maxWindow = Math.min(MAX_WINDOW, this.samples.length);
			const maxFrequency = Math.min(MAX_FREQUENCY, sampleRate / 2);
			const ratio = maxFrequency / MIN_FREQUENCY;

			// Window length of every bar, then one analysis per length (zero padded only for the longest)
			const ranges = Array.from({length: count}, (_, i) => {
				const low = MIN_FREQUENCY * Math.pow(ratio, i / count);
				const high = MIN_FREQUENCY * Math.pow(ratio, (i + 1) / count);
				let length = MIN_WINDOW;
				while (length < maxWindow && sampleRate / length * MIN_BINS_PER_BAR > high - low) length *= 2;
				return {low, high, length};
			});
			const longest = Math.max(...ranges.map(range => range.length));
			const analyses = new Map();
			for (const {length} of ranges) {
				const padding = length === longest ? ZERO_PADDING : 1;
				const key = `${length}x${padding}`;
				if (!analyses.has(key)) analyses.set(key, this.analyses.get(key) ?? new WindowAnalysis(length, padding));
			}
			for (const analysis of analyses.values()) analysis.binCount = 0;

			this.bands = ranges.map(({low, high, length}) => {
				const analysis = analyses.get(`${length}x${length === longest ? ZERO_PADDING : 1}`);
				const binHz = sampleRate / analysis.fft.size;
				const lowBin = low / binHz;
				const highBin = high / binHz;
				// Bin k covers k - 0.5 .. k + 0.5
				const first = Math.round(lowBin);
				const last = Math.min(Math.round(highBin), analysis.power.length - 2);
				analysis.binCount = Math.max(analysis.binCount, last + 2);
				return {
					analysis,
					first,
					last,
					firstWeight: Math.min(highBin, first + 0.5) - Math.max(lowBin, first - 0.5),
					lastWeight: Math.min(highBin, last + 0.5) - Math.max(lowBin, last - 0.5),
					centerBin: Math.sqrt(low * high) / binHz,
					width: highBin - lowBin,
					tilt: TILT_DB_PER_OCTAVE * Math.log2(Math.sqrt(low * high) / 1000)
				};
			});
			this.analyses = analyses;
		}

		/**
		 * Samples between the newest one in the analyser and the one that is audible right now (output latency).
		 * getOutputTimestamp() also smooths out that the analyser's samples only advance once per audio callback.
		 */
		audibleDelay() {
			const context = this.analyser.context;
			let seconds = (context.baseLatency || 0) + (context.outputLatency || 0);
			const timestamp = context.getOutputTimestamp?.();
			if (timestamp && timestamp.contextTime > 0 && timestamp.performanceTime > 0) {
				const audible = timestamp.contextTime + (performance.now() + DISPLAY_LATENCY_MS - timestamp.performanceTime) / 1000;
				seconds = context.currentTime - audible;
			}
			return Math.max(0, Math.round(seconds * context.sampleRate));
		}

		/** Runs the FFT of every window length, each window centered on the audible sample if possible. */
		analyze() {
			const samples = this.samples;
			this.analyser.getFloatTimeDomainData(samples);
			const audible = samples.length - 1 - this.audibleDelay();
			for (const analysis of this.analyses.values()) {
				const start = Math.min(samples.length - analysis.length, Math.max(0, audible - analysis.length / 2));
				analysis.analyze(samples, start);
			}
		}

		/**
		 * Level of a band in dB: the power of all bins inside the band, or of the loudest bin as a sine if that is
		 * higher (narrow bass bands contain fewer bins than a sine's peak is wide). Both are independent of the window
		 * length, so the bars match where the window length changes.
		 */
		bandDb(band) {
			const {power, bandScale, sineScale} = band.analysis;
			const {first, last} = band;
			let sum;
			let peak;
			if (first >= last) {
				// Within a single bin: interpolated at the center
				const index = Math.floor(band.centerBin);
				const fraction = band.centerBin - index;
				peak = power[index] * (1 - fraction) + power[index + 1] * fraction;
				sum = peak * band.width;
			} else {
				// Edge bins count with the part that lies inside the bar
				sum = power[first] * band.firstWeight + power[last] * band.lastWeight;
				peak = Math.max(power[first], power[last]);
				for (let k = first + 1; k < last; k++) {
					sum += power[k];
					if (power[k] > peak) peak = power[k];
				}
			}
			return 10 * Math.log10(Math.max(sum * bandScale, peak * sineScale) + 1e-12) + band.tilt;
		}

		start() {
			if (this.frame !== null || !this.enabled || !this.analyser || document.hidden) return;
			this.lastTime = performance.now();
			this.frame = requestAnimationFrame(this.onFrame);
		}

		stop() {
			if (this.frame !== null) cancelAnimationFrame(this.frame);
			this.frame = null;
		}

		tick(time) {
			// Skip display frames above the current frame rate (1 ms tolerance for timing jitter). The deadline advances
			// by the interval, so e.g. a 144 Hz screen alternates between gaps of 2 and 3 frames and averages 60 fps.
			if (time < this.due - 1) {
				this.frame = requestAnimationFrame(this.onFrame);
				return;
			}
			this.due += this.frameInterval;
			// After a pause or a stall: start over instead of catching up with several frames in a row
			if (this.due <= time) this.due = time + this.frameInterval;
			this.frame = null;
			// Hidden player (width 0): nothing to draw, start() runs again when it is shown and plays
			if (this.width === 0) return;
			const workStart = performance.now();
			const dt = Math.min((time - this.lastTime) / 1000, 0.1);
			this.lastTime = time;
			const playing = !this.audio.paused;

			if (playing) this.analyze();
			let active = playing;
			for (let i = 0; i < this.levels.length; i++) {
				let target = 0;
				const band = this.bands[i];
				if (playing && band) {
					const db = this.bandDb(band);
					target = Math.min(Math.max((db - FLOOR_DB) / (CEILING_DB - FLOOR_DB), 0), 1);
				}
				this.levels[i] = Math.max(target, this.levels[i] - FALL_SPEED * dt);

				if (this.levels[i] >= this.peaks[i]) {
					this.peaks[i] = this.levels[i];
					this.peakAge[i] = 0;
					this.peakSpeed[i] = 0;
				} else {
					this.peakAge[i] += dt;
					if (this.peakAge[i] > PEAK_HOLD) {
						this.peakSpeed[i] += PEAK_GRAVITY * dt;
						this.peaks[i] = Math.max(this.levels[i], this.peaks[i] - this.peakSpeed[i] * dt);
					}
				}
				if (this.peaks[i] > 0.001) active = true;
			}

			this.draw();
			this.adaptFrameRate(performance.now() - workStart);
			// Keep going while playing or while the bars are still falling
			if (active) this.frame = requestAnimationFrame(this.onFrame);
		}

		/** Switches between MAX_FPS and LOW_FPS depending on how long the frames take, see FRAME_BUDGET_MS. */
		adaptFrameRate(work) {
			// Average over roughly the last second
			this.averageWork += (work - this.averageWork) * 0.05;
			if (this.averageWork > FRAME_BUDGET_MS) this.frameInterval = 1000 / LOW_FPS;
			else if (this.averageWork < FRAME_BUDGET_MS / 2) this.frameInterval = 1000 / MAX_FPS;
		}

		draw() {
			const ctx = this.context2d;
			ctx.clearRect(0, 0, this.width, this.height);
			if (!this.enabled) return;
			const count = this.levels.length;
			// Spread the rest of the width evenly over the gaps, so the bars fill the whole player
			const step = count > 1 ? (this.width - BAR_WIDTH) / (count - 1) : 0;
			ctx.fillStyle = this.barFill;
			for (let i = 0; i < count; i++) {
				const height = this.levels[i] * this.height;
				if (height >= 0.5) ctx.fillRect(i * step, this.height - height, BAR_WIDTH, height);
			}
			ctx.fillStyle = this.peakFill;
			for (let i = 0; i < count; i++) {
				if (this.peaks[i] <= 0.001) continue;
				const y = Math.max(0, this.height - this.peaks[i] * this.height - PEAK_HEIGHT - 1);
				ctx.fillRect(i * step, y, BAR_WIDTH, PEAK_HEIGHT);
			}
		}
	}

	window.Spectrum = Spectrum;
})(window);
