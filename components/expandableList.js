/**
 * Shows only the first rows of a card grid (a Bootstrap .row whose children are the columns), with a floating
 * "Show more" button at the bottom center that reveals the rest.
 *
 *   const list = ExpandableList.limit(document.getElementById('song-list'), {rows: 2});
 *
 * The number of items per row is measured from the rendered columns, so it follows the responsive layout. The grid
 * may be re-rendered (e.g. by renderSongs() / renderCollectionCards()) at any time, the limit is applied again.
 *
 * options.loadMore: optional async function for lists that are loaded in pages (search). Once everything that is
 * loaded is shown, the button reads "Load more" and calls it. It must render the additional items itself and resolve
 * with whether even more items are available.
 *
 * Once everything is shown, the button turns into "Show less".
 */
(function (window) {
	'use strict';

	function limit(container, {rows = 2, loadMore = null} = {}) {
		if (container.expandableList) return container.expandableList;

		const state = {expanded: false, hasMore: loadMore !== null, loading: false};

		const bar = document.createElement('div');
		bar.className = 'show-more-bar d-none';
		const button = document.createElement('button');
		button.type = 'button';
		button.className = 'btn show-more-btn';
		bar.append(button);
		container.after(bar);

		/** The columns of the grid (not e.g. the "No songs found" paragraph). */
		function items() {
			return [...container.children].filter(child => child.tagName !== 'P' && child.tagName !== 'TEMPLATE');
		}

		/** Columns per row: the grid's width divided by the width of a column (gutters are inside the columns). */
		function perRow(first) {
			const columnWidth = first.getBoundingClientRect().width;
			if (columnWidth === 0) return 1;
			return Math.max(1, Math.round(container.getBoundingClientRect().width / columnWidth));
		}

		function apply() {
			const all = items();
			if (all.length === 0) {
				bar.classList.add('d-none');
				return;
			}

			const columns = perRow(all[0]);
			const visible = rows * columns;
			const collapsed = !state.expanded && all.length > visible;

			all.forEach((item, index) => {
				item.classList.toggle('expandable-hidden', collapsed && index >= visible);
				// The last visible row fades out a little, hinting that the list continues
				item.classList.toggle('expandable-fade', collapsed && index >= visible - columns && index < visible);
			});
			container.classList.toggle('expandable-collapsed', collapsed);

			let label = null;
			if (collapsed) label = `Show more (${all.length - visible}${state.hasMore ? '+' : ''})`;
			else if (state.hasMore) label = state.loading ? 'Loading...' : 'Load more';
			else if (state.expanded && all.length > visible) label = 'Show less';

			bar.classList.toggle('d-none', label === null);
			bar.classList.toggle('collapsed', collapsed);
			if (label !== null) {
				button.textContent = label;
				const icon = document.createElement('i');
				icon.className = `bi ${!collapsed && !state.hasMore ? 'bi-chevron-up' : 'bi-chevron-down'} ms-2`;
				button.append(icon);
			}
			button.disabled = state.loading;
		}

		button.addEventListener('click', async () => {
			const all = items();
			const collapsed = container.classList.contains('expandable-collapsed');
			if (collapsed) {
				state.expanded = true;
				apply();
				return;
			}
			if (state.hasMore && loadMore !== null) {
				state.loading = true;
				apply();
				try {
					state.hasMore = Boolean(await loadMore());
				} catch (error) {
					console.error(error);
				} finally {
					state.loading = false;
					apply();
				}
				return;
			}
			if (state.expanded && all.length > 0) {
				state.expanded = false;
				apply();
				// Keep the section in view instead of leaving the user far below it
				const top = container.getBoundingClientRect().top;
				if (top < 0) container.scrollIntoView({block: 'start', behavior: 'smooth'});
			}
		});

		// Re-render (renderSongs() etc. replace the children) and responsive layout changes
		new MutationObserver(apply).observe(container, {childList: true});
		let lastWidth = 0;
		new ResizeObserver(entries => {
			const width = entries[0].contentRect.width;
			if (width === lastWidth) return;
			lastWidth = width;
			apply();
		}).observe(container);

		apply();
		const controller = {
			refresh: apply,
			/** Sets whether loadMore() can load more items, e.g. after the first page was loaded. */
			setHasMore(hasMore) {
				state.hasMore = loadMore !== null && hasMore;
				apply();
			}
		};
		container.expandableList = controller;
		return controller;
	}

	window.ExpandableList = {limit};
})(window);
