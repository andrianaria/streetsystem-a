CREATE TABLE IF NOT EXISTS `performance_outlet_setting` (
  `outlet_id` INT NOT NULL,
  `baseline_target` DECIMAL(18,2) NOT NULL DEFAULT 120000000,
  `optimal_target` DECIMAL(18,2) NOT NULL DEFAULT 180000000,
  `profit_sharing_percent` DECIMAL(8,4) NOT NULL DEFAULT 95,
  `franchisee_percent` DECIMAL(8,4) NOT NULL DEFAULT 70,
  `management_percent` DECIMAL(8,4) NOT NULL DEFAULT 30,
  `reserved_percent` DECIMAL(8,4) NOT NULL DEFAULT 5,
  `food_cost_target_percent` DECIMAL(8,4) NOT NULL DEFAULT 45,
  `payroll_target_percent` DECIMAL(8,4) NOT NULL DEFAULT 20,
  `profit_margin_target_percent` DECIMAL(8,4) NOT NULL DEFAULT 20,
  `tax_download_mode` VARCHAR(20) NOT NULL DEFAULT 'pb1_sc',
  `tax_download_effective_period` VARCHAR(7) DEFAULT NULL,
  `created_by` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME DEFAULT NULL,
  `updated_by` VARCHAR(100) DEFAULT NULL,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`outlet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `performance_investment_item` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `outlet_id` INT NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `amount` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `notes` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME DEFAULT NULL,
  `updated_by` VARCHAR(100) DEFAULT NULL,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_performance_investment_outlet` (`outlet_id`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `performance_monthly_snapshot` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `outlet_id` INT NOT NULL,
  `period` VARCHAR(7) NOT NULL,
  `report_mode` VARCHAR(20) NOT NULL DEFAULT 'original',
  `google_rating` DECIMAL(5,2) DEFAULT NULL,
  `google_review_count` INT DEFAULT NULL,
  `google_rating_delta` DECIMAL(5,2) DEFAULT NULL,
  `manual_calc_json` MEDIUMTEXT DEFAULT NULL,
  `metrics_json` MEDIUMTEXT DEFAULT NULL,
  `so_fhr_comparison_json` MEDIUMTEXT DEFAULT NULL,
  `unrecorded_mutation_json` MEDIUMTEXT DEFAULT NULL,
  `notes` MEDIUMTEXT DEFAULT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'DRAFT',
  `generated_by` VARCHAR(100) DEFAULT NULL,
  `generated_at` DATETIME DEFAULT NULL,
  `finalized_by` VARCHAR(100) DEFAULT NULL,
  `finalized_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_performance_snapshot` (`outlet_id`, `period`, `report_mode`),
  KEY `idx_performance_snapshot_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `performance_metric_override` (
  `outlet_id` INT NOT NULL,
  `period` VARCHAR(7) NOT NULL,
  `report_mode` VARCHAR(20) NOT NULL DEFAULT 'original',
  `gross_omzet` DECIMAL(18,2) DEFAULT NULL,
  `nett_revenue` DECIMAL(18,2) DEFAULT NULL,
  `profit` DECIMAL(18,2) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `updated_by` VARCHAR(100) DEFAULT NULL,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`outlet_id`, `period`, `report_mode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `performance_snapshot_allocation` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `snapshot_id` BIGINT UNSIGNED NOT NULL,
  `outlet_id` INT NOT NULL,
  `period` VARCHAR(7) NOT NULL,
  `profit_amount` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `profit_sharing_percent` DECIMAL(8,4) NOT NULL DEFAULT 0,
  `franchisee_percent` DECIMAL(8,4) NOT NULL DEFAULT 0,
  `management_percent` DECIMAL(8,4) NOT NULL DEFAULT 0,
  `franchisee_amount` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `management_amount` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `investment_return_amount` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `reserve_cash_amount` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `created_by` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_performance_allocation_snapshot` (`snapshot_id`),
  KEY `idx_performance_allocation_outlet_period` (`outlet_id`, `period`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `performance_reserve_adjustment` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `outlet_id` INT NOT NULL,
  `period` VARCHAR(7) NOT NULL,
  `adjustment_type` VARCHAR(30) NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `amount` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `created_by` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_reserve_adjustment_outlet_period` (`outlet_id`, `period`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `role_page_permissions` (`role_id`, `page_key`, `can_view`, `can_edit`) VALUES
  (5, 'app.performancereport', 1, 1),
  (2, 'app.performancereport', 1, 1)
ON DUPLICATE KEY UPDATE
  `can_view` = VALUES(`can_view`),
  `can_edit` = VALUES(`can_edit`);
