-- Migration for all 7 new features:
-- 1. ILMU2 ICS Sync + 2. Morning Briefing + 3. Finance Tracker + 4. Daily/Monthly Recurrence
-- 5. Web/SSL Alert + 7. Group Shared Calendar

ALTER TABLE `users`
  ADD COLUMN `ilmu_ics_url` TEXT NULL AFTER `google_connected`,
  ADD COLUMN `morning_briefing` TINYINT(1) NOT NULL DEFAULT 1 AFTER `ilmu_ics_url`,
  ADD COLUMN `last_briefing_date` DATE NULL AFTER `morning_briefing`;

ALTER TABLE `schedules`
  ADD COLUMN `group_chat_id` BIGINT NULL AFTER `user_id`,
  ADD COLUMN `recurrence_type` ENUM('none', 'daily', 'weekly', 'monthly') NOT NULL DEFAULT 'none' AFTER `is_recurring`,
  ADD KEY `idx_schedules_group_date` (`group_chat_id`, `event_date`, `status`);

ALTER TABLE `monitored_sites`
  ADD COLUMN `last_status` SMALLINT NULL AFTER `is_active`,
  ADD COLUMN `last_alert_at` DATETIME NULL AFTER `last_status`;

CREATE TABLE IF NOT EXISTS `transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `type` ENUM('income', 'expense') NOT NULL,
  `amount` BIGINT UNSIGNED NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `trans_date` DATE NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_transactions_user_date` (`user_id`, `trans_date`),
  CONSTRAINT `fk_transactions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
