-- Scrobbling to ListenBrainz and Last.fm, and plays that can't be forged by simply calling POST /songs/{id}/play.

-- A listen the player started (POST /songs/{id}/listen). POST /songs/{id}/play only records a play for a listen that
-- was started long enough ago (see PlayController::completeListen()), the row is deleted then. A user has at most one
-- open listen, starting a new one replaces it. Old ones are deleted by cleanupJob.php.
CREATE TABLE listen
(
	listenID  VARCHAR(7) PRIMARY KEY CHECK (listenID ~ '^[0-9a-z]{7}$'),
	userID    VARCHAR(7)   NOT NULL REFERENCES users (userID),
	songID    VARCHAR(7)   NOT NULL REFERENCES song (songID),
	albumID   VARCHAR(7) REFERENCES album (albumID),
	startedAt TIMESTAMP(0) NOT NULL DEFAULT LOCALTIMESTAMP(0)
);
CREATE INDEX listen_userid_idx ON listen (userID);
CREATE INDEX listen_songid_idx ON listen (songID);
CREATE INDEX listen_albumid_idx ON listen (albumID);

-- Connected scrobbling services (see IntegrationController). token is encrypted with BEATSTREAM_SECRET_KEY:
-- the ListenBrainz user token or the Last.fm session key. apiUrl: ListenBrainz server, NULL = api.listenbrainz.org.
CREATE TABLE user_integration
(
	userID         VARCHAR(7)   NOT NULL REFERENCES users (userID),
	service        VARCHAR(16)  NOT NULL,
	apiUrl         VARCHAR(255),
	token          TEXT         NOT NULL,
	remoteUsername VARCHAR(255),
	isEnabled      BOOLEAN      NOT NULL DEFAULT TRUE,
	-- Last failed submission that needs the user to do something (e.g. reconnect), NULL after a successful one
	lastError      TEXT,
	lastErrorAt    TIMESTAMP(0),
	connectedAt    TIMESTAMP(0) NOT NULL DEFAULT LOCALTIMESTAMP(0),
	PRIMARY KEY (userID, service),
	CONSTRAINT user_integration_service_check CHECK (service IN ('listenbrainz', 'lastfm'))
);

-- Plays waiting to be submitted to a user_integration. Deleted once submitted, retried with a growing delay after
-- temporary errors (see IntegrationController::processQueue()). listenedAt is when the listen started.
CREATE TABLE scrobble_queue
(
	playID        BIGINT       NOT NULL REFERENCES plays (playID),
	service       VARCHAR(16)  NOT NULL,
	userID        VARCHAR(7)   NOT NULL REFERENCES users (userID),
	listenedAt    TIMESTAMP(0) NOT NULL,
	attempts      INT          NOT NULL DEFAULT 0,
	nextAttemptAt TIMESTAMP(0) NOT NULL DEFAULT LOCALTIMESTAMP(0),
	PRIMARY KEY (playID, service)
);
CREATE INDEX scrobble_queue_userid_idx ON scrobble_queue (userID, nextAttemptAt);
CREATE INDEX scrobble_queue_nextattemptat_idx ON scrobble_queue (nextAttemptAt);
