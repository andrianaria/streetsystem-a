SET @has_bca_manual_excluded = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bca_bank_transaction_import'
      AND COLUMN_NAME = 'manual_excluded'
);
SET @add_bca_manual_excluded = IF(
    @has_bca_manual_excluded = 0,
    'ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_excluded TINYINT(1) NOT NULL DEFAULT 0 AFTER matched_category_id',
    'SELECT 1'
);
PREPARE add_bca_manual_excluded FROM @add_bca_manual_excluded;
EXECUTE add_bca_manual_excluded;
DEALLOCATE PREPARE add_bca_manual_excluded;
