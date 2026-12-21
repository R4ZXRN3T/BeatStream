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
- **Admin Controls:** Admin users can add or edit albums, playlists, and perform user management tasks.
- **Search & Discovery:** Powerful search tools to find songs, albums, artists, or playlists. Discover recommended and
  trending music.
- **Recommendations:** Based on how songs sound (audio embeddings, no genre tags needed) and what you listen to: quick
  picks, albums for you, mixes per sound, radio and autoplay, "For you" discover pages. A listening history you can view, edit and
  pause, and a switch to turn recommendations off. Songs that are uploaded again (e.g. in a higher resolution) are
  recognized by their audio fingerprint.
- **Image Support:** Album and playlist covers, artist images, and thumbnails are supported.
- **Music Playback:** Supports queueing and streaming music files, volume normalization (loud, medium, quiet), a
  waveform seek bar and a spectrum behind the player.

## Directory Structure

- `account/`: User authentication, profile management, login, and signup pages.
- `admin/`: Admin-specific pages for adding/viewing albums and playlists.
- `controller`: Backend logic for handling requests and database interactions.
- `discover/`: Discover music by albums, artists, or songs.
- `search/`: Search functionality across all music entities.
- `objects`: PHP classes representing core entities like `Album`, `Artist`, `User`, and `Playlist`.
- `home/`: Main landing page and personalized recommendations.

## Entity Overview

- **User:** Represents a user account with fields for username, email, password, admin/artist status, and profile
  images.
- **Artist:** Metadata for artists including name, images, and active dates.
- **Album:** Collection of songs with name, images, artists, duration, and length.
- **Playlist:** User-created music collections with name, songs, creator, images, duration, and length.

## Getting Started

1. **Clone the repository:**
   ```bash
   git clone https://github.com/R4ZXRN3T/BeatStream.git
   ```

2. **Start the development environment:**
   ```bash
   docker compose up -d --build
   ```
   This starts nginx, PHP, PostgreSQL and the audio analyzer. See [docs/INSTALL.md](docs/INSTALL.md) for details, a manual installation
   and upgrading an existing database.

3. **Access BeatStream:**
   Open <http://localhost:8080> and sign up/log in.

## Dependencies

- Docker for development, or manually:
- PHP 8.2+ (Docker uses the latest release)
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

This project is licensed under the MIT License.

## Authors

Created by [R4ZXRN3T](https://github.com/R4ZXRN3T).

Font used for logo: [Venite Adoremus](https://www.fontspace.com/venite-adoremus-font-f108412).
