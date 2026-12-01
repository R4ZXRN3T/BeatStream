<?php
/**
 * callback*: URL of the page Last.fm redirects to with "&token=..." (the settings page). Returns the Last.fm URL the
 * browser has to open. The state parameter added to the callback is checked by PUT /integrations/lastfm, so a
 * foreign token can't be slipped to a user (which would scrobble their plays to someone else's account).
 */
$auth = Api::requireAccess();
if ($auth["viaApiKey"]) Api::error("Last.fm can only be connected from the BeatStream website", 403);
if (!IntegrationController::isServiceAvailable(IntegrationController::LASTFM)) Api::error("Last.fm is not set up on this server", 503);

$callback = Api::string('callback', true);
$scheme = strtolower((string)parse_url($callback, PHP_URL_SCHEME));
if (($scheme !== 'http' && $scheme !== 'https') || strlen($callback) > 1000) Api::error("Parameter 'callback' must be an http(s) URL");

$state = randomHex(16);
if (session_status() === PHP_SESSION_NONE) session_start();
$_SESSION['lastfmState'] = ['value' => $state, 'createdAt' => time()];
session_write_close();

$callback .= (str_contains($callback, '?') ? '&' : '?') . http_build_query(['lastfmState' => $state]);
Api::json(["url" => LastFm::authUrl($callback)]);
