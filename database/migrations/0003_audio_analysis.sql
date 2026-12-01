-- Loudness and waveform of every audio, measured from the FLAC Max file (see Converter::analyze()). Used by the
-- player for volume normalization and the waveform seek bar. NULL until the audio was analyzed: new uploads are
-- analyzed right away, older ones on their first GET /audio/{id}/analysis or by tools/analyze_audio.php.
-- loudness: integrated loudness in LUFS (EBU R128), samplePeak: highest sample in dBFS,
-- waveform: JSON array of WAVEFORM_BINS integers 0..100 (loudness of each section, relative to the loudest one).
ALTER TABLE audio
	ADD COLUMN loudness   REAL,
	ADD COLUMN samplePeak REAL,
	ADD COLUMN waveform   TEXT;
