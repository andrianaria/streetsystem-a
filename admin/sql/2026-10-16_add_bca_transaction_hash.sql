SET @has_bca_hash_column = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cash_flow_daily'
      AND COLUMN_NAME = 'bca_transaction_hash'
);
SET @add_bca_hash_column = IF(
    @has_bca_hash_column = 0,
    'ALTER TABLE cash_flow_daily ADD COLUMN bca_transaction_hash CHAR(64) DEFAULT NULL AFTER is_bca_mutation',
    'SELECT 1'
);
PREPARE add_bca_hash_column FROM @add_bca_hash_column;
EXECUTE add_bca_hash_column;
DEALLOCATE PREPARE add_bca_hash_column;

SET @has_bca_hash_index = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cash_flow_daily'
      AND INDEX_NAME = 'idx_cash_flow_bca_hash'
);
SET @add_bca_hash_index = IF(
    @has_bca_hash_index = 0,
    'ALTER TABLE cash_flow_daily ADD KEY idx_cash_flow_bca_hash (outlet_id, bca_transaction_hash)',
    'SELECT 1'
);
PREPARE add_bca_hash_index FROM @add_bca_hash_index;
EXECUTE add_bca_hash_index;
DEALLOCATE PREPARE add_bca_hash_index;
