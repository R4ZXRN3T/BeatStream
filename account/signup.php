<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - sign up</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/mainStyle.css" rel="stylesheet">
</head>

<body style="margin-left: 0">
<?php includeComponent('topBar.php'); ?>

<div class="container-fluid">
	<div class="row">
		<!-- Main Content -->
		<main class="main col-md ms-sm-auto px-0 py-0">

			<div class="tab">
				<ul class="nav nav-tabs justify-content-center">
					<li class="nav-item"><a class="nav-link" href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/login.php">login</a>
					</li>
					<li class="nav-item"><a class="nav-link active"
											href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/signup.php">sign up</a>
					</li>
				</ul>
			</div>

			<div class="container mt-5">
				<h1>Sign Up</h1>

				<?php if (!registrationEnabled()): ?>
					<div class="alert alert-info" role="alert">
						Registration is disabled on this server. Ask an admin to create an account for you.
					</div>
					<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/login.php" class="btn btn-primary">Go to login</a>
				<?php else: ?>

					<div id="signupError" class="alert alert-danger d-none" role="alert"></div>

					<div id="signupSuccess" class="alert alert-success d-none" role="alert">
						<h4 class="alert-heading">Welcome to BeatStream!</h4>
						<p class="mb-2">Your account has been created. An admin has to grant you access before you can
							start listening, please wait until that has happened.</p>
						<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/login.php" class="btn btn-primary">Go to
							login</a>
					</div>

					<form id="signupForm" enctype="multipart/form-data">
						<div class="form-group">
							<label for="username">Username:</label>
							<input type="text" id="username" name="username" class="form-control"
								   placeholder="Enter username" autocomplete="username" required>
						</div>
						<div class="form-group">
							<label for="email">E-Mail:</label>
							<input type="email" id="email" name="email" class="form-control" placeholder="Enter email"
								   autocomplete="email" required>
						</div>
						<div class="form-group">
							<label for="userPassword">Password:</label>
							<input type="password" id="userPassword" name="password" class="form-control"
								   placeholder="Enter password" autocomplete="new-password" required>
						</div>
						<div class="form-group">
							<label for="imageUpload">Profile Picture:&nbsp;&nbsp;&nbsp;&nbsp;(not required)</label>
							<input type="file" id="imageUpload" name="image" class="form-control" accept="image/*"
								   placeholder="Upload a profile picture!">
						</div>
						<input type="submit" class="btn btn-primary mt-3" value="Join BeatStream" id="signupSubmit">
					</form>
				<?php endif; ?>
			</div>

			<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
		</main>
	</div>
</div>
<script>
	// Already logged in: nothing to do here
	Api.me().then(user => {
		if (user !== null) location.replace(`${Api.ROOT}/`);
	}).catch(error => console.error(error));

	/** @type {?(HTMLFormElement & {image: HTMLInputElement})} missing if registration is disabled */
	const signupForm = document.getElementById('signupForm');
	const signupError = document.getElementById('signupError');
	const signupSubmit = document.getElementById('signupSubmit');

	signupForm?.addEventListener('submit', async event => {
		event.preventDefault();
		signupError.classList.add('d-none');
		signupSubmit.disabled = true;

		const formData = new FormData(signupForm);
		if (!signupForm.image.files.length) formData.delete('image');

		try {
			await Api.post('auth/signup', formData);
			signupForm.classList.add('d-none');
			document.getElementById('signupSuccess').classList.remove('d-none');
		} catch (error) {
			signupError.textContent = error.message;
			signupError.classList.remove('d-none');
			signupSubmit.disabled = false;
		}
	});
</script>
</body>
</html>
