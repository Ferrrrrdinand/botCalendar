-- Migration for Multi-Hosting cPanel & Website/SSL Monitor
CREATE TABLE IF NOT EXISTS `managed_hosts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `label` VARCHAR(100) NOT NULL,
  `cpanel_host` VARCHAR(255) NOT NULL,
  `cpanel_user` VARCHAR(100) NOT NULL,
  `api_token` VARCHAR(255) NOT NULL,
  `db_quota_mb` INT UNSIGNED NOT NULL DEFAULT 2048,
  `last_snapshot` LONGTEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_managed_host_user` (`cpanel_host`, `cpanel_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `monitored_sites` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `label` VARCHAR(100) NOT NULL,
  `url` VARCHAR(255) NOT NULL,
  `db_quota_mb` INT UNSIGNED NOT NULL DEFAULT 2048,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_monitored_url` (`url`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `monitored_sites` (`label`, `url`) VALUES
  ('Bot Calendar (toolsparthp)', 'https://bot.toolsparthp.site/'),
  ('toolsparthp.site', 'https://toolsparthp.site/'),
  ('ngalamfixpro.com', 'https://ngalamfixpro.com/'),
  ('ngalamfixpro.site', 'https://ngalamfixpro.site/'),
  ('Portfolio (ferdinandleandro)', 'https://www.ferdinandleandro.my.id/');
