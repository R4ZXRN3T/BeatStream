CREATE TABLE lyrics
(
	lyricsID INT PRIMARY KEY,
	content  MEDIUMTEXT NOT NULL
);

CREATE TABLE description
(
	descriptionID INT PRIMARY KEY,
	content       MEDIUMTEXT NOT NULL
);

CREATE TABLE song
(
	songID      INT PRIMARY KEY,
	title       VARCHAR(255) NOT NULL,
	genre       VARCHAR(255),
	releaseDate DATE,
	songLength  INT,
	audioID     INT,
	imageID     INT,
	ISRC        VARCHAR(255),
	lyricsID    INT,
	playcount   BIGINT,

	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (audioID) REFERENCES audio (audioID),
	FOREIGN KEY (lyricsID) REFERENCES lyrics (lyricsID)
);

CREATE TABLE album
(
	albumID       INT PRIMARY KEY,
	title         VARCHAR(255),
	length        INT,
	duration      INT,
	releaseDate   DATE,
	descriptionID INT,
	isSingle      BOOLEAN NOT NULL DEFAULT FALSE,
	labelID       INT,
	catalogNumber VARCHAR(255),
	imageID       INT,

	FOREIGN KEY (labelID) REFERENCES label (labelID),
	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (descriptionID) REFERENCES description (descriptionID)

);

CREATE TABLE user
(
	userID       INT PRIMARY KEY,
	username     VARCHAR(255) NOT NULL UNIQUE,
	email        VARCHAR(255) NOT NULL UNIQUE,
	userPassword VARCHAR(255) NOT NULL,
	hasAccess    BOOLEAN      NOT NULL DEFAULT FALSE,
	isAdmin      BOOLEAN      NOT NULL DEFAULT FALSE,
	isArtist     BOOLEAN      NOT NULL DEFAULT FALSE,
	imageID      INT,

	FOREIGN KEY (imageID) REFERENCES image (imageID)
);

CREATE TABLE playlist
(
	playlistID INT PRIMARY KEY,
	name       VARCHAR(255),
	length     INT,
	duration   INT,
	imageID    INT,

	creatorID  INT,

	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (creatorID) REFERENCES user (userID)
);

CREATE TABLE artist
(
	artistID      INT PRIMARY KEY,
	name          VARCHAR(255) NOT NULL,
	activeSince   DATE,
	descriptionID INT,

	imageID       INT,
	userID        INT,

	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (userID) REFERENCES user (userID),
	FOREIGN KEY (descriptionID) REFERENCES description (descriptionID)
);

CREATE TABLE releases_song
(
	artistID    INT,
	songID      INT,
	artistIndex INT,

	FOREIGN KEY (artistID) REFERENCES artist (artistID),
	FOREIGN KEY (songID) REFERENCES song (songID),

	CONSTRAINT releaseSongKey PRIMARY KEY (artistID, songID)
);

CREATE TABLE releases_album
(
	artistID    INT,
	albumID     INT,
	artistIndex INT,

	FOREIGN KEY (artistID) REFERENCES artist (artistID),
	FOREIGN KEY (albumID) REFERENCES album (albumID),

	CONSTRAINT releaseAlbumKey PRIMARY KEY (artistID, albumID)
);

CREATE TABLE in_album
(
	songID    INT,
	albumId   INT,
	songIndex INT,

	FOREIGN KEY (songID) REFERENCES song (songID),
	FOREIGN KEY (albumID) REFERENCES album (albumID),

	CONSTRAINT inAlbumKey PRIMARY KEY (songID, albumID)
);

CREATE TABLE in_playlist
(
	songID     INT,
	playlistID INT,
	songIndex  INT,

	FOREIGN KEY (songID) REFERENCES song (songID),
	FOREIGN KEY (playlistID) REFERENCES playlist (playlistID),

	CONSTRAINT inPlaylistKey PRIMARY KEY (songID, playlistID)
);

CREATE TABLE api_key
(
	apiKey         VARCHAR(255) PRIMARY KEY,
	userID         INT,
	FOREIGN KEY (userID) REFERENCES user (userID),
	canExpire      BOOLEAN   DEFAULT FALSE,
	expirationDate TIMESTAMP DEFAULT (CURRENT_TIMESTAMP + INTERVAL 30 DAY),
	adminAccess    BOOLEAN   DEFAULT FALSE
);

CREATE TABLE image
(
	imageID           INT PRIMARY KEY,
	pHash             VARCHAR(255) NOT NULL,
	sha256Hash        VARCHAR(255) NOT NULL,
	largeName         VARCHAR(255),
	thumbnailName     VARCHAR(255),
	originalImageName VARCHAR(255),
	jpegImageName     VARCHAR(255)
);

CREATE TABLE audio
(
	audioID      INT PRIMARY KEY,
	bitDepth     INT,
	sampleRate   INT,
	flacFilename VARCHAR(255),
	opusFilename VARCHAR(255)
);

CREATE TABLE label
(
	labelID       INT PRIMARY KEY,
	name          VARCHAR(255),
	descriptionID INT,
	imageID       INT,

	FOREIGN KEY (imageID) REFERENCES image (imageID),
	FOREIGN KEY (descriptionID) REFERENCES description (descriptionID)
)
