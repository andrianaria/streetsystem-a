ALTER TABLE `bca_bank_transaction_import`
  ADD COLUMN `is_cash_deposit` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_so_fhr`;
