<?php

includeController(ControllerType::DATABASE);
includeObject(ObjectType::AUDIO);
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/converter.php";

class AudioController
{
	/**
	 * Converts an uploaded lossless audio file ($_FILES entry) to every AudioFormat and stores it.
	 *
	 * @return array{audioID: string, duration: int} duration in milliseconds
	 * @throws InvalidArgumentException if the file is missing, lossy or cannot be converted
	 */
	public static function insertAudio(array $file): array
	{
		$upload = Converter::uploadAudio($file);
		if (!$upload['success']) throw new InvalidArgumentException($upload['error']);

		$audio = new Audio('', $upload['bitDepth'], $upload['sampleRate'], $upload['fileNames']);

		$saved = false;
		try {
			// A failed analysis doesn't stop the upload, it is retried by getAnalysis()
			$analysis = ['loudness' => null, 'samplePeak' => null, 'waveform' => null];
			$flacPath = self::getFilePath($audio, AudioFormat::FLAC_MAX);
			try {
				$analysis = Converter::analyze($flacPath);
				$analysis['waveform'] = json_encode($analysis['waveform']);
			} catch (RuntimeException $e) {
				error_log("Audio analysis of the upload failed: " . $e->getMessage());
			}
			// Null (fpcalc missing) is filled in by the analyzer later
			$fingerprint = Converter::fingerprint($flacPath);

			$audioID = Database::generateID('audio', 'audioID');
			$columns = array_map(fn(AudioFormat $f) => $f->column(), AudioFormat::cases());
			$fileNames = array_map(fn(AudioFormat $f) => $audio->getFileName($f), AudioFormat::cases());

			Database::execute(
				"INSERT INTO audio (audioID, bitDepth, sampleRate, loudness, samplePeak, waveform, fingerprint, " . implode(", ", $columns) . ")
				VALUES (" . Database::placeholders(7 + count($columns)) . ")",
				[$audioID, $audio->getBitDepth(), $audio->getSampleRate(), $analysis['loudness'], $analysis['samplePeak'], $analysis['waveform'],
					$fingerprint, ...$fileNames]
			);
			$saved = true;
		} finally {
			// Don't leave the converted files behind if saving failed
			if (!$saved) self::deleteFiles($audio);
		}

		return ['audioID' => $audioID, 'duration' => (int)$upload['duration']];
	}

	/**
	 * Measures and stores loudness and waveform of the audio, see Converter::analyze(). Uses FLAC Max, or another
	 * format if that file is missing.
	 * @throws RuntimeException if there is no file or the analysis fails
	 */
	public static function analyze(Audio $audio): AudioAnalysis
	{
		$path = null;
		foreach (AudioFormat::cases() as $format) {
			$candidate = self::getFilePath($audio, $format);
			if ($candidate !== null && is_file($candidate)) {
				$path = $candidate;
				break;
			}
		}
		if ($path === null) throw new RuntimeException("Audio {$audio->getAudioID()} has no file to analyze");

		$result = Converter::analyze($path);
		Database::execute(
			"UPDATE audio SET loudness = ?, samplePeak = ?, waveform = ? WHERE audioID = ?",
			[$result['loudness'], $result['samplePeak'], json_encode($result['waveform']), $audio->getAudioID()]
		);
		return new AudioAnalysis($audio->getAudioID(), $result['loudness'], $result['samplePeak'], $result['waveform']);
	}

	/**
	 * Path of the file stored for exactly this format (no fallback, see Audio::resolveFormat()), null if there is none.
	 */
	public static function getFilePath(Audio $audio, AudioFormat $format): ?string
	{
		$fileName = $audio->getFileName($format);
		return $fileName === null ? null : Converter::path($format, $fileName);
	}

	private static function deleteFiles(Audio $audio): void
	{
		foreach (AudioFormat::cases() as $format) {
			$path = self::getFilePath($audio, $format);
			if ($path !== null && is_file($path)) unlink($path);
		}
	}

