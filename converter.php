<?php

includeObject(ObjectType::AUDIO);

/**
 * Low-level audio conversion (ffmpeg / ffprobe). Used by controller/AudioController.php, which stores the result in
 * the `audio` table. Image processing lives in controller/ImageController.php.
 *
 * Every song is stored in all AudioFormats: the upload is converted to FLAC Max once, every other format is created
 * from that file (so the upload's container or codec doesn't matter anymore).
 */
class Converter
{
	private const array ALLOWED_EXTENSIONS = [
		'wav', 'flac', 'ape', 'wv', 'tta', 'aiff', 'aif', 'au', 'snd', 'caf', 'w64', 'rf64', 'bwf', 'tak', 'als',
		'mp3', 'aac', 'm4a', 'ogg', 'oga', 'opus', 'wma', 'ac3', 'eac3', 'dts', 'amr', 'awb', 'gsm', 'qcp', 'evrc',
		'mp4', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'webm', 'ogv', '3gp', '3g2', 'asf', 'vob', 'ts', 'mts', 'm2ts',
		'ra', 'rm', 'shn', 'mlp', 'truehd', 'atrac', 'vqf', 'spx', 'mka', 'mpc', 'mp2', 'mp1', 'mpga'
	];
	public const array LOSSLESS_EXTENSIONS = ['wav', 'flac', 'caf', 'aiff', 'aif', 'ape', 'wv', 'tta', 'shn', 'pcm', 'au', 'snd', 'w64', 'rf64', 'bwf', 'tak', 'als'];
	private const int FLAC_COMPRESSION_LEVEL = 5;
	/** Limits of FLAC Normal. Originals that don't exceed them are not converted, FLAC Max is delivered instead. */
	public const int NORMAL_BIT_DEPTH = 16;
	public const int NORMAL_SAMPLE_RATE = 44100;
	/** Number of values in a waveform, the player resamples them to the width of the seek bar. */
	public const int WAVEFORM_BINS = 500;
	/** The waveform is measured on a mono downmix at this sample rate, plenty for a picture of the loudness. */
	private const int WAVEFORM_SAMPLE_RATE = 8000;
	/** Samples per block (20 ms). Blocks are combined into WAVEFORM_BINS bins at the end. */
	private const int WAVEFORM_BLOCK = 160;

