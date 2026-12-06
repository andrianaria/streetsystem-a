-- User role/outlet assignment and management fee invoice support.
-- Safe to run more than once.

ALTER TABLE `users`
  MODIFY `outlet_id` VARCHAR(255) NOT NULL DEFAULT '';

INSERT INTO `roles` (`role_id`, `role_name`) VALUES
  (1, 'Superadmin'),
  (2, 'OutletOps'),
  (3, 'Staff'),
  (5, 'FinanceOps')
ON DUPLICATE KEY UPDATE
  `role_name` = VALUES(`role_name`);

UPDATE `users`
SET `role_id` = 3
WHERE `role_id` IS NULL
   OR `role_id` = ''
   OR `role_id` NOT IN (1, 2, 3, 5);

UPDATE `users`
SET `active` = 1
WHERE `active` IS NULL;

CREATE TABLE IF NOT EXISTS `management_fee_invoice` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `invoice_no` VARCHAR(64) NOT NULL,
  `outlet_id` INT NOT NULL,
  `cash_id` BIGINT UNSIGNED NOT NULL,
  `invoice_date` DATE NOT NULL,
  `period` VARCHAR(7) NOT NULL,
  `ref_no` VARCHAR(255) DEFAULT NULL,
  `basis_amount` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `percentage` DECIMAL(10,4) NOT NULL DEFAULT 0,
  `amount` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(20) NOT NULL DEFAULT 'UNPAID',
  `paid_at` DATETIME DEFAULT NULL,
  `paid_by` VARCHAR(100) DEFAULT NULL,
  `paid_ref` VARCHAR(255) DEFAULT NULL,
  `created_by` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME DEFAULT NULL,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_management_fee_cash` (`cash_id`),
  UNIQUE KEY `uq_management_fee_invoice_no` (`invoice_no`),
  KEY `idx_management_fee_outlet_period` (`outlet_id`, `period`),
  KEY `idx_management_fee_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `role_page_permissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` INT NOT NULL,
  `page_key` VARCHAR(64) NOT NULL,
  `can_view` TINYINT(1) NOT NULL DEFAULT 0,
  `can_edit` TINYINT(1) NOT NULL DEFAULT 0,
  `created_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_role_page` (`role_id`, `page_key`),
  KEY `idx_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DELETE FROM `role_page_permissions`
WHERE `role_id` IN (2, 3, 5);

INSERT INTO `role_page_permissions` (`role_id`, `page_key`, `can_view`, `can_edit`) VALUES
  (5, 'app.home', 1, 1),
  (5, 'app.warehouse', 1, 1),
  (5, 'app.inventory', 1, 1),
  (5, 'app.restock', 1, 1),
  (5, 'app.equipment', 1, 1),
  (5, 'app.pending', 1, 1),
  (5, 'app.po', 1, 1),
  (5, 'app.royalty', 1, 1),
  (5, 'app.managementfee', 1, 1),
  (5, 'app.finance', 1, 1),
  (5, 'app.dashboard', 1, 1),
  (5, 'app.alertwarning', 1, 1),
  (5, 'app.inputexternal', 1, 1),
  (5, 'app.cashflow', 1, 1),
  (5, 'app.stockusage', 1, 1),
  (5, 'app.stockopnamehistory', 1, 1),
  (5, 'app.inputstok', 1, 1),
  (5, 'app.laporanharian', 1, 1),
  (5, 'app.reportissue', 1, 1),
  (2, 'app.home', 1, 1),
  (2, 'app.dashboard', 1, 1),
  (2, 'app.alertwarning', 1, 1),
  (2, 'app.inputexternal', 1, 1),
  (2, 'app.cashflow', 1, 1),
  (2, 'app.stockusage', 1, 1),
  (2, 'app.stockopnamehistory', 1, 1),
  (2, 'app.inputstok', 1, 1),
  (2, 'app.laporanharian', 1, 1),
  (2, 'app.reportissue', 1, 1),
  (3, 'app.home', 1, 1),
  (3, 'app.inputstok', 1, 1),
  (3, 'app.laporanharian', 1, 1),
  (3, 'app.reportissue', 1, 1)
ON DUPLICATE KEY UPDATE
  `can_view` = VALUES(`can_view`),
  `can_edit` = VALUES(`can_edit`);
