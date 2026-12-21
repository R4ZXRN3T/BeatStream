<!-- mainStyle.css is loaded by every page in its <head> -->
<link rel="stylesheet" href="<?= $GLOBALS['PROJECT_ROOT'] ?>/playerStyle.css">
<link rel="stylesheet" href="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/icons/icons.css">

<div id="coverPanel" class="position-fixed d-none">
	<img id="playerCoverLarge" src="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/images/defaultSong.svg" alt="Song Cover"
		 loading="lazy">
</div>

<!-- Music Player -->
<div id="musicPlayer" class="fixed-bottom text-white d-none">
	<!-- Spectrum behind the controls, see components/spectrum.js -->
	<canvas id="playerSpectrum" class="d-none" aria-hidden="true"></canvas>
	<div class="container-fluid">
		<div class="row align-items-center">
			<!-- Song Info -->
			<div class="col-md-3 d-flex align-items-center">
				<img id="playerCoverSmall" src="<?= $GLOBALS['PROJECT_ROOT'] ?>/assets/images/defaultSong.svg"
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
							<button id="shuffleBtn" class="btn btn-sm rounded-circle mx-1 me-2" title="Enable shuffle"
									aria-pressed="false"><i
									class="bi bi-shuffle"></i></button>
							<button id="prevBtn" class="btn btn-sm rounded-circle mx-2" title="Previous"><i
									class="bi bi-skip-backward-fill"></i></button>
							<button id="playPauseBtn" class="btn btn-sm rounded-circle mx-2" title="Play/Pause"><i
									class="bi bi-play-fill"></i></button>
							<button id="nextBtn" class="btn btn-sm rounded-circle mx-2" title="Next"><i
									class="bi bi-skip-forward-fill"></i></button>
							<button id="repeatBtn" class="btn btn-sm rounded-circle mx-1 me-2" title="Enable repeat"
									aria-pressed="false"><i
									class="bi bi-repeat"></i></button>
						</div>
					</div>

					<!-- Times beside the waveform seek bar (see components/waveformSeekbar.js), keeps the player thin -->
					<div class="d-flex align-items-center w-100 gap-2">
						<small id="currentTime">0:00</small>
						<div id="waveformSeek" class="waveform-seek flex-grow-1" role="slider" tabindex="0"
							 aria-label="Seek" aria-valuemin="0" aria-valuemax="0" aria-valuenow="0">
							<canvas></canvas>
							<div class="waveform-tooltip" aria-hidden="true"></div>
						</div>
						<small id="totalTime">0:00</small>
					</div>
				</div>
			</div>

			<div class="col-md-3">
				<div class="d-flex align-items-center justify-content-between">
					<!-- Left: queue, cover background and spectrum toggles, player menu -->
					<div class="d-flex align-items-center">
						<button id="queueBtn" class="btn btn-sm player-icon-btn" title="Queue">
							<i class="bi bi-music-note-list"></i>
						</button>
						<!-- Shows/hides the blurred cover behind the page, see applyCoverBackground() in player.js -->
						<button id="coverBgBtn" class="btn btn-sm player-icon-btn ms-1" aria-pressed="true"
								title="Hide cover background">
							<i class="bi bi-image"></i>
						</button>
						<!-- Shows/hides the spectrum behind the player, see components/spectrum.js -->
						<button id="spectrumBtn" class="btn btn-sm player-icon-btn ms-1" aria-pressed="true"
								title="Hide spectrum">
							<i class="bi bi-spectrum"></i>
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
	<!-- The title shows where the queue came from, e.g. a mix (MusicPlayer.queueSource in player.js) -->
	<h6 class="mb-3"><span id="queueTitle">Queue</span>
		<button id="clearQueueBtn" class="btn btn-sm btn-outline-danger float-end">Clear</button>
	</h6>
	<ul id="queueList" class="list-group list-group-flush"></ul>
</div>

<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/audioEngine.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/spectrum.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/waveformSeekbar.js"></script>
<script src="<?= $GLOBALS['PROJECT_ROOT'] ?>/components/player.js"></script>
