CREATE TABLE IF NOT EXISTS `dashboard_monitoring_setting` (
    `setting_id` TINYINT UNSIGNED NOT NULL,
    `debt_inventory_target_percent` DECIMAL(7,2) NOT NULL DEFAULT 150.00,
    `updated_by` VARCHAR(100) DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `dashboard_monitoring_snapshot` (
    `snapshot_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `review_date` DATE NOT NULL,
    `inventory_value` DECIMAL(18,2) DEFAULT NULL,
    `inventory_snapshot_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `inventory_latest_snapshot` DATE DEFAULT NULL,
    `supplier_debt` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `overdue_amount` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `po_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `overdue_po_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `overdue_ratio` DECIMAL(9,4) DEFAULT NULL,
    `debt_inventory_ratio` DECIMAL(9,4) DEFAULT NULL,
    `target_percent` DECIMAL(7,2) NOT NULL DEFAULT 150.00,
    `risk_status` VARCHAR(30) DEFAULT NULL,
    `captured_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`snapshot_id`),
    UNIQUE KEY `uq_dashboard_monitoring_snapshot_date` (`review_date`),
    KEY `idx_dashboard_monitoring_snapshot_review_date` (`review_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `dashboard_monitoring_snapshot_detail` (
    `detail_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `snapshot_id` BIGINT UNSIGNED NOT NULL,
    `po_id` BIGINT UNSIGNED DEFAULT NULL,
    `po_code` VARCHAR(45) NOT NULL,
    `supplier_name` VARCHAR(150) DEFAULT NULL,
    `amount` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    `receiving_date` DATE DEFAULT NULL,
    `eta_date` DATE DEFAULT NULL,
    `top_days` INT UNSIGNED DEFAULT NULL,
    `due_date` DATE DEFAULT NULL,
    `is_overdue` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`detail_id`),
    KEY `idx_dashboard_monitoring_detail_snapshot` (`snapshot_id`),
    CONSTRAINT `fk_dashboard_monitoring_detail_snapshot` FOREIGN KEY (`snapshot_id`) REFERENCES `dashboard_monitoring_snapshot` (`snapshot_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `dashboard_monitoring_setting` (`setting_id`, `debt_inventory_target_percent`)
VALUES (1, 150.00)
ON DUPLICATE KEY UPDATE `setting_id` = `setting_id`;

INSERT INTO `role_page_permissions` (`role_id`, `page_key`, `can_view`, `can_edit`)
SELECT `role_id`, 'app.dashboardmonitoring', 1, 1
FROM `roles`
WHERE `role_id` IN (1, 5)
  AND NOT EXISTS (
    SELECT 1 FROM `role_page_permissions` p
    WHERE p.`role_id` = `roles`.`role_id` AND p.`page_key` = 'app.dashboardmonitoring'
  );
