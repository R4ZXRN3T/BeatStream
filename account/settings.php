<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
	<meta charset="UTF-8">
	<title>Settings - BeatStream</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/mainStyle.css" rel="stylesheet">
	<link href="<?= $GLOBALS['PROJECT_ROOT'] ?>/favicon.ico" rel="icon">
</head>
<body>
<?php includeComponent('topBar.php'); ?>
<div class="container-fluid">
	<div class="row">
		<?php includeComponent('sidebar.php'); ?>
		<!-- Sections are switched by the URL hash (#account, #playback, #recommendations, #scrobbling, #api-keys), see settings.js -->
		<main class="main col-md" style="min-height: 80vh; padding: 2rem;">
			<div class="container mt-5" style="max-width: 1000px;">
				<h1 class="mb-4">Settings</h1>
				<div class="row g-4">
					<div class="col-md-3">
						<nav class="nav nav-pills flex-column" id="settingsNav">
							<a class="nav-link" href="#account" data-section="account"><i
									class="bi bi-person me-2"></i>Account</a>
							<a class="nav-link" href="#playback" data-section="playback"><i
									class="bi bi-play me-2"></i>Playback</a>
							<a class="nav-link" href="#recommendations" data-section="recommendations"><i
									class="bi bi-stars me-2"></i>Recommendations</a>
							<a class="nav-link" href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/history.php"><i
									class="bi bi-clock-history me-2"></i>History</a>
							<a class="nav-link" href="#scrobbling" data-section="scrobbling"><i
									class="bi bi-broadcast me-2"></i>Scrobbling</a>
							<a class="nav-link" href="#api-keys" data-section="api-keys"><i
									class="bi bi-key me-2"></i>API Keys</a>
						</nav>
					</div>

					<div class="col-md-9">
						<!-- Account -->
						<section class="d-none" data-section="account">
							<h2 class="h4 mb-3">Account</h2>
							<div id="editSuccess" class="alert alert-success d-none"></div>
							<div id="editError" class="alert alert-danger d-none"></div>
							<form id="editProfileForm" enctype="multipart/form-data">
								<div class="mb-3">
									<label for="username" class="form-label">Username</label>
									<input type="text" class="form-control" id="username" name="username"
										   autocomplete="username" required>
								</div>
								<div class="mb-3">
									<label for="email" class="form-label">Email</label>
									<input type="email" class="form-control" id="email" name="email"
										   autocomplete="email" required>
								</div>
								<div class="mb-3">
									<label for="currentPassword" class="form-label">Current Password (required to change
										the email or password)</label>
									<input type="password" class="form-control" id="currentPassword"
										   name="currentPassword" autocomplete="current-password">
								</div>
								<div class="mb-3">
									<label for="newPassword" class="form-label">New Password (leave blank to keep
										current)</label>
									<input type="password" class="form-control" id="newPassword" name="newPassword"
										   autocomplete="new-password">
								</div>
								<div class="mb-3">
									<label for="imageFile" class="form-label">Profile Image</label>
									<div class="d-flex align-items-center mb-2">
										<img id="currentImage"
											 src="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/images/defaultUser.svg"
											 alt="Current profile image" class="rounded-circle me-3"
											 style="width: 64px; height: 64px; object-fit: cover;">
										<div class="form-check">
											<input class="form-check-input" type="checkbox" id="removeImage"
												   name="removeImage" value="1">
											<label class="form-check-label" for="removeImage">Remove profile
												image</label>
										</div>
									</div>
									<input type="file" class="form-control" id="imageFile" name="image"
										   accept="image/*">
								</div>
								<button type="submit" class="btn btn-primary" id="editSubmit">Save Changes</button>
							</form>
						</section>

						<!-- Playback (stored in this browser, the top bar and the player have shortcuts) -->
						<section class="d-none" data-section="playback">
							<h2 class="h4 mb-1">Playback</h2>
							<p class="text-muted small mb-4">These settings are saved in this browser, so every device
								can use its own.</p>

							<div class="mb-4">
								<label for="settingsAudioFormat" class="form-label">Streaming quality</label>
								<!-- Values: AudioFormat in objects/Audio.php, same as the top bar selector -->
								<select class="form-select" id="settingsAudioFormat" style="max-width: 500px;">
									<option value="flac-max" data-rate="Lossless, up to 24 bit / 192 kHz">
										Original (up to ~2.5 GB per hour)
									</option>
									<option value="flac-normal" data-rate="Lossless, 16 bit / 44.1 kHz, CD quality">
										Lossless (~400 MB per hour)
									</option>
									<option value="opus-high" data-rate="Opus, 128 kbps">
										High (~57 MB per hour)
									</option>
									<option value="opus-medium" data-rate="Opus, 80 kbps">
										Medium (~36 MB per hour)
									</option>
									<option value="opus-low" data-rate="Opus, 32 kbps">
										Low (~14 MB per hour)
									</option>
								</select>
								<div class="form-text">
									<span id="settingsAudioFormatRate" class="text-muted"></span><br><br>
									Lower qualities need less data, e.g. on mobile connections. Also available in the
									top bar.
								</div>
							</div>

							<div class="mb-4">
								<label for="settingsNormalization" class="form-label">Volume normalization</label>
								<!-- Values: Api.NORMALIZATION_LEVELS, targets in components/audioEngine.js -->
								<select class="form-select" id="settingsNormalization" style="max-width: 500px;">
									<option value="off"
											data-description="Every song plays as loud as it was mastered.">
										Off
									</option>
									<option value="loud"
											data-description="Target -11 LUFS. Quiet songs are turned up until their peaks reach 0.00 dB. For noisy surroundings.">
										Loud
									</option>
									<option value="medium"
											data-description="Target -14 LUFS. Quiet songs are turned up until their peaks reach -1 dB.">
										Medium
									</option>
									<option value="quiet"
											data-description="Target -19 LUFS. Almost every song is turned down. For quiet surroundings.">
										Quiet
									</option>
								</select>
								<div class="form-text">
									<span id="settingsNormalizationDescription" class="text-muted"></span><br><br>
									Plays every song at about the same loudness, so you don't have to adjust the volume
									between songs.
								</div>
							</div>

							<div class="form-check form-switch mb-3">
								<input class="form-check-input" type="checkbox" role="switch" id="settingsSpectrum">
								<label class="form-check-label" for="settingsSpectrum">Show a spectrum behind the
									player</label>
								<div class="form-text">Also available as the <i class="bi bi-spectrum"></i> button in
									the player.
								</div>
							</div>

							<div class="form-check form-switch mb-3">
								<input class="form-check-input" type="checkbox" role="switch" id="settingsAutoplay">
								<label class="form-check-label" for="settingsAutoplay">Autoplay similar songs when the
									queue ends</label>
								<div class="form-text">Continues like a radio with songs that sound like the last ones.
									Only while recommendations are on.
								</div>
							</div>

							<div class="form-check form-switch">
								<input class="form-check-input" type="checkbox" role="switch"
									   id="settingsCoverBackground">
								<label class="form-check-label" for="settingsCoverBackground">Show the cover of the
									current song behind the page</label>
								<div class="form-text">Also available as the <i class="bi bi-image"></i> button in the
									player.
								</div>
							</div>
						</section>

						<!-- Recommendations (RecommendationController, history: account/history.php) -->
						<section class="d-none" data-section="recommendations">
							<h2 class="h4 mb-1">Recommendations</h2>
							<p class="text-muted small mb-4">BeatStream recommends songs by how they sound and what you
								listen to. Everything is computed on this server, nothing is sent anywhere.</p>
							<div id="recommendationsMessage" class="alert d-none" role="alert"></div>

							<div class="form-check form-switch mb-3">
								<input class="form-check-input" type="checkbox" role="switch"
									   id="recommendationsEnabled">
								<label class="form-check-label" for="recommendationsEnabled">Personalized
									recommendations</label>
								<div class="form-text">Off: the home page shows random songs, the discover pages are
									sorted alphabetically, and there is no autoplay or radio.
								</div>
							</div>

							<div class="form-check form-switch mb-4">
								<input class="form-check-input" type="checkbox" role="switch" id="historyPaused">
								<label class="form-check-label" for="historyPaused">Pause listening history</label>
								<div class="form-text">While paused, what you play is not added to your history and
									doesn't change your recommendations. Plays still count for the songs and are still
									scrobbled.
								</div>
							</div>

							<h3 class="h6">Listening history</h3>
							<p class="small text-muted mb-2" id="historySummary">Loading...</p>
							<div class="d-flex flex-wrap gap-2 mb-4">
								<a class="btn btn-outline-secondary btn-sm"
								   href="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/history.php"><i
										class="bi bi-clock-history me-2"></i>Manage history</a>
								<button type="button" class="btn btn-outline-secondary btn-sm d-none"
										id="forgetSkips">Forget skipped songs
								</button>
							</div>

							<h3 class="h6">Not interested</h3>
							<p class="small text-muted mb-2">Songs and artists you don't want to be recommended (song
								menu → Not interested).</p>
							<ul id="notInterestedList" class="list-group mb-4"></ul>

							<h3 class="h6">Audio analysis</h3>
							<p class="small text-muted mb-0" id="analysisStatus">Loading...</p>
						</section>

						<!-- Scrobbling -->
						<section class="d-none" data-section="scrobbling">
							<h2 class="h4 mb-1">Scrobbling</h2>
							<p class="text-muted small mb-3">Keep a history of what you listen to. Songs are submitted
								once you listened to half of them or 4 minutes, whichever comes first. What you are
								listening to right now is shown as well.</p>
							<div id="scrobblingMessage" class="alert d-none" role="alert"></div>
							<div id="scrobblingUnavailable" class="alert alert-secondary d-none">
								Scrobbling is not set up on this server. An administrator has to set
								<code>BEATSTREAM_SECRET_KEY</code>.
							</div>
							<div id="scrobblingLoading" class="text-muted small">Loading...</div>

							<!-- ListenBrainz -->
							<div class="card mb-3 d-none" id="listenbrainzCard">
								<div class="card-body">
									<div class="d-flex justify-content-between align-items-start gap-3">
										<div>
											<h3 class="h5 card-title mb-1">ListenBrainz</h3>
											<div class="small text-muted" id="listenbrainzStatus"></div>
										</div>
										<div class="form-check form-switch d-none" id="listenbrainzEnabledGroup">
											<input class="form-check-input" type="checkbox" role="switch"
												   id="listenbrainzEnabled">
											<label class="form-check-label" for="listenbrainzEnabled">Enabled</label>
										</div>
									</div>
									<div class="alert alert-warning small mt-3 mb-0 d-none"
										 id="listenbrainzError"></div>

									<form id="listenbrainzForm" class="mt-3">
										<div class="mb-3">
											<label for="listenbrainzApiUrl" class="form-label">Server</label>
											<input type="url" class="form-control" id="listenbrainzApiUrl"
												   autocomplete="off">
											<div class="form-text" id="listenbrainzServerHelp"></div>
										</div>
										<div class="mb-3">
											<label for="listenbrainzToken" class="form-label">User token</label>
											<input type="password" class="form-control" id="listenbrainzToken"
												   autocomplete="off" required>
											<div class="form-text">Shown in your ListenBrainz settings (on
												listenbrainz.org: <a href="https://listenbrainz.org/settings/"
																	 target="_blank"
																	 rel="noopener noreferrer">Settings</a>).
											</div>
										</div>
										<div class="d-flex gap-2">
											<button type="submit" class="btn btn-primary" id="listenbrainzSubmit">
												Connect
											</button>
										</div>
									</form>
									<button type="button" class="btn btn-outline-danger d-none mt-3"
											id="listenbrainzDisconnect">Disconnect
									</button>
								</div>
							</div>

							<!-- Last.fm -->
							<div class="card mb-3 d-none" id="lastfmCard">
								<div class="card-body">
									<div class="d-flex justify-content-between align-items-start gap-3">
										<div>
											<h3 class="h5 card-title mb-1">Last.fm</h3>
											<div class="small text-muted" id="lastfmStatus"></div>
										</div>
										<div class="form-check form-switch d-none" id="lastfmEnabledGroup">
											<input class="form-check-input" type="checkbox" role="switch"
												   id="lastfmEnabled">
											<label class="form-check-label" for="lastfmEnabled">Enabled</label>
										</div>
									</div>
									<div class="alert alert-warning small mt-3 mb-0 d-none" id="lastfmError"></div>
									<div class="d-flex gap-2 mt-3">
										<button type="button" class="btn btn-primary d-none" id="lastfmConnect">Connect
											with Last.fm
										</button>
										<button type="button" class="btn btn-outline-danger d-none"
												id="lastfmDisconnect">Disconnect
										</button>
									</div>
								</div>
							</div>
						</section>

						<!-- API keys -->
						<section class="d-none" data-section="api-keys">
							<h2 class="h4 mb-1">API Keys</h2>
							<p class="text-muted small mb-3">Let other applications use BeatStream with your account.
								Anyone who has a key can act as you, so keep them secret.</p>
							<div id="apiKeyMessage" class="alert d-none mb-3 small" role="alert"></div>
							<ul id="apiKeyList" class="list-group"></ul>
							<form id="apiKeyForm" class="card card-body mt-3">
								<h3 class="h6">New API key</h3>
								<div class="form-check">
									<input class="form-check-input" type="checkbox" id="apiKeyNeverExpires">
									<label class="form-check-label" for="apiKeyNeverExpires">Never expires</label>
								</div>
								<div class="mt-2" id="apiKeyExpiresGroup" style="max-width: 240px;">
									<label class="form-label small mb-1" for="apiKeyExpiresAt">Expires on</label>
									<input type="date" class="form-control form-control-sm" id="apiKeyExpiresAt">
								</div>
								<div class="form-check mt-2 d-none" id="apiKeyAdminGroup">
									<input class="form-check-input" type="checkbox" id="apiKeyAdminAccess">
									<label class="form-check-label" for="apiKeyAdminAccess">Admin access</label>
								</div>
								<div>
									<button type="submit" class="btn btn-primary btn-sm mt-3"><i
											class="bi bi-plus-square me-2"></i>Create API Key
									</button>
								</div>
							</form>
						</section>
					</div>
				</div>
			</div>
		</main>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/account/settings.js"></script>
</body>
</html>
