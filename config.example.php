<?php
/**
 * Configuration template.
 * Copy this file to `config.php` (ignored by Git) and fill in your own values.
 * Environment variables take precedence when defined.
 */

// Application branding and URLs
define('APP_NAME', getenv('APP_NAME') ?: 'Media Library');
define('APP_DEBUG', filter_var(getenv('APP_DEBUG') ?: false, FILTER_VALIDATE_BOOLEAN));
define('LOGIN_URL', getenv('LOGIN_URL') ?: '/login.php');
define('FAVICON_URL', getenv('FAVICON_URL') ?: '/assets/img/favicon.png');
define('DEFAULT_VIDEO_THUMB', getenv('DEFAULT_VIDEO_THUMB') ?: '/assets/img/pwa-logo-512.png');
define('DEFAULT_AUDIO_THUMB', getenv('DEFAULT_AUDIO_THUMB') ?: '/assets/img/audio-placeholder.png');

// MySQL / MariaDB connection settings
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', (int)(getenv('DB_PORT') ?: 3306));
define('DB_NAME', getenv('DB_NAME') ?: 'your_database');
define('DB_USER', getenv('DB_USER') ?: 'your_db_user');
define('DB_PASS', getenv('DB_PASS') ?: 'your_db_password');
define('DB_CHARSET', getenv('DB_CHARSET') ?: 'utf8mb4');

// Vimeo API settings (needed for resolving MP4 download URLs and thumbnails)
// Create a personal access token with video_files / private access at https://developer.vimeo.com/
define('VIMEO_ACCESS_TOKEN', getenv('VIMEO_ACCESS_TOKEN') ?: 'your_vimeo_access_token');
define('VIMEO_DEFAULT_RENDITION', getenv('VIMEO_DEFAULT_RENDITION') ?: '720p');