	/**
	 * (Re)creates the given formats from the FLAC Max file and stores them. Replaced files are deleted after the update.
	 *
	 * @param AudioFormat[] $formats every format except FLAC Max
	 * @return Audio the updated audio
	 * @throws RuntimeException|Throwable if the FLAC Max file is missing or a conversion fails
	 */
	public static function regenerateFormats(Audio $audio, array $formats): Audio
	{
		$flacPath = self::getFilePath($audio, AudioFormat::FLAC_MAX);
		if ($flacPath === null || !is_file($flacPath)) throw new RuntimeException("FLAC file of audio {$audio->getAudioID()} is missing");

		[$bitDepth, $sampleRate] = Converter::probe($flacPath);
		$bitDepth ??= $audio->getBitDepth();
		$sampleRate ??= $audio->getSampleRate();

		// A new base name, so the new files never overwrite the ones that are still being delivered
		$newFileNames = Converter::createFormats($flacPath, $bitDepth, $sampleRate, $formats, randomHex(12));

		$fileNames = [];
		foreach (AudioFormat::cases() as $format) {
			$fileNames[$format->value] = array_key_exists($format->value, $newFileNames) ? $newFileNames[$format->value] : $audio->getFileName($format);
		}
		$updated = new Audio($audio->getAudioID(), $bitDepth, $sampleRate, $fileNames);

		$assignments = implode(", ", array_map(fn(string $value) => AudioFormat::from($value)->column() . " = ?", array_keys($newFileNames)));
		try {
			Database::execute(
				"UPDATE audio SET bitDepth = ?, sampleRate = ?, $assignments WHERE audioID = ?",
				[$bitDepth, $sampleRate, ...array_values($newFileNames), $audio->getAudioID()]
			);
		} catch (Throwable $e) {
			self::deleteFiles(new Audio('', null, null, array_filter($newFileNames)));
			throw $e;
		}

		// Delete the replaced files (unless a format kept its file name)
		$replaced = [];
		foreach (array_keys($newFileNames) as $value) {
			$old = $audio->getFileName(AudioFormat::from($value));
			if ($old !== null && $old !== $newFileNames[$value]) $replaced[$value] = $old;
		}
		Database::afterCommit(fn() => self::deleteFiles(new Audio('', null, null, $replaced)));

		return $updated;
	}

	/**
	 * Deletes the audio row. Files are deleted once the surrounding transaction commits.
	 * The song referencing this audio must be deleted (or updated) first because of the foreign key.
	 */
	public static function deleteAudio(?string $audioID): void
	{
		if ($audioID === null) return;
		$audio = self::getAudio($audioID);
		if ($audio === null) return;

		if (Database::fetchOne("SELECT 1 FROM song WHERE audioID = ? LIMIT 1", [$audioID]) !== null) return;

		Database::execute("DELETE FROM audio WHERE audioID = ?", [$audioID]);
		Database::afterCommit(fn() => self::deleteFiles($audio));
	}

	// ---------------------------------------------------------------------------------------------------------- duplicates

	/**
	 * Fingerprints at least this similar (1 - bit error rate) count as the same recording. Measured: the same song as
	 * Opus 32 kbps >= 0.95, different songs about 0.51 (at most 0.58), two mixes of one track sharing most of the
	 * audio 0.90. So remasters are found too, and the user decides (the dialog shows the similarity).
	 */
	public const float DUPLICATE_SIMILARITY = 0.8;
	/** Candidates without fingerprint (uploaded before they existed) are fingerprinted on the fly, at most this many. */
	private const int MAX_LAZY_FINGERPRINTS = 20;
	/** NOTIFY channel of the analyzer, the same as CHANNEL in docker/analyzer/common.py. */
	private const string ANALYZER_CHANNEL = 'beatstream_analyzer';

	/**
	 * Songs whose audio is the same recording as the uploaded file ($_FILES entry), e.g. the same song in another
	 * quality, and what is known about the quality of the upload (see Converter::qualityCheck()).
	 * @return array{upload: array{bitDepth: ?int, sampleRate: ?int, duration: ?int, effectiveBitDepth: ?int, ultrasonicLevel: ?float},
	 *     duplicates: list<array{song: Song, similarity: float}>}
	 */
	public static function findUploadDuplicates(array $file): array
	{
		$path = $file['tmp_name'];
		[$bitDepth, $sampleRate] = Converter::probe($path);
		$duration = Converter::duration($path);
		$durationMs = $duration === null ? null : (int)round($duration * 1000);
		$upload = ['bitDepth' => $bitDepth, 'sampleRate' => $sampleRate, 'duration' => $durationMs];

		$fingerprint = Converter::fingerprint($path);
		$duplicates = $fingerprint === null || $fingerprint === '' || $durationMs === null ? [] : self::findDuplicates($fingerprint, $durationMs);
		if ($duplicates !== []) $upload += Converter::qualityCheck($path, $sampleRate);

		includeController(ControllerType::SONG_CONTROLLER);
		$songs = [];
		foreach (SongController::hydrate(array_keys($duplicates)) as $song) {
			$songs[] = ['song' => $song, 'similarity' => round($duplicates[$song->getSongID()], 3)];
		}
		return ['upload' => $upload, 'duplicates' => $songs];
	}

