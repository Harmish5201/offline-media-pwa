-- Reconstructed schema for the playback progress tracking table.
-- No real user or media rows are included.

CREATE TABLE IF NOT EXISTS `media_playback_progress` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` VARCHAR(255) NOT NULL,
  `media_id` VARCHAR(255) NOT NULL,
  `media_type` ENUM('audio', 'video') NOT NULL DEFAULT 'video',
  `title` VARCHAR(255) NOT NULL DEFAULT '',
  `page_url` VARCHAR(512) NOT NULL DEFAULT '',
  `last_position` DOUBLE NOT NULL DEFAULT 0,
  `duration` DOUBLE NOT NULL DEFAULT 0,
  `is_completed` TINYINT(1) NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_media` (`user_id`, `media_id`),
  KEY `idx_user_updated` (`user_id`, `updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
