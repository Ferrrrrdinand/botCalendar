-- Migration to track all private & group chats for broadcast updates
CREATE TABLE IF NOT EXISTS `known_chats` (
  `chat_id` BIGINT NOT NULL,
  `chat_type` VARCHAR(30) NOT NULL DEFAULT 'private',
  `title` VARCHAR(255) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`chat_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `known_chats` (`chat_id`, `chat_type`, `title`)
SELECT DISTINCT `chat_id`, 'private', `first_name` FROM `users` WHERE `chat_id` != 0;
