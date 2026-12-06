-- Add opening_date to rollrock_admin.outlet
-- Used for royalty discount default (< 1 year)

ALTER TABLE `outlet`
  ADD COLUMN `opening_date` DATE NULL AFTER `status`;

