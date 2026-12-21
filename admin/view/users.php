<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>View users - BeatStream</title>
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

			<?php
			includeComponent('adminNavBar.php', ['activePage' => 'view']);
			includeComponent('adminTabBar.php', ['activePage' => 'user', 'currentNavigation' => 'view']);
			?>

			<h2 class="admin-view-header">User List</h2>

			<form id="userSearchForm" class="mb-3 admin-search-box">
				<label for="userSearch" class="form-label">Search users</label>
				<div class="input-group">
					<input id="userSearch" name="query" type="search" class="form-control"
						   placeholder="Search by username, e-mail or user ID" autocomplete="off">
					<button class="btn btn-primary" type="submit">Search</button>
				</div>
			</form>

			<table class="user-table" style="table-layout: fixed; width: 100%">
				<colgroup>
					<col span="10">
				</colgroup>
				<thead class="table-dark">
				<tr>
					<th style="width: 5%;">User ID</th>
					<th style="width: 5%;">Image</th>
					<th style="width: 15%;">Username</th>
					<th style="width: 21%;">E-Mail</th>
					<th style="width: 5%;">Access</th>
					<th style="width: 5%;">Admin</th>
					<th style="width: 5%;">Artist</th>
					<th style="width: 15%" colspan="2"></th>
					<th style="width: 9%"></th>
				</tr>
				</thead>
				<tbody id="usersBody">
				<!-- rows will be appended here -->
				</tbody>
			</table>
		</main>
	</div>
</div>

<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminList.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/adminEditor.js"></script>
<script>
	function renderUserRow(user) {
		const e = Api.escapeHtml;
		const accessClass = user.hasAccess ? 'btn-danger' : 'btn-secondary';
		const adminClass = user.isAdmin ? 'btn-danger' : 'btn-secondary';

		return `
<tr>
  <td>${user.userID}</td>
  <td><img src="${e(Api.imageUrl(user.imageID, 'thumbnail', 'user'))}" alt="" width="40" height="40" style="object-fit: cover" loading="lazy"></td>
  <td>${e(user.username)}</td>
  <td style="overflow: hidden">${e(user.email ?? '')}</td>
  <td data-setting-status="access">${user.hasAccess ? 'Yes' : 'No'}</td>
  <td data-setting-status="admin">${user.isAdmin ? 'Yes' : 'No'}</td>
  <td>${user.isArtist ? 'Yes' : 'No'}</td>
  <td>
    <button class="btn ${accessClass} user-setting" type="button"
            data-setting="access" data-value="${!user.hasAccess}" data-user-id="${user.userID}">${user.hasAccess ? '- access' : '+ access'}</button>
  </td>
  <td>
    <button class="btn ${adminClass} user-setting" type="button"
            data-setting="admin" data-value="${!user.isAdmin}" data-user-id="${user.userID}">${user.isAdmin ? '- admin' : '+ admin'}</button>
  </td>
  <td>${AdminList.actionButtons('user', user.userID, {
    extra: `<a class="btn btn-secondary" title="Listening history" aria-label="Listening history of ${e(user.username)}"
         href="${Api.ROOT}/account/history.php?userID=${encodeURIComponent(user.userID)}"><i class="bi bi-clock-history"></i></a>`
  })}</td>
</tr>`;
	}

	async function updateUserSetting(button) {
		const setting = button.dataset.setting;
		const value = button.dataset.value === 'true';
		const userID = button.dataset.userId;
		button.disabled = true;

		try {
			await Api.patch(`users/${encodeURIComponent(userID)}/${setting}`, {[setting]: value});

			const row = button.closest('tr');
			row.querySelector(`[data-setting-status="${setting}"]`).textContent = value ? 'Yes' : 'No';
			button.dataset.value = String(!value);
			button.textContent = value ? `- ${setting}` : `+ ${setting}`;
			button.classList.toggle('btn-danger', value);
			button.classList.toggle('btn-secondary', !value);
		} catch (error) {
			console.error(error);
			alert(error.message || `Failed to update ${setting}.`);
		} finally {
			button.disabled = false;
		}
	}

	function editUser(userID) {
		const path = `users/${encodeURIComponent(userID)}`;
		return AdminEditor.open({
			title: 'Edit user',
			endpoint: path,
			load: () => Api.get(path),
			fields: user => [
				{type: 'text', name: 'username', label: 'Username', required: true, value: user.username},
				{type: 'email', name: 'email', label: 'E-Mail', required: true, value: user.email ?? ''},
				{
					type: 'password', name: 'newPassword', label: 'New password',
					placeholder: 'Leave empty to keep the current password'
				},
				{type: 'image', name: 'image', label: 'Profile picture', imageType: 'user', value: user.imageID}
			]
		});
	}

	(async () => {
		await Api.requireAccess({admin: true});

		document.getElementById('usersBody').addEventListener('click', event => {
			const button = event.target.closest('.user-setting');
			if (button) updateUserSetting(button);
		});

		AdminList.create({
			bodyId: 'usersBody',
			formId: 'userSearchForm',
			searchInputId: 'userSearch',
			searchEndpoint: 'users/search',
			deleteEndpoint: 'users',
			deleteButtonClass: 'delete-user',
			idAttribute: 'userId',
			deleteErrorMessage: 'Failed to delete user.',
			confirmMessage: id => `Delete user ${id} including their playlists, artist profile and API keys?`,
			renderRow: renderUserRow,
			editButtonClass: 'edit-user',
			edit: editUser
		});
	})();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
