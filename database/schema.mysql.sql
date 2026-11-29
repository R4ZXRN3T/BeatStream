-- BeatStream MySQL/MariaDB schema, equivalent to schema.pgsql.sql (use DB_DRIVER=mysql).
-- Requires MariaDB 10.4+ / MySQL 8.0.13+ (expression default of api_key.expirationDate).
--
-- Upgrading an existing database created from the old schema: RENAME TABLE `user` TO users;
--
-- The utf8mb4_unicode_ci collation makes text comparisons case-insensitive, which matches CITEXT for username/email
-- in PostgreSQL. IDs are plain ASCII and compared case-insensitively here (lowercase is still enforced in PHP).

SET NAMES utf8mb4;

CREATE TABLE image
(
	imageID           CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	pHash             VARCHAR(255) NOT NULL,
	sha256Hash        VARCHAR(255) NOT NULL,
	largeName         VARCHAR(255),
	thumbnailName     VARCHAR(255),
	originalImageName VARCHAR(255),
	jpegImageName     VARCHAR(255),
	INDEX image_sha256hash_idx (sha256Hash)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE audio
(
	audioID      CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	bitDepth     INT,
	sampleRate   INT,
	flacFilename VARCHAR(255),
	opusFilename VARCHAR(255)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE lyrics
(
	lyricsID CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	content  MEDIUMTEXT NOT NULL
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE description
(
	descriptionID CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	content       MEDIUMTEXT NOT NULL
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE users
(
	userID       CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	username     VARCHAR(255) NOT NULL UNIQUE,
	email        VARCHAR(255) NOT NULL UNIQUE,
	userPassword VARCHAR(255) NOT NULL,
	hasAccess    BOOLEAN      NOT NULL DEFAULT FALSE,
	isAdmin      BOOLEAN      NOT NULL DEFAULT FALSE,
	isArtist     BOOLEAN      NOT NULL DEFAULT FALSE,
	imageID      CHAR(7) CHARACTER SET ascii,
	FOREIGN KEY (imageID) REFERENCES image (imageID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE label
(
	labelID       CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	name          VARCHAR(255),
	descriptionID CHAR(7) CHARACTER SET ascii,
	imageID       CHAR(7) CHARACTER SET ascii,
	FOREIGN KEY (descriptionID) REFERENCES description (descriptionID),
	FOREIGN KEY (imageID) REFERENCES image (imageID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE song
(
	songID      CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	title       VARCHAR(255) NOT NULL,
	genre       VARCHAR(255),
	releaseDate DATE,
	songLength  INT,
	audioID     CHAR(7) CHARACTER SET ascii,
	imageID     CHAR(7) CHARACTER SET ascii,
	ISRC        VARCHAR(255),
	lyricsID    CHAR(7) CHARACTER SET ascii,
	playcount   BIGINT DEFAULT 0,
	FOREIGN KEY (audioID) REFERENCES audio (audioID),
	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (lyricsID) REFERENCES lyrics (lyricsID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE album
(
	albumID       CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	title         VARCHAR(255),
	length        INT,
	duration      INT,
	releaseDate   DATE,
	descriptionID CHAR(7) CHARACTER SET ascii,
	isSingle      BOOLEAN NOT NULL DEFAULT FALSE,
	labelID       CHAR(7) CHARACTER SET ascii,
	catalogNumber VARCHAR(255),
	imageID       CHAR(7) CHARACTER SET ascii,
	FOREIGN KEY (descriptionID) REFERENCES description (descriptionID),
	FOREIGN KEY (labelID) REFERENCES label (labelID),
	FOREIGN KEY (imageID) REFERENCES image (imageID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE artist
(
	artistID      CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	name          VARCHAR(255) NOT NULL,
	activeSince   DATE,
	descriptionID CHAR(7) CHARACTER SET ascii,
	imageID       CHAR(7) CHARACTER SET ascii,
	userID        CHAR(7) CHARACTER SET ascii,
	FOREIGN KEY (descriptionID) REFERENCES description (descriptionID),
	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (userID) REFERENCES users (userID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE playlist
(
	playlistID CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	name       VARCHAR(255),
	length     INT,
	duration   INT,
	imageID    CHAR(7) CHARACTER SET ascii,
	creatorID  CHAR(7) CHARACTER SET ascii,
	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (creatorID) REFERENCES users (userID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE releases_song
(
	artistID    CHAR(7) CHARACTER SET ascii,
	songID      CHAR(7) CHARACTER SET ascii,
	artistIndex INT,
	PRIMARY KEY (artistID, songID),
	FOREIGN KEY (artistID) REFERENCES artist (artistID),
	FOREIGN KEY (songID) REFERENCES song (songID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE releases_album
(
	artistID    CHAR(7) CHARACTER SET ascii,
	albumID     CHAR(7) CHARACTER SET ascii,
	artistIndex INT,
	PRIMARY KEY (artistID, albumID),
	FOREIGN KEY (artistID) REFERENCES artist (artistID),
	FOREIGN KEY (albumID) REFERENCES album (albumID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE in_album
(
	songID    CHAR(7) CHARACTER SET ascii,
	albumID   CHAR(7) CHARACTER SET ascii,
	songIndex INT,
	PRIMARY KEY (songID, albumID),
	FOREIGN KEY (songID) REFERENCES song (songID),
	FOREIGN KEY (albumID) REFERENCES album (albumID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE in_playlist
(
	songID     CHAR(7) CHARACTER SET ascii,
	playlistID CHAR(7) CHARACTER SET ascii,
	songIndex  INT,
	PRIMARY KEY (songID, playlistID),
	FOREIGN KEY (songID) REFERENCES song (songID),
	FOREIGN KEY (playlistID) REFERENCES playlist (playlistID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE api_key
(
	apiKey         VARCHAR(255) PRIMARY KEY,
	userID         CHAR(7) CHARACTER SET ascii,
	canExpire      BOOLEAN   DEFAULT FALSE,
	expirationDate TIMESTAMP NULL DEFAULT (CURRENT_TIMESTAMP + INTERVAL 30 DAY),
	adminAccess    BOOLEAN   DEFAULT FALSE,
	FOREIGN KEY (userID) REFERENCES users (userID)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
