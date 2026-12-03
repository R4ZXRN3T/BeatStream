<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>View artists - BeatStream</title>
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
			includeComponent('adminTabBar.php', ['activePage' => 'artist', 'currentNavigation' => 'view']);
			?>

			<h2 class="admin-view-header">Artist List</h2>

			<form id="artistSearchForm" class="mb-3 admin-search-box">
				<label for="artistSearch" class="form-label">Search artists</label>
				<div class="input-group">
					<input id="artistSearch" name="query" type="search" class="form-control"
						   placeholder="Search by artist name or artist ID" autocomplete="off">
					<button class="btn btn-primary" type="submit">Search</button>
				</div>
			</form>

			<!-- Table -->
			<table style="width:100%;">
				<colgroup>
					<col span="7">
				</colgroup>
				<thead class="table-dark">
				<tr>
					<th style="width: 10%">Artist ID</th>
					<th style="width: 5%">Image</th>
					<th style="width: 15%">Name</th>
					<th style="width: 30%">Description</th>
					<th style="width: 10%">Active Since</th>
					<th style="width: 10%">User ID</th>
					<th style="width: 1% "></th>
				</tr>
				</thead>
				<tbody id="artistsBody">
				<!-- rows will be appended here -->
				</tbody>
			</table>
		</main>
	</div>
</div>

<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminList.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminEditor.js"></script>
<script>
	function renderArtistRow(artist) {
		const e = Api.escapeHtml;
		return `
<tr>
  <td>${artist.artistID}</td>
  <td><img src="${e(Api.imageUrl(artist.imageID, 'thumbnail', 'artist'))}" alt="" width="40" height="40" style="object-fit: cover" loading="lazy"></td>
  <td>${e(artist.name)}</td>
  <td>${AdminList.descriptionCell(artist.descriptionID)}</td>
  <td>${e(artist.activeSince ?? '')}</td>
  <td>${artist.userID ?? ''}</td>
  <td>${AdminList.actionButtons('artist', artist.artistID)}</td>
</tr>`;
	}

	function editArtist(artistID) {
		const path = `artists/${encodeURIComponent(artistID)}`;
		return AdminEditor.open({
			title: 'Edit artist',
			endpoint: path,
			load: () => Api.get(path),
			fields: artist => [
				{type: 'text', name: 'name', label: 'Name', required: true, value: artist.name},
				{type: 'date', name: 'activeSince', label: 'Active since', value: artist.activeSince ?? ''},
				{
					...AdminEditor.pickers.user, name: 'userID', label: 'User account',
					help: 'The user that manages this artist profile. A user can only have one artist profile.',
					value: artist.userID ? Api.get(`users/${encodeURIComponent(artist.userID)}`)
						.then(user => [AdminEditor.toItem.user(user)]) : []
				},
				{type: 'image', name: 'image', label: 'Image', imageType: 'artist', value: artist.imageID},
				{
					type: 'textarea', name: 'description', label: 'Description',
					value: AdminEditor.loadText('descriptions', artist.descriptionID)
				}
			]
		});
	}

	(async () => {
		await Api.requireAccess({admin: true});

		AdminList.create({
			bodyId: 'artistsBody',
			formId: 'artistSearchForm',
			searchInputId: 'artistSearch',
			searchEndpoint: 'artists/search',
			deleteEndpoint: 'artists',
			deleteButtonClass: 'delete-artist',
			idAttribute: 'artistId',
			deleteErrorMessage: 'Failed to delete artist.',
			confirmMessage: id => `Delete artist ${id}? Songs and albums on which they are the only artist are deleted too.`,
			renderRow: renderArtistRow,
			editButtonClass: 'edit-artist',
			edit: editArtist
		});
	})();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
