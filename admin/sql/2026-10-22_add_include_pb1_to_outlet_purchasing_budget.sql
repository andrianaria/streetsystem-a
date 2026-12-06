ALTER TABLE `outlet_purchasing_budget_setting`
  ADD COLUMN `include_pb1` TINYINT(1) NOT NULL DEFAULT 0 AFTER `period_weeks`;
