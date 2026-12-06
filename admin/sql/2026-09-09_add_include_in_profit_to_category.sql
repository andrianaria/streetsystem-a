ALTER TABLE `category`
  ADD COLUMN `include_in_profit` TINYINT NOT NULL DEFAULT 1 AFTER `is_active`;

INSERT INTO `category`
  (`category_name`, `type`, `outlet_id`, `remarks`, `payment_id`, `is_fee`, `is_active`, `include_in_profit`)
SELECT
  'SERVICE CHARGE',
  'EXPENSE',
  0,
  'Pengurang cash flow; tidak dihitung ulang pada laporan profit.',
  0,
  0,
  1,
  0
WHERE NOT EXISTS (
  SELECT 1
  FROM `category`
  WHERE UPPER(TRIM(`category_name`)) = 'SERVICE CHARGE'
    AND `type` = 'EXPENSE'
);

UPDATE `category`
SET `include_in_profit` = 0
WHERE UPPER(TRIM(`category_name`)) = 'SERVICE CHARGE'
  AND `type` = 'EXPENSE';
