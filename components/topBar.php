<script>window.PROJECT_ROOT = <?= json_encode($GLOBALS['PROJECT_ROOT']) ?>;</script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/api.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/likes.js"></script>
<link rel="stylesheet" href="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/icons/icons.css">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark fixed-top">
	<div class="container-fluid">
		<div class="d-flex w-100 align-items-center position-relative">

			<!-- Left: Brand -->
			<div class="flex-shrink-0">
				<a class="navbar-brand" href="<?= $GLOBALS['PROJECT_ROOT'] ?>/">
					<img src="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/images/logo_white.webp" alt="BeatStream Logo"
						 class="d-inline-block align-text-top" style="width: 276px; height: 40px; object-fit: fill;">
				</a>
			</div>

			<!-- Center: Search (globally centered) -->
			<div class="position-absolute start-50 translate-middle-x d-none d-md-block"
				 style="width: min(640px, 50vw);">
				<form class="d-flex topbar-search" role="search" method="GET"
					  action="<?= $GLOBALS['PROJECT_ROOT'] ?>/search/index.php">
					<input class="form-control me-2" type="search" name="q"
						   placeholder="Search everything..." aria-label="Search"
						   value="<?= htmlspecialchars(trim((string)($_GET['q'] ?? ''))) ?>">
					<input type="hidden" name="c" value="all">
				</form>
			</div>

			<!-- Right: Controls -->
			<div class="flex-shrink-0 d-flex align-items-center ms-auto">
				<label class="audio-label" for="audioFormatSelector">Audio Format: </label>
				<!-- Values: AudioFormat in objects/Audio.php -->
				<select class="audio-select" id="audioFormatSelector" title="Streaming quality">
					<option value="flac-max" title="Lossless, original quality up to 24 bit / 192 kHz">Original</option>
					<option value="flac-normal" title="Lossless, 16 bit / 44.1 kHz (CD quality)" selected>Lossless
					</option>
					<option value="opus-high" title="Opus, 128 kbps">High</option>
					<option value="opus-medium" title="Opus, 80 kbps">Medium</option>
					<option value="opus-low" title="Opus, 32 kbps">Low</option>
				</select>

				<!-- Filled from /api/v1/auth/me, see the script below -->
				<div id="topBarAccount" class="d-flex">
					<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/login.php"
					   class="btn btn-outline-light me-2">Login</a>
					<?php if (registrationEnabled()): ?>
						<a href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/signup.php" class="btn btn-primary">Sign Up</a>
					<?php endif; ?>
				</div>
			</div>

		</div>
	</div>

	<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/topBar.js"></script>
</nav>
