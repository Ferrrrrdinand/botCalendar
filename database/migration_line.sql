-- Migration for LINE Messaging API Bot integration
ALTER TABLE `users`
  ADD COLUMN `line_user_id` VARCHAR(64) NULL AFTER `whatsapp_phone`,
  ADD UNIQUE KEY `uq_users_line_user_id` (`line_user_id`);
