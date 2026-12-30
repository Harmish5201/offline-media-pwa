# Offline Media & Playback History PWA

> **Showcase notice:** This is a sanitized version of a feature built for a live web platform. Hardcoded credentials, live domain URLs, and company-specific branding/identifiers have been replaced with generic placeholders and configuration options. The UI labels and API error messages are in German.

A lightweight Progressive Web App (PWA) layer for PHP websites that lets logged-in users download HTML5 audio and Vimeo videos for offline playback, automatically resume where they left off, and browse everything from a single playback history page.

## What was the main goal of the project?

The site already hosted audio lessons, podcasts, and embedded Vimeo videos, but users had to stay online to consume them and lost their place when switching between desktop and mobile. I wanted to add three things without replacing the existing PHP backend:

- Offline downloads for both `<audio>` elements and Vimeo `<iframe>` embeds, stored locally in the browser.
- Automatic playback progress syncing between `localStorage` and MySQL so users can pick up where they stopped across devices.
- A playback history page (`php/wiedergabeverlauf.php`) that merges server-side history with locally cached downloads and still works when the device goes offline.

## For what domain / company was it built?

This was built during my internship for **Landsiedel NLP Training** to support their German e-learning and media portal. In this public repository, brand names, asset URLs, IndexedDB database names, and `localStorage` key prefixes have been generalized so the code can be dropped into any similar PHP media site.

## Screenshots

![Playback history page showing video and audio cards with progress bars](docs/screenshots/playback-history.png)
*Playback history page with filter pills, progress bars, and resume buttons.*

![Video player page with Vimeo embed and offline download button](docs/screenshots/video-offline-download.jpg)
*Vimeo embed resumed at the saved position (15:22) with the offline download button injected underneath.*

![Playback history filtered to downloaded items only](docs/screenshots/downloads-filter.png)
*Playback history with the "Nur Downloads" toggle enabled, showing a locally saved item and its delete button.*

## How I did it

Instead of bundling a frontend framework, the feature attaches to existing server-rendered PHP pages via two small includes: `pwa-head.php` (manifest link, theme color, and button styles) and `pwa-foot.php` (service worker registration and a dynamic module loader).

On page load, `pwa-foot.php` checks the DOM for `<audio>` tags or Vimeo `<iframe>` embeds and only imports `pwa-audio.js` or `pwa-video.js` when needed. That keeps pages without media free of extra script downloads.

- **Offline media storage:** Audio streams and MP4 files resolved through the Vimeo API are downloaded via `fetch()` + `ReadableStream` so users see live progress, then stored as blobs in IndexedDB (separate stores for `media-audio-downloads` and `media-video-downloads`). Video downloads also cache the thumbnail blob for offline display.
- **Progress sync:** While media plays, position updates are written to `localStorage` immediately and posted to `save-playback-progress.php` (throttled to every 5 seconds or 2 seconds of drift, plus forced saves on pause, end, `pagehide`, and tab hide). When a user hits 95% of the duration, the item is marked completed. On load, `get-playback-progress.php` compares local and database timestamps/positions and resumes from the newer point.
- **History retention:** After each upsert into `media_playback_progress`, the save endpoint keeps the 50 most recent entries per user and prunes older rows.
- **Service worker (`sw.js`):** Uses a network-first strategy for GET requests, caches visited pages and assets under `media-pwa-cache-v1`, skips `.mp3` and progress API requests, and falls back to the cached history or index page during offline navigation.
- **Audio lock-screen controls:** `pwa-audio.js` hooks into the browser Media Session API for play, pause, and ±10s seeking.

Desktop and mobile app variants live under `de/includes/` and `de/app/` so the existing host routing didn't have to change.

### Key files

| Path | Role |
| :--- | :--- |
| `sw.js` | Service worker with network-first caching and offline navigation fallback |
| `de/includes/pwa-head.php`, `de/includes/pwa-foot.php` | Manifest selector, button styles, SW registration, conditional JS loader |
| `de/includes/pwa-audio.js` | IndexedDB audio downloads, Media Session metadata, progress tracking |
| `de/includes/pwa-video.js` | Vimeo SDK tracker, MP4 download with progress bar, native offline `<video>` swap |
| `de/includes/get-vimeo-url.php` | Proxies the Vimeo API to return an MP4 link (default `720p`) and thumbnail URL |
| `de/includes/get-vimeo-thumb.php` | Redirects to a Vimeo video thumbnail with 7-day temp-file caching |
| `de/includes/save-playback-progress.php` | Upserts playback progress into MySQL and prunes each user's history to 50 rows |
| `de/includes/get-playback-progress.php` | Returns saved position for one item or the latest history list |
| `de/app/*` | Mobile app-view counterpart to `de/includes/` |
| `php/wiedergabeverlauf.php` | Playback history UI merging MySQL rows with IndexedDB offline entries |
| `php/db-connect.php` | Shared `mysqli` connection helper reading from `config.php` or env vars |
| `database/schema.sql` | Table definition for `media_playback_progress` |
| `config.example.php` | Template for app, database, and Vimeo API configuration |