	/**
	 * Songs of about the same length whose fingerprint matches (similarity >= DUPLICATE_SIMILARITY), best first.
	 * @param string $fingerprint see Converter::fingerprint()
	 * @return array<string, float> songID => similarity
	 */
	public static function findDuplicates(string $fingerprint, int $durationMs): array
	{
		$values = self::decodeFingerprint($fingerprint);
		if (count($values) < 30) return [];

		// Another version may have a bit more silence or a longer fade out
		$tolerance = max(10_000, (int)($durationMs * 0.05));
		$rows = Database::fetchAll("
			SELECT song.songID, audio.* FROM song
			JOIN audio ON audio.audioID = song.audioID
			WHERE song.songLength BETWEEN ? AND ?", [$durationMs - $tolerance, $durationMs + $tolerance]);

		$matches = [];
		$computed = 0;
		foreach ($rows as $row) {
			$other = $row['fingerprint'];
			if ($other === null && $computed < self::MAX_LAZY_FINGERPRINTS) {
				$audio = Audio::fromRow($row);
				$path = self::getFilePath($audio, AudioFormat::FLAC_MAX);
				if ($path !== null && is_file($path)) {
					$other = Converter::fingerprint($path);
					$computed++;
					if ($other !== null) Database::execute("UPDATE audio SET fingerprint = ? WHERE audioID = ?", [$other, $audio->getAudioID()]);
				}
			}
			if ($other === null || $other === '') continue;

			$similarity = self::fingerprintSimilarity($values, self::decodeFingerprint($other));
			if ($similarity >= self::DUPLICATE_SIMILARITY) $matches[(string)$row['songID']] = $similarity;
		}
		arsort($matches);
		return $matches;
	}

	/** @return int[] the fingerprint's 32 bit values */
	private static function decodeFingerprint(string $fingerprint): array
	{
		$binary = base64_decode($fingerprint, true);
		if ($binary === false || $binary === '' || strlen($binary) % 4 !== 0) return [];
		return array_values(unpack('V*', $binary));
	}

	/**
	 * 1 - bit error rate of two fingerprints at their best alignment (another version may start a bit earlier or
	 * later). The alignment is found by voting: equal values at position i and j vote for the offset j - i.
	 * @param int[] $a
	 * @param int[] $b
	 */
	public static function fingerprintSimilarity(array $a, array $b): float
	{
		$positions = [];
		foreach ($b as $j => $value) {
			// Silence repeats the same value, it says nothing about the alignment
			if (count($positions[$value] ?? []) < 4) $positions[$value][] = $j;
		}
		$votes = [];
		foreach ($a as $i => $value) {
			foreach ($positions[$value] ?? [] as $j) $votes[$j - $i] = ($votes[$j - $i] ?? 0) + 1;
		}
		arsort($votes);
		$offsets = array_unique([0, ...array_slice(array_keys($votes), 0, 3)]);

		$best = 0.0;
		$countB = count($b);
		foreach ($offsets as $offset) {
			$errors = 0;
			$compared = 0;
			foreach ($a as $i => $value) {
				$j = $i + $offset;
				if ($j < 0 || $j >= $countB) continue;
				$errors += self::popcount($value ^ $b[$j]);
				$compared++;
			}
			// At least about 4 seconds overlap
			if ($compared < 30) continue;
			$best = max($best, 1 - $errors / (32 * $compared));
		}
		return $best;
	}

	/** Number of set bits of a 32 bit value. */
	private static function popcount(int $value): int
	{
		$value -= ($value >> 1) & 0x55555555;
		$value = ($value & 0x33333333) + (($value >> 2) & 0x33333333);
		return ((($value + ($value >> 4)) & 0x0F0F0F0F) * 0x01010101 & 0xFFFFFFFF) >> 24;
	}

	/**
	 * Tells the analyzer (docker/analyzer) that there is new audio to analyze. Inside a transaction, the notification
	 * is only sent when it commits. Without a running analyzer nothing happens.
	 */
	public static function notifyAnalyzer(): void
	{
		Database::execute("SELECT pg_notify(?, '')", [self::ANALYZER_CHANNEL]);
	}

	public static function getAudio(string $audioID): ?Audio
	{
		$row = Database::fetchOne("SELECT * FROM audio WHERE audioID = ?", [$audioID]);
		return $row === null ? null : Audio::fromRow($row);
	}

	/**
	 * Loudness and waveform of the audio. Audio that was not analyzed yet (uploaded before the analysis existed) is
	 * analyzed now, which takes about a second per 5 minutes of audio. Null if the audio doesn't exist.
	 * @throws RuntimeException if the analysis fails (e.g. the files are missing)
	 */
	public static function getAnalysis(string $audioID): ?AudioAnalysis
	{
		$row = Database::fetchOne("SELECT * FROM audio WHERE audioID = ?", [$audioID]);
		if ($row === null) return null;
		return AudioAnalysis::fromRow($row) ?? self::analyze(Audio::fromRow($row));
	}
}
