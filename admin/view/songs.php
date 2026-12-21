<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>View songs - BeatStream</title>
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
			includeComponent('adminTabBar.php', ['activePage' => 'song', 'currentNavigation' => 'view']);
			?>

			<h2 class="admin-view-header">Song List</h2>

			<form id="songSearchForm" class="mb-3 admin-search-box">
				<label for="songSearch" class="form-label">Search songs</label>
				<div class="input-group">
					<input id="songSearch" name="query" type="search" class="form-control"
						   placeholder="Search by song title, artist, ISRC or song ID" autocomplete="off">
					<button class="btn btn-primary" type="submit">Search</button>
				</div>
			</form>

			<!-- Table -->
			<table style="width:100%;">
				<colgroup>
					<col span="11">
				</colgroup>
				<thead class="table-dark">
				<tr>
					<th style="width: 5%">Song ID</th>
					<th style="width: 5%">Image</th>
					<th style="width: 15%">Title</th>
					<th style="width: 15%">Artists</th>
					<th style="width: 10%">Genre</th>
					<th style="width: 10%">Release Date</th>
					<th style="width: 1%">Length</th>
					<th style="width: 10%">ISRC</th>
					<th style="width: 5%">Plays</th>
					<th style="width: 5%">Audio ID</th>
					<th style="width: 1% "></th>
				</tr>
				</thead>
				<tbody id="songsBody">
				<!-- rows will be appended here -->
				</tbody>
			</table>
		</main>
	</div>
</div>

<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminList.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminEditor.js"></script>
<script>
	function renderSongRow(song) {
		const e = Api.escapeHtml;
		return `
<tr>
  <td>${song.songID}</td>
  <td><img src="${e(Api.imageUrl(song.imageID, 'thumbnail', 'song'))}" alt="" width="40" height="40" style="object-fit: cover" loading="lazy"></td>
  <td>${e(song.title)}</td>
  <td>${e(song.artists.join(', '))}</td>
  <td>${e(song.genre ?? '')}</td>
  <td>${e(song.releaseDate ?? '')}</td>
  <td>${Api.formatDuration(song.songLength)}</td>
  <td>${e(song.isrc ?? '')}</td>
  <td>${song.playcount}</td>
  <td>${song.audioID ?? ''}</td>
  <td>${AdminList.actionButtons('song', song.songID)}</td>
</tr>`;
	}

	function editSong(songID) {
		const path = `songs/${encodeURIComponent(songID)}`;
		return AdminEditor.open({
			title: 'Edit song',
			endpoint: path,
			load: () => Api.get(path),
			fields: song => [
				{type: 'text', name: 'title', label: 'Title', required: true, value: song.title},
				{
					...AdminEditor.pickers.artists, name: 'artistIDs', label: 'Artists', required: true,
					value: AdminEditor.artistItems(song.artistIDs, song.artists)
				},
				{type: 'text', name: 'genre', label: 'Genre', required: true, value: song.genre ?? ''},
				{
					type: 'date',
					name: 'releaseDate',
					label: 'Release date',
					required: true,
					value: song.releaseDate ?? ''
				},
				{type: 'text', name: 'isrc', label: 'ISRC', value: song.isrc ?? ''},
				{type: 'image', name: 'image', label: 'Cover', imageType: 'song', value: song.imageID},
				{
					type: 'file', name: 'audio', label: 'Replace audio', accept: 'audio/*,.flac,.wav',
					help: `Optional: a new version of the song, e.g. in a higher quality (now ${song.bitDepth ?? '?'} bit / ${song.sampleRate ? song.sampleRate / 1000 : '?'} kHz). Plays, likes and playlists stay.`
				},
				{
					type: 'textarea', name: 'lyrics', label: 'Lyrics', rows: 6, help: 'Plain text or LRC.',
					value: AdminEditor.loadText('lyrics', song.lyricsID)
				}
			]
		});
	}

	(async () => {
		await Api.requireAccess({admin: true});

		AdminList.create({
			bodyId: 'songsBody',
			formId: 'songSearchForm',
			searchInputId: 'songSearch',
			searchEndpoint: 'songs/search',
			deleteEndpoint: 'songs',
			deleteButtonClass: 'delete-song',
			idAttribute: 'songId',
			deleteErrorMessage: 'Failed to delete song.',
			confirmMessage: id => `Delete song ${id} including its audio file?`,
			renderRow: renderSongRow,
			editButtonClass: 'edit-song',
			edit: editSong
		});
	})();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
