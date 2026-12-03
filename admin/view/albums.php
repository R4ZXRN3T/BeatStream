<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>View albums - BeatStream</title>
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
			includeComponent('adminTabBar.php', ['activePage' => 'album', 'currentNavigation' => 'view']);
			?>

			<h2 class="admin-view-header">Album List</h2>

			<form id="albumSearchForm" class="mb-3 admin-search-box">
				<label for="albumSearch" class="form-label">Search albums</label>
				<div class="input-group">
					<input id="albumSearch" name="query" type="search" class="form-control"
						   placeholder="Search by album title, artist, song, label or catalog number"
						   autocomplete="off">
					<button class="btn btn-primary" type="submit">Search</button>
				</div>
			</form>

			<!-- Table -->
			<table style="width:100%;">
				<colgroup>
					<col span="12">
				</colgroup>
				<thead class="table-dark">
				<tr>
					<th style="width: 1%">Album ID</th>
					<th style="width: 5%">Image</th>
					<th style="width: 15%">Title</th>
					<th style="width: 15%">Artists</th>
					<th style="width: 7%">ArtistIDs</th>
					<th style="width: 1%">Length</th>
					<th style="width: 1%">Duration</th>
					<th style="width: 1%">Release Date</th>
					<th style="width: 1%">Single</th>
					<th style="width: 10%">Label</th>
					<th style="width: 7%">Catalog No.</th>
					<th style="width: 1% "></th>
				</tr>
				</thead>
				<tbody id="albumsBody">
				<!-- rows will be appended here -->
				</tbody>
			</table>
		</main>
	</div>
</div>

<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminList.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminEditor.js"></script>
<script>
	function renderAlbumRow(album) {
		const e = Api.escapeHtml;
		return `
<tr>
  <td>${album.albumID}</td>
  <td><img src="${e(Api.imageUrl(album.imageID, 'thumbnail', 'album'))}" alt="" width="40" height="40" style="object-fit: cover" loading="lazy"></td>
  <td>${e(album.title)}</td>
  <td>${e(album.artists.join(', '))}</td>
  <td>${e(album.artistIDs.join(', '))}</td>
  <td>${album.length}</td>
  <td>${Api.formatDuration(album.duration)}</td>
  <td>${e(album.releaseDate ?? '')}</td>
  <td>${album.isSingle ? 'Yes' : 'No'}</td>
  <td>${e(album.labelName ?? '')}</td>
  <td>${e(album.catalogNumber ?? '')}</td>
  <td>${AdminList.actionButtons('album', album.albumID)}</td>
</tr>`;
	}

	function editAlbum(albumID) {
		const path = `albums/${encodeURIComponent(albumID)}`;
		return AdminEditor.open({
			title: 'Edit album',
			endpoint: path,
			load: () => Api.get(path),
			fields: album => [
				{type: 'text', name: 'title', label: 'Title', required: true, value: album.title},
				{
					...AdminEditor.pickers.artists, name: 'artistIDs', label: 'Artists', required: true,
					value: AdminEditor.artistItems(album.artistIDs, album.artists)
				},
				{
					...AdminEditor.pickers.songs, name: 'songIDs', label: 'Songs (track order)',
					value: Api.get(`${path}/songs`).then(songs => songs.map(AdminEditor.toItem.song))
				},
				{
					type: 'date',
					name: 'releaseDate',
					label: 'Release date',
					required: true,
					value: album.releaseDate ?? ''
				},
				{type: 'checkbox', name: 'isSingle', label: 'Single', value: album.isSingle},
				{
					...AdminEditor.pickers.label, name: 'labelID', label: 'Label',
					value: album.labelID ? Api.get(`labels/${encodeURIComponent(album.labelID)}`)
						.then(label => [AdminEditor.toItem.label(label)]) : []
				},
				{type: 'text', name: 'catalogNumber', label: 'Catalog number', value: album.catalogNumber ?? ''},
				{type: 'image', name: 'image', label: 'Cover', imageType: 'album', value: album.imageID},
				{
					type: 'textarea', name: 'description', label: 'Description',
					value: AdminEditor.loadText('descriptions', album.descriptionID)
				}
			]
		});
	}

	(async () => {
		await Api.requireAccess({admin: true});

		AdminList.create({
			bodyId: 'albumsBody',
			formId: 'albumSearchForm',
			searchInputId: 'albumSearch',
			searchEndpoint: 'albums/search',
			deleteEndpoint: 'albums',
			deleteButtonClass: 'delete-album',
			idAttribute: 'albumId',
			deleteErrorMessage: 'Failed to delete album.',
			confirmMessage: id => `Delete album ${id}? Its songs are kept.`,
			renderRow: renderAlbumRow,
			editButtonClass: 'edit-album',
			edit: editAlbum
		});
	})();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
