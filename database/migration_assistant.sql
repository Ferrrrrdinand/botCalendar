-- Migration to add Assistant features: task deadlines & recurring class schedules
ALTER TABLE `schedules`
  ADD COLUMN `category` ENUM('schedule', 'task', 'class') NOT NULL DEFAULT 'schedule' AFTER `title`,
  ADD COLUMN `is_recurring` TINYINT(1) NOT NULL DEFAULT 0 AFTER `reminder_minutes`,
  ADD COLUMN `recurrence_count` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `is_recurring`,
  ADD KEY `idx_schedules_category` (`user_id`, `category`, `status`);
