<?php

require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/controller/Database.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/objects/Audio.php";
require_once $GLOBALS['PROJECT_ROOT_DIR'] . "/converter.php";

class AudioController
{
	/**
	 * Converts an uploaded lossless audio file ($_FILES entry) to FLAC and Opus and stores it.
	 *
	 * @return array{audioID: int, duration: int} duration in milliseconds
	 * @throws InvalidArgumentException if the file is missing, lossy or cannot be converted
	 */
	public static function insertAudio(array $file): array
	{
		$upload = Converter::uploadAudio($file);
		if (!$upload['success']) throw new InvalidArgumentException($upload['error']);

		$audio = new Audio(0, null, null, $upload['flac_filename'], $upload['opus_filename']);
		$flacPath = self::getFilePath($audio, AudioFormat::FLAC);

		try {
			[$bitDepth, $sampleRate] = self::probe($flacPath);

			$audioID = Database::generateID('audio', 'audioID');
			Database::execute(
				"INSERT INTO audio (audioID, bitDepth, sampleRate, flacFilename, opusFilename) VALUES (?, ?, ?, ?, ?)",
				[$audioID, $bitDepth, $sampleRate, $upload['flac_filename'], $upload['opus_filename']]
			);
		} catch (Throwable $e) {
			self::deleteFiles($audio);
			throw $e;
		}

		return ['audioID' => $audioID, 'duration' => (int)$upload['duration']];
	}

	public static function getFilePath(Audio $audio, AudioFormat $format): ?string
	{
		$fileName = $audio->getFileName($format);
		if ($fileName === null || $fileName === '') return null;
		return $GLOBALS['PROJECT_ROOT_DIR'] . "/audio/" . $format->directory() . "/" . basename($fileName);
	}

	/**
	 * @return array{0: ?int, 1: ?int} bit depth and sample rate of the first audio stream
	 */
	private static function probe(string $path): array
	{
		$output = shell_exec(sprintf(
			'ffprobe -v quiet -select_streams a:0 -show_entries stream=sample_rate,bits_per_raw_sample,bits_per_sample -of json %s',
			escapeshellarg($path)
		));
		$stream = json_decode((string)$output, true)['streams'][0] ?? [];

		$bitDepth = (int)($stream['bits_per_raw_sample'] ?? 0) ?: (int)($stream['bits_per_sample'] ?? 0);
		$sampleRate = (int)($stream['sample_rate'] ?? 0);

		return [$bitDepth ?: null, $sampleRate ?: null];
	}

	private static function deleteFiles(Audio $audio): void
	{
		foreach (AudioFormat::cases() as $format) {
			$path = self::getFilePath($audio, $format);
			if ($path !== null && is_file($path)) unlink($path);
		}
	}

	/**
	 * Deletes the audio row. Files are deleted once the surrounding transaction commits.
	 * The song referencing this audio must be deleted (or updated) first because of the foreign key.
	 */
	public static function deleteAudio(?int $audioID): void
	{
		if ($audioID === null) return;
		$audio = self::getAudio($audioID);
		if ($audio === null) return;

		if (Database::fetchOne("SELECT 1 FROM song WHERE audioID = ? LIMIT 1", [$audioID]) !== null) return;

		Database::execute("DELETE FROM audio WHERE audioID = ?", [$audioID]);
		Database::afterCommit(fn() => self::deleteFiles($audio));
	}

	public static function getAudio(int $audioID): ?Audio
	{
		$row = Database::fetchOne("SELECT * FROM audio WHERE audioID = ?", [$audioID]);
		if ($row === null) return null;

		return new Audio(
			(int)$row['audioID'],
			$row['bitDepth'] === null ? null : (int)$row['bitDepth'],
			$row['sampleRate'] === null ? null : (int)$row['sampleRate'],
			$row['flacFilename'],
			$row['opusFilename']
		);
	}
}
