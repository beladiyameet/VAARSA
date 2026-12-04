-- Migration: 20261026_operational_admin_utilities_down.sql
-- Rolls back stock_movements ledger table and admin_notes column.

DROP TABLE IF EXISTS `stock_movements`;

ALTER TABLE `orders`
  DROP COLUMN IF EXISTS `admin_notes`;