## What tools did I use and why?

Plain PHP (`mysqli` + `curl`) matched the existing hosting environment without introducing Composer or a build step. On the frontend, vanilla ES modules handle everything directly in the browser, keeping the integration lightweight enough to drop into legacy PHP templates.

- PHP 8+ with `mysqli` and `curl`, using prepared statements for progress queries and server-side Vimeo API calls so the token stays off the client.
- MySQL / MariaDB stores playback positions in a single indexed table (`media_playback_progress`) via `ON DUPLICATE KEY UPDATE`.
- IndexedDB accessed through [`idb`](https://cdn.jsdelivr.net/npm/idb@8/+esm) from jsDelivr gives a tiny promise API for storing large audio/video blobs without a bundler.
- Vimeo Player SDK and REST API handle embedded iframe playback events (`timeupdate`, `pause`, `ended`) and fetch direct MP4 links and thumbnails.
- The browser Service Worker and Media Session APIs cover offline page navigation fallback, persistent storage requests (`navigator.storage.persist()`), and lock-screen audio controls.

## How to use / copy the project

### Requirements

- PHP 7.4 or newer (8.x recommended) with the `mysqli` and `curl` extensions enabled
- MySQL or MariaDB
- HTTPS (required by browsers for Service Workers and persistent storage, except on `localhost`)
- A Vimeo personal access token with access to your videos' MP4 file links (for offline video downloads and thumbnails)

### Setup

1. Clone or copy this directory into your web server's document root.
2. Create the database table from the schema file:
   ```bash
   mysql -u your_db_user -p your_database < database/schema.sql
   ```
3. Copy `config.example.php` to `config.php` and fill in your database credentials, app name, fallback asset paths, and `VIMEO_ACCESS_TOKEN`. You can also pass those same names as environment variables (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `VIMEO_ACCESS_TOKEN`, etc.).
4. Place your own icon and fallback assets at the paths referenced in `config.example.php`, `sw.js`, and the manifests (`/assets/img/pwa-logo-192.png`, `/assets/img/pwa-logo-512.png`, `/assets/img/audio-placeholder.png`, and `/assets/img/favicon.png`), or adjust those paths to match your site.
5. Make sure PHP has write access to the system temp directory (`sys_get_temp_dir()`) so `get-vimeo-thumb.php` can cache thumbnail URLs in `vimeo_thumbs/`.
6. Include `de/includes/pwa-head.php` inside `<head>` and `de/includes/pwa-foot.php` before `</body>` on any page that renders `<audio>` elements or Vimeo `<iframe>` embeds.
7. Ensure your login system sets one of the session keys checked by the endpoints (`$_SESSION['user_id']`, `$_SESSION['id']`, `$_SESSION['user']['id']`, or `$_SESSION['user_email']`).
8. Link users to `/php/wiedergabeverlauf.php` to view, filter, resume, and manage their downloads and playback history.

## Known limitations

- **UI language:** Visible text, alerts, and JSON error messages are in German.
- **Duplicate folder layout:** `de/app/` mirrors `de/includes/` to match the original host setup, with slight CSS/path differences. Notably, `de/app/pwa-foot.php` imports `/de/app/includes/pwa-audio.js` and `/de/app/includes/pwa-video.js`, so adjust those paths if you deploy `de/app/` as-is without an `includes/` subfolder.
- **Host layout includes:** `php/wiedergabeverlauf.php` checks for `/de/includes/stylesheets.php`, `header-all.php`, and `footer.php` before including them. When run standalone without the parent site's theme files, the page renders unstyled header/footer areas and relies on whatever Font Awesome / Bootstrap styles the host supplies.
- **Guest `user_id` parameter:** Both `get-playback-progress.php` and `save-playback-progress.php` accept a `user_id` query/POST parameter when no PHP session is present. Tighten or remove that fallback before deploying to a strict multi-user environment.
- **Direct MP4 URLs on Vimeo:** Offline video downloading requires a Vimeo plan and token scope that expose `files[].type === 'video/mp4'` through the API.
- **Local-only cards in history UI:** Dynamically created offline cards in `php/wiedergabeverlauf.php` insert `title` and `pageUrl` via `innerHTML`. If user-supplied or untrusted titles can end up in IndexedDB, switch those fields to `textContent` / attribute setters.
- **No `git`-managed build or test suite:** There is no bundler, package manifest, or automated test suite in this repository.
