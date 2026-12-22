# BeatStream

BeatStream is a web-based music streaming platform built with PHP. It enables users to discover, listen to, and manage
music collections including songs, albums, artists, and playlists. The platform supports user accounts, personalized
profiles, admin management, and rich search and discovery features.

## Features

- **User Accounts:** Sign up, log in, and manage personal profiles. Users can create playlists, mark favorite songs, and
  manage their music library.
- **Albums, Artists, and Songs:** Browse and search through albums, artists, and individual songs. Each entity features
  metadata, artwork, and relationships.
- **Playlists:** Users can create and manage playlists, add songs, view playlist details, and share playlists.
- **Admin Controls:** Admin users can add, edit and delete songs, albums, artists, labels, playlists and users, and
  grant or revoke access.
- **Search & Discovery:** Powerful search tools to find songs, albums, artists, or playlists. Discover recommended and
  trending music.
- **Recommendations:** Based on how songs sound (audio embeddings, no genre tags needed) and what you listen to: quick
  picks, albums for you, mixes per sound, radio and autoplay, "For you" discover pages. A listening history you can
  view, edit and
  pause, and a switch to turn recommendations off. Songs that are uploaded again (e.g. in a higher resolution) are
  recognized by their audio fingerprint.
- **Image Support:** Album and playlist covers, artist images, and thumbnails are supported.
- **Music Playback:** Supports queueing and streaming music files, volume normalization (loud, medium, quiet), a
  waveform seek bar and a spectrum behind the player.

## Documentation

| Document                                                       | Contents                                                            |
|----------------------------------------------------------------|---------------------------------------------------------------------|
| [docs/INSTALL.md](docs/INSTALL.md)                             | Development setup, production deployment, settings, backups         |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)                   | Backend: request flow, controllers, media pipeline, tools, env vars |
| [docs/DOCUMENTATION.md](docs/DOCUMENTATION.md)                 | REST API reference (`/api/v1`)                                      |
| [docs/DATABASE.md](docs/DATABASE.md)                           | PostgreSQL schema                                                   |
| [docs/FRONTEND.md](docs/FRONTEND.md)                           | Pages, JavaScript components and the player                         |
| [docs/RECOMMENDATIONS.md](docs/RECOMMENDATIONS.md)             | How recommendations, plays and the listening history work           |
| [database/migrations/README.md](database/migrations/README.md) | Writing database migrations                                         |
| [docker/analyzer/README.md](docker/analyzer/README.md)         | The audio analyzer service                                          |

## Directory Structure

- `index.php`: Home page (quick picks, mixes, albums for you).
- `account/`: Login, signup, profile, settings and listening history pages.
- `admin/`: Admin area for adding and editing songs, albums, artists, labels, playlists and users.
- `api/v1/`: The REST API (router, routes and one file per endpoint).
- `components/`: Shared page parts (top bar, sidebar, player) and JavaScript (API client, player, cards).
- `controller/`: Backend logic and database access.
- `create/`: Pages for releasing songs and albums, creating artists and playlists.
- `database/`: Migrations and the migration runner.
- `discover/`: Discover songs, albums, artists and playlists.
- `docker/`: nginx, PHP and analyzer configuration for the Docker images.
- `objects/`: PHP classes for the entities (`Song`, `Album`, `Artist`, `Playlist`, `User`, `Label`, `Image`, `Audio`).
- `search/`: Search across all entities.
- `tools/`: CLI tools (audio analysis, media cleanup, backups, bulk import).
- `view/`: Detail pages of songs, albums, artists, labels and playlists.
- `data/`: Uploaded images and audio (never served directly).

## Entity Overview

- **User:** An account with username, email, password, access/admin/artist flags and a profile image.
- **Artist:** Name, image, description and active dates, optionally linked to a user.
- **Song:** Title, credited artists, genre, release date, audio, cover, ISRC and lyrics.
- **Album:** Songs in track order with title, artists, release date, label, catalog number and cover.
- **Label:** Record label with name, image and description.
- **Playlist:** User-created song collections, public or private. Every user has a Liked Music playlist.

## Getting Started

1. **Clone the repository:**
   ```bash
   git clone https://github.com/R4ZXRN3T/BeatStream.git
   ```

2. **Start the development environment:**
   ```bash
   docker compose up -d --build
   ```
   This starts nginx, PHP, PostgreSQL and the audio analyzer. See [docs/INSTALL.md](docs/INSTALL.md) for details, a
   manual installation
   and upgrading an existing database.

3. **Access BeatStream:**
   Open <http://localhost:8080> and sign up/log in.

## Dependencies

- Docker for development, or manually:
- PHP 8.5+ (Docker uses the latest release)
- Web server (nginx, Apache, etc.)
- PostgreSQL with pgvector (Docker: `pgvector/pgvector`)
- ffmpeg (for audio file conversion) and Chromaprint (`fpcalc`, for recognizing songs that already exist)
- Python analyzer service for the recommendations (`docker/analyzer`, part of the Docker setup)
- libvips 8.15+ command line tools (for image processing)
- Composer (if any dependencies are added for future development)

## Customization

- Uploaded images and audio are stored in `data/` (or `BEATSTREAM_DATA_DIR`), which is never served directly.
- User/admin roles can be managed via the database or the admin interface.

## Contributing

Contributions, bug reports, and suggestions are welcome! Please fork the repository and open a pull request with your
changes.

## License

BeatStream is free software: you can redistribute it and/or modify it under the terms of the GNU General Public
License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later
version (`GPL-3.0-or-later`). See [LICENSE](LICENSE) for the full text.

BeatStream is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied
warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.

Bundled and downloaded third-party parts keep their own licenses: the Inter font (`assets/fonts/inter/LICENSE.txt`)
and the Discogs-EffNet model used by the analyzer (CC BY-NC-SA 4.0, non-commercial use, see
[docker/analyzer/README.md](docker/analyzer/README.md#license-of-the-model)).

## Authors

Created by [R4ZXRN3T](https://github.com/R4ZXRN3T).

Font used for logo: [Venite Adoremus](https://www.fontspace.com/venite-adoremus-font-f108412).