	/**
	 * Converts an uploaded lossless audio file ($_FILES entry) to every AudioFormat in {DATA_DIR}/audio/.
	 *
	 * @return array{success: true, fileNames: array<string, ?string>, bitDepth: ?int, sampleRate: ?int, duration: int}|array{success: false, error: string}
	 *         fileNames: AudioFormat value => file name (FLAC Normal is null if the original is not above 16 bit / 44.1 kHz),
	 *         bitDepth and sampleRate of the original, duration in milliseconds
	 */
	public static function uploadAudio($file): array
	{
		if (!isset($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return ['success' => false, 'error' => 'No audio file provided or upload error'];

		$extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

		if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) return ['success' => false, 'error' => 'Invalid audio file format'];

		if (!in_array($extension, self::LOSSLESS_EXTENSIONS, true)) return ['success' => false, 'error' => 'Error: You are uploading a lossy audio format (' . strtoupper($extension) . '). In order to keep up our quality standard, you must upload lossless files such as FLAC or WAV.'];

		$baseName = randomHex(12);
		$flacName = $baseName . '.flac';
		$flacPath = self::path(AudioFormat::FLAC_MAX, $flacName);

		try {
			$duration = self::duration($file['tmp_name']) ?? 0.0;

			self::run(['flac' => self::command(AudioFormat::FLAC_MAX, $file['tmp_name'], $flacPath, null)]);
			[$bitDepth, $sampleRate] = self::probe($flacPath);

			$otherFormats = array_filter(AudioFormat::cases(), fn(AudioFormat $f) => $f !== AudioFormat::FLAC_MAX);
			$fileNames = [AudioFormat::FLAC_MAX->value => $flacName] + self::createFormats($flacPath, $bitDepth, $sampleRate, $otherFormats, $baseName);

			return [
				'success' => true,
				'fileNames' => $fileNames,
				'bitDepth' => $bitDepth,
				'sampleRate' => $sampleRate,
				'duration' => (int)round($duration * 1000) // seconds to milliseconds
			];
		} catch (Exception $e) {
			if (is_file($flacPath)) unlink($flacPath);
			return ['success' => false, 'error' => 'Audio conversion failed: ' . $e->getMessage()];
		}
	}

	/** Absolute path of a stored audio file. Creates the format's directory if needed. */
	public static function path(AudioFormat $format, string $fileName): string
	{
		$directory = $GLOBALS['DATA_DIR'] . "/audio/" . $format->directory();
		if (!is_dir($directory)) mkdir($directory, 0777, true);
		return $directory . "/" . basename($fileName);
	}

	/**
	 * Runs the commands at the same time and waits for all of them.
	 * @param array<string, string[]> $commands name => arguments
	 * @throws RuntimeException naming every failed command
	 */
	private static function run(array $commands): void
	{
		$processes = [];
		foreach ($commands as $name => $command) {
			$process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
			if ($process === false) throw new RuntimeException("Could not start the $name conversion");
			fclose($pipes[0]);
			$processes[$name] = [$process, $pipes];
		}

		// -v error keeps the output small, so the pipes don't fill up while another process is read first
		$errors = [];
		foreach ($processes as $name => [$process, $pipes]) {
			$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			if (proc_close($process) !== 0) $errors[] = "$name conversion failed: " . trim($output);
		}

		if ($errors !== []) throw new RuntimeException(implode("\n", $errors));
	}

	/**
	 * ffmpeg arguments converting $source to $format. $sampleRate is the source's, only needed for FLAC Normal.
	 * @return string[]
	 */
	private static function command(AudioFormat $format, string $source, string $target, ?int $sampleRate): array
	{
		$command = ['ffmpeg', '-nostdin', '-nostats', '-v', 'error', '-i', $source, '-vn', '-map', '0:a:0', '-map_metadata', '-1'];

		if ($format->isLossless()) {
			array_push($command, '-c:a', 'flac', '-compression_level', (string)self::FLAC_COMPRESSION_LEVEL);
		}
		if ($format === AudioFormat::FLAC_NORMAL) {
			// High quality resampler (only down, never up) and triangular dither for the reduction to 16 bit
			$filter = 'aresample=resampler=soxr:precision=28:dither_method=triangular:osf=s16';
			if (($sampleRate ?? 0) > self::NORMAL_SAMPLE_RATE) $filter .= ':osr=' . self::NORMAL_SAMPLE_RATE;
			array_push($command, '-af', $filter, '-sample_fmt', 's16');
		}
		if (!$format->isLossless()) {
			array_push($command, '-c:a', 'libopus', '-b:a', $format->opusBitrate() . 'k', '-vbr', 'on');
		}

		$command[] = $target;
		return $command;
	}

	/**
	 * @return array{0: ?int, 1: ?int} bit depth and sample rate of the first audio stream
	 */
	public static function probe(string $path): array
	{
		$output = $path
				|> escapeshellarg(...)
				|> (fn($x) => sprintf('ffprobe -v quiet -select_streams a:0 -show_entries stream=sample_rate,bits_per_raw_sample,bits_per_sample -of json %s', $x))
				|> shell_exec(...);
		$stream = json_decode((string)$output, true)['streams'][0] ?? [];

		$bitDepth = (int)($stream['bits_per_raw_sample'] ?? 0) ?: (int)($stream['bits_per_sample'] ?? 0);
		$sampleRate = (int)($stream['sample_rate'] ?? 0);

		return [$bitDepth ?: null, $sampleRate ?: null];
	}

	/**
	 * Creates the given formats from a FLAC Max file, all at the same time.
	 *
	 * @param AudioFormat[] $formats FLAC Max itself is not allowed
	 * @param string $baseName file name without extension, must not be used by existing files of these formats
	 * @return array<string, ?string> AudioFormat value => new file name. FLAC Normal is null (and not created) if the
	 *         source is not above 16 bit / 44.1 kHz, see needsNormalFlac().
	 * @throws RuntimeException if a conversion fails. Files created by this call are deleted again.
	 */
	public static function createFormats(string $flacPath, ?int $bitDepth, ?int $sampleRate, array $formats, string $baseName): array
	{
		$fileNames = [];
		$commands = [];
		foreach ($formats as $format) {
			if ($format === AudioFormat::FLAC_MAX) throw new InvalidArgumentException("FLAC Max is the source, it can't be created from itself");
			if ($format === AudioFormat::FLAC_NORMAL && !self::needsNormalFlac($bitDepth, $sampleRate)) {
				$fileNames[$format->value] = null;
				continue;
			}

			$fileName = $baseName . '.' . $format->extension();
			$fileNames[$format->value] = $fileName;
			$commands[$format->value] = self::command($format, $flacPath, self::path($format, $fileName), $sampleRate);
		}

		try {
			self::run($commands);
		} catch (RuntimeException $e) {
			foreach ($fileNames as $value => $fileName) {
				$path = $fileName === null ? null : self::path(AudioFormat::from($value), $fileName);
				if ($path !== null && is_file($path)) unlink($path);
			}
			throw $e;
		}
		return $fileNames;
	}

	/** Whether FLAC Normal needs its own file, i.e. the original is above 16 bit or 44.1 kHz. */
	public static function needsNormalFlac(?int $bitDepth, ?int $sampleRate): bool
	{
		return ($bitDepth ?? 0) > self::NORMAL_BIT_DEPTH || ($sampleRate ?? 0) > self::NORMAL_SAMPLE_RATE;
	}

	/**
	 * Measures the loudness (EBU R128) and the waveform of an audio file in a single ffmpeg run.
	 *
	 * @return array{loudness: ?float, samplePeak: ?float, waveform: int[]} loudness: integrated loudness in LUFS,
	 *         samplePeak: highest sample in dBFS (null if not reported), waveform: WAVEFORM_BINS values 0..100, the
	 *         RMS of each section relative to the loudest section
	 * @throws RuntimeException if ffmpeg fails
	 */
	public static function analyze(string $path): array
	{
		// Branch a: loudness scanner, its summary goes to stderr. Branch b: mono 16 bit PCM for the waveform on stdout.
		$filter = '[0:a:0]asplit=2[a][b];[a]ebur128=peak=sample,anullsink;'
			. '[b]aresample=' . self::WAVEFORM_SAMPLE_RATE . ',aformat=sample_fmts=s16:channel_layouts=mono[w]';
		$command = ['ffmpeg', '-nostdin', '-nostats', '-hide_banner', '-v', 'info', '-i', $path, '-vn',
			'-filter_complex', $filter, '-map', '[w]', '-f', 's16le', '-'];

		// stderr goes to a file, so it can't fill up its pipe while stdout is read
		$errorFile = tmpfile();
		if ($errorFile === false) throw new RuntimeException("Could not create a temporary file");
		$process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $errorFile], $pipes);
		if ($process === false) throw new RuntimeException("Could not start the audio analysis");
		fclose($pipes[0]);

