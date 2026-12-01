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
			$audioID = Database::generateID('audio', 'audioID');
			$columns = array_map(fn(AudioFormat $f) => $f->column(), AudioFormat::cases());
			$fileNames = array_map(fn(AudioFormat $f) => $audio->getFileName($f), AudioFormat::cases());

			Database::execute(
				"INSERT INTO audio (audioID, bitDepth, sampleRate, " . implode(", ", $columns) . ")
				VALUES (" . Database::placeholders(3 + count($columns)) . ")",
				[$audioID, $audio->getBitDepth(), $audio->getSampleRate(), ...$fileNames]
			);
			$saved = true;
		} finally {
			// Don't leave the converted files behind if saving failed
			if (!$saved) self::deleteFiles($audio);
		}

		return ['audioID' => $audioID, 'duration' => (int)$upload['duration']];
	}

	private static function deleteFiles(Audio $audio): void
	{
		foreach (AudioFormat::cases() as $format) {
			$path = self::getFilePath($audio, $format);
			if ($path !== null && is_file($path)) unlink($path);
		}
	}

	/**
	 * Path of the file stored for exactly this format (no fallback, see Audio::resolveFormat()), null if there is none.
	 */
	public static function getFilePath(Audio $audio, AudioFormat $format): ?string
	{
		$fileName = $audio->getFileName($format);
		return $fileName === null ? null : Converter::path($format, $fileName);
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

	public static function getAudio(string $audioID): ?Audio
	{
		$row = Database::fetchOne("SELECT * FROM audio WHERE audioID = ?", [$audioID]);
		return $row === null ? null : Audio::fromRow($row);
	}
}
