ALTER TABLE `cash_flow_daily`
  ADD INDEX `idx_cash_flow_daily_outlet_date` (`outlet_id`, `cash_date`),
  ADD INDEX `idx_cash_flow_daily_outlet_date_header` (`outlet_id`, `cash_date`, `header_id`),
  ADD INDEX `idx_cash_flow_daily_outlet_date_category` (`outlet_id`, `cash_date`, `category_id`),
  ADD INDEX `idx_cash_flow_daily_header` (`header_id`),
  ADD INDEX `idx_cash_flow_daily_category` (`category_id`);

ALTER TABLE `cash_flow_header`
  ADD INDEX `idx_cash_flow_header_outlet_date` (`outlet_id`, `cash_date`);
