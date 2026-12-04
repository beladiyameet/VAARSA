-- Migration: 20261026_phase8_shipping_returns_support_up.sql
-- Phase 8 & 9: Dynamic Shipping Rates, Customer Returns & WhatsApp Support

-- 1. Create order_returns table
CREATE TABLE IF NOT EXISTS `order_returns` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` BIGINT NOT NULL,
    `user_id` INT NOT NULL,
    `product_id` INT DEFAULT NULL,
    `request_type` ENUM('return_refund', 'replacement') NOT NULL DEFAULT 'return_refund',
    `reason` VARCHAR(255) NOT NULL,
    `customer_notes` TEXT DEFAULT NULL,
    `status` ENUM('pending', 'approved', 'rejected', 'completed') NOT NULL DEFAULT 'pending',
    `admin_notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_order_id` (`order_id`),
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Seed site_content settings for Shipping and WhatsApp Support
INSERT INTO `site_content` (`content_key`, `section_group`, `label`, `content_value`)
VALUES
('shipping_free_threshold', 'home', 'Free Delivery Minimum (₹)', '499.00'),
('shipping_standard_fee', 'home', 'Standard Delivery Fee (₹)', '49.00'),
('shipping_enabled', 'home', 'Dynamic Shipping Active (1=Yes, 0=No)', '1'),
('home_whatsapp_number', 'contact', 'WhatsApp Support Number', '919876543210'),
('home_whatsapp_enabled', 'contact', 'Enable WhatsApp Widget (1=Yes, 0=No)', '1'),
('home_whatsapp_message', 'contact', 'Default WhatsApp Greeting Message', 'Hello Vaarsa Support, I have an inquiry about my organic harvest order.')
ON DUPLICATE KEY UPDATE `content_key` = VALUES(`content_key`);
