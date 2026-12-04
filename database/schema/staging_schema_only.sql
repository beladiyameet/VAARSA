-- ============================================================================
-- VAARSA — STAGING SCHEMA-ONLY SQL BLUEPRINT
-- Generated: 2026-10-28 08:24:07 CET
-- Description: Full table definitions for all 39 tables, indexes, constraints.
-- Strict Privacy: Zero customer records, zero admin credentials, zero orders,
--                  zero customer addresses, zero email outbox records.
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- Table structure: `about_1`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `about_1`;
DROP TABLE IF EXISTS `about_1`;

CREATE TABLE `about_1` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `h1` varchar(100) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `about_1`
LOCK TABLES `about_1` WRITE;
INSERT INTO `about_1` VALUES (1,'We Are Your Favourite Store.','Human civilization learned how to grow food some 12,000 years ago.','Since then we have progressed both in terms of yield per field and crop varieties. All due to factors like technical modernization, improved agricultural techniques and utilization of new methods of seed development, cultivation and crop management. But past the last few decades have led us to the dark sides of this development. This blind rush to ΓÇÿproduce moreΓÇÖ have significantly damaged the sanctity of food that we eat to nourish billions of our body cells. The mindless usage of poisonous pesticides and genetically modified (GMO) seeds along with equally harmf ul fertilizers have resulted adversely into serious health issues like heart diseases, hyper tension, obesity, cancer, infertility and many more. While this modern farming techniques give higher crop on one hand, the nutrition value it carries have gone down drastically.'),(2,'But we can stop this Now','By taking a safe u-turn to the natural way of producing our food.','Prakrushi is a conscious effort to put soul into our seeds and soil. Grown with love, our organic products are the result of meticulous study of traditional methods of healthy farming and combining it with modern agriculture methods that is free of all the harmful elements. Using latest inforrnation technology and crop cultivation know-how, we have been producing healthy crops that is rich with nutrients, vitamins and of course incredible taste. Initiated by a mindful group of agripreneurs who believe in sustainable development and passionately pursue the prac┬¡ tice of the ancient Indian tradition of ┬╖ (the world is one family) to bring happy and healthy change into the lives of our consumers. Our certified organic products range include Grains, Pulses, Dry fruits, A2 Cir Cow Ghee, Honey, and spices. Our humble mission is to connect every health-conscious citizen of the Earth with the high caliber organic food products that carries goodness of nature.');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `about_left`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `about_left`;
DROP TABLE IF EXISTS `about_left`;

CREATE TABLE `about_left` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `content` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `about_left`
LOCK TABLES `about_left` WRITE;
INSERT INTO `about_left` VALUES (1,'Fresh fruits'),(2,'Fresh vegetables'),(3,'Dried vegetables'),(4,'Dried fruits');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `about_right`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `about_right`;
DROP TABLE IF EXISTS `about_right`;

CREATE TABLE `about_right` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `content` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `about_right`
LOCK TABLES `about_right` WRITE;
INSERT INTO `about_right` VALUES (1,' Dry fruits'),(2,'Beauty products'),(3,'Milk products'),(4,'Organic tea');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `account_security_tokens`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `account_security_tokens`;
DROP TABLE IF EXISTS `account_security_tokens`;

CREATE TABLE `account_security_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `purpose` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` datetime NOT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_account_security_tokens_hash` (`token_hash`),
  KEY `idx_account_security_tokens_user_purpose` (`user_id`,`purpose`,`consumed_at`),
  KEY `idx_account_security_tokens_expiry` (`expires_at`),
  CONSTRAINT `fk_account_security_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `account_security_tokens`

-- ----------------------------------------------------------------------------
-- Table structure: `admin`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `admin`;
DROP TABLE IF EXISTS `admin`;

CREATE TABLE `admin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('super_admin','order_manager','catalog_editor','support') NOT NULL DEFAULT 'super_admin',
  `name` varchar(100) NOT NULL DEFAULT 'Administrator',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `admin`

-- ----------------------------------------------------------------------------
-- Table structure: `admin_audit_logs`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `admin_audit_logs`;
DROP TABLE IF EXISTS `admin_audit_logs`;

CREATE TABLE `admin_audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admin_username` varchar(100) NOT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(50) NOT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_admin_audit_logs_action` (`action`),
  KEY `idx_admin_audit_logs_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=170 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `admin_audit_logs`

-- ----------------------------------------------------------------------------
-- Table structure: `catalog_product_map`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `catalog_product_map`;
DROP TABLE IF EXISTS `catalog_product_map`;

CREATE TABLE `catalog_product_map` (
  `shopping_id` int(100) NOT NULL,
  `product_id` int(11) NOT NULL,
  PRIMARY KEY (`shopping_id`),
  UNIQUE KEY `uq_catalog_product_map_product` (`product_id`),
  CONSTRAINT `fk_catalog_product_map_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `fk_catalog_product_map_shopping` FOREIGN KEY (`shopping_id`) REFERENCES `shopping` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `catalog_product_map`
