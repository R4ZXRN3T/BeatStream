/**
 * Single-line card text: clipped with a fade-out at the end when it does not fit, scrolls through on hover.
 * Call marquee(element) after the element's content has been set. Styles: .marquee in mainStyle.css.
 */
(function () {
	const DEFAULT_SCROLL_SPEED = 40; // px per second, overridden by --marquee-speed in mainStyle.css
	const FADE_WIDTH = 24; // px, keep in sync with --marquee-fade in mainStyle.css

	const observer = new ResizeObserver(entries => {
		entries.forEach(entry => update(entry.target.closest('.marquee')));
	});

	function update(element) {
		if (!element) return;
		const content = element.firstElementChild;
		const overflow = content.scrollWidth - element.clientWidth;
		const overflowing = overflow > 0;

		element.classList.toggle('marquee-overflowing', overflowing);
		if (overflowing) {
			const distance = overflow + FADE_WIDTH;
			const speed = parseFloat(getComputedStyle(element).getPropertyValue('--marquee-speed')) || DEFAULT_SCROLL_SPEED;
			element.style.setProperty('--marquee-offset', `-${distance}px`);
			// The scrolling part takes up 70% of the animation, the rest is a pause at either end.
			element.style.setProperty('--marquee-duration', `${(distance / speed / 0.7).toFixed(2)}s`);
		}
	}

	function marquee(element) {
		if (!element || element.classList.contains('marquee')) return element;

		const content = document.createElement('span');
		content.className = 'marquee-content';
		content.append(...element.childNodes);
		element.append(content);
		element.classList.add('marquee');

		observer.observe(element);
		observer.observe(content);
		return element;
	}

	window.marquee = marquee;
})();
