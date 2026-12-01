<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - login</title>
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
					<li class="nav-item"><a class="nav-link active"
											href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/login.php">login</a></li>
					<?php if (registrationEnabled()): ?>
						<li class="nav-item"><a class="nav-link"
												href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/signup.php">sign
								up</a></li>
					<?php endif; ?>
				</ul>
			</div>

			<div class="container mt-5">
				<h1>Log in</h1>

				<div id="loginError" class="alert alert-danger d-none" role="alert"></div>

				<form id="loginForm">
					<div class="form-group">
						<label for="email">E-Mail:</label>
						<input type="email" id="email" name="email" class="form-control" placeholder="Enter email"
							   autocomplete="email" required>
					</div>
					<div class="form-group">
						<label for="userPassword">Password:</label>
						<input type="password" id="userPassword" name="password" class="form-control"
							   placeholder="Enter password" autocomplete="current-password" required>
					</div>
					<input type="submit" class="btn btn-primary mt-3" value="Log in" id="loginSubmit">
				</form>
			</div>

			<!-- Bootstrap JS (optional for some interactive components) -->
			<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
		</main>
	</div>
</div>
<script>
	/** Only same-origin relative paths are allowed as redirect target (no "//host" or "/\host"). */
	function redirectTarget() {
		const redirect = Api.pageParam('redirect');
		if (redirect && /^\/(?![\/\\])/.test(redirect)) return redirect;
		return null;
	}

	// Already logged in: nothing to do here
	Api.me().then(user => {
		if (user !== null) location.replace(redirectTarget() ?? `${Api.ROOT}/`);
	}).catch(error => console.error(error));

	/** @type {HTMLFormElement & {email: HTMLInputElement, password: HTMLInputElement}} */
	const loginForm = document.getElementById('loginForm');
	const loginError = document.getElementById('loginError');
	const loginSubmit = document.getElementById('loginSubmit');

	loginForm.addEventListener('submit', async event => {
		event.preventDefault();
		loginError.classList.add('d-none');
		loginSubmit.disabled = true;

		try {
			await Api.post('auth/login', {
				email: loginForm.email.value.trim(),
				password: loginForm.password.value
			});
			location.href = redirectTarget() ?? `${Api.ROOT}/account/loginSuccess.php`;
		} catch (error) {
			loginError.textContent = error.status === 401
				? 'Invalid credentials, please try again.'
				: error.message;
			loginError.classList.remove('d-none');
			loginSubmit.disabled = false;
		}
	});
</script>
</body>
</html>
