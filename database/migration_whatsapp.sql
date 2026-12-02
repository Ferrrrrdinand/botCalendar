-- Migration to add WhatsApp Cloud API support to existing database
ALTER TABLE `users`
  MODIFY `telegram_user_id` BIGINT NULL,
  MODIFY `chat_id` BIGINT NOT NULL DEFAULT 0,
  ADD COLUMN `whatsapp_phone` VARCHAR(30) NULL AFTER `chat_id`,
  ADD UNIQUE KEY `uq_users_whatsapp_phone` (`whatsapp_phone`);