		/** @var float[] $blocks mean square of each block */
		$blocks = [];
		$sum = 0.0;
		$count = 0;
		$rest = '';
		while (!feof($pipes[1])) {
			$chunk = fread($pipes[1], 65536);
			if ($chunk === false || $chunk === '') continue;
			$chunk = $rest . $chunk;
			// Keep an odd trailing byte for the next chunk
			$usable = strlen($chunk) & ~1;
			$rest = substr($chunk, $usable);
			if ($usable === 0) continue;
			foreach (unpack('s*', substr($chunk, 0, $usable)) as $sample) {
				$sum += $sample * $sample;
				if (++$count === self::WAVEFORM_BLOCK) {
					$blocks[] = $sum / self::WAVEFORM_BLOCK;
					$sum = 0.0;
					$count = 0;
				}
			}
		}
		if ($count > 0) $blocks[] = $sum / $count;
		fclose($pipes[1]);
		$exitCode = proc_close($process);

		rewind($errorFile);
		$log = (string)stream_get_contents($errorFile);
		fclose($errorFile);
		if ($exitCode !== 0) throw new RuntimeException("Audio analysis failed: " . trim(substr($log, -2000)));

		// The summary is printed last: "Integrated loudness: I: -8.9 LUFS ... Sample peak: Peak: 0.0 dBFS"
		$summaryStart = strrpos($log, 'Summary:');
		$summary = $summaryStart === false ? $log : substr($log, $summaryStart);
		$loudness = preg_match('/\bI:\s*(-?[\d.]+|-inf)\s*LUFS/', $summary, $m) ? self::decibels($m[1]) : null;
		$samplePeak = preg_match('/\bPeak:\s*(-?[\d.]+|-inf)\s*dBFS/', $summary, $m) ? self::decibels($m[1]) : null;

