"""
Analyzes everything that is pending, then exits (started by watcher.py, can also be run by hand, see README.md):

 1. Chromaprint fingerprints of audio uploaded before they existed (fpcalc, the same tool PHP uses for new uploads)
 2. Embeddings and style probabilities (Discogs-EffNet), one song at a time
 3. If songs were analyzed: the style clusters of the whole library, and every user's taste is marked for
    recalculation (users.tasteUpdatedAt = NULL, see RecommendationController)

Options:
  --retry-failed   also analyze audio whose analysis failed before
  --all            analyze every audio again (e.g. to test the speed)
  --recluster      only rebuild the style clusters
"""

import base64
import itertools
import json
import logging
import math
import os
import struct
import subprocess
import sys
import time

import numpy as np
from psycopg.rows import dict_row

from common import MODEL, PENDING_EMBEDDINGS_SQL, PENDING_FINGERPRINTS_SQL, audio_path, connect, setup_logging

MODEL_DIR = os.environ.get("ANALYZER_MODEL_DIR", os.path.join(os.path.dirname(__file__), "models"))
THREADS = max(1, int(os.environ.get("ANALYZER_THREADS", "4")))
# Patches per model run. Larger batches are not faster on a CPU, but need much more memory (64: ~500 MB, 16: ~350 MB)
BATCH_SIZE = 16
# Longer files (e.g. DJ mixes) are only analyzed up to this point, which keeps the memory bounded
MAX_SECONDS = 20 * 60
# Model input, see https://essentia.upf.edu/models.html#discogs-effnet: mel spectrogram (96 bands) of 16 kHz audio
# with 512 sample frames and a hop of 256, in patches of 128 frames (about 2 s) every 62 frames (about 1 s)
SAMPLE_RATE = 16000
FRAME_SIZE = 512
HOP_SIZE = 256
PATCH_FRAMES = 128
PATCH_HOP = 62
# Style clusters: about one per CLUSTER_SONGS songs, between 1 and MAX_CLUSTERS
CLUSTER_SONGS = 4
MAX_CLUSTERS = 24
# Fingerprint of the first 120 seconds, the same as AudioController::fingerprint()
FINGERPRINT_SECONDS = 120
# Advisory lock key, only one analysis runs at a time (several watchers, or one started by hand)
LOCK_KEY = 4_242_017_032

log = logging.getLogger("analyze")


class Model:
	"""Discogs-EffNet (ONNX) and the mel spectrogram of Essentia, loaded on first use."""

	def __init__(self):
		import essentia
		essentia.log.infoActive = False
		essentia.log.warningActive = False
		import essentia.standard as es
		# ONNX Runtime's Linux builds contain Microsoft telemetry. The image sets ORT_DISABLE_TELEMETRY too, this also
		# covers running the script outside of it.
		os.environ.setdefault("ORT_DISABLE_TELEMETRY", "1")
		import onnxruntime as ort
		ort.disable_telemetry_events()

		options = ort.SessionOptions()
		options.intra_op_num_threads = THREADS
		options.inter_op_num_threads = 1
		# The arena keeps the memory of the largest batch forever
		options.enable_cpu_mem_arena = False
		self.session = ort.InferenceSession(os.path.join(MODEL_DIR, f"{MODEL}.onnx"), options, providers=["CPUExecutionProvider"])
		self.es = es
		self.mel = es.TensorflowInputMusiCNN()

	def analyze(self, path: str) -> tuple[np.ndarray, np.ndarray]:
		"""Embedding (normalized to length 1) and style probabilities, averaged over the song."""
		audio = self.es.MonoLoader(filename=path, sampleRate=SAMPLE_RATE, resampleQuality=4)()
		audio = audio[:MAX_SECONDS * SAMPLE_RATE]
		if len(audio) < SAMPLE_RATE:
			raise ValueError("The audio is shorter than one second")
		# Songs shorter than one patch are padded with silence
		minimum = (PATCH_FRAMES + 1) * HOP_SIZE
		if len(audio) < minimum:
			audio = np.concatenate([audio, np.zeros(minimum - len(audio), dtype=np.float32)])

		frames = np.array([self.mel(frame) for frame in self.es.FrameGenerator(audio, frameSize=FRAME_SIZE, hopSize=HOP_SIZE)],
						  dtype=np.float32)
		del audio
		starts = range(0, len(frames) - PATCH_FRAMES + 1, PATCH_HOP)

		embeddings = []
		styles = []
		for i in range(0, len(starts), BATCH_SIZE):
			batch = np.stack([frames[start:start + PATCH_FRAMES] for start in starts[i:i + BATCH_SIZE]])
			activations, batch_embeddings = self.session.run(["activations", "embeddings"], {"melspectrogram": batch})
			styles.append(activations)
			embeddings.append(batch_embeddings)

		embedding = np.concatenate(embeddings).mean(axis=0)
		norm = float(np.linalg.norm(embedding))
		if not math.isfinite(norm) or norm == 0:
			raise ValueError("The model returned no usable embedding (silence?)")
		return embedding / norm, np.concatenate(styles).mean(axis=0)