LOCK TABLES `catalog_product_map` WRITE;
INSERT INTO `catalog_product_map` VALUES (1,1),(2,2),(3,3),(4,4),(5,5),(6,6),(7,7);
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `cod`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `cod`;
DROP TABLE IF EXISTS `cod`;

CREATE TABLE `cod` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `address` text NOT NULL,
  `phone` varchar(15) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_id` (`order_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `cod_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `cod_ibfk_2` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=268 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `cod`

-- ----------------------------------------------------------------------------
-- Table structure: `cod_collection_events`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `cod_collection_events`;
DROP TABLE IF EXISTS `cod_collection_events`;

CREATE TABLE `cod_collection_events` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_line_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `collected_at` datetime NOT NULL DEFAULT current_timestamp(),
  `recorded_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_collection_order_line` (`order_line_id`),
  KEY `idx_collection_collected_at` (`collected_at`),
  CONSTRAINT `fk_collection_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `orders` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `cod_collection_events`

-- ----------------------------------------------------------------------------
-- Table structure: `con_img`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `con_img`;
DROP TABLE IF EXISTS `con_img`;

CREATE TABLE `con_img` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `image_url` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `con_img`
LOCK TABLES `con_img` WRITE;
INSERT INTO `con_img` VALUES (1,'img/Capture-removebg-preview.png');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `contact`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `contact`;
DROP TABLE IF EXISTS `contact`;

CREATE TABLE `contact` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `address` varchar(555) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `number` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `contact`
LOCK TABLES `contact` WRITE;
INSERT INTO `contact` VALUES (1,'Vaarsa Organic Estate, Farm Road 12\nNear Green Valley, Gujarat 382010, India','care@vaarsaorganic.com','+91 98765 43210');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `contact_form`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `contact_form`;
DROP TABLE IF EXISTS `contact_form`;

CREATE TABLE `contact_form` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) DEFAULT NULL,
  `mobile_number` varchar(20) DEFAULT NULL,
  `email` varchar(50) NOT NULL,
  `message` varchar(100) NOT NULL,
  `reply_message` text DEFAULT NULL,
  `replied_at` datetime DEFAULT NULL,
  `replied_by` varchar(100) DEFAULT NULL,
  `reply_status` varchar(20) DEFAULT 'unreplied',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `contact_form`

-- ----------------------------------------------------------------------------
-- Table structure: `coupon_redemptions`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `coupon_redemptions`;
DROP TABLE IF EXISTS `coupon_redemptions`;

CREATE TABLE `coupon_redemptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `coupon_id` int(11) NOT NULL,
  `coupon_code` varchar(30) NOT NULL,
  `user_id` int(11) NOT NULL,
  `order_reference` varchar(100) NOT NULL,
  `discount_amount` decimal(10,2) NOT NULL,
  `order_subtotal` decimal(10,2) NOT NULL,
  `redeemed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_redemption_user` (`user_id`),
  KEY `idx_redemption_coupon` (`coupon_id`)
) ENGINE=InnoDB AUTO_INCREMENT=89 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `coupon_redemptions`

-- ----------------------------------------------------------------------------
-- Table structure: `coupons`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `coupons`;
DROP TABLE IF EXISTS `coupons`;

CREATE TABLE `coupons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(30) NOT NULL,
  `description` varchar(255) NOT NULL DEFAULT '',
  `discount_type` enum('percentage','fixed') NOT NULL DEFAULT 'percentage',
  `discount_value` decimal(10,2) NOT NULL,
  `min_order_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `max_discount_amount` decimal(10,2) DEFAULT NULL,
  `max_uses` int(11) NOT NULL DEFAULT 0,
  `used_count` int(11) NOT NULL DEFAULT 0,
  `expires_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_coupon_code_active` (`code`,`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `coupons`

-- ----------------------------------------------------------------------------
-- Table structure: `customer_addresses`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `customer_addresses`;
DROP TABLE IF EXISTS `customer_addresses`;

CREATE TABLE `customer_addresses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `recipient_name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `address_line1` varchar(255) NOT NULL,
  `address_line2` varchar(255) DEFAULT NULL,
  `city` varchar(100) NOT NULL,
  `state` varchar(100) NOT NULL,
  `postal_code` varchar(20) NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_customer_addresses_user` (`user_id`),
  CONSTRAINT `fk_customer_addresses_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=103 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `customer_addresses`

