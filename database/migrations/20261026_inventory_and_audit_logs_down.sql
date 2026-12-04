-- Phase 3 Inventory Quantity Tracking and Admin Audit Logs Rollback
DROP TABLE IF EXISTS `admin_audit_logs`;

ALTER TABLE `products`
  DROP COLUMN IF EXISTS `low_stock_threshold`,
  DROP COLUMN IF EXISTS `stock_quantity`;
