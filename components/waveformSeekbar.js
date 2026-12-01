/**
 * Seek bar of the player showing the waveform of the current song (GET /audio/{id}/analysis), used by
 * components/player.js. Click or drag to seek: while dragging only the position shown changes, the song jumps when
 * the button is released (Escape cancels). Keyboard: arrow keys +-5 s, Page Up/Down +-30 s, Home/End.
 * Until the waveform is loaded, flat bars are shown. Colors: --waveform-* variables in playerStyle.css.
 */
(function (window) {
	'use strict';

	/** Width of a bar and of the gap between bars, in CSS pixels. */
	const BAR_WIDTH = 2;
	const BAR_GAP = 1;
	/** Lowest bar height in CSS pixels, so silence is still visible as a line. */
	const MIN_BAR_HEIGHT = 2;
	/**
	 * Bar height = (value / 100) ^ CONTRAST. Loudly mastered songs are loud almost everywhere, without this their
	 * waveform would be a flat block.
	 */
	const CONTRAST = 1.8;
	/** Height (0..100) of the flat bars shown while there is no waveform. */
	const PLACEHOLDER_VALUE = 40;
	/** Duration of the transition to a new waveform in ms. */
	const MORPH_MS = 350;
	const KEY_STEP_SECONDS = 5;
	const PAGE_STEP_SECONDS = 30;

	class WaveformSeekbar {
		/**
		 * @param {HTMLElement} element the focusable slider (role="slider") containing the canvas
		 * @param {object} callbacks
		 * @param {function(number): void} callbacks.onSeek position in seconds the user chose
		 * @param {function(?number): void} callbacks.onScrub position in seconds while dragging, null when it ends
		 * @param {function(number): string} callbacks.formatTime seconds -> "m:ss"
		 */
		constructor(element, {onSeek, onScrub, formatTime}) {
			this.element = element;
			this.canvas = element.querySelector('canvas');
			this.tooltip = element.querySelector('.waveform-tooltip');
			this.context2d = this.canvas.getContext('2d');
			this.onSeek = onSeek;
			this.onScrub = onScrub;
			this.formatTime = formatTime;

			this.current = 0;
			this.duration = 0;
			/** Values 0..100 shown now, the target values and those at the start of the transition. */
			this.values = [];
			this.target = [];
			this.from = [];
			this.morphStart = 0;
			this.morphFrame = null;
			/** Pointer position (0..1) while hovering, null otherwise. */
			this.hover = null;
			/** Position (0..1) while dragging, null otherwise. */
			this.drag = null;
			this.pointerID = null;
			/** Bars of the current values and size, built by draw() when missing */
			this.path = null;
			this.drawFrame = null;
			this.width = 0;
			this.height = 0;

			this.setWaveform(null);
			this.bindEvents();
			new ResizeObserver(() => this.resize()).observe(this.canvas);
		}

		/** @param {?number[]} waveform values 0..100, null shows the flat placeholder */
		setWaveform(waveform) {
			const target = Array.isArray(waveform) && waveform.length > 0 ? waveform.map(Number) : null;
			this.target = target ?? [PLACEHOLDER_VALUE];
			this.from = this.values.length > 0 ? this.values : this.target;
			this.morphStart = performance.now();
			if (this.morphFrame === null) this.morphFrame = requestAnimationFrame(time => this.morph(time));
		}

		/** Current position and length in seconds. */
		setProgress(current, duration) {
			const validDuration = Number.isFinite(duration) && duration > 0 ? duration : 0;
			const validCurrent = Number.isFinite(current) ? Math.min(Math.max(current, 0), validDuration || current) : 0;
			const changed = Math.round(this.fraction(validCurrent, validDuration) * this.width * 4)
				!== Math.round(this.fraction(this.current, this.duration) * this.width * 4);
			this.current = validCurrent;
			this.duration = validDuration;
			this.updateAria();
			if (changed) this.requestDraw();
		}

		fraction(current, duration) {
			return duration > 0 ? Math.min(Math.max(current / duration, 0), 1) : 0;
		}

		updateAria() {
			const current = this.drag !== null ? this.drag * this.duration : this.current;
			this.element.setAttribute('aria-valuemin', '0');
			this.element.setAttribute('aria-valuemax', String(Math.round(this.duration)));
			this.element.setAttribute('aria-valuenow', String(Math.round(current)));
			this.element.setAttribute('aria-valuetext', `${this.formatTime(current)} of ${this.formatTime(this.duration)}`);
		}

		bindEvents() {
			const el = this.element;
			const position = event => {
				const rect = this.canvas.getBoundingClientRect();
				return rect.width > 0 ? Math.min(Math.max((event.clientX - rect.left) / rect.width, 0), 1) : 0;
			};

			el.addEventListener('pointerdown', event => {
				if (event.button !== 0 || this.duration <= 0) return;
				// No preventDefault(): the slider gets the focus as usual (for the arrow keys), without a focus ring
				el.setPointerCapture(event.pointerId);
				this.pointerID = event.pointerId;
				this.setDrag(position(event));
				el.classList.add('dragging');
			});
			el.addEventListener('pointermove', event => {
				if (this.pointerID === event.pointerId) {
					this.setDrag(position(event));
				} else if (event.pointerType === 'mouse') {
					this.hover = position(event);
					this.showTooltip(this.hover);
					this.requestDraw();
				}
			});
			el.addEventListener('pointerup', event => {
				if (this.pointerID !== event.pointerId) return;
				const drag = this.drag;
				this.endDrag();
				if (drag !== null) {
					// Shown right away, the audio element's next timeupdate confirms it
					this.current = drag * this.duration;
					this.onSeek(this.current);
					this.requestDraw();
				}
			});
			// Lost capture without pointerup (e.g. touch scroll, window switch): don't seek
			el.addEventListener('pointercancel', () => this.endDrag());
			el.addEventListener('lostpointercapture', () => this.endDrag());
			el.addEventListener('pointerleave', event => {
				if (event.pointerType !== 'mouse' || this.pointerID !== null) return;
				this.hover = null;
				this.showTooltip(null);
				this.requestDraw();
			});

			el.addEventListener('keydown', event => {
				if (event.key === 'Escape' && this.pointerID !== null) {
					this.endDrag();
					return;
				}
				if (this.duration <= 0) return;
				const steps = {
					ArrowLeft: -KEY_STEP_SECONDS, ArrowDown: -KEY_STEP_SECONDS,
					ArrowRight: KEY_STEP_SECONDS, ArrowUp: KEY_STEP_SECONDS,
					PageDown: -PAGE_STEP_SECONDS, PageUp: PAGE_STEP_SECONDS
				};
				let target;
				if (event.key in steps) target = this.current + steps[event.key];
				else if (event.key === 'Home') target = 0;
				else if (event.key === 'End') target = this.duration - 0.5;
				else return;
				event.preventDefault();
				this.current = Math.min(Math.max(target, 0), this.duration);
				this.onSeek(this.current);
				this.updateAria();
				this.requestDraw();
			});
		}

		setDrag(fraction) {
			this.drag = fraction;
			this.showTooltip(fraction);
			this.onScrub(fraction * this.duration);
			this.updateAria();
			this.requestDraw();
		}

		endDrag() {
			if (this.pointerID === null) return;
			if (this.element.hasPointerCapture(this.pointerID)) this.element.releasePointerCapture(this.pointerID);
			this.pointerID = null;
			this.drag = null;
			this.element.classList.remove('dragging');
			this.showTooltip(this.hover);
			this.onScrub(null);
			this.updateAria();
			this.requestDraw();
		}

		/** Time above the pointer while hovering or dragging. */
		showTooltip(fraction) {
			if (!this.tooltip) return;
			if (fraction === null || this.duration <= 0) {
				this.tooltip.classList.remove('visible');
				return;
			}
			this.tooltip.textContent = this.formatTime(fraction * this.duration);
			// Kept inside the bar so it isn't cut off at the ends
			const half = this.tooltip.offsetWidth / 2;
			const x = Math.min(Math.max(fraction * this.width, half), this.width - half);
			this.tooltip.style.left = `${x}px`;
			this.tooltip.classList.add('visible');
		}

		morph(time) {
			const t = Math.min((time - this.morphStart) / MORPH_MS, 1);
			const eased = 1 - Math.pow(1 - t, 3);
			// Both arrays are sampled at the same relative position, so their lengths don't matter
			const length = Math.max(this.target.length, this.from.length);
			const sample = (array, i) => array[Math.min(array.length - 1, Math.floor(i * array.length / length))];
			this.values = Array.from({length}, (_, i) => sample(this.from, i) + (sample(this.target, i) - sample(this.from, i)) * eased);
			this.path = null;
			this.draw();
			this.morphFrame = t < 1 ? requestAnimationFrame(next => this.morph(next)) : null;
			if (t >= 1) {
				this.values = this.target;
				this.path = null;
			}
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

			const style = getComputedStyle(this.element);
			const color = (name, fallback) => style.getPropertyValue(name).trim() || fallback;
			const played = this.context2d.createLinearGradient(0, 0, rect.width, 0);
			played.addColorStop(0, color('--waveform-played-start', '#007bff'));
			played.addColorStop(1, color('--waveform-played-end', '#28a745'));
			this.colors = {
				played,
				unplayed: color('--waveform-unplayed', 'rgba(255, 255, 255, 0.35)'),
				preview: color('--waveform-preview', 'rgba(255, 255, 255, 0.7)')
			};
			this.path = null;
			this.draw();
		}

		/** Bar heights for the current width: the loudest value in each bar's range. */
		barValues(count) {
			const values = this.values;
			const length = values.length;
			if (length === 0) return new Array(count).fill(0);
			return Array.from({length: count}, (_, i) => {
				const from = Math.floor(i * length / count);
				const to = Math.max(from + 1, Math.floor((i + 1) * length / count));
				let max = 0;
				for (let k = from; k < to && k < length; k++) if (values[k] > max) max = values[k];
				return max;
			});
		}

		/** Redraws in the next animation frame, at most once per frame (pointer events can come much more often). */
		requestDraw() {
			if (this.drawFrame !== null) return;
			this.drawFrame = requestAnimationFrame(() => {
				this.drawFrame = null;
				this.draw();
			});
		}

		/** Path of all bars for the current values and size. */
		buildPath() {
			const {width, height} = this;
			const count = Math.max(1, Math.floor((width + BAR_GAP) / (BAR_WIDTH + BAR_GAP)));
			const step = count > 1 ? (width - BAR_WIDTH) / (count - 1) : 0;
			const values = this.barValues(count);
			const middle = height / 2;
			const path = new Path2D();
			for (let i = 0; i < count; i++) {
				const barHeight = Math.max(MIN_BAR_HEIGHT, Math.pow(values[i] / 100, CONTRAST) * height);
				path.rect(i * step, middle - barHeight / 2, BAR_WIDTH, barHeight);
			}
			return path;
		}

		draw() {
			const ctx = this.context2d;
			const {width, height} = this;
			if (width === 0 || !this.colors) return;
			ctx.clearRect(0, 0, width, height);
			this.path ??= this.buildPath();
			const path = this.path;

			const progressX = (this.drag ?? this.fraction(this.current, this.duration)) * width;
			const clipped = (from, to, fill) => {
				if (to <= from) return;
				ctx.save();
				ctx.beginPath();
				ctx.rect(from, 0, to - from, height);
				ctx.clip();
				ctx.fillStyle = fill;
				ctx.fill(path);
				ctx.restore();
			};

			ctx.fillStyle = this.colors.unplayed;
			ctx.fill(path);
			clipped(0, progressX, this.colors.played);
			// Dragging backwards: the stretch between the new and the actual position is shown in the preview color,
			// so the actual position stays visible. Hovering: the stretch up to the pointer.
			if (this.drag !== null) {
				const currentX = this.fraction(this.current, this.duration) * width;
				if (currentX > progressX) clipped(progressX, currentX, this.colors.preview);
			} else if (this.hover !== null && this.duration > 0) {
				const hoverX = this.hover * width;
				if (hoverX > progressX) clipped(progressX, hoverX, this.colors.preview);
			}
		}
	}

	window.WaveformSeekbar = WaveformSeekbar;
})(window);
