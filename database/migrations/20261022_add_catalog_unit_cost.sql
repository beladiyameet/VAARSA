-- Apply only after rehearsing on an isolated copy and checking the column is absent.
-- Existing products remain NULL until an administrator supplies a real unit cost.
-- This does not update orders or create historical cost snapshots.

ALTER TABLE `products`
  ADD COLUMN `unit_cost` decimal(10,2) NULL DEFAULT NULL AFTER `real_price`;

-- Verify:
-- SHOW COLUMNS FROM products LIKE 'unit_cost';
-- SELECT COUNT(*) FROM products WHERE unit_cost IS NOT NULL; -- expected 0 immediately after migration