-- ----------------------------------------------------------------------------
-- Table structure: `customer_wishlist`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `customer_wishlist`;
DROP TABLE IF EXISTS `customer_wishlist`;

CREATE TABLE `customer_wishlist` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customer_wishlist_user_product` (`user_id`,`product_id`),
  KEY `idx_customer_wishlist_user` (`user_id`),
  KEY `idx_customer_wishlist_product` (`product_id`),
  CONSTRAINT `fk_customer_wishlist_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_customer_wishlist_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=202 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------------------------------------------------------
-- Table structure: `login_rate_limits`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `login_rate_limits`;
DROP TABLE IF EXISTS `login_rate_limits`;

CREATE TABLE `login_rate_limits` (
  `scope` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `bucket_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `window_started_at` datetime NOT NULL,
  PRIMARY KEY (`scope`,`bucket_hash`),
  KEY `idx_login_rate_limits_window` (`window_started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `login_rate_limits`

-- ----------------------------------------------------------------------------
-- Table structure: `modal`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `modal`;
DROP TABLE IF EXISTS `modal`;

CREATE TABLE `modal` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) DEFAULT NULL,
  `body` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------------------------------------------------------
-- Table structure: `order_cost_adjustments`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `order_cost_adjustments`;
DROP TABLE IF EXISTS `order_cost_adjustments`;

CREATE TABLE `order_cost_adjustments` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_line_id` int(11) NOT NULL,
  `unit_cost_delta` decimal(10,2) NOT NULL,
  `recorded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reason` varchar(500) NOT NULL,
  `recorded_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cost_adjustment_order_line` (`order_line_id`),
  KEY `idx_cost_adjustment_recorded_at` (`recorded_at`),
  CONSTRAINT `fk_cost_adjustment_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `orders` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------------------------------------------------------
-- Table structure: `order_event_email_outbox`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `order_event_email_outbox`;
DROP TABLE IF EXISTS `order_event_email_outbox`;

CREATE TABLE `order_event_email_outbox` (
  `event_key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `order_group_id` bigint(20) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `recipient_email` varchar(100) NOT NULL,
  `event_type` enum('order_confirmed','shipped','delivered','cancelled','payment_completed') NOT NULL,
  `subject` varchar(160) NOT NULL,
  `body` text NOT NULL,
  `html_body` mediumtext DEFAULT NULL,
  `delivery_status` enum('queued','sending','sent','failed') NOT NULL DEFAULT 'queued',
  `attempt_count` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `claimed_at` datetime DEFAULT NULL,
  `next_attempt_at` datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `sent_at` datetime DEFAULT NULL,
  PRIMARY KEY (`event_key`),
  KEY `idx_order_email_retry` (`delivery_status`,`next_attempt_at`,`created_at`),
  KEY `idx_order_email_customer` (`customer_id`,`order_group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `order_event_email_outbox`

-- ----------------------------------------------------------------------------
-- Table structure: `order_fee_entries`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `order_fee_entries`;
DROP TABLE IF EXISTS `order_fee_entries`;

CREATE TABLE `order_fee_entries` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_line_id` int(11) DEFAULT NULL,
  `entry_type` enum('fee','reversal') NOT NULL DEFAULT 'fee',
  `reverses_entry_id` bigint(20) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `fee_date` date NOT NULL,
  `description` varchar(500) NOT NULL,
  `recorded_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fee_order_line` (`order_line_id`),
  KEY `idx_fee_date` (`fee_date`),
  KEY `idx_fee_reverses_entry` (`reverses_entry_id`),
  CONSTRAINT `fk_fee_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `orders` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_fee_reversal_entry` FOREIGN KEY (`reverses_entry_id`) REFERENCES `order_fee_entries` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------------------------------------------------------
-- Table structure: `order_line_cost_snapshots`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `order_line_cost_snapshots`;
DROP TABLE IF EXISTS `order_line_cost_snapshots`;

CREATE TABLE `order_line_cost_snapshots` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_line_id` int(11) NOT NULL,
  `unit_cost` decimal(10,2) NOT NULL,
  `recorded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `recorded_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cost_snapshot_order_line` (`order_line_id`),
  KEY `idx_cost_snapshot_recorded_at` (`recorded_at`),
  CONSTRAINT `fk_cost_snapshot_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `orders` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `order_line_cost_snapshots`

-- ----------------------------------------------------------------------------
-- Table structure: `order_refund_entries`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `order_refund_entries`;
DROP TABLE IF EXISTS `order_refund_entries`;

CREATE TABLE `order_refund_entries` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_line_id` int(11) NOT NULL,
  `entry_type` enum('refund','reversal') NOT NULL DEFAULT 'refund',
  `reverses_entry_id` bigint(20) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `refunded_at` date NOT NULL,
  `reason` varchar(500) NOT NULL,
  `recorded_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_refund_order_line` (`order_line_id`),
  KEY `idx_refund_refunded_at` (`refunded_at`),
  KEY `idx_refund_reverses_entry` (`reverses_entry_id`),
  CONSTRAINT `fk_refund_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `orders` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_refund_reversal_entry` FOREIGN KEY (`reverses_entry_id`) REFERENCES `order_refund_entries` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `order_refund_entries`

-- ----------------------------------------------------------------------------
-- Table structure: `order_returns`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `order_returns`;
DROP TABLE IF EXISTS `order_returns`;

CREATE TABLE `order_returns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) NOT NULL,
  `user_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `request_type` enum('return_refund','replacement') NOT NULL DEFAULT 'return_refund',
  `reason` varchar(255) NOT NULL,
  `customer_notes` text DEFAULT NULL,
  `status` enum('pending','approved','rejected','completed') NOT NULL DEFAULT 'pending',
  `admin_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_order_id` (`order_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=62 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Table structure: `orders`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `orders`;

