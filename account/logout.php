<!Doctype html>
<html lang="en" data-bs-theme="dark">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>BeatStream - logout</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/mainStyle.css" rel="stylesheet">
</head>

<body>
<script>window.PROJECT_ROOT = <?= json_encode($GLOBALS['PROJECT_ROOT']) ?>;</script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/api.js"></script>

<div class="container mt-5 text-center">
	<p id="logoutMessage">Logging out...</p>
</div>

<script>
	Api.post('auth/logout')
		.then(() => location.replace(`${Api.ROOT}/`))
		.catch(error => {
			console.error(error);
			document.getElementById('logoutMessage').textContent = `Logout failed: ${error.message}`;
		});
</script>
</body>
</html>
