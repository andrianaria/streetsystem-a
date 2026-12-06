-- Add nett_revenue_target to rollrock_admin.outlet
-- Default: 20000000 (royalty free threshold based on nett omzet)

ALTER TABLE `outlet`
  ADD COLUMN `nett_revenue_target` BIGINT NOT NULL DEFAULT 20000000 AFTER `status`;

