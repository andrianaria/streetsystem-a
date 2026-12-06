ALTER TABLE cash_flow_daily
ADD COLUMN exclude_from_cashflow_profit TINYINT(1) NOT NULL DEFAULT 0 AFTER unpaid;
