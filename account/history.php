<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>History - BeatStream</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/mainStyle.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
</head>
<body>
<?php includeComponent('topBar.php'); ?>
<div class="container-fluid">
	<div class="row">
		<?php includeComponent('sidebar.php'); ?>
		<!-- The user's plays (GET/DELETE history, see HistoryController). Admins: ?userID=... for another user. -->
		<main class="main col-md" style="min-height: 80vh; padding: 2rem;">
			<div class="container mt-5" style="max-width: 1000px;">
				<h1 class="mb-1" id="historyTitle">Listening history</h1>
				<p class="text-muted small mb-4">Your history decides what you get recommended. Deleted plays are gone
					for good, so the play counts of the songs go down too. Plays already sent to ListenBrainz or
					Last.fm stay there.</p>
				<div id="historyMessage" class="alert d-none" role="alert"></div>

				<div class="form-check form-switch mb-4">
					<input class="form-check-input" type="checkbox" role="switch" id="historyPausedSwitch">
					<label class="form-check-label" for="historyPausedSwitch">Pause history</label>
					<div class="form-text">While paused, plays are not added to the history (they still count for the
						songs).
					</div>
				</div>

				<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
					<button type="button" class="btn btn-danger btn-sm" id="deleteSelected" disabled>
						<i class="bi bi-trash me-2"></i>Delete selected
					</button>
					<button type="button" class="btn btn-secondary btn-sm" data-bs-toggle="collapse"
							data-bs-target="#rangeForm" aria-expanded="false" aria-controls="rangeForm">
						Delete a time range...
					</button>
					<button type="button" class="btn btn-danger btn-sm ms-auto" id="deleteAll">
						Clear all history
					</button>
				</div>

				<form class="collapse card card-body mb-3" id="rangeForm">
					<div class="row g-2 align-items-end">
						<div class="col-sm">
							<label class="form-label small mb-1" for="rangeFrom">From</label>
							<input type="date" class="form-control form-control-sm" id="rangeFrom" required>
						</div>
						<div class="col-sm">
							<label class="form-label small mb-1" for="rangeTo">To (including)</label>
							<input type="date" class="form-control form-control-sm" id="rangeTo" required>
						</div>
						<div class="col-sm-auto">
							<button type="submit" class="btn btn-danger btn-sm">Delete this range</button>
						</div>
					</div>
					<div class="form-text">Deletes the plays and skipped songs of these days.</div>
				</form>

				<div class="form-check mb-2 d-none" id="selectAllGroup">
					<input class="form-check-input" type="checkbox" id="selectAll">
					<label class="form-check-label small" for="selectAll">Select all shown</label>
				</div>
				<div id="historyList"></div>
				<div class="text-center my-4">
					<button type="button" class="btn btn-secondary btn-sm d-none" id="loadMore">Load more
					</button>
					<div class="text-muted small" id="historyStatus">Loading...</div>
				</div>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<?php includeComponent('player.php'); ?>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/addMenuContent.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/history.js"></script>
</body>
</html>
