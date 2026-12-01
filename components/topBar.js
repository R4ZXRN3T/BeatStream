const audioSelector = document.getElementById('audioFormatSelector');

// Api.audioFormat() also converts the values saved before the qualities existed ('flac', 'opus')
audioSelector.value = Api.audioFormat();
localStorage.setItem('audioFormat', audioSelector.value);

audioSelector.onchange = function () {
	localStorage.setItem('audioFormat', audioSelector.value);

	// Trigger custom event for other parts of your app to listen to
	document.dispatchEvent(new CustomEvent('audioFormatChanged', {
		detail: {format: audioSelector.value}
	}));
};

Api.me().then(user => {
	if (user === null) return;
	const account = document.getElementById('topBarAccount');
	let accountStatus = "";
	if (user.isAdmin && !user.isArtist) accountStatus = "Admin"
	if (!user.isAdmin && user.isArtist) accountStatus = "Artist";
	if (user.isAdmin && user.isArtist) accountStatus = "Admin • Artist";

	account.className = 'dropdown';
	account.innerHTML = `
				<button class="btn d-flex align-items-center dropdown-toggle p-0 bg-transparent border-0"
						type="button" id="userDropdown" data-bs-toggle="dropdown" aria-expanded="false">
					<div class="text-end">
						<div class="fw-bold text-white">${Api.escapeHtml(user.username)}</div>
						<div class="small text-white-50">${accountStatus}</div>
					</div>
					<img src="${Api.imageUrl(user.imageID, 'thumbnail', 'user')}" alt="Profile" class="rounded-circle me-2"
						 style="width:40px; height:40px; object-fit:cover; margin-left: 15px; margin-right: 15px;">
				</button>
				<ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
					<li><a class="dropdown-item" href="${Api.ROOT}/account/profile.php"><i class="bi bi-person me-2"></i>View Profile</a></li>
					<li><hr class="dropdown-divider"></li>
					<li><a class="dropdown-item text-danger" href="${Api.ROOT}/account/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Log Out</a></li>
				</ul>`;
}).catch(error => console.error(error));
