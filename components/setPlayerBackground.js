/* Blurred background from currently playing song cover
	   - Uses a CSS variable --player-bg applied to body::before
	   - Toggle the `player-bg` class on <body> to show/hide the blur
	*/
(function () {
	const style = document.createElement('style');
	style.textContent = `
			/* base hidden state */
			body::before {
				content: "";
				position: fixed;
				inset: 0;
				background-repeat: no-repeat;
				background-position: center;
				background-size: cover;
				filter: blur(32px) brightness(.45) saturate(.95);
				transform: scale(1.06);
				transition: opacity .45s ease, filter .45s ease;
				opacity: 0;
				z-index: -1;
				pointer-events: none;
			}
			/* subtle dark overlay so text stays legible */
			body::after {
				content: "";
				position: fixed;
				inset: 0;
				background: rgba(0,0,0,0.25);
				transition: opacity .45s ease;
				opacity: 0;
				z-index: -1;
				pointer-events: none;
			}
			/* when enabled, body uses the CSS var --player-bg as the image */
			body.player-bg::before {
				background-image: var(--player-bg, none);
				opacity: 1;
			}
			body.player-bg::after { opacity: 1; }

			/* Light-mode variant: brighter, subtle white overlay */
			body.player-bg.player-bg--light::before {
				filter: blur(32px) brightness(1.15) saturate(1.05);
			}
			body.player-bg.player-bg--light::after {
				background: rgba(255,255,255,0.12);
			}
		`;
	document.head.appendChild(style);
})();

// Function to highlight the currently playing song
function updateCurrentlyPlaying(songId) {
	window.currentPlayingSongId = songId ? String(songId) : null;

	// Remove highlight from all cards
	document.querySelectorAll('.card-body[data-song-id]').forEach(card => {
		card.classList.remove('playing');
	});

	// Add highlight to currently playing song
	if (songId) {
		document.querySelectorAll('.card-body[data-song-id]').forEach(card => {
			if (String(card.dataset.songId) === String(songId)) {
				card.classList.add('playing');
			}
		});
	}
}

// Custom event listener for when a song starts playing
document.addEventListener('songPlaying', function (e) {
	updateCurrentlyPlaying(e.detail.songId);
});

// API-rendered song lists can arrive after the player has initialized.
document.addEventListener('songsRendered', function () {
	if (window.currentPlayingSongId) {
		updateCurrentlyPlaying(window.currentPlayingSongId);
	}
});
