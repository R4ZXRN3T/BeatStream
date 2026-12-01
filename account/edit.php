<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<title>Edit Profile</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/mainStyle.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
</head>
<body>
<?php includeComponent('topBar.php'); ?>
<div class="container-fluid">
	<div class="row">
		<!-- Sidebar -->
		<?php
		includeComponent('sidebar.php');
		?>
		<!-- Main Content -->
		<main class="main col-md" style="min-height: 80vh; padding: 2rem;">
			<div class="container mt-5" style="max-width: 600px;">
				<h1>Edit Profile</h1>
				<div id="editSuccess" class="alert alert-success d-none"></div>
				<div id="editError" class="alert alert-danger d-none"></div>
				<form id="editProfileForm" enctype="multipart/form-data">
					<div class="mb-3">
						<label for="username" class="form-label">Username</label>
						<input type="text" class="form-control" id="username" name="username" autocomplete="username"
							   required>
					</div>
					<div class="mb-3">
						<label for="email" class="form-label">Email</label>
						<input type="email" class="form-control" id="email" name="email" autocomplete="email" required>
					</div>
					<div class="mb-3">
						<label for="currentPassword" class="form-label">Current Password (required to change the email
							or password)</label>
						<input type="password" class="form-control" id="currentPassword" name="currentPassword"
							   autocomplete="current-password">
					</div>
					<div class="mb-3">
						<label for="newPassword" class="form-label">New Password (leave blank to keep current)</label>
						<input type="password" class="form-control" id="newPassword" name="newPassword"
							   autocomplete="new-password">
					</div>
					<div class="mb-3">
						<label for="imageFile" class="form-label">Profile Image</label>
						<div class="d-flex align-items-center mb-2">
							<img id="currentImage" src="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/images/defaultUser.webp"
								 alt="Current profile image" class="rounded-circle me-3"
								 style="width: 64px; height: 64px; object-fit: cover;">
							<div class="form-check">
								<input class="form-check-input" type="checkbox" id="removeImage" name="removeImage"
									   value="1">
								<label class="form-check-label" for="removeImage">Remove profile image</label>
							</div>
						</div>
						<input type="file" class="form-control" id="imageFile" name="image" accept="image/*">
					</div>
					<button type="submit" class="btn btn-primary" id="editSubmit">Save Changes</button>
				</form>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script>
	(async () => {
		/**
		 * @type {HTMLFormElement & {username: HTMLInputElement, email: HTMLInputElement, currentPassword: HTMLInputElement,
		 *     newPassword: HTMLInputElement, image: HTMLInputElement, removeImage: HTMLInputElement}}
		 */
		const form = document.getElementById('editProfileForm');
		const successBox = document.getElementById('editSuccess');
		const errorBox = document.getElementById('editError');
		const submit = document.getElementById('editSubmit');

		/** @param {User} user */
		function fill(user) {
			form.username.value = user.username;
			form.email.value = user.email;
			form.currentPassword.value = '';
			form.newPassword.value = '';
			form.image.value = '';
			form.removeImage.checked = false;
			document.getElementById('currentImage').src = Api.imageUrl(user.imageID, 'thumbnail', 'user');
		}

		/** @type {User} */
		let user = await Api.requireAccess();
		fill(user);

		form.addEventListener('submit', async event => {
			event.preventDefault();
			successBox.classList.add('d-none');
			errorBox.classList.add('d-none');

			const emailChanged = form.email.value.trim().toLowerCase() !== user.email.toLowerCase();
			if ((emailChanged || form.newPassword.value !== '') && form.currentPassword.value === '') {
				errorBox.textContent = 'Please enter your current password to change the email or password.';
				errorBox.classList.remove('d-none');
				return;
			}

			const formData = new FormData(form);
			if (!form.image.files.length) formData.delete('image');
			if (!form.removeImage.checked) formData.delete('removeImage');
			if (form.newPassword.value === '') formData.delete('newPassword');
			if (form.currentPassword.value === '') formData.delete('currentPassword');

			submit.disabled = true;
			try {
				/** @type {{success: boolean, message: string, user: User}} */
				const result = await Api.patch('auth/me', formData);
				user = await Api.me({refresh: true}) ?? result.user;
				fill(user);
				successBox.textContent = result.message ?? 'Profile updated successfully.';
				successBox.classList.remove('d-none');
			} catch (error) {
				errorBox.textContent = error.message;
				errorBox.classList.remove('d-none');
			} finally {
				submit.disabled = false;
			}
		});
	})();
</script>
</body>
</html>
