-- Phase 3 Inventory Quantity Tracking and Admin Audit Logs Migration
--
-- 1. Add stock_quantity and low_stock_threshold to products table.
-- 2. Create admin_audit_logs table to track administrative operations.

ALTER TABLE `products`
  ADD COLUMN IF NOT EXISTS `stock_quantity` int(11) NOT NULL DEFAULT 50 AFTER `unit_cost`,
  ADD COLUMN IF NOT EXISTS `low_stock_threshold` int(11) NOT NULL DEFAULT 10 AFTER `stock_quantity`;

CREATE TABLE IF NOT EXISTS `admin_audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admin_username` varchar(100) NOT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(50) NOT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_audit_logs_action` (`action`),
  KEY `idx_admin_audit_logs_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
