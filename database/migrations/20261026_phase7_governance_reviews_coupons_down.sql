-- Rollback migration: 20261026_phase7_governance_reviews_coupons_down.sql

DROP TABLE IF EXISTS `coupon_redemptions`;
DROP TABLE IF EXISTS `coupons`;
DROP TABLE IF EXISTS `product_reviews`;

ALTER TABLE `admin`
  DROP COLUMN IF EXISTS `created_at`,
  DROP COLUMN IF EXISTS `last_login_at`,
  DROP COLUMN IF EXISTS `is_active`,
  DROP COLUMN IF EXISTS `name`,
  DROP COLUMN IF EXISTS `role`;
