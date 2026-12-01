<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>View playlists - BeatStream</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/mainStyle.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
</head>

<body>
<?php includeComponent("topBar.php"); ?>

<div class="container-fluid">
	<div class="row">
		<?php includeComponent('sidebar.php', ['activePage' => 'admin']); ?>
		<main class="main col-md ms-sm-auto px-0 py-0">

			<!-- Admin Navigation Bar -->
			<?php
			includeComponent('adminNavBar.php', ['activePage' => 'view']);
			includeComponent('adminTabBar.php', ['activePage' => 'playlist', 'currentNavigation' => 'view']);
			?>

			<h2 class="admin-view-header">Playlist List</h2>

			<form id="playlistSearchForm" class="mb-3 admin-search-box">
				<label for="playlistSearch" class="form-label">Search playlists</label>
				<div class="input-group">
					<input id="playlistSearch" name="query" type="search" class="form-control"
						   placeholder="Search by playlist name, creator or playlist ID" autocomplete="off">
					<button class="btn btn-primary" type="submit">Search</button>
				</div>
			</form>

			<!-- Table -->
			<table style="width:100%;">
				<colgroup>
					<col span="8">
				</colgroup>
				<thead class="table-dark">
				<tr>
					<th style="width: 10%">Playlist ID</th>
					<th style="width: 5%">Image</th>
					<th style="width: 15%">Name</th>
					<th style="width: 10%">Duration</th>
					<th style="width: 10%">Length</th>
					<th style="width: 10%">Creator ID</th>
					<th style="width: 10%">Creator Name</th>
					<th style="width: 5%">Visibility</th>
					<th style="width: 1% "></th>
				</tr>
				</thead>
				<tbody id="playlistBody">
				<!-- rows will be appended here -->
				</tbody>
			</table>
		</main>
	</div>
</div>

<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminList.js"></script>
<script>
	function renderPlaylistRow(playlist) {
		const e = Api.escapeHtml;
		return `
<tr>
  <td>${playlist.playlistID}</td>
  <td><img src="${e(Api.imageUrl(playlist.imageID, 'thumbnail', 'playlist'))}" alt="" width="40" height="40" style="object-fit: cover" loading="lazy"></td>
  <td>${e(playlist.name)}</td>
  <td>${Api.formatDuration(playlist.duration)}</td>
  <td>${playlist.length}</td>
  <td>${playlist.creatorID ?? ''}</td>
  <td>${e(playlist.creatorName ?? '')}</td>
  <td>${playlist.kind === 'likes' ? 'Liked Music, ' : ''}${playlist.isPublic ? 'public' : 'private'}</td>
  <td>
    ${playlist.kind === 'likes' ? '' : `<button class="btn btn-danger delete-playlist" type="button" title="Delete" aria-label="Delete" data-playlist-id="${playlist.playlistID}"><i class="bi bi-trash"></i></button>`}
  </td>
</tr>`;
	}

	(async () => {
		await Api.requireAccess({admin: true});

		AdminList.create({
			bodyId: 'playlistBody',
			formId: 'playlistSearchForm',
			searchInputId: 'playlistSearch',
			searchEndpoint: 'playlists/search',
			params: {includePrivate: true},
			deleteEndpoint: 'playlists',
			deleteButtonClass: 'delete-playlist',
			idAttribute: 'playlistId',
			deleteErrorMessage: 'Failed to delete playlist.',
			confirmMessage: id => `Delete playlist ${id}?`,
			renderRow: renderPlaylistRow
		});
	})();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
