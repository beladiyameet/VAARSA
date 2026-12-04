-- Review and rehearse on a restored backup before applying.
-- This migration intentionally preserves all existing payment_status values.
-- Owner-approved legacy rule: payment-completed orders are initialized as delivered.
-- This rule records an assumption; it does not verify shipment or delivery.
-- Other historical payment states remain unrecorded.
-- New application checkout rows write fulfillment_status='pending'.

ALTER TABLE `orders`
  ADD COLUMN `fulfillment_status`
    ENUM('pending', 'processing', 'shipped', 'delivered', 'cancelled')
    DEFAULT NULL
    AFTER `payment_status`;

UPDATE `orders`
SET `fulfillment_status` = 'delivered'
WHERE `payment_status` = 'completed'
  AND `fulfillment_status` IS NULL;

-- Verify payment values are unchanged and historical fulfillment reflects the rule:
-- SELECT fulfillment_status, payment_status, COUNT(*) FROM orders
--   GROUP BY fulfillment_status, payment_status ORDER BY fulfillment_status, payment_status;
--
-- Rollback only before any fulfillment status has been entered:
-- ALTER TABLE `orders` DROP COLUMN `fulfillment_status`;