CREATE TABLE `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) NOT NULL,
  `user_id` int(11) NOT NULL,
  `product_id` int(100) NOT NULL,
  `product_table` varchar(32) NOT NULL DEFAULT 'shopping',
  `unified_product_id` int(11) DEFAULT NULL,
  `total_price` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) NOT NULL,
  `payment_status` varchar(50) DEFAULT 'pending',
  `fulfillment_status` enum('pending','processing','shipped','delivered','cancelled') DEFAULT NULL,
  `order_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `admin_notes` text DEFAULT NULL,
  `customer_deleted_at` datetime DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `product_name_snapshot` varchar(255) DEFAULT NULL,
  `product_image_snapshot` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  KEY `user_id` (`user_id`),
  KEY `order_id` (`order_id`),
  KEY `idx_orders_unified_product_id` (`unified_product_id`),
  KEY `idx_orders_order_date` (`order_date`),
  CONSTRAINT `fk_orders_unified_product` FOREIGN KEY (`unified_product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=998340399 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `orders`

-- ----------------------------------------------------------------------------
-- Table structure: `product`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `product`;
DROP TABLE IF EXISTS `product`;

CREATE TABLE `product` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_img` varchar(100) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `real_price` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `product`
LOCK TABLES `product` WRITE;
INSERT INTO `product` VALUES (1,'img/Turmeric_Powder_Front_Preview-removebg-preview.png','Vaarsa- Turmeric Powder..',230.00,290.00),(2,'img/Cashew_250gm_Front_Preview-removebg-preview.png','Vaarsa- Cashew Nuts',399.00,815.00),(4,'img/Almond_250gm_Front_Prakrishi_organic.png','Vaarsa- Organic Almond',290.00,350.00);
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `product_2`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `product_2`;
DROP TABLE IF EXISTS `product_2`;

CREATE TABLE `product_2` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_img` varchar(100) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `real_price` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `product_2`
LOCK TABLES `product_2` WRITE;
INSERT INTO `product_2` VALUES (1,'img/Palm_Candy_Front_Preview-removebg-preview.png','Vaarsa- Palm Candy',200.00,400.00),(2,'img/Palm-Candy-Powder-375-G-removebg-preview.png','Vaarsa- Palm Mishri Powder',159.00,299.00),(3,'img/GHEE_1000ML_Front-removebg-preview.png','Vaarsa-A2 Gir Caw Ghee',790.00,1550.00);
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `product_legacy_map`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `product_legacy_map`;
DROP TABLE IF EXISTS `product_legacy_map`;

CREATE TABLE `product_legacy_map` (
  `old_table` enum('product','product_2') NOT NULL,
  `old_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  PRIMARY KEY (`old_table`,`old_id`),
  UNIQUE KEY `uq_product_legacy_map_product` (`product_id`),
  CONSTRAINT `fk_product_legacy_map_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `product_legacy_map`
LOCK TABLES `product_legacy_map` WRITE;
INSERT INTO `product_legacy_map` VALUES ('product',1,1),('product',2,2),('product',4,3),('product_2',1,4),('product_2',2,5),('product_2',3,6);
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `product_reviews`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `product_reviews`;
DROP TABLE IF EXISTS `product_reviews`;

CREATE TABLE `product_reviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `rating` tinyint(1) NOT NULL DEFAULT 5,
  `headline` varchar(150) NOT NULL,
  `review_text` text NOT NULL,
  `status` enum('approved','pending','rejected') NOT NULL DEFAULT 'approved',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_user_product_review` (`user_id`,`product_id`),
  KEY `idx_review_product_status` (`product_id`,`status`),
  KEY `idx_review_user` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=89 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `product_reviews`

-- ----------------------------------------------------------------------------
-- Table structure: `products`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `products`;

CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `legacy_table` enum('product','product_2') DEFAULT NULL,
  `legacy_id` int(11) DEFAULT NULL,
  `home_section` enum('product','product_2') NOT NULL,
  `display_location` enum('home','shopping','both') NOT NULL DEFAULT 'home',
  `product_img` varchar(100) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `real_price` decimal(10,2) DEFAULT NULL,
  `unit_cost` decimal(10,2) DEFAULT NULL,
  `stock_quantity` int(11) NOT NULL DEFAULT 50,
  `low_stock_threshold` int(11) NOT NULL DEFAULT 10,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_legacy_identity` (`legacy_table`,`legacy_id`),
  KEY `idx_products_home_section_active` (`home_section`,`is_active`,`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `products`
LOCK TABLES `products` WRITE;
INSERT INTO `products` VALUES (1,'product',1,'product','both','img/fe4cf0fa6334152e4aebb046.png','Vaarsa- Turmeric Powder..',230.00,290.00,140.00,60,10,1),(2,'product',2,'product','both','img/896d2ff02459c8c7a18cdda5.png','Vaarsa- Cashew Nuts',399.00,815.00,260.00,50,10,1),(3,'product',4,'product','both','img/c7feecb610c52e06e6a1686f.png','Vaarsa- Organic Almond',290.00,350.00,190.00,50,10,1),(4,'product_2',1,'product_2','both','img/3df7c0c98fbe887d1feb495f.png','Vaarsa- Palm Candy',200.00,400.00,110.00,50,10,1),(5,'product_2',2,'product_2','both','img/1ad9cb796e901b3b0d4280e9.png','Vaarsa- Palm Mishri Powder',159.00,299.00,85.00,50,10,1),(6,'product_2',3,'product_2','both','img/4b31f82c1f6e0e7470888bac.png','Vaarsa-A2 Gir Caw Ghee',790.00,1550.00,480.00,50,10,1),(7,NULL,NULL,'product','both','img/81946c55812506eb6ef3c46f.png','premium almond',200.00,250.00,130.00,47,10,1);
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `services`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `services`;
DROP TABLE IF EXISTS `services`;

CREATE TABLE `services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_image` varchar(50) NOT NULL,
  `service_name` varchar(255) DEFAULT NULL,
  `details` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `services`
LOCK TABLES `services` WRITE;
INSERT INTO `services` VALUES (1,'fa-solid fa-truck-fast','Free Doorstep Delivery','On orders above Γé╣499 across India'),(2,'fa-solid fa-certificate','100% Certified Organic','NPOP & USDA Certified farm harvest'),(3,'fa-solid fa-hand-holding-dollar','Cash on Delivery (COD)','Inspect parcel before doorstep payment'),(4,'fa-solid fa-headset','Dedicated WhatsApp Support','Easy replacement & quick assistance');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `shopping`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `shopping`;
DROP TABLE IF EXISTS `shopping`;

CREATE TABLE `shopping` (
  `id` int(100) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `product_img` varchar(100) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `benefits` varchar(9000) NOT NULL,
  `description` mediumtext NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `shopping`
LOCK TABLES `shopping` WRITE;
INSERT INTO `shopping` VALUES (1,'Vaarsa- Turmeric Powder..','img/fe4cf0fa6334152e4aebb046.png',200.00,'<li>Adds an earthy flavour to savoury recipes.</li><li>Can be mixed into spice blends.</li><li>Use in curries, soups, or sauces.</li><li>Works in marinades and cooking.</li><li>Adjust the amount to suit the recipe.</li>','<li>Turmeric powder is used as a spice in savoury dishes.</li><li>Add it to curries, soups, sauces, or spice blends according to the recipe.</li><li>Adjust the amount to taste.</li>'),(2,'Vaarsa- Cashew Nuts','img/896d2ff02459c8c7a18cdda5.png',399.00,'<li>Can be enjoyed as a snack.</li><li>Works as an ingredient in salads.</li><li>Can be added to desserts and baked recipes.</li><li>Use in sauces or other dishes.</li><li>Add according to the recipe.</li>','<li>Cashew nuts can be enjoyed as a snack or used as an ingredient.</li><li>Add them to salads, sauces, desserts, or other recipes.</li><li>Use as desired in the recipe.</li>'),(3,'Vaarsa- Organic Almond','img/c7feecb610c52e06e6a1686f.png',350.00,'<li>Can be enjoyed as a snack.</li><li>Works as an ingredient in salads.</li><li>Can be added to desserts and baked recipes.</li><li>Use in sauces or other dishes.</li><li>Add according to the recipe.</li>','<li>Almonds can be enjoyed as a snack or used as an ingredient.</li><li>Add them to salads, desserts, baked recipes, or other dishes.</li><li>Use as desired in the recipe.</li>'),(4,'Vaarsa- Palm Candy','img/3df7c0c98fbe887d1feb495f.png',199.00,'<li>Can be used to sweeten drinks.</li><li>Works in selected dessert recipes.</li><li>Can be added to warm beverages.</li><li>Use in place of another sweetener in a recipe.</li><li>Adjust the amount to taste.</li>','<li>Palm candy is a sweetener that can be used in drinks and recipes.</li><li>Add it to a beverage or a suitable dessert recipe.</li><li>Adjust the amount to taste.</li>'),(5,'Vaarsa- Palm Mishri Powder','img/1ad9cb796e901b3b0d4280e9.png',200.00,'<li>Can be used to sweeten drinks.</li><li>Works in selected dessert recipes.</li><li>Can be added to warm beverages.</li><li>Use in place of another sweetener in a recipe.</li><li>Adjust the amount to taste.</li>','<li>Mishri powder is a sweetener that can be used in drinks and recipes.</li><li>Stir it into a beverage or add it to a suitable dessert recipe.</li><li>Adjust the amount to taste.</li>'),(6,'Vaarsa-A2 Gir Caw Ghee','img/4b31f82c1f6e0e7470888bac.png',790.00,'<li>Can be used in cooking.</li><li>Works in selected baking recipes.</li><li>Can be used to finish a dish.</li><li>Add according to the recipe.</li><li>Store and handle according to the package directions.</li>','<li>Ghee is a cooking fat used in a range of recipes.</li><li>Use it for cooking, selected baking recipes, or to finish a dish.</li><li>Follow the package directions for storage and handling.</li>'),(7,'premium almond','img/81946c55812506eb6ef3c46f.png',200.00,'<li>Can be enjoyed as a snack.</li><li>Works as an ingredient in salads.</li><li>Can be added to desserts and baked recipes.</li><li>Use in sauces or other dishes.</li><li>Add according to the recipe.</li>','<li>Almonds can be enjoyed as a snack or used as an ingredient.</li><li>Add them to salads, desserts, baked recipes, or other dishes.</li><li>Use as desired in the recipe.</li>');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `shopping_benefits`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `shopping_benefits`;
DROP TABLE IF EXISTS `shopping_benefits`;

CREATE TABLE `shopping_benefits` (
  `id` int(50) NOT NULL AUTO_INCREMENT,
  `li1` varchar(300) NOT NULL,
  `li2` varchar(300) NOT NULL,
  `li3` varchar(300) NOT NULL,
  `li4` varchar(300) NOT NULL,
  `li5` varchar(300) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `shopping_benefits`
LOCK TABLES `shopping_benefits` WRITE;
INSERT INTO `shopping_benefits` VALUES (1,'Adds an earthy flavour to savoury recipes.','Can be mixed into spice blends.','Use in curries, soups, or sauces.','Works in marinades and cooking.','Adjust the amount to suit the recipe.'),(2,'Can be enjoyed as a snack.','Works as an ingredient in salads.','Can be added to desserts and baked recipes.','Use in sauces or other dishes.','Add according to the recipe.'),(3,'Can be enjoyed as a snack.','Works as an ingredient in salads.','Can be added to desserts and baked recipes.','Use in sauces or other dishes.','Add according to the recipe.'),(4,'Can be used to sweeten drinks.','Works in selected dessert recipes.','Can be added to warm beverages.','Use in place of another sweetener in a recipe.','Adjust the amount to taste.'),(5,'Can be used to sweeten drinks.','Works in selected dessert recipes.','Can be added to warm beverages.','Use in place of another sweetener in a recipe.','Adjust the amount to taste.'),(6,'Can be used in cooking.','Works in selected baking recipes.','Can be used to finish a dish.','Add according to the recipe.','Store and handle according to the package directions.'),(7,'Can be enjoyed as a snack.','Works as an ingredient in salads.','Can be added to desserts and baked recipes.','Use in sauces or other dishes.','Add according to the recipe.');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `shopping_description`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `shopping_description`;
DROP TABLE IF EXISTS `shopping_description`;

CREATE TABLE `shopping_description` (
  `id` int(50) NOT NULL AUTO_INCREMENT,
  `li1` varchar(500) NOT NULL,
  `li2` varchar(500) NOT NULL,
  `li3` varchar(500) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `shopping_description`
LOCK TABLES `shopping_description` WRITE;
INSERT INTO `shopping_description` VALUES (1,'Turmeric powder is used as a spice in savoury dishes.','Add it to curries, soups, sauces, or spice blends according to the recipe.','Adjust the amount to taste.'),(2,'Cashew nuts can be enjoyed as a snack or used as an ingredient.','Add them to salads, sauces, desserts, or other recipes.','Use as desired in the recipe.'),(3,'Almonds can be enjoyed as a snack or used as an ingredient.','Add them to salads, desserts, baked recipes, or other dishes.','Use as desired in the recipe.'),(4,'Palm candy is a sweetener that can be used in drinks and recipes.','Add it to a beverage or a suitable dessert recipe.','Adjust the amount to taste.'),(5,'Mishri powder is a sweetener that can be used in drinks and recipes.','Stir it into a beverage or add it to a suitable dessert recipe.','Adjust the amount to taste.'),(6,'Ghee is a cooking fat used in a range of recipes.','Use it for cooking, selected baking recipes, or to finish a dish.','Follow the package directions for storage and handling.'),(7,'Almonds can be enjoyed as a snack or used as an ingredient.','Add them to salads, desserts, baked recipes, or other dishes.','Use as desired in the recipe.');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `site_content`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `site_content`;
DROP TABLE IF EXISTS `site_content`;

CREATE TABLE `site_content` (
  `content_key` varchar(100) NOT NULL,
  `content_value` mediumtext NOT NULL,
  `section_group` varchar(50) NOT NULL DEFAULT 'general',
  `label` varchar(150) NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`content_key`),
  KEY `idx_site_content_section` (`section_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `site_content`
LOCK TABLES `site_content` WRITE;
INSERT INTO `site_content` VALUES ('about_hero_eyebrow','Vaarsa Γö¼├Ç Roots of trust','about','About Page Eyebrow','2026-10-26 14:00:31'),('about_hero_heading','Goodness that begins at the roots.','about','About Page Hero Heading','2026-10-26 14:00:31'),('about_hero_subtitle','Thoughtfully sourced organic essentials, with care in every choice and goodness for your everyday table.','about','About Page Hero Subtitle','2026-10-26 14:00:31'),('about_range_eyebrow','Selected with care','about','About Range Eyebrow','2026-10-26 14:00:31'),('about_range_heading','A thoughtful range for everyday living.','about','About Range Heading','2026-10-26 14:00:31'),('about_range_subtitle','Explore the wholesome essentials Vaarsa brings together for your home.','about','About Range Subtitle','2026-10-26 14:00:31'),('contact_address','44, Avadh Viceroy, Near D-Mart, Sarthana Jakat Naka, Surat, Gujarat 395006','contact','Physical Store / Office Address','2026-10-26 14:00:31'),('contact_email','support@vaarsa.com','contact','Customer Support Email','2026-10-26 14:00:31'),('contact_hero_badge','Dedicated Customer Care','contact','Contact Hero Badge','2026-10-28 03:10:05'),('contact_hero_heading','We Would Love to Hear from You','contact','Contact Hero Heading','2026-10-26 14:00:31'),('contact_hero_subtitle','Have questions about your order, our organic harvesting process, or need wholesale assistance? Send us a message and our support team will reach out promptly.','contact','Contact Hero Subtitle','2026-10-26 14:00:31'),('contact_hours','Monday ├ö├ç├┤ Saturday: 9:00 AM ├ö├ç├┤ 7:00 PM IST','contact','Operating Business Hours','2026-10-26 14:00:31'),('contact_phone','+91 9687799500','contact','Customer Support Phone / WhatsApp','2026-10-26 14:00:31'),('contact_response_time','Average response time: < 4 hours','contact','Response Time Guarantee','2026-10-26 14:00:31'),('home_announcement_enabled','1','home','Announcement Bar Enabled (1=Yes, 0=No)','2026-10-26 14:00:31'),('home_announcement_link','shopping.php','home','Top Announcement Bar Link URL','2026-10-26 14:00:31'),('home_announcement_text','Pure & Certified Organic Harvest ┬╖ Fresh seasonal arrivals now available ┬╖ Free eco-friendly delivery','home','Top Announcement Bar Text','2026-10-26 17:25:52'),('home_hero_button_text','Explore the collection','home','Home Hero Button Text','2026-10-26 14:00:31'),('home_hero_eyebrow','Goodness, grown naturally','home','Home Hero Eyebrow','2026-10-26 14:00:31'),('home_hero_heading','Good food starts with good choices.','home','Home Hero Main Heading','2026-10-26 14:00:31'),('home_hero_note','Thoughtfully sourced. Made for better living.','home','Home Hero Bottom Note','2026-10-28 03:10:05'),('home_hero_subtitle','Everyday organic essentials, chosen with care and delivered to your door.','home','Home Hero Subtitle','2026-10-26 14:00:31'),('home_products_eyebrow','From our pantry to yours','home','Home Products Section Eyebrow','2026-10-26 14:00:31'),('home_products_heading','Shop our favourites','home','Home Products Section Title','2026-10-26 14:00:31'),('home_products_subtitle','Simple ingredients and feel-good staples for your everyday table.','home','Home Products Section Subtitle','2026-10-26 14:00:31'),('home_whatsapp_enabled','1','contact','Enable WhatsApp Widget (1=Yes, 0=No)','2026-10-26 18:07:50'),('home_whatsapp_message','Hello Vaarsa Support, I have an inquiry about my organic harvest order.','contact','Default WhatsApp Greeting Message','2026-10-26 18:07:50'),('home_whatsapp_number','919876543210','contact','WhatsApp Support Number','2026-10-26 18:07:50'),('shipping_enabled','1','home','Dynamic Shipping Active (1=Yes, 0=No)','2026-10-26 18:07:50'),('shipping_free_threshold','499.00','home','Free Delivery Minimum (Γé╣)','2026-10-26 18:07:50'),('shipping_standard_fee','49.00','home','Standard Delivery Fee (Γé╣)','2026-10-26 18:07:50');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `slider`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `slider`;
DROP TABLE IF EXISTS `slider`;

CREATE TABLE `slider` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `image_url` varchar(255) DEFAULT NULL,
  `name` text DEFAULT NULL,
  `text1` varchar(300) NOT NULL,
  `text2` varchar(300) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed data for catalog/CMS table `slider`
LOCK TABLES `slider` WRITE;
INSERT INTO `slider` VALUES (1,'img/silder-image/BannerDryfruits02.jpeg','Hello world !!!','Lorem ipsum, dolor sit amet consectetur .','Lorem ipsum dolor sit amet consectetur adipisicing elit. Ipsum culpa ipsa corporis facilis exercitationem nobis, dolorum natus debitis. '),(2,'img/silder-image/BannerGhee01.jpeg','Hello world !','Lorem ipsum, dolor sit amet consectetur .','Lorem ipsum dolor sit amet consectetur adipisicing elit. Ipsum culpa ipsa corporis facilis exercitationem nobis, dolorum natus debitis. '),(3,'img/silder-image/BannerSeeds05.jpeg','Hello world !','Lorem ipsum, dolor sit amet consectetur .','Lorem ipsum dolor sit amet consectetur adipisicing elit. Ipsum culpa ipsa corporis facilis exercitationem nobis, dolorum natus debitis. ');
UNLOCK TABLES;

-- ----------------------------------------------------------------------------
-- Table structure: `stock_movements`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `stock_movements`;
DROP TABLE IF EXISTS `stock_movements`;

CREATE TABLE `stock_movements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `movement_type` enum('order_reservation','order_cancellation','manual_adjustment','restock','correction') NOT NULL,
  `quantity_change` int(11) NOT NULL,
  `resulting_stock` int(11) NOT NULL,
  `reference_id` varchar(64) DEFAULT NULL,
  `actor_username` varchar(100) NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_stock_product_created` (`product_id`,`created_at`),
  KEY `idx_stock_movement_type` (`movement_type`),
  KEY `idx_stock_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=626 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `stock_movements`

-- ----------------------------------------------------------------------------
-- Table structure: `store_activity_notifications`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `store_activity_notifications`;
DROP TABLE IF EXISTS `store_activity_notifications`;

CREATE TABLE `store_activity_notifications` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `recipient_type` enum('customer','admin') NOT NULL,
  `recipient_id` int(11) NOT NULL,
  `event_key` char(32) NOT NULL,
  `event_type` enum('order_placed','order_status','product_added','product_updated','product_archived','product_restored') NOT NULL,
  `entity_id` bigint(20) NOT NULL,
  `title` varchar(160) NOT NULL,
  `message` varchar(300) NOT NULL,
  `target_url` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `read_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_store_activity_recipient_event` (`recipient_type`,`recipient_id`,`event_key`),
  KEY `idx_store_activity_unread` (`recipient_type`,`recipient_id`,`read_at`,`id`)
) ENGINE=InnoDB AUTO_INCREMENT=62 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `store_activity_notifications`

-- ----------------------------------------------------------------------------
-- Table structure: `users`
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
  `id` int(100) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(100) NOT NULL,
  `email_verified` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=124 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- [PRIVACY SHIELD] Seed data omitted for sensitive table `users`

SET FOREIGN_KEY_CHECKS = 1;
