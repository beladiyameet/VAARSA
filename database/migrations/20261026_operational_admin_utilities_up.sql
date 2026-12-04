-- Migration: 20261026_operational_admin_utilities_up.sql
-- Operational Admin Utilities: Stock Movements Ledger and Order Notes
--
-- 1. Create stock_movements ledger table to record every inventory delta.
-- 2. Add admin_notes column to orders table for fulfillment notes.

CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `movement_type` enum('order_reservation','order_cancellation','manual_adjustment','restock','correction') NOT NULL,
  `quantity_change` int(11) NOT NULL,
  `resulting_stock` int(11) NOT NULL,
  `reference_id` varchar(64) DEFAULT NULL,
  `actor_username` varchar(100) NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_stock_product_created` (`product_id`,`created_at`),
  KEY `idx_stock_movement_type` (`movement_type`),
  KEY `idx_stock_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `admin_notes` text NULL AFTER `order_date`;
