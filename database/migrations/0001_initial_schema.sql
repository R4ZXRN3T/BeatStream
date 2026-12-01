-- BeatStream PostgreSQL schema, version 1 (the schema as of November 2026).
-- Applied by database/migrate.php (runs automatically when the Docker image starts). Never edit a migration that
-- was released, add a new NNNN_<name>.sql instead (see database/migrations/README.md).
--
-- Identifiers are deliberately NOT quoted: PostgreSQL folds them to lower case (songID -> songid), so the
-- unquoted camelCase names in the PHP queries keep working. Database::COLUMN_NAMES restores the camelCase
-- keys in result rows, add new camelCase columns there.
--
-- IDs are 7 lowercase alphanumeric characters (Database::generateID()). PostgreSQL compares case-sensitively,
-- so the CHECK constraints guarantee that lowercased user input (Database::normalizeID()) always matches.

CREATE
EXTENSION IF NOT EXISTS citext; -- case-insensitive username and email

CREATE TABLE image
(
	imageID VARCHAR(7) PRIMARY KEY CHECK (imageID ~ '^[0-9a-z]{7}$'
) ,
	pHash             VARCHAR(255) NOT NULL,
	sha256Hash        VARCHAR(255) NOT NULL,
	largeName         VARCHAR(255),
	thumbnailName     VARCHAR(255),
	originalImageName VARCHAR(255),
	jpegImageName     VARCHAR(255)
);
CREATE INDEX image_sha256hash_idx ON image (sha256Hash);

CREATE TABLE audio
(
	audioID VARCHAR(7) PRIMARY KEY CHECK (audioID ~ '^[0-9a-z]{7}$'
) ,
	bitDepth     INT,
	sampleRate   INT,
	-- One file per format, see AudioFormat in objects/Audio.php. flacFilename is the original quality (FLAC Max),
	-- opusFilename Opus High. flacNormalFilename is NULL if the original already is 16 bit / 44.1 kHz or less.
	flacFilename       VARCHAR(255),
	flacNormalFilename VARCHAR(255),
	opusFilename       VARCHAR(255),
	opusMediumFilename VARCHAR(255),
	opusLowFilename    VARCHAR(255)
);

CREATE TABLE lyrics
(
	lyricsID VARCHAR(7) PRIMARY KEY CHECK (lyricsID ~ '^[0-9a-z]{7}$'
) ,
	content  TEXT NOT NULL
);

CREATE TABLE description
(
	descriptionID VARCHAR(7) PRIMARY KEY CHECK (descriptionID ~ '^[0-9a-z]{7}$'
) ,
	content       TEXT NOT NULL
);

-- "user" is a reserved word in PostgreSQL
CREATE TABLE users
(
	userID VARCHAR(7) PRIMARY KEY CHECK (userID ~ '^[0-9a-z]{7}$'
) ,
	username     CITEXT       NOT NULL UNIQUE,
	email        CITEXT       NOT NULL UNIQUE,
	userPassword VARCHAR(255) NOT NULL,
	hasAccess    BOOLEAN      NOT NULL DEFAULT FALSE,
	isAdmin      BOOLEAN      NOT NULL DEFAULT FALSE,
	isArtist     BOOLEAN      NOT NULL DEFAULT FALSE,
	imageID      VARCHAR(7) REFERENCES image (imageID)
);

CREATE TABLE label
(
	labelID VARCHAR(7) PRIMARY KEY CHECK (labelID ~ '^[0-9a-z]{7}$'
) ,
	name          VARCHAR(255),
	descriptionID VARCHAR(7) REFERENCES description (descriptionID),
	imageID       VARCHAR(7) REFERENCES image (imageID)
);

CREATE TABLE song
(
	songID VARCHAR(7) PRIMARY KEY CHECK (songID ~ '^[0-9a-z]{7}$'
) ,
	title       VARCHAR(255) NOT NULL,
	genre       VARCHAR(255),
	releaseDate DATE,
	songLength  INT,
	audioID     VARCHAR(7) REFERENCES audio (audioID),
	imageID     VARCHAR(7) REFERENCES image (imageID),
	ISRC        VARCHAR(255),
	lyricsID    VARCHAR(7) REFERENCES lyrics (lyricsID)
);
CREATE INDEX song_audioid_idx ON song (audioID);
CREATE INDEX song_imageid_idx ON song (imageID);

CREATE TABLE album
(
	albumID VARCHAR(7) PRIMARY KEY CHECK (albumID ~ '^[0-9a-z]{7}$'
) ,
	title         VARCHAR(255),
	length        INT,
	duration      INT,
	releaseDate   DATE,
	descriptionID VARCHAR(7) REFERENCES description (descriptionID),
	isSingle      BOOLEAN NOT NULL DEFAULT FALSE,
	labelID       VARCHAR(7) REFERENCES label (labelID),
	catalogNumber VARCHAR(255),
	imageID       VARCHAR(7) REFERENCES image (imageID)
);
CREATE INDEX album_labelid_idx ON album (labelID);

