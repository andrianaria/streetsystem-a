CREATE TABLE IF NOT EXISTS `outlet_purchasing_budget_setting` (
  `outlet_id` INT UNSIGNED NOT NULL,
  `budget_percent` DECIMAL(7,2) NOT NULL DEFAULT 40.00,
  `period_weeks` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `include_pb1` TINYINT(1) NOT NULL DEFAULT 0,
  `updated_by` VARCHAR(100) DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`outlet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `role_page_permissions` (`role_id`, `page_key`, `can_view`, `can_edit`)
SELECT `role_id`, 'app.outletpurchasingbudget', 1, 1
FROM `roles`
WHERE `role_id` IN (1, 2, 4, 5)
  AND NOT EXISTS (
    SELECT 1 FROM `role_page_permissions` p
    WHERE p.`role_id` = `roles`.`role_id` AND p.`page_key` = 'app.outletpurchasingbudget'
  );
