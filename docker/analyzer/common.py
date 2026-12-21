"""Shared settings of the watcher and the analysis (see README.md)."""

import logging
import os

import psycopg

# NOTIFY channel, PHP sends to it after an upload (AudioController::notifyAnalyzer())
CHANNEL = "beatstream_analyzer"
# Stored in audio_embedding.model. Audio analyzed with another model is analyzed again.
MODEL = "discogs-effnet-bsdynamic-1"

DATA_DIR = os.environ.get("BEATSTREAM_DATA_DIR", "/srv/beatstream/data").rstrip("/")

# Audio file columns and their directories below audio/, best quality first (AudioFormat in objects/Audio.php)
AUDIO_FORMATS = [
	("flacFilename", "flac"),
	("flacNormalFilename", "flac-normal"),
	("opusFilename", "opus"),
	("opusMediumFilename", "opus-medium"),
	("opusLowFilename", "opus-low"),
]

# Audio that is referenced by a song and still needs an embedding (never analyzed, or with an older model).
# Failed analyses (error IS NOT NULL) of the current model only with retry_failed, see analyze.py --retry-failed.
PENDING_EMBEDDINGS_SQL = """
	SELECT audio.* FROM audio
	LEFT JOIN audio_embedding e ON e.audioID = audio.audioID
	WHERE (e.audioID IS NULL OR e.model <> %(model)s OR (%(retry_failed)s AND e.error IS NOT NULL))
	AND EXISTS (SELECT 1 FROM song WHERE song.audioID = audio.audioID)
"""
PENDING_FINGERPRINTS_SQL = """
	SELECT audio.* FROM audio
	WHERE audio.fingerprint IS NULL
	AND EXISTS (SELECT 1 FROM song WHERE song.audioID = audio.audioID)
"""


def setup_logging() -> None:
	logging.basicConfig(level=os.environ.get("ANALYZER_LOG_LEVEL", "INFO").upper(),
						format="%(asctime)s %(levelname)s [%(name)s] %(message)s", datefmt="%Y-%m-%d %H:%M:%S")


def connect(autocommit: bool = True) -> psycopg.Connection:
	"""Same variables as the PHP container (dbConnection.php)."""
	return psycopg.connect(
		host=os.environ.get("DB_HOST", "postgres"),
		port=int(os.environ.get("DB_PORT", "5432")),
		dbname=os.environ.get("DB_NAME", "beatstream"),
		user=os.environ.get("DB_USER", "beatstream"),
		password=os.environ.get("DB_PASSWORD", ""),
		autocommit=autocommit,
		application_name="beatstream-analyzer",
	)


def has_work(conn: psycopg.Connection) -> bool:
	"""Whether analyze.py has something to do: missing embeddings or fingerprints, or no style clusters yet."""
	row = conn.execute(
		f"""SELECT EXISTS ({PENDING_EMBEDDINGS_SQL})
			OR EXISTS ({PENDING_FINGERPRINTS_SQL})
			OR (NOT EXISTS (SELECT 1 FROM style_cluster)
				AND (SELECT COUNT(*) FROM audio_embedding WHERE embedding IS NOT NULL) >= 2)""",
		{"model": MODEL, "retry_failed": False},
	).fetchone()
	return bool(row[0])


def audio_path(row: dict) -> str | None:
	"""The best existing file of an audio row (FLAC Max if it exists)."""
	for column, directory in AUDIO_FORMATS:
		name = row.get(column.lower())
		if not name:
			continue
		path = f"{DATA_DIR}/audio/{directory}/{os.path.basename(name)}"
		if os.path.isfile(path):
			return path
	return None
