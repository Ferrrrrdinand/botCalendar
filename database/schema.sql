-- Personal AI Secretary Bot - MySQL 8+ Schema
-- Timezone: Asia/Jakarta (+07:00)

CREATE DATABASE IF NOT EXISTS `ai_secretary_bot`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `ai_secretary_bot`;

-- 1. Users table
CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `telegram_user_id` BIGINT NULL,
  `chat_id` BIGINT NOT NULL DEFAULT 0,
  `whatsapp_phone` VARCHAR(30) NULL,
  `username` VARCHAR(100) NULL,
  `first_name` VARCHAR(150) NULL,
  `role` ENUM('owner', 'user') NOT NULL DEFAULT 'user',
  `last_name` VARCHAR(150) NULL,
  `timezone` VARCHAR(64) NOT NULL DEFAULT 'Asia/Jakarta',
  `google_connected` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_telegram_user_id` (`telegram_user_id`),
  UNIQUE KEY `uq_users_whatsapp_phone` (`whatsapp_phone`),
  KEY `idx_users_chat_id` (`chat_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Schedules table
CREATE TABLE IF NOT EXISTS `schedules` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `category` ENUM('schedule', 'task', 'class') NOT NULL DEFAULT 'schedule',
  `description` TEXT NULL,
  `location` VARCHAR(255) NULL,
  `event_date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 60,
  `reminder_minutes` INT UNSIGNED NOT NULL DEFAULT 15,
  `is_recurring` TINYINT(1) NOT NULL DEFAULT 0,
  `recurrence_count` INT UNSIGNED NOT NULL DEFAULT 1,
  `google_event_id` VARCHAR(255) NULL,
  `sync_status` ENUM('local_only', 'pending_sync', 'synced', 'sync_failed') NOT NULL DEFAULT 'local_only',
  `status` ENUM('active', 'completed', 'cancelled') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_schedules_user_date` (`user_id`, `event_date`, `start_time`),
  KEY `idx_schedules_category` (`user_id`, `category`, `status`),
  KEY `idx_schedules_status` (`status`),
  KEY `idx_schedules_google_event` (`google_event_id`),
  CONSTRAINT `fk_schedules_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Reminders table
CREATE TABLE IF NOT EXISTS `reminders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `schedule_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `remind_at` DATETIME NOT NULL,
  `is_sent` TINYINT(1) NOT NULL DEFAULT 0,
  `sent_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_reminders_due` (`is_sent`, `remind_at`),
  KEY `idx_reminders_schedule` (`schedule_id`),
  CONSTRAINT `fk_reminders_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reminders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Conversation Contexts (Context Manager)
CREATE TABLE IF NOT EXISTS `conversation_contexts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `chat_id` BIGINT NOT NULL,
  `intent` VARCHAR(50) NOT NULL,
  `pending_entities` JSON NOT NULL,
  `awaiting_field` VARCHAR(50) NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_context_user_chat` (`user_id`, `chat_id`),
  KEY `idx_context_expires` (`expires_at`),
  CONSTRAINT `fk_context_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Google OAuth 2.0 Tokens
CREATE TABLE IF NOT EXISTS `google_tokens` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `access_token` TEXT NOT NULL,
  `refresh_token` TEXT NULL,
  `token_type` VARCHAR(50) NOT NULL DEFAULT 'Bearer',
  `expires_at` DATETIME NOT NULL,
  `calendar_id` VARCHAR(255) NOT NULL DEFAULT 'primary',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_google_tokens_user` (`user_id`),
  CONSTRAINT `fk_google_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. OAuth State CSRF Protection
CREATE TABLE IF NOT EXISTS `oauth_states` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `state_token` VARCHAR(128) NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_oauth_state_token` (`state_token`),
  KEY `idx_oauth_states_expires` (`expires_at`),
  CONSTRAINT `fk_oauth_states_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Activity / NLP Debug Logs
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL,
  `raw_message` TEXT NOT NULL,
  `detected_intent` VARCHAR(50) NULL,
  `extracted_entities` JSON NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activity_logs_user` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
