-- Migration: 20261026_phase7_governance_reviews_coupons_up.sql
-- Subsystems:
-- 1. Role-based Admin Users & Governance
-- 2. Customer Product Reviews & Star Ratings
-- 3. Promotional Discount Coupon Engine
-- 4. Product Unit Cost normalization for profit & margin analytics

-- 1. Admin roles and metadata
ALTER TABLE `admin`
  ADD COLUMN IF NOT EXISTS `role` ENUM('super_admin', 'order_manager', 'catalog_editor', 'support') NOT NULL DEFAULT 'super_admin' AFTER `password`,
  ADD COLUMN IF NOT EXISTS `name` VARCHAR(100) NOT NULL DEFAULT 'Administrator' AFTER `role`,
  ADD COLUMN IF NOT EXISTS `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `name`,
  ADD COLUMN IF NOT EXISTS `last_login_at` DATETIME NULL AFTER `is_active`,
  ADD COLUMN IF NOT EXISTS `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `last_login_at`;

-- 2. Product Reviews table
CREATE TABLE IF NOT EXISTS `product_reviews` (
  `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT(11) NOT NULL,
  `user_id` INT(11) NOT NULL,
  `rating` TINYINT(1) NOT NULL DEFAULT 5,
  `headline` VARCHAR(150) NOT NULL,
  `review_text` TEXT NOT NULL,
  `status` ENUM('approved', 'pending', 'rejected') NOT NULL DEFAULT 'approved',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_review_product_status` (`product_id`, `status`),
  KEY `idx_review_user` (`user_id`),
  UNIQUE KEY `idx_user_product_review` (`user_id`, `product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Coupons table
CREATE TABLE IF NOT EXISTS `coupons` (
  `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(30) NOT NULL UNIQUE,
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `discount_type` ENUM('percentage', 'fixed') NOT NULL DEFAULT 'percentage',
  `discount_value` DECIMAL(10,2) NOT NULL,
  `min_order_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `max_discount_amount` DECIMAL(10,2) NULL,
  `max_uses` INT(11) NOT NULL DEFAULT 0,
  `used_count` INT(11) NOT NULL DEFAULT 0,
  `expires_at` DATETIME NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_coupon_code_active` (`code`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 4. Coupon Redemptions ledger table
CREATE TABLE IF NOT EXISTS `coupon_redemptions` (
  `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `coupon_id` INT(11) NOT NULL,
  `coupon_code` VARCHAR(30) NOT NULL,
  `user_id` INT(11) NOT NULL,
  `order_reference` VARCHAR(100) NOT NULL,
  `discount_amount` DECIMAL(10,2) NOT NULL,
  `order_subtotal` DECIMAL(10,2) NOT NULL,
  `redeemed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_redemption_user` (`user_id`),
  KEY `idx_redemption_coupon` (`coupon_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 5. Seed standard promotional coupons
INSERT INTO `coupons` (`code`, `description`, `discount_type`, `discount_value`, `min_order_amount`, `max_discount_amount`, `max_uses`, `is_active`)
VALUES
  ('VAARSA10', '10% off on all organic orders above ₹499 (Max ₹150)', 'percentage', 10.00, 499.00, 150.00, 500, 1),
  ('ORGANIC50', 'Flat ₹50 off on essential pantry staples above ₹350', 'fixed', 50.00, 350.00, NULL, 1000, 1),
  ('WELCOME100', 'Special ₹100 harvest savings on bulk orders above ₹799', 'fixed', 100.00, 799.00, NULL, 250, 1)
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- 6. Update realistic product cost prices for profit analytics
UPDATE `products` SET `unit_cost` = 140.00 WHERE `id` = 1; -- Turmeric
UPDATE `products` SET `unit_cost` = 260.00 WHERE `id` = 2; -- Cashews
UPDATE `products` SET `unit_cost` = 190.00 WHERE `id` = 3; -- Almonds
UPDATE `products` SET `unit_cost` = 110.00 WHERE `id` = 4; -- Palm Candy
UPDATE `products` SET `unit_cost` = 85.00  WHERE `id` = 5; -- Palm Mishri
UPDATE `products` SET `unit_cost` = 480.00 WHERE `id` = 6; -- Gir Cow Ghee
UPDATE `products` SET `unit_cost` = 130.00 WHERE `id` = 7; -- Premium Almond
