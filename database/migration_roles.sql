-- Migration to add Owner vs User roles
ALTER TABLE `users`
  ADD COLUMN `role` ENUM('owner', 'user') NOT NULL DEFAULT 'user' AFTER `first_name`;
