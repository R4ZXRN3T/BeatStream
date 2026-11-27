<?php

/**
 * Low-level audio conversion (ffmpeg / ffprobe). Only used by controller/AudioController.php,
 * which stores the result in the `audio` table. Image processing lives in controller/ImageController.php.
 */
class Converter
{
	private const ALLOWED_EXTENSIONS = [
		'wav', 'flac', 'ape', 'wv', 'tta', 'aiff', 'aif', 'au', 'snd', 'caf', 'w64', 'rf64', 'bwf', 'tak', 'als',
		'mp3', 'aac', 'm4a', 'ogg', 'oga', 'opus', 'wma', 'ac3', 'eac3', 'dts', 'amr', 'awb', 'gsm', 'qcp', 'evrc',
		'mp4', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'webm', 'ogv', '3gp', '3g2', 'asf', 'vob', 'ts', 'mts', 'm2ts',
		'ra', 'rm', 'shn', 'mlp', 'truehd', 'atrac', 'vqf', 'spx', 'mka', 'mpc', 'mp2', 'mp1', 'mpga'
	];
	public const LOSSLESS_EXTENSIONS = ['wav', 'flac', 'caf', 'aiff', 'aif', 'ape', 'wv', 'tta', 'shn', 'pcm', 'au', 'snd', 'w64', 'rf64', 'bwf', 'tak', 'als'];
	private static int $opusBitrate = 160;
	private static int $flacCompressionLevel = 5;

	/**
	 * Converts an uploaded lossless audio file ($_FILES entry) to FLAC and Opus in audio/{flac,opus}/.
	 *
	 * @return array{success: true, flac_filename: string, opus_filename: string, duration: int}|array{success: false, error: string}
	 *         duration in milliseconds
	 */
	public static function uploadAudio($file): array
	{
		$flacUploadDir = $GLOBALS['PROJECT_ROOT_DIR'] . "/audio/flac/";
		$opusUploadDir = $GLOBALS['PROJECT_ROOT_DIR'] . "/audio/opus/";

		if (!isset($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return ['success' => false, 'error' => 'No audio file provided or upload error'];

		$extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

		if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) return ['success' => false, 'error' => 'Invalid audio file format'];

		if (!in_array($extension, self::LOSSLESS_EXTENSIONS, true)) return ['success' => false, 'error' => 'Error: You are uploading a lossy audio format (' . strtoupper($extension) . '). In order to keep up our quality standard, you must upload lossless files such as FLAC or WAV.'];

		if (!is_dir($flacUploadDir)) mkdir($flacUploadDir, 0777, true);
		if (!is_dir($opusUploadDir)) mkdir($opusUploadDir, 0777, true);

		$uniqueId = bin2hex(random_bytes(12));
		$flacFileName = $uniqueId . '.flac';
		$opusFileName = $uniqueId . '.opus';
		$flacPath = $flacUploadDir . $flacFileName;
		$opusPath = $opusUploadDir . $opusFileName;

		try {
			// Get duration (seconds) using ffprobe
			$durationCmd = sprintf(
				'ffprobe -v quiet -print_format csv=p=0 -show_entries format=duration %s',
				escapeshellarg($file['tmp_name'])
			);
			$duration = (float)trim((string)shell_exec($durationCmd));

			// Convert to FLAC
			$flacCmd = sprintf(
				'ffmpeg -nostdin -i %s -vn -map 0:a -compression_level %d -map_metadata -1 %s 2>&1',
				escapeshellarg($file['tmp_name']),
				self::$flacCompressionLevel,
				escapeshellarg($flacPath)
			);
			exec($flacCmd, $flacOutput, $flacReturnCode);

			if ($flacReturnCode !== 0) {
				throw new Exception('FLAC conversion failed: ' . implode("\n", $flacOutput));
			}

			// Convert to Opus
			$opusCmd = sprintf(
				'ffmpeg -nostdin -i %s -vn -map 0:a -c:a libopus -b:a %dk -vbr on -map_metadata -1 %s 2>&1',
				escapeshellarg($file['tmp_name']),
				self::$opusBitrate,
				escapeshellarg($opusPath)
			);
			exec($opusCmd, $opusOutput, $opusReturnCode);

			if ($opusReturnCode !== 0) {
				throw new Exception('Opus conversion failed: ' . implode("\n", $opusOutput));
			}

			return [
				'success' => true,
				'flac_filename' => $flacFileName,
				'opus_filename' => $opusFileName,
				'duration' => (int)round($duration * 1000) // seconds to milliseconds
			];

		} catch (Exception $e) {
			if (file_exists($flacPath)) unlink($flacPath);
			if (file_exists($opusPath)) unlink($opusPath);

			return ['success' => false, 'error' => 'Audio conversion failed: ' . $e->getMessage()];
		}
	}
}