		return ['loudness' => $loudness, 'samplePeak' => $samplePeak, 'waveform' => self::waveformBins($blocks)];
	}

	/** Seconds from the start that the fingerprint covers, the same in docker/analyzer/analyze.py. */
	public const int FINGERPRINT_SECONDS = 120;

	/**
	 * Chromaprint fingerprint (fpcalc -raw) of the first FINGERPRINT_SECONDS: the 32 bit values packed little-endian
	 * and base64 encoded, '' if the file can't be fingerprinted (e.g. too short). Null if fpcalc is not installed, then
	 * the analyzer (docker/analyzer) computes it later.
	 */
	public static function fingerprint(string $path): ?string
	{
		$result = self::capture(['fpcalc', '-raw', '-plain', '-length', (string)self::FINGERPRINT_SECONDS, $path]);
		if ($result === null) return null;
		[$exitCode, $output, $errors] = $result;
		// 127: command not found (proc_open runs it without a shell, so this only happens through wrappers)
		if ($exitCode === 127 || str_contains($errors, 'not found')) return null;
		if ($exitCode !== 0) {
			error_log("fpcalc failed for $path: " . trim($errors));
			return '';
		}

		$values = array_filter(array_map('trim', explode(',', trim($output))), fn(string $value) => $value !== '');
		if ($values === []) return '';
		return base64_encode(pack('V*', ...array_map(intval(...), $values)));
	}

	/** qualityCheck(): ultrasonic levels below this (dBFS) mean there is no content above 25 kHz. */
	public const float ULTRASONIC_SILENCE = -100.0;

	/** Duration in seconds (ffprobe), null if unknown. */
	public static function duration(string $path): ?float
	{
		$output = shell_exec(sprintf('ffprobe -v quiet -print_format csv=p=0 -show_entries format=duration %s', escapeshellarg($path)));
		$duration = (float)trim((string)$output);
		return $duration > 0 ? $duration : null;
	}

	/**
	 * Checks whether a high resolution file really is one, for the duplicate dialog of uploads:
	 *  - effectiveBitDepth: bits actually used (a 24 bit file made from a 16 bit one only uses 16)
	 *  - ultrasonicLevel: level of everything above 25 kHz in dBFS (only above 48 kHz sample rate). Below
	 *    ULTRASONIC_SILENCE there is nothing up there, so the file was probably made from a 44.1/48 kHz one. Measured:
	 *    a real 24/96 recording -69 dB, the same song resampled from 16/44.1 to 24/96 -107 dB.
	 * Values are null if they could not be measured.
	 * @return array{effectiveBitDepth: ?int, ultrasonicLevel: ?float}
	 */
	public static function qualityCheck(string $path, ?int $sampleRate): array
	{
		$bits = 'astats=measure_perchannel=none:measure_overall=Bit_depth';
		if (($sampleRate ?? 0) > 48000) {
			// Branch a: bits in use. Branch b: a steep (linear phase FIR) high pass at 25 kHz, above what resamplers
			// leave behind just over 22 kHz, then its level.
			$filter = "[0:a:0]asplit=2[a][b];[a]$bits,anullsink;"
				. "[b]firequalizer=gain='if(lt(f,25000),-200,0)':delay=0.02,astats=measure_perchannel=none:measure_overall=RMS_level[out]";
		} else {
			$filter = "[0:a:0]{$bits}[out]";
		}
		$log = self::capture(['ffmpeg', '-nostdin', '-nostats', '-hide_banner', '-v', 'info', '-i', $path, '-vn',
			'-filter_complex', $filter, '-map', '[out]', '-f', 'null', '-'])[2] ?? '';

		// "Bit depth: 16/24" (used/format), "RMS level dB: -123.4"
		$bitDepth = preg_match('/Bit depth:\s*(\d+)/', $log, $m) ? (int)$m[1] : null;
		$level = null;
		if (preg_match('/RMS level dB:\s*(-?[\d.]+|-inf)/', $log, $m)) $level = $m[1] === '-inf' ? -200.0 : (float)$m[1];
		return ['effectiveBitDepth' => $bitDepth, 'ultrasonicLevel' => $level];
	}

	/**
	 * Runs a command and waits for it. Only for commands with little output: stdout is read to the end before stderr,
	 * so a full stderr pipe would block the command.
	 * @return ?array{0: int, 1: string, 2: string} exit code, stdout and stderr, null if it could not be started
	 */
	private static function capture(array $command): ?array
	{
		$process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		if ($process === false) return null;
		fclose($pipes[0]);
		$output = (string)stream_get_contents($pipes[1]);
		$errors = (string)stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		return [proc_close($process), $output, $errors];
	}

	/** "-inf" (digital silence) is stored as -70, the lowest loudness EBU R128 measures. */
	private static function decibels(string $value): float
	{
		return $value === '-inf' ? -70.0 : max(-70.0, (float)$value);
	}

	/**
	 * Combines the blocks into WAVEFORM_BINS bins (RMS), scaled so the loudest bin is 100.
	 * @param float[] $blocks mean square of each block
	 * @return int[]
	 */
	private static function waveformBins(array $blocks): array
	{
		$blockCount = count($blocks);
		if ($blockCount === 0) return [];

		$bins = [];
		for ($i = 0; $i < self::WAVEFORM_BINS; $i++) {
			// Short files have fewer blocks than bins, then a block is used for several bins
			$from = intdiv($i * $blockCount, self::WAVEFORM_BINS);
			$to = max($from + 1, intdiv(($i + 1) * $blockCount, self::WAVEFORM_BINS));
			$bins[] = sqrt(array_sum(array_slice($blocks, $from, $to - $from)) / ($to - $from));
		}

		$max = max($bins);
		return array_map(fn(float $rms) => $max > 0 ? (int)round($rms / $max * 100) : 0, $bins);
	}
}