CREATE TABLE artist
(
	artistID VARCHAR(7) PRIMARY KEY CHECK (artistID ~ '^[0-9a-z]{7}$'
) ,
	name          VARCHAR(255) NOT NULL,
	activeSince   DATE,
	descriptionID VARCHAR(7) REFERENCES description (descriptionID),
	imageID       VARCHAR(7) REFERENCES image (imageID),
	userID        VARCHAR(7) REFERENCES users (userID)
);
CREATE INDEX artist_userid_idx ON artist (userID);

CREATE TABLE playlist
(
	playlistID VARCHAR(7) PRIMARY KEY CHECK (playlistID ~ '^[0-9a-z]{7}$'
) ,
	name       VARCHAR(255),
	length     INT,
	duration   INT,
	isPublic   BOOLEAN     NOT NULL DEFAULT FALSE,
	-- 'normal' or 'likes' (the user's Liked Music, created with the user, see PlaylistController)
	kind       VARCHAR(16) NOT NULL DEFAULT 'normal',
	imageID    VARCHAR(7) REFERENCES image (imageID),
	creatorID  VARCHAR(7) REFERENCES users (userID),
	CONSTRAINT playlist_kind_check CHECK (kind IN ('normal', 'likes')),
	CONSTRAINT playlist_likes_creator_check CHECK (kind <> 'likes' OR creatorID IS NOT NULL)
);
CREATE INDEX playlist_creatorid_idx ON playlist (creatorID);
-- At most one Liked Music playlist per user
CREATE UNIQUE INDEX playlist_likes_creatorid_idx ON playlist (creatorID) WHERE kind = 'likes';

CREATE TABLE releases_song
(
	artistID    VARCHAR(7) REFERENCES artist (artistID),
	songID      VARCHAR(7) REFERENCES song (songID),
	artistIndex INT,
	PRIMARY KEY (artistID, songID)
);
CREATE INDEX releases_song_songid_idx ON releases_song (songID);

CREATE TABLE releases_album
(
	artistID    VARCHAR(7) REFERENCES artist (artistID),
	albumID     VARCHAR(7) REFERENCES album (albumID),
	artistIndex INT,
	PRIMARY KEY (artistID, albumID)
);
CREATE INDEX releases_album_albumid_idx ON releases_album (albumID);

CREATE TABLE in_album
(
	songID    VARCHAR(7) REFERENCES song (songID),
	albumID   VARCHAR(7) REFERENCES album (albumID),
	songIndex INT,
	PRIMARY KEY (songID, albumID)
);
CREATE INDEX in_album_albumid_idx ON in_album (albumID);

CREATE TABLE in_playlist
(
	songID     VARCHAR(7) REFERENCES song (songID),
	playlistID VARCHAR(7) REFERENCES playlist (playlistID),
	songIndex  INT,
	addDate    TIMESTAMP(0) NOT NULL DEFAULT LOCALTIMESTAMP(0),
	PRIMARY KEY (songID, playlistID)
);
CREATE INDEX in_playlist_playlistid_idx ON in_playlist (playlistID);

CREATE TABLE api_key
(
	apiKey         VARCHAR(255) PRIMARY KEY,
	userID         VARCHAR(7) REFERENCES users (userID),
	canExpire      BOOLEAN      DEFAULT FALSE,
	-- TIMESTAMP(0): no fractional seconds, so values keep the "Y-m-d H:i:s" format the PHP and JS code expect
	expirationDate TIMESTAMP(0) DEFAULT (LOCALTIMESTAMP(0) + INTERVAL '30 days'),
	adminAccess    BOOLEAN      DEFAULT FALSE
);
CREATE INDEX api_key_userid_idx ON api_key (userID);

-- One row per listen (POST /songs/{id}/play). albumID is the album the song was played from (or its earliest album),
-- userID becomes NULL when the user is deleted, so song and album play counts stay the same.
-- Never addressed by ID, so a sequence is fine here (unlike the random IDs of the other tables).
CREATE TABLE plays
(
	playID     BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
	songID     VARCHAR(7)   NOT NULL REFERENCES song (songID),
	albumID    VARCHAR(7) REFERENCES album (albumID),
	userID     VARCHAR(7) REFERENCES users (userID),
	playedDate TIMESTAMP(0) NOT NULL DEFAULT LOCALTIMESTAMP(0)
);
CREATE INDEX plays_songid_idx ON plays (songID);
CREATE INDEX plays_albumid_idx ON plays (albumID);
CREATE INDEX plays_userid_playeddate_idx ON plays (userID, playedDate);