def vector(values: np.ndarray) -> str:
	"""pgvector text format."""
	return "[" + ",".join(f"{float(value):.6g}" for value in values) + "]"


def parse_vector(text: str) -> np.ndarray:
	return np.array(json.loads(text), dtype=np.float32)


# ---------------------------------------------------------------------------------------------------------- fingerprints

def fingerprint(path: str) -> str:
	"""fpcalc -raw: the 32 bit values packed little-endian and base64 encoded ('' if fpcalc found nothing)."""
	result = subprocess.run(["fpcalc", "-raw", "-plain", "-length", str(FINGERPRINT_SECONDS), path],
							capture_output=True, text=True, timeout=300)
	if result.returncode != 0:
		raise RuntimeError(result.stderr.strip() or f"fpcalc exited with code {result.returncode}")
	values = [int(value) for value in result.stdout.strip().split(",") if value.strip() != ""]
	return base64.b64encode(struct.pack(f"<{len(values)}I", *values)).decode("ascii")


def fingerprint_pending(conn) -> int:
	rows = conn.cursor(row_factory=dict_row).execute(PENDING_FINGERPRINTS_SQL).fetchall()
	if rows:
		log.info("%d audio file(s) without fingerprint", len(rows))
	for row in rows:
		path = audio_path(row)
		try:
			if path is None:
				raise FileNotFoundError("no audio file")
			value = fingerprint(path)
		except Exception as error:  # noqa: BLE001 - one broken file must not stop the others
			log.warning("Fingerprint of %s failed: %s", row["audioid"], error)
			value = ""
		conn.execute("UPDATE audio SET fingerprint = %s WHERE audioID = %s AND fingerprint IS NULL", (value, row["audioid"]))
	return len(rows)


# ---------------------------------------------------------------------------------------------------------- embeddings

def next_pending(conn, retry_failed: bool, done: set[str]) -> dict | None:
	"""
	The next audio to analyze (see PENDING_EMBEDDINGS_SQL), never analyzed audio (new uploads) first. done: audio
	analyzed by this run, not picked again (a failed one would be picked again and again with retry_failed).
	"""
	sql = f"""{PENDING_EMBEDDINGS_SQL}
		AND NOT (audio.audioID = ANY(%(done)s::text[]))
		ORDER BY (e.audioID IS NOT NULL), audio.audioID
		LIMIT 1"""
	parameters = {"model": MODEL, "retry_failed": retry_failed, "done": list(done)}
	return conn.cursor(row_factory=dict_row).execute(sql, parameters).fetchone()


def save_embedding(conn, audio_id: str, embedding: np.ndarray | None, styles: np.ndarray | None, error: str | None) -> None:
	conn.execute(
		"""INSERT INTO audio_embedding (audioID, model, embedding, styles, error, analyzedAt)
		VALUES (%(id)s, %(model)s, %(embedding)s::halfvec, %(styles)s::halfvec, %(error)s, LOCALTIMESTAMP(0))
		ON CONFLICT (audioID) DO UPDATE SET model = EXCLUDED.model, embedding = EXCLUDED.embedding, styles = EXCLUDED.styles,
			error = EXCLUDED.error, analyzedAt = EXCLUDED.analyzedAt""",
		{
			"id": audio_id, "model": MODEL, "error": error,
			"embedding": None if embedding is None else vector(embedding),
			"styles": None if styles is None else vector(styles),
		},
	)


