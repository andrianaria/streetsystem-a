-- Create royalty_invoice table in rollrock_admin
-- Stores monthly royalty invoice snapshot + payment status per outlet

CREATE TABLE IF NOT EXISTS `royalty_invoice` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `outlet_id` INT NOT NULL,
  `month` CHAR(7) NOT NULL, -- YYYY-MM
  `gross_omzet` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `pb1` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `service_charge` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `commission_fee` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `nett_omzet` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `nett_revenue_target` BIGINT NOT NULL DEFAULT 20000000,
  `discount50` TINYINT(1) NOT NULL DEFAULT 0,
  `royalty_base` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `royalty_due` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(16) NOT NULL DEFAULT 'UNPAID', -- UNPAID | PAID
  `paid_at` DATETIME NULL,
  `paid_by` VARCHAR(64) NULL,
  `paid_ref` VARCHAR(128) NULL,
  `notes` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_outlet_month` (`outlet_id`, `month`),
  KEY `idx_month` (`month`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

