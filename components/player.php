<!-- mainStyle.css is loaded by every page in its <head> -->
<link rel="stylesheet" href="<?= $GLOBALS['PROJECT_ROOT'] ?>/playerStyle.css">
<link rel="stylesheet" href="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/icons/icons.css">

<div id="coverPanel" class="position-fixed d-none">
	<img id="playerCoverLarge" src="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/images/defaultSong.webp" alt="Song Cover"
		 loading="lazy">
</div>

<!-- Music Player -->
<div id="musicPlayer" class="fixed-bottom text-white d-none">
	<div class="container-fluid">
		<div class="row align-items-center">
			<!-- Song Info -->
			<div class="col-md-3 d-flex align-items-center">
				<img id="playerCoverSmall" src="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/images/defaultSong.webp"
					 alt="Song Cover">
				<div class="player-song-info">
					<h6 id="playerTitle">No song selected</h6>
					<small id="playerArtist" class="text">Unknown artist</small>
				</div>
				<!-- Liked Music toggle for the current song, see components/likes.js -->
				<button id="playerLikeBtn" type="button" class="btn btn-sm player-like-btn ms-2"></button>
			</div>

			<!-- Player Controls -->
			<div class="col-md-6 text-center">
				<div class="d-flex flex-column align-items-center">
					<div class="d-flex align-items-center justify-content-center mb-1 gap-3">
						<!-- Main playback controls -->
						<div class="controls d-flex align-items-center justify-content-center">
							<button id="prevBtn" class="btn btn-sm rounded-circle mx-2" title="Previous"><i
									class="bi bi-skip-backward-fill"></i></button>
							<button id="playPauseBtn" class="btn btn-sm rounded-circle mx-2" title="Play/Pause"><i
									class="bi bi-play-fill"></i></button>
							<button id="nextBtn" class="btn btn-sm rounded-circle mx-2" title="Next"><i
									class="bi bi-skip-forward-fill"></i></button>
						</div>
					</div>

					<!-- Progress Bar -->
					<div class="progress w-100">
						<div id="progressBar" class="progress-bar" role="progressbar" style="width: 0"></div>
					</div>
					<div class="d-flex justify-content-between w-100">
						<small id="currentTime">0:00</small>
						<small id="totalTime">0:00</small>
					</div>
				</div>
			</div>

			<div class="col-md-3">
				<div class="d-flex align-items-center justify-content-between">
					<!-- Left: queue, cover background toggle, player menu -->
					<div class="d-flex align-items-center">
						<button id="queueBtn" class="btn btn-sm player-icon-btn" title="Queue">
							<i class="bi bi-music-note-list"></i>
						</button>
						<!-- Shows/hides the blurred cover behind the page, see setCoverBackground() in player.js -->
						<button id="coverBgBtn" class="btn btn-sm player-icon-btn ms-1" aria-pressed="true"
								title="Hide cover background">
							<i class="bi bi-image"></i>
						</button>
						<div id="playerMenuContainer" class="song-menu-container player-menu-container ms-2"></div>
					</div>
					<!-- Right: volume + kill -->
					<div class="d-flex align-items-center gap-2">
						<i id="volumeIcon" class="bi bi-volume-up me-2"></i>
						<label for="volumeControl" class="visually-hidden">Volume</label>
						<input type="range" class="form-range" id="volumeControl" min="0" max="100" value="100">
						<button id="killPlayerBtn" class="btn btn-sm btn-outline-danger" title="Kill Player">
							<i class="bi bi-x-circle"></i>
						</button>
					</div>
				</div>
			</div>
		</div>
	</div>
	<audio id="audioPlayer"></audio>
</div>

<!-- Queue Panel (separate from music player) -->
<div id="queuePanel" class="position-fixed p-3 d-none">
	<h6 class="mb-3">Queue
		<button id="clearQueueBtn" class="btn btn-sm btn-outline-danger float-end">Clear</button>
	</h6>
	<ul id="queueList" class="list-group list-group-flush"></ul>
</div>

<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/player.js"></script>