def analyze_pending(conn, retry_failed: bool, reanalyze_all: bool) -> int:
	if reanalyze_all:
		conn.execute("UPDATE audio_embedding SET model = 'reanalyze'")
	model = None
	done: set[str] = set()
	analyzed = 0
	while (row := next_pending(conn, retry_failed, done)) is not None:
		audio_id = row["audioid"]
		done.add(audio_id)
		path = audio_path(row)
		started = time.monotonic()
		try:
			if path is None:
				raise FileNotFoundError("The audio has no file")
			if model is None:
				log.info("Loading the model (%d threads)", THREADS)
				model = Model()
			embedding, styles = model.analyze(path)
		except Exception as error:  # noqa: BLE001 - one broken file must not stop the others
			log.warning("Analysis of %s failed: %s", audio_id, error)
			save_embedding(conn, audio_id, None, None, str(error)[:1000])
			continue
		save_embedding(conn, audio_id, embedding, styles, None)
		analyzed += 1
		log.info("Analyzed %s in %.1f s", audio_id, time.monotonic() - started)
	return analyzed


# ---------------------------------------------------------------------------------------------------------- clusters

def kmeans(vectors: np.ndarray, k: int, initial: np.ndarray | None = None, seed: int = 1, restarts: int = 4,
		   iterations: int = 50) -> tuple[np.ndarray, np.ndarray]:
	"""
	Spherical k-means (cosine similarity). Returns (centroids, labels). Starts from the given centroids (the previous
	clusters, so they only change a little when songs are added), otherwise from several k-means++ initializations.
	"""
	rng = np.random.default_rng(seed)
	best = None
	for _ in range(1 if initial is not None else restarts):
		if initial is not None:
			centroids = initial.copy()
		else:
			centroids = [vectors[rng.integers(len(vectors))]]
			for _ in range(1, k):
				distance = np.clip(1 - np.max(vectors @ np.array(centroids).T, axis=1), 0, None)
				total = distance.sum()
				index = rng.choice(len(vectors), p=distance / total) if total > 0 else rng.integers(len(vectors))
				centroids.append(vectors[index])
			centroids = np.array(centroids)

		labels = np.zeros(len(vectors), dtype=int)
		for iteration in range(iterations):
			new_labels = np.argmax(vectors @ centroids.T, axis=1)
			if iteration > 0 and np.array_equal(new_labels, labels):
				break
			labels = new_labels
			for cluster in range(k):
				members = vectors[labels == cluster]
				if len(members) == 0:
					# Empty cluster: take over the song that fits its own cluster worst
					worst = np.argmin(np.sum(vectors * centroids[labels], axis=1))
					centroids[cluster] = vectors[worst]
					labels[worst] = cluster
					continue
				mean = members.mean(axis=0)
				centroids[cluster] = mean / (np.linalg.norm(mean) or 1)

		score = float(np.sum(vectors * centroids[labels]))
		if best is None or score > best[0]:
			best = (score, centroids.copy(), labels.copy())
	return best[1], best[2]


def style_names() -> list[str]:
	with open(os.path.join(MODEL_DIR, f"{MODEL}.json"), encoding="utf-8") as file:
		classes = json.load(file)["classes"]
	# "Electronic---Deep House" -> "Deep House"
	return [name.split("---")[-1] for name in classes]


def cluster_name(mean_styles: np.ndarray, overall: np.ndarray, names: list[str], used: set[str]) -> str:
	"""The styles that are typical for the cluster: frequent in it and more frequent than in the whole library."""
	typical = mean_styles * np.sqrt(mean_styles / np.maximum(overall, 1e-6))
	order = [int(i) for i in np.argsort(-typical)]
	# The two most typical styles, or if another cluster has that name already, other pairs of the top four
	for first, second in itertools.combinations(range(4), 2):
		name = f"{names[order[first]]} & {names[order[second]]}"
		if name not in used:
			return name
	return f"{names[order[0]]} {len(used) + 1}"


