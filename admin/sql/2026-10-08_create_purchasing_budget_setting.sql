-- Global Purchasing Budget percentage used by the weekly purchasing analysis.
CREATE TABLE IF NOT EXISTS `purchasing_budget_setting` (
  `setting_id` TINYINT UNSIGNED NOT NULL,
  `budget_percent` DECIMAL(7,2) NOT NULL DEFAULT 100.00,
  `updated_by` VARCHAR(100) DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `role_page_permissions` (`role_id`, `page_key`, `can_view`, `can_edit`)
SELECT `role_id`, 'app.purchasingbudget', 1, 1
FROM `roles`
WHERE `role_id` IN (1, 5)
ON DUPLICATE KEY UPDATE `can_view` = VALUES(`can_view`), `can_edit` = VALUES(`can_edit`);
