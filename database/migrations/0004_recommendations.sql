-- Recommendations (see controller/RecommendationController.php and docker/analyzer/README.md).
--
-- Needs the pgvector extension: the database container uses the image pgvector/pgvector instead of postgres
-- (compose.yaml, compose.prod.yaml). It is the official PostgreSQL image with pgvector added and reads the same data
-- directory, so switching the image keeps the database.
DO
$$
	BEGIN
		IF NOT EXISTS (SELECT 1 FROM pg_available_extensions WHERE name = 'vector') THEN
			RAISE EXCEPTION 'The PostgreSQL server does not have the pgvector extension. Use the image pgvector/pgvector:pg<version> instead of postgres:<version>-alpine (see compose.yaml), it keeps the existing database.';
		END IF;
	END
$$;

CREATE EXTENSION IF NOT EXISTS vector;

-- recommendationsEnabled: FALSE = random home page, alphabetical discover pages, no autoplay.
-- historyPaused: plays are recorded without the user (they still count and are scrobbled, but are not in the
-- user's history and don't influence recommendations), skips are not recorded.
-- tasteUpdatedAt: when user_taste was computed, NULL = must be computed again (RecommendationController::taste()).
ALTER TABLE users
	ADD COLUMN recommendationsEnabled BOOLEAN NOT NULL DEFAULT TRUE,
	ADD COLUMN historyPaused          BOOLEAN NOT NULL DEFAULT FALSE,
	ADD COLUMN tasteUpdatedAt         TIMESTAMP(0);

-- Chromaprint fingerprint of the first 120 seconds (fpcalc -raw): the 32 bit values packed little-endian and base64
-- encoded. Recognizes the same recording in another quality (AudioController::findDuplicates()).
-- NULL = not computed yet (the analyzer computes it), '' = the file could not be fingerprinted.
ALTER TABLE audio
	ADD COLUMN fingerprint TEXT;

-- Computed by the analyzer (docker/analyzer) from the FLAC Max file with the Discogs-EffNet model.
-- embedding: average of the model's embeddings over the song, normalized to length 1. Songs that sound alike have
-- embeddings with a high cosine similarity (pgvector's <=> is the cosine distance, 1 - similarity).
-- styles: average probability of each of the model's 400 Discogs styles (docker/analyzer/styles.json).
-- clusterID: style_cluster the song belongs to. model: analyzer model, audio of another model is analyzed again.
-- error: why the analysis failed (embedding and styles are NULL then), the audio is not retried automatically.
CREATE TABLE audio_embedding
(
	audioID    VARCHAR(7) PRIMARY KEY REFERENCES audio (audioID) ON DELETE CASCADE,
	model      VARCHAR(64)  NOT NULL,
	embedding  HALFVEC(1280),
	styles     HALFVEC(400),
	clusterID  INT,
	error      TEXT,
	analyzedAt TIMESTAMP(0) NOT NULL DEFAULT LOCALTIMESTAMP(0)
);
CREATE INDEX audio_embedding_clusterid_idx ON audio_embedding (clusterID);

-- Groups of songs that sound alike, computed by the analyzer over the whole library (k-means on the embeddings)
-- whenever songs were analyzed. They are the style mixes of the home page. Rebuilt completely each time, so the IDs
-- change. name: the most typical Discogs styles of the songs, styles: JSON [[style, probability], ...].
CREATE TABLE style_cluster
(
	clusterID INT PRIMARY KEY,
	name      VARCHAR(255)   NOT NULL,
	styles    TEXT           NOT NULL,
	centroid  HALFVEC(1280) NOT NULL,
	size      INT            NOT NULL
);

-- A song the user moved on from before it counted as a play (PlayController::startListen()), a weak "not now".
CREATE TABLE skips
(
	skipID          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
	userID          VARCHAR(7)   NOT NULL REFERENCES users (userID) ON DELETE CASCADE,
	songID          VARCHAR(7)   NOT NULL REFERENCES song (songID) ON DELETE CASCADE,
	listenedSeconds INT          NOT NULL,
	skippedAt       TIMESTAMP(0) NOT NULL DEFAULT LOCALTIMESTAMP(0)
);
CREATE INDEX skips_userid_skippedat_idx ON skips (userID, skippedAt);
CREATE INDEX skips_songid_idx ON skips (songID);

-- "Not interested": the song or every song of the artist is never recommended to the user.
CREATE TABLE not_interested
(
	userID   VARCHAR(7)   NOT NULL REFERENCES users (userID) ON DELETE CASCADE,
	songID   VARCHAR(7) REFERENCES song (songID) ON DELETE CASCADE,
	artistID VARCHAR(7) REFERENCES artist (artistID) ON DELETE CASCADE,
	addedAt  TIMESTAMP(0) NOT NULL DEFAULT LOCALTIMESTAMP(0),
	CONSTRAINT not_interested_target_check CHECK ((songID IS NULL) <> (artistID IS NULL))
);
CREATE UNIQUE INDEX not_interested_song_idx ON not_interested (userID, songID) WHERE songID IS NOT NULL;
CREATE UNIQUE INDEX not_interested_artist_idx ON not_interested (userID, artistID) WHERE artistID IS NOT NULL;

-- How well each analyzed song fits the user's taste, 0..1 (RecommendationController::taste()). A cache, recomputed
-- when it is older than a few minutes or users.tasteUpdatedAt was reset.
CREATE TABLE user_taste
(
	userID VARCHAR(7) NOT NULL REFERENCES users (userID) ON DELETE CASCADE,
	songID VARCHAR(7) NOT NULL REFERENCES song (songID) ON DELETE CASCADE,
	score  REAL       NOT NULL,
	PRIMARY KEY (userID, songID)
);
