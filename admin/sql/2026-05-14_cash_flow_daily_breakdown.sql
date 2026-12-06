-- Stores per-item breakdown for synced SO-FHR split rows in rollrock_admin.cash_flow_daily
-- Run this on rollrock_admin database.

CREATE TABLE IF NOT EXISTS `cash_flow_daily_breakdown` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cash_id` INT NOT NULL,
  `bucket` VARCHAR(32) NOT NULL, -- ingredients | shipping | other_tools
  `catalog_id` INT NULL,
  `item_name` VARCHAR(255) NOT NULL DEFAULT '',
  `qty` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `unit_nett` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `line_total` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `created_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cash_id` (`cash_id`),
  KEY `idx_cash_bucket` (`cash_id`, `bucket`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

