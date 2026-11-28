CREATE TABLE lyrics
(
	lyricsID CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	content  MEDIUMTEXT NOT NULL
);

CREATE TABLE description
(
	descriptionID CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	content       MEDIUMTEXT NOT NULL
);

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
	playcount   BIGINT,

	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (audioID) REFERENCES audio (audioID),
	FOREIGN KEY (lyricsID) REFERENCES lyrics (lyricsID)
);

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

	FOREIGN KEY (labelID) REFERENCES label (labelID),
	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (descriptionID) REFERENCES description (descriptionID)

);

CREATE TABLE user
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
);

CREATE TABLE playlist
(
	playlistID CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	name       VARCHAR(255),
	length     INT,
	duration   INT,
	imageID    CHAR(7) CHARACTER SET ascii,

	creatorID  CHAR(7) CHARACTER SET ascii,

	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (creatorID) REFERENCES user (userID)
);

CREATE TABLE artist
(
	artistID      CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	name          VARCHAR(255) NOT NULL,
	activeSince   DATE,
	descriptionID CHAR(7) CHARACTER SET ascii,

	imageID       CHAR(7) CHARACTER SET ascii,
	userID        CHAR(7) CHARACTER SET ascii,

	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (userID) REFERENCES user (userID),
	FOREIGN KEY (descriptionID) REFERENCES description (descriptionID)
);

CREATE TABLE releases_song
(
	artistID    CHAR(7) CHARACTER SET ascii,
	songID      CHAR(7) CHARACTER SET ascii,
	artistIndex INT,

	FOREIGN KEY (artistID) REFERENCES artist (artistID),
	FOREIGN KEY (songID) REFERENCES song (songID),

	CONSTRAINT releaseSongKey PRIMARY KEY (artistID, songID)
);

CREATE TABLE releases_album
(
	artistID    CHAR(7) CHARACTER SET ascii,
	albumID     CHAR(7) CHARACTER SET ascii,
	artistIndex INT,

	FOREIGN KEY (artistID) REFERENCES artist (artistID),
	FOREIGN KEY (albumID) REFERENCES album (albumID),

	CONSTRAINT releaseAlbumKey PRIMARY KEY (artistID, albumID)
);

CREATE TABLE in_album
(
	songID    CHAR(7) CHARACTER SET ascii,
	albumId   CHAR(7) CHARACTER SET ascii,
	songIndex INT,

	FOREIGN KEY (songID) REFERENCES song (songID),
	FOREIGN KEY (albumID) REFERENCES album (albumID),

	CONSTRAINT inAlbumKey PRIMARY KEY (songID, albumID)
);

CREATE TABLE in_playlist
(
	songID     CHAR(7) CHARACTER SET ascii,
	playlistID CHAR(7) CHARACTER SET ascii,
	songIndex  INT,

	FOREIGN KEY (songID) REFERENCES song (songID),
	FOREIGN KEY (playlistID) REFERENCES playlist (playlistID),

	CONSTRAINT inPlaylistKey PRIMARY KEY (songID, playlistID)
);

CREATE TABLE api_key
(
	apiKey         VARCHAR(255) PRIMARY KEY,
	userID         CHAR(7) CHARACTER SET ascii,
	FOREIGN KEY (userID) REFERENCES user (userID),
	canExpire      BOOLEAN   DEFAULT FALSE,
	expirationDate TIMESTAMP DEFAULT (CURRENT_TIMESTAMP + INTERVAL 30 DAY),
	adminAccess    BOOLEAN   DEFAULT FALSE
);

CREATE TABLE image
(
	imageID           CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	pHash             VARCHAR(255) NOT NULL,
	sha256Hash        VARCHAR(255) NOT NULL,
	largeName         VARCHAR(255),
	thumbnailName     VARCHAR(255),
	originalImageName VARCHAR(255),
	jpegImageName     VARCHAR(255)
);

CREATE TABLE audio
(
	audioID      CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	bitDepth     INT,
	sampleRate   INT,
	flacFilename VARCHAR(255),
	opusFilename VARCHAR(255)
);

CREATE TABLE label
(
	labelID       CHAR(7) CHARACTER SET ascii PRIMARY KEY,
	name          VARCHAR(255),
	descriptionID CHAR(7) CHARACTER SET ascii,
	imageID       CHAR(7) CHARACTER SET ascii,

	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (descriptionID) REFERENCES description (descriptionID)
)
