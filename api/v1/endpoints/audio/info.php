<?php
Api::requireAccess();
Api::json(AudioController::getAudio(Api::param()) ?? Api::error("Audio not found", 404));
