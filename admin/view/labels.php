<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>View labels - BeatStream</title>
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
			includeComponent('adminTabBar.php', ['activePage' => 'label', 'currentNavigation' => 'view']);
			?>

			<h2 class="admin-view-header">Label List</h2>

			<form id="labelSearchForm" class="mb-3 admin-search-box">
				<label for="labelSearch" class="form-label">Search labels</label>
				<div class="input-group">
					<input id="labelSearch" name="query" type="search" class="form-control"
						   placeholder="Search by label name or label ID" autocomplete="off">
					<button class="btn btn-primary" type="submit">Search</button>
				</div>
			</form>

			<!-- Table -->
			<table style="width:100%;">
				<colgroup>
					<col span="5">
				</colgroup>
				<thead class="table-dark">
				<tr>
					<th style="width: 10%">Label ID</th>
					<th style="width: 5%">Image</th>
					<th style="width: 20%">Name</th>
					<th style="width: 50%">Description</th>
					<th style="width: 1% "></th>
				</tr>
				</thead>
				<tbody id="labelsBody">
				<!-- rows will be appended here -->
				</tbody>
			</table>
		</main>
	</div>
</div>

<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminList.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminEditor.js"></script>
<script>
	function renderLabelRow(label) {
		const e = Api.escapeHtml;
		return `
<tr>
  <td>${label.labelID}</td>
  <td><img src="${e(Api.imageUrl(label.imageID, 'thumbnail', 'label'))}" alt="" width="40" height="40" style="object-fit: cover" loading="lazy"></td>
  <td>${e(label.name)}</td>
  <td>${AdminList.descriptionCell(label.descriptionID)}</td>
  <td>${AdminList.actionButtons('label', label.labelID)}</td>
</tr>`;
	}

	function editLabel(labelID) {
		const path = `labels/${encodeURIComponent(labelID)}`;
		return AdminEditor.open({
			title: 'Edit label',
			endpoint: path,
			load: () => Api.get(path),
			fields: label => [
				{type: 'text', name: 'name', label: 'Name', required: true, value: label.name},
				{type: 'image', name: 'image', label: 'Image', imageType: 'label', value: label.imageID},
				{
					type: 'textarea', name: 'description', label: 'Description',
					value: AdminEditor.loadText('descriptions', label.descriptionID)
				}
			]
		});
	}

	(async () => {
		await Api.requireAccess({admin: true});

		AdminList.create({
			bodyId: 'labelsBody',
			formId: 'labelSearchForm',
			searchInputId: 'labelSearch',
			searchEndpoint: 'labels/search',
			deleteEndpoint: 'labels',
			deleteButtonClass: 'delete-label',
			idAttribute: 'labelId',
			deleteErrorMessage: 'Failed to delete label.',
			confirmMessage: id => `Delete label ${id}? Its albums are kept without label.`,
			renderRow: renderLabelRow,
			editButtonClass: 'edit-label',
			edit: editLabel
		});
	})();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