def recluster(conn) -> None:
	rows = conn.execute(
		"""SELECT e.audioID, e.embedding::text, e.styles::text FROM audio_embedding e
		WHERE e.embedding IS NOT NULL AND EXISTS (SELECT 1 FROM song WHERE song.audioID = e.audioID)
		ORDER BY e.audioID""").fetchall()
	if len(rows) < 2:
		conn.execute("DELETE FROM style_cluster")
		return

	ids = [row[0] for row in rows]
	vectors = np.array([parse_vector(row[1]) for row in rows], dtype=np.float32)
	vectors /= np.maximum(np.linalg.norm(vectors, axis=1, keepdims=True), 1e-9)
	styles = np.array([parse_vector(row[2]) for row in rows], dtype=np.float32)
	k = max(1, min(MAX_CLUSTERS, round(math.sqrt(len(rows) / CLUSTER_SONGS)), len(rows)))

	# The previous clusters as the start, if their number stays the same
	previous = conn.execute("SELECT centroid::text FROM style_cluster ORDER BY clusterID").fetchall()
	initial = None
	if len(previous) == k:
		initial = np.array([parse_vector(row[0]) for row in previous], dtype=np.float32)
		initial /= np.maximum(np.linalg.norm(initial, axis=1, keepdims=True), 1e-9)

	started = time.monotonic()
	centroids, labels = kmeans(vectors, k, initial)
	names = style_names()
	overall = styles.mean(axis=0)

	clusters = []
	used: set[str] = set()
	for cluster in range(k):
		members = labels == cluster
		size = int(members.sum())
		if size == 0:
			continue
		mean_styles = styles[members].mean(axis=0)
		name = cluster_name(mean_styles, overall, names, used)
		used.add(name)
		top = [[names[i], round(float(mean_styles[i]), 3)] for i in np.argsort(-mean_styles)[:5]]
		clusters.append((cluster, name, json.dumps(top), vector(centroids[cluster]), size))

	with conn.transaction():
		conn.execute("DELETE FROM style_cluster")
		with conn.cursor() as cursor:
			cursor.executemany(
				"INSERT INTO style_cluster (clusterID, name, styles, centroid, size) VALUES (%s, %s, %s, %s::halfvec, %s)", clusters)
		conn.execute("UPDATE audio_embedding SET clusterID = NULL WHERE clusterID IS NOT NULL")
		conn.execute(
			"""UPDATE audio_embedding e SET clusterID = v.clusterID
			FROM unnest(%s::text[], %s::int[]) AS v(audioID, clusterID) WHERE e.audioID = v.audioID""",
			(ids, [int(label) for label in labels]))
	log.info("%d style clusters for %d songs (%.1f s): %s", len(clusters), len(rows), time.monotonic() - started,
			 ", ".join(f"{name} ({size})" for _, name, _, _, size in clusters))


# ---------------------------------------------------------------------------------------------------------- main

def main() -> int:
	setup_logging()
	arguments = set(sys.argv[1:])
	unknown = arguments - {"--retry-failed", "--all", "--recluster"}
	if unknown:
		print(__doc__)
		return 64
	try:
		os.nice(10)  # the web server stays responsive while songs are analyzed
	except OSError:
		pass

	with connect() as conn:
		if not conn.execute("SELECT pg_try_advisory_lock(%s)", (LOCK_KEY,)).fetchone()[0]:
			log.info("Another analysis is running")
			return 0

		if "--recluster" in arguments:
			recluster(conn)
			return 0

		fingerprint_pending(conn)
		analyzed = analyze_pending(conn, "--retry-failed" in arguments, "--all" in arguments)
		no_clusters = conn.execute("SELECT NOT EXISTS (SELECT 1 FROM style_cluster)").fetchone()[0]
		if analyzed > 0 or no_clusters:
			recluster(conn)
		if analyzed > 0:
			conn.execute("UPDATE users SET tasteUpdatedAt = NULL")
			log.info("Analyzed %d song(s)", analyzed)
	return 0


if __name__ == "__main__":
	sys.exit(main())
